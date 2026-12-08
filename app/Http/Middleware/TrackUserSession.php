<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Middleware;

use App\Cms\Security\UserSessions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/** Signs out a browser whose session was logged out from another device (2.18.0). */
class TrackUserSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check() && $this->ready()) {
            try {
                if (! app(UserSessions::class)->check($request)) {
                    Auth::guard('web')->logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                    if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                        return response()->json(['message' => 'You were logged out from another device.'], 401);
                    }

                    return redirect()->route('login')->with('status', 'You were logged out from another device. Log in again to continue.');
                }
            } catch (\Throwable $e) {
                report($e); // never lock people out because of this check
            }
        }

        return $next($request);
    }

    protected function ready(): bool
    {
        static $ready = null;

        return $ready ??= (function () {
            try {
                return Schema::hasTable('user_sessions');
            } catch (\Throwable) {
                return false;
            }
        })();
    }
}
