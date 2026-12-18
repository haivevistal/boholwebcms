<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use App\Cms\Extensions\ExtensionManager;
use App\Models\Option;
use App\Models\User;
use App\Sdk\Account;
use App\Sdk\Setting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Opens the site's own pages in a fresh request, as a visitor or as the connected person, and says what came back. */
final class Probe
{
    private const HEADER = 'X-BWMCP-Peek';

    /**
     * @return array{status: int, url: string, html: string, errors: list<array>}|null  null when the site can't reach itself
     */
    public static function open(string $path, bool $asAdmin = false): ?array
    {
        $url = self::url($path);
        $headers = ['Accept' => 'text/html', 'Cache-Control' => 'no-cache', 'X-LightLoad-Bypass' => '1', 'User-Agent' => 'BoholwebMCP/'.BWMCP_VERSION];
        $token = null;
        if ($asAdmin) {
            // Works once, for 30 seconds, for GET requests to /admin only (see acceptPeek).
            $token = bin2hex(random_bytes(32));
            Cache::put('bwmcp:peek:'.hash('sha256', $token), Account::id(), 30);
            $headers[self::HEADER] = $token;
        }
        $mark = Logs::mark();
        try {
            $res = Http::withHeaders($headers)->timeout(25)->connectTimeout(4)->withOptions(['allow_redirects' => false])->get($url);
            // Follow redirects by hand: never off this site, and never with the one-time header.
            for ($i = 0; $i < 4 && $res->redirect() && ($to = self::target($url, (string) $res->header('Location'))); $i++) {
                $url = $to;
                unset($headers[self::HEADER]);
                $res = Http::withHeaders($headers)->timeout(25)->connectTimeout(4)->withOptions(['allow_redirects' => false])->get($url);
            }
        } catch (Throwable) {
            return null;
        } finally {
            if ($token) {
                Cache::forget('bwmcp:peek:'.hash('sha256', $token));
                self::forgetSessions();
            }
        }

        return ['status' => $res->status(), 'url' => $url, 'html' => (string) $res->body(), 'location' => $res->redirect() ? (string) $res->header('Location') : '', 'errors' => Logs::since($mark)];
    }

    /** The look at an admin screen is not a device the person signed in on: keep it out of their list of sessions. */
    private static function forgetSessions(): void
    {
        try {
            if (Schema::hasTable('user_sessions')) {
                DB::table('user_sessions')->where('user_id', Account::id())->where('user_agent', 'like', 'BoholwebMCP/%')->delete();
            }
        } catch (Throwable) {
        }
    }

    /** A path on this site → its full address. Anything pointing elsewhere is refused. */
    public static function url(string $path): string
    {
        $base = Plugin::base();
        if (preg_match('#^https?://#i', $path)) {
            $p = parse_url($path);
            if (strcasecmp((string) ($p['host'] ?? ''), (string) parse_url($base, PHP_URL_HOST)) !== 0) {
                throw new ToolError('Only pages of this site can be opened.');
            }
            $path = ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');
        }
        if (preg_match('/[\x00-\x20\\\\]/', $path) || str_starts_with($path, '//') || preg_match('#(^|/)\.\.?(/|$)#', rawurldecode(strtok($path, '?') ?: ''))) {
            throw new ToolError('Give a path such as /about or /admin/extensions.');
        }

        return $base.'/'.ltrim($path, '/');
    }

    private static function target(string $from, string $location): ?string
    {
        if ($location === '') {
            return null;
        }
        try {
            return self::url($location);
        } catch (ToolError) {
            return null;
        }
    }

    /** Boot hook: sign this one request in when it carries a fresh one-time token made by open(). */
    public static function acceptPeek(): void
    {
        if (app()->runningInConsole() || ! app()->bound('request')) {
            return;
        }
        $token = (string) request()->header(self::HEADER, '');
        if (! preg_match('/^[a-f0-9]{64}$/', $token) || ! request()->isMethod('GET') || ! request()->is('admin', 'admin/*') || Plugin::paused()) {
            return;
        }
        $id = Cache::pull('bwmcp:peek:'.hash('sha256', $token));
        if ($id && ($user = User::find($id))) {
            Auth::guard('web')->setUser($user);
        }
    }

    /** Extensions switched on, as saved right now (another request may have changed it). */
    public static function activeExtensions(): array
    {
        $v = Option::where('name', 'active_extensions')->value('value');
        $v = is_string($v) ? json_decode($v, true) : $v;

        return is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
    }

    /**
     * Does the site still work? Opens the home page, the dashboard and any extra paths.
     *
     * @return array{checked: bool, problems: list<string>, errors: list<array>}
     */
    public static function health(array $extra = []): array
    {
        $before = self::activeExtensions();
        $problems = $errors = [];
        foreach (array_unique(['/', '/admin', ...$extra]) as $path) {
            $r = self::open($path, str_starts_with('/'.ltrim((string) parse_url($path, PHP_URL_PATH), '/'), '/admin'));
            if ($r === null) {
                return ['checked' => false, 'problems' => [], 'errors' => []];
            }
            if ($r['status'] >= 500) {
                $problems[] = "{$path} answers HTTP {$r['status']}";
            }
            array_push($errors, ...$r['errors']);
            foreach (array_diff($before, self::activeExtensions()) as $off) {
                $problems[] = "opening {$path} made BoholwebCMS switch off {$off}";
                $before = array_values(array_diff($before, [$off]));
            }
        }

        return ['checked' => true, 'problems' => array_values(array_unique($problems)), 'errors' => array_slice($errors, 0, 5)];
    }

    /** Put the list of active extensions back after a change that was undone. */
    public static function restoreActive(array $keys): void
    {
        if (self::activeExtensions() !== $keys) {
            app(\App\Cms\Support\Options::class)->flush(); // this request still remembers the old list and would skip the write
            Setting::set('active_extensions', $keys);
            foreach ($keys as $key) {
                app(ExtensionManager::class)->clearError($key); // recorded while the undone change was in place
            }
        }
    }
}
