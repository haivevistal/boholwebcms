<?php

namespace App\Http\Middleware;

use App\Cms\Security\EmailConfirmation;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * An account still waiting for its email confirmation can't stay signed in, however it signed in (a template's or an
 * extension's own login form included). 2.21.0.
 */
class EnsureEmailConfirmed
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();
        if ($user instanceof User && ! $request->routeIs('email.confirm', 'logout', 'logout.get', 'login') && EmailConfirmation::pending($user)) {
            EmailConfirmation::resend($user);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $message = __('Confirm your email first: open the link we sent to your inbox (we just sent it again), then log in.');
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $message], 403);
            }

            return redirect()->route('login')->with('status', $message);
        }

        return $next($request);
    }
}
