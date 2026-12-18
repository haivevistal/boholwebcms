<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use App\Sdk\Account;
use App\Sdk\Cron;
use App\Sdk\Extension;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class Plugin
{
    public const PERMISSION = 'mcp.connect';

    /** Lowest first: each level includes the ones before it. */
    public const LEVELS = ['read', 'build', 'code'];

    public static function boot(): void
    {
        Extension::onDeactivate(BWMCP_FILE, fn () => Discovery::removeFile());

        Hook::modify('access:permissions', fn (array $groups) => $groups + ['Boholweb MCP' => [self::PERMISSION]]);
        Hook::on('cms:init', fn () => Probe::acceptPeek(), 1);
        Hook::on('routes:register', function ($router) {
            // No session, cookies or CSRF here: the caller is an app with a token, never a browser.
            $router->any('/mcp', [Endpoint::class, 'handle'])->withoutMiddleware('web')->middleware('throttle:240,1,bwmcp-mcp')->name('bwmcp.mcp');
            $router->post('/boholweb-mcp/token', [OAuth::class, 'token'])->withoutMiddleware('web')->middleware('throttle:120,1,bwmcp-token')->name('bwmcp.token');
            $router->post('/boholweb-mcp/register', [OAuth::class, 'register'])->withoutMiddleware('web')->middleware('throttle:60,1,bwmcp-reg')->name('bwmcp.register');
            $router->post('/boholweb-mcp/revoke', [OAuth::class, 'revoke'])->withoutMiddleware('web')->middleware('throttle:60,1,bwmcp-rev')->name('bwmcp.revoke');
            $router->get('/boholweb-mcp/resource.json', [Discovery::class, 'resource'])->withoutMiddleware('web');
            $router->get('/.well-known/oauth-protected-resource/{path?}', [Discovery::class, 'resource'])->withoutMiddleware('web')->where('path', 'mcp');
            $router->get('/.well-known/oauth-authorization-server', [Discovery::class, 'server'])->withoutMiddleware('web');
            // The approval page: a signed-in person with the "mcp.connect" permission.
            $router->get('/boholweb-mcp/authorize', [OAuth::class, 'show'])->middleware([SignInFirst::class, 'admin'])->name('bwmcp.authorize');
            $router->post('/boholweb-mcp/authorize', [OAuth::class, 'decide'])->middleware([SignInFirst::class, 'admin', 'throttle:30,1,bwmcp-ok']);
        });
        // Inertia's login form follows redirects by script; send the browser to the approval page instead.
        Hook::on('admin:ready', function (Request $request) {
            if ($request->header('X-Inertia') && $request->is('boholweb-mcp/authorize') && $request->isMethod('GET')) {
                abort(response('', 409, ['X-Inertia-Location' => $request->fullUrl()]));
            }
        });

        // BoholwebShield reads request bodies: code sent by a connected app would look like an attack.
        Hook::modify('boholwebshield:allow', function ($decision, $request = null) {
            $request ??= request();
            if ($request instanceof Request && $request->is('mcp') && Store::byAccessToken((string) $request->bearerToken())) {
                return true;
            }

            return $decision;
        });

        Admin::register();
        Hook::on('cron:daily', fn () => Store::cleanup());
        Hook::on('user:deleting', function ($user) {
            foreach (Store::connections((int) (is_object($user) ? $user->id : $user)) as $c) {
                Store::disconnect((int) $c->id);
            }
        });
    }

    public static function paused(): bool
    {
        return (bool) Setting::get('bwmcp_paused', false);
    }

    public static function allows(string $have, string $need): bool
    {
        return array_search($have, self::LEVELS, true) >= array_search($need, self::LEVELS, true);
    }

    /**
     * "Build the site and fix code" lets an app write PHP that runs on the server, so it needs a line in the server's
     * .env as well as the setting (1.1.0): BOHOLWEB_MCP_CODE=true. Someone who only gets into the admin can't turn it on.
     */
    public static function codeUnlocked(): bool
    {
        $v = config('cms.mcp_code'); // BoholwebCMS 2.24+ reads BOHOLWEB_MCP_CODE into its config (works with a cached config)
        if ($v === null) {
            $v = env('BOHOLWEB_MCP_CODE', getenv('BOHOLWEB_MCP_CODE') ?: false);
        }

        return filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }

    /** The highest level the site allows, whatever a person picks on the approval page. */
    public static function maxAccess(): string
    {
        $max = (string) Setting::get('bwmcp_max_access', 'build');
        if ($max === 'code' && ! self::codeUnlocked()) {
            return 'build';
        }

        return in_array($max, self::LEVELS, true) ? $max : 'code';
    }

    /** The levels this user can give an app: nobody hands out more than they can do themselves. */
    public static function levelsFor(): array
    {
        $levels = ['read'];
        if (Account::can('pages.edit') || Account::can('entries.edit')) {
            $levels[] = 'build';
            if (Account::can('extensions.edit_files') || Account::can('templates.edit_files')) {
                $levels[] = 'code';
            }
        }

        return array_values(array_filter($levels, fn ($l) => self::allows(self::maxAccess(), $l)));
    }

    /** The site's address as visitors type it (https behind a proxy that talks http to PHP). */
    public static function base(?Request $request = null): string
    {
        $request ??= request();
        $base = rtrim($request->getSchemeAndHttpHost().$request->getBaseUrl(), '/');
        $app = (string) config('app.url');
        if (str_starts_with($base, 'http://') && str_starts_with($app, 'https://') && parse_url($app, PHP_URL_HOST) === $request->getHost()) {
            $base = 'https://'.substr($base, 7);
        }

        return $base;
    }

    public static function mcpUrl(): string
    {
        return self::base().'/mcp';
    }
}
