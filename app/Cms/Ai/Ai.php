<?php

/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai;

use App\Cms\Ai\Http\AdminAjax;
use App\Cms\Ai\Http\ProbeScripts;
use App\Cms\Ai\Mcp\McpServer;
use App\Cms\Ai\Template\TemplateBuilder;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Panel;
use App\Sdk\Rest;
use Illuminate\Http\Request;

/**
 * BoholwebAI, the AI template builder. Booted by CmsServiceProvider right after the core admin,
 * and wired in with the same hooks an extension would use.
 */
final class Ai
{
    public static function enabled(): bool
    {
        return (bool) config('boholwebai.enabled', true);
    }

    public static function canUse(): bool
    {
        // Only the BoholwebAI permissions count (2.20.11): settings.manage no longer switches it on by itself.
        return Account::loggedIn() && (Account::can('ai.use') || Account::can('ai.manage'));
    }

    public static function canManage(): bool
    {
        return Account::loggedIn() && Account::can('ai.manage');
    }

    public static function boot(): void
    {
        if (! self::enabled()) {
            return;
        }

        self::preview();
        AdminAjax::register();

        Hook::modify('access:permissions', function (array $groups) {
            $groups['BoholwebAI'] = ['ai.use', 'ai.manage'];

            return $groups;
        });

        Hook::on('admin:menu', function () {
            Panel::submenu('settings', 'boholwebai', [
                'title' => __('BoholwebAI'),
                'permission' => 'ai.manage',
                'order' => 90,
                'render' => fn () => ['component' => 'boholwebai/Settings', 'props' => ['handler' => 'bwai_settings_get']],
            ]);
        });

        self::routes();
        self::systemStatus();
        Hook::trigger('boholwebai:booted');
    }

    /**
     * Signed preview links (Preview::url) show a draft template for one request: the active-template setting is
     * swapped as soon as the request starts — so the draft's functions.php loads too — and the front controller
     * then makes sure the signed-in user is the admin the link was made for.
     */
    private static function preview(): void
    {
        $state = null;
        $resolve = function () use (&$state) {
            if ($state === null) {
                $state = app()->bound('request') && ! app()->runningInConsole() ? (Preview::fromRequest(request(), false) ?? false) : false;
            }

            return $state;
        };

        Hook::modify('setting:value:active_template', function ($value) use ($resolve) {
            $s = $resolve();

            return $s && $s['template'] ? $s['template'] : $value;
        }, 1);

        Hook::on('front:before_render', function (Request $request) use ($resolve) {
            if ($resolve() && ! Preview::fromRequest($request, true)) {
                abort(403, __('This preview link is for another user or has expired.'));
            }
        }, 1);

        Hook::on('front:head', function () use ($resolve) {
            $s = $resolve();
            if ($s && $s['probe']) {
                echo '<meta name="robots" content="noindex">'."\n";
                echo '<script>'.ProbeScripts::probe().'</script>'."\n";
            }
        }, 1);
    }

    private static function routes(): void
    {
        Hook::on('routes:register', function ($router) {
            $router->get('/boholwebai/flexibuild-compile.js', fn () => response(ProbeScripts::flexibuildCompile(), 200, [
                'Content-Type' => 'application/javascript; charset=utf-8',
                'Cache-Control' => 'private, max-age=300',
            ]))->middleware(['web', 'auth']);
        });

        Hook::modify('flexibuild:editor:scripts', function (array $scripts) {
            if (request()->query('bwai_compile') === '1' && self::canUse()) {
                $scripts[] = url('/boholwebai/flexibuild-compile.js');
            }

            return $scripts;
        });

        Hook::on('api:routes', function () {
            $can = fn () => self::canUse() && AiSettings::mcpEnabled();
            Rest::post('boholwebai/v1/mcp', function (Request $request) {
                // DNS-rebinding guard from the MCP spec: browsers must come from this site.
                $origin = $request->header('Origin');
                if ($origin && parse_url($origin, PHP_URL_HOST) !== $request->getHost()) {
                    return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32000, 'message' => 'Origin not allowed']], 403);
                }
                $payload = json_decode((string) $request->getContent(), true);
                if ($payload === null && json_last_error() !== JSON_ERROR_NONE) {
                    return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']], 400);
                }
                @set_time_limit(300);
                $server = app(McpServer::class, ['userId' => Account::id()]);
                $response = $server->handle($payload);

                return $response === null
                    ? response('', 202)
                    : response()->json($response, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }, ['can' => $can, 'description' => 'BoholwebAI MCP server (JSON-RPC 2.0, Streamable HTTP).']);

            Rest::get('boholwebai/v1/mcp', fn () => response('', 405, ['Allow' => 'POST']), ['can' => $can]);
        });
    }

    private static function systemStatus(): void
    {
        Hook::modify('system_status:tests', function (array $tests) {
            $tests['direct']['boholwebai'] = ['label' => 'BoholwebAI', 'test' => function () {
                $req = app(TemplateBuilder::class)->requirements();
                $configured = AiSettings::configured();
                $ok = $req['ok'] && $configured;

                return [
                    'status' => $ok ? 'good' : 'recommended',
                    'label' => $ok ? __('BoholwebAI can build templates') : __('BoholwebAI is not ready to build templates'),
                    'badge' => 'general',
                    'description' => trim(($configured ? '' : __('No AI provider key is set (Configuration → BoholwebAI). ')).$req['message']),
                ];
            }];

            return $tests;
        });
    }
}
