<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Admin\AdminMenu;
use App\Http\Controllers\Controller;
use App\Sdk\Hook;
use App\Sdk\Safe;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves admin pages registered by extensions/templates with Panel::menu(),
 * Panel::submenu() or Panel::page().
 *
 * The callback receives the Request and may return:
 *   - a string of HTML (rendered inside the admin layout)
 *   - ['component' => 'my-extension/Settings', 'props' => [...]]  a React component
 *     registered from an extension script with CMS.registerAdminComponent()
 *   - ['html' => '...', 'title' => 'Custom title']
 *   - any Response (redirect, download, Inertia::render of your own page...)
 */
class AdminPageController extends Controller
{
    public function show(Request $request, string $slug, AdminMenu $menu)
    {
        $page = $menu->page($slug) ?? abort(404, 'Admin page not found.');
        $this->authorizePermission($page['permission']);

        Hook::trigger("admin:load:{$slug}", $request);

        $result = call_user_func($page['render'], $request);

        if ($result instanceof Response || $result instanceof \Illuminate\Contracts\Support\Responsable) {
            return $result;
        }

        $payload = ['title' => $page['title'], 'type' => 'html', 'html' => '', 'component' => null, 'props' => (object) []];

        if (is_array($result)) {
            if (isset($result['component'])) {
                $payload['type'] = 'component';
                $payload['component'] = $result['component'];
                $payload['props'] = (object) ($result['props'] ?? []);
            } else {
                $payload['html'] = (string) ($result['html'] ?? '');
            }
            $payload['title'] = $result['title'] ?? $payload['title'];
        } else {
            $payload['html'] = (string) $result;
        }

        // Non-GET requests re-render the page (plain form handling).
        // Extensions typically redirect back with a flash message instead.

        self::rememberHandlers($payload);

        return Inertia::render('ExtensionPage', [
            'page' => $payload,
            'slug' => $slug,
            'parent' => $page['parent'],
        ]);
    }

    /**
     * POST /admin/form  with a "handler" field — plain HTML forms in admin pages:
     *
     *   Hook::on('admin:form:shop_export', function (Request $request) {
     *       // ... do work, then optionally:
     *       Respond::with(redirect()->back()->with('success', 'Exported!'));
     *   });
     *
     * Without an explicit response the user is sent back to the previous page.
     */
    public function form(Request $request)
    {
        $handler = Safe::key($request->input('handler'));
        abort_if($handler === '' || ! Hook::has("admin:form:{$handler}"), 400, 'Unknown handler.');
        abort_unless(self::handlerAllowed($handler, 'form', $request), 403, 'You don’t have permission to do that.');

        Hook::trigger("admin:form:{$handler}", $request);

        return back()->with('success', 'Done.');
    }

    /**
     * POST /admin/ajax  with a "handler" field (CMS.adminAjax('shop_stats') in JavaScript):
     *
     *   Hook::on('admin:ajax:shop_stats', function (Request $request) {
     *       Respond::json(['total' => 42]);
     *   });
     */
    public function ajax(Request $request)
    {
        $handler = Safe::key($request->input('handler'));
        abort_if($handler === '' || ! Hook::has("admin:ajax:{$handler}"), 400, 'Unknown handler.');
        if (! self::handlerAllowed($handler, 'ajax', $request)) {
            return response()->json(['ok' => false, 'data' => 'You don’t have permission to do that.'], 403);
        }

        Hook::trigger("admin:ajax:{$handler}", $request);

        return response()->json(['ok' => true, 'data' => null]);
    }

    /*
     * A safety net for extension handlers (2.21.1).
     *
     * Every signed-in account can open the admin (its profile), and an extension's form/AJAX handler has to check
     * permissions itself. If one forgets, any customer who registered could call it. So for accounts that can do no
     * more than read the site (subscribers, customers), a handler only runs when it was on an admin page they were
     * allowed to open in this session, or the extension lists it with the filter "admin:subscriber_handlers".
     * Accounts with any other permission are not affected.
     */
    public static function handlerAllowed(string $handler, string $kind, Request $request): bool
    {
        $allowed = true;
        if (self::readOnlyAccount()) {
            $public = (array) Hook::process('admin:subscriber_handlers', [], $kind);
            $seen = (array) $request->session()->get('cms_admin_handlers', []);
            $allowed = in_array($handler, $public, true) || isset($seen[$handler]);
        }

        return (bool) Hook::process('admin:handler_allowed', $allowed, $handler, $kind, $request);
    }

    /** Signed in, but no permission beyond reading the site (and BoholwebAI). */
    protected static function readOnlyAccount(): bool
    {
        $user = \App\Sdk\Account::user();
        if (! $user) {
            return true;
        }
        $perms = (array) Hook::process('access:user_permissions', app(\App\Cms\Support\Permissions::class)->rolePermissions($user->role ?? 'subscriber'), $user);

        return ! array_diff($perms, ['site.read', 'ai.use', 'read']);
    }

    /** Handlers named on a page this user may open (forms with a "handler" field, CMS.adminAjax('…') calls). */
    protected static function rememberHandlers(array $payload): void
    {
        $text = (string) ($payload['html'] ?? '');
        if ($payload['component'] ?? null) {
            $text .= ' '.json_encode($payload['props'] ?? []);
        }
        if ($text === '' || ! self::readOnlyAccount()) {
            return;
        }
        preg_match_all('/name=(?:"|\'|&quot;)handler(?:"|\'|&quot;)[^>]*?value=(?:"|\'|&quot;)([A-Za-z0-9_\-]{1,80})|value=(?:"|\')([A-Za-z0-9_\-]{1,80})(?:"|\')[^>]*?name=(?:"|\')handler(?:"|\')|adminAjax\(\s*[\'"]([A-Za-z0-9_\-]{1,80})|"handler"\s*:\s*"([A-Za-z0-9_\-]{1,80})"/', $text, $m);
        $names = array_filter(array_merge($m[1], $m[2], $m[3], $m[4]));
        if (! $names) {
            return;
        }
        $seen = (array) session('cms_admin_handlers', []);
        foreach ($names as $n) {
            $seen[$n] = time();
        }
        session(['cms_admin_handlers' => array_slice($seen, -300, null, true)]);
    }
}
