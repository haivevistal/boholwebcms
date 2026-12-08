<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Security;

use App\Models\User;
use App\Sdk\Hook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Where each user is signed in (2.18.0), whatever session driver the site uses.
 *
 * Signing in records a row (browser, IP, last active) and keeps a random key in the session.
 * Logging a session out marks its row revoked: the next request from that browser is signed out.
 * "Log out everywhere else" also changes the remember-me token, so "Remember me" cookies stop working.
 *
 * Hooks: events user:session_started ($user, $row), user:sessions_revoked ($user, $count).
 */
class UserSessions
{
    public const KEY = 'cms_session_key';

    public function start(User $user, Request $request): void
    {
        $key = Str::random(40);
        $request->session()->put(self::KEY, $key);
        $now = now();
        DB::table('user_sessions')->insert([
            'user_id' => $user->id,
            'token' => hash('sha256', $key),
            'ip' => (string) Hook::process('user:session_ip', $request->ip(), $request),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'last_active_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        Hook::trigger('user:session_started', $user, DB::table('user_sessions')->where('token', hash('sha256', $key))->first());

        // Keep the table small: drop rows revoked or idle for 60 days.
        if (random_int(1, 50) === 1) {
            DB::table('user_sessions')->where(fn ($q) => $q->where('revoked_at', '<', now()->subDays(60))->orWhere('last_active_at', '<', now()->subDays(60)))->delete();
        }
    }

    /** Runs on each signed-in request. Returns false when this session was logged out elsewhere. */
    public function check(Request $request): bool
    {
        $user = Auth::user();
        if (! $user || ! $request->hasSession()) {
            return true;
        }
        $key = (string) $request->session()->get(self::KEY, '');
        if ($key === '') {
            $this->start($user, $request); // signed in before 2.18.0

            return true;
        }
        $row = DB::table('user_sessions')->where('token', hash('sha256', $key))->first(['id', 'user_id', 'revoked_at', 'last_active_at']);
        if (! $row || $row->revoked_at || (int) $row->user_id !== (int) $user->id) {
            return ! $row || (int) $row->user_id !== (int) $user->id ? $this->restart($user, $request) : false;
        }
        if (! $row->last_active_at || now()->diffInSeconds($row->last_active_at, true) > 300) {
            DB::table('user_sessions')->where('id', $row->id)->update(['last_active_at' => now(), 'ip' => $request->ip()]);
        }

        return true;
    }

    protected function restart(User $user, Request $request): bool
    {
        $this->start($user, $request);

        return true;
    }

    public function currentToken(Request $request): ?string
    {
        $key = $request->hasSession() ? (string) $request->session()->get(self::KEY, '') : '';

        return $key !== '' ? hash('sha256', $key) : null;
    }

    public function end(Request $request): void
    {
        if ($token = $this->currentToken($request)) {
            DB::table('user_sessions')->where('token', $token)->delete();
        }
    }

    /** Active sessions for a user, newest activity first. */
    public function list(User $user, ?Request $request = null): array
    {
        $current = $request ? $this->currentToken($request) : null;

        return DB::table('user_sessions')->where('user_id', $user->id)->whereNull('revoked_at')
            ->where('last_active_at', '>', now()->subMinutes((int) config('session.lifetime', 120) + 60 * 24 * 30))
            ->orderByDesc('last_active_at')->limit(50)->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'device' => $this->describe((string) $s->user_agent),
                'ip' => $s->ip,
                'last_active' => \App\Sdk\Site::date($s->last_active_at, 'M j, Y g:i a'),
                'signed_in' => \App\Sdk\Site::date($s->created_at, 'M j, Y g:i a'),
                'current' => $current && hash_equals($current, (string) $s->token),
            ])->values()->all();
    }

    /** Log out one session, or every session except the current one ($id null). */
    public function revoke(User $user, ?int $id, ?Request $request = null): int
    {
        $query = DB::table('user_sessions')->where('user_id', $user->id)->whereNull('revoked_at');
        if ($id) {
            $query->where('id', $id);
        } elseif ($request && ($current = $this->currentToken($request))) {
            $query->where('token', '!=', $current);
        }
        $count = $query->update(['revoked_at' => now(), 'updated_at' => now()]);
        if (! $id) {
            // "Remember me" cookies on other devices stop working too.
            $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        }
        Hook::trigger('user:sessions_revoked', $user, $count);

        return $count;
    }

    /** "Chrome on Windows", "Safari on iPhone"… */
    public function describe(string $ua): string
    {
        if ($ua === '') {
            return 'Unknown device';
        }
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            str_contains($ua, 'curl') => 'curl',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'Mac',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => '',
        };

        return (string) Hook::process('user:session_device', $browser.($os ? ' on '.$os : ''), $ua);
    }
}
