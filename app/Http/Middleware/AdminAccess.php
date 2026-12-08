<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Middleware;

use App\Cms\Auth\TwoFactor;
use App\Cms\Support\Assets;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Site;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards /admin. Everyone with the "site.read" permission may enter (subscribers
 * see their profile); "admin:ready" fires for every admin request.
 */
class AdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Site::installed()) {
            return redirect()->route('install.notice');
        }

        if (! $request->user()) {
            return redirect()->guest(route('login'));
        }

        if (! Account::can('site.read')) {
            abort(403, 'You don’t have permission to open this page.');
        }

        // Two-factor required for this role but not set up: only the profile (to set it up) until it is.
        if (TwoFactor::mustSetUp($request->user()) && ! $request->routeIs('admin.profile', 'admin.profile.*', 'admin.two-factor.*')) {
            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => 'Set up two-factor authentication in your profile first.'], 403)
                : redirect()->to(route('admin.profile').'#two-factor')->with('info', __('Your role must use two-factor authentication. Set it up below to continue.'));
        }

        app(Assets::class)->setContext('admin');

        Hook::trigger('admin:ready', $request);

        return $next($request);
    }
}
