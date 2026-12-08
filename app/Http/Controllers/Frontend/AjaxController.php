<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Safe;
use Illuminate\Http\Request;

/**
 * Front-end AJAX for extensions (CMS.ajax('add_to_cart', {...}) in JavaScript):
 *
 *   Hook::on('ajax:add_to_cart', fn (Request $r) => Respond::json([...]));         // signed-in users
 *   Hook::on('ajax:guest:add_to_cart', fn (Request $r) => Respond::json([...]));   // visitors
 *
 * POST /cms-ajax  { handler: "add_to_cart", ... }   (CSRF token required)
 */
class AjaxController extends Controller
{
    public function handle(Request $request)
    {
        $handler = Safe::key($request->input('handler'));
        $hook = Account::loggedIn() ? "ajax:{$handler}" : "ajax:guest:{$handler}";

        if ($handler === '' || ! Hook::has($hook)) {
            return response()->json(['ok' => false, 'data' => 'Unknown handler'], 400);
        }

        Hook::trigger($hook, $request);

        return response()->json(['ok' => true, 'data' => null]);
    }

    /**
     * /cms-webhook/{handler} — no CSRF, for third-party callbacks (payment providers …).
     *   Hook::on('webhook:paypal', fn (Request $r) => Respond::json(['received' => true]));
     */
    public function webhook(Request $request, string $handler)
    {
        $hook = 'webhook:'.Safe::key($handler);
        abort_unless(Hook::has($hook), 404);

        Hook::trigger($hook, $request);

        return response()->json(['ok' => true]);
    }
}
