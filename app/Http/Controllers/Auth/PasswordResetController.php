<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Sdk\Hook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

/**
 * "Lost your password?" flow.
 *
 * Hooks: lostpassword_post (before sending), retrieve_password (link sent),
 *        password_reset (before saving), after_password_reset.
 */
class PasswordResetController extends Controller
{
    /** Shown whether or not the account exists, so emails can't be probed. */
    public const SENT_MESSAGE = 'If an account matches that username or email, a link to reset the password is on its way. Check your inbox (and spam folder).';

    public function request()
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => session('status'),
        ]);
    }

    public function email(Request $request)
    {
        $data = $request->validate(['login' => 'required|string|max:190']);
        $login = trim($data['login']);

        $user = User::where(filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username', $login)->first();

        Hook::trigger('auth:reset_requested', $login, $user, $request);

        if ($user && Hook::process('auth:can_reset_password', true, $user)) {
            try {
                $status = Password::broker()->sendResetLink(['email' => $user->email]);

                if ($status === Password::RESET_THROTTLED) {
                    throw ValidationException::withMessages(['login' => 'A reset link was just sent. Please wait a minute before requesting another.']);
                }
                if ($status === Password::RESET_LINK_SENT) {
                    Hook::trigger('auth:reset_link_sent', $user);
                }
            } catch (ValidationException $e) {
                throw $e;
            } catch (Throwable $e) {
                // Most often a mail misconfiguration — log it, tell the visitor something useful.
                Log::error('Password reset email failed: '.$e->getMessage(), ['exception' => $e]);
                throw ValidationException::withMessages(['login' => 'The email could not be sent. Please contact the site administrator.']);
            }
        }

        return back()->with('status', self::SENT_MESSAGE);
    }

    public function reset(Request $request, string $token)
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::broker()->reset($data, function (User $user, string $password) {
            Hook::trigger('auth:password_changing', $user, $password);

            $user->forceFill([
                'password' => $password,                 // hashed by the model cast
                'remember_token' => Str::random(60),     // log out "remember me" sessions
            ])->save();

            Hook::trigger('auth:password_changed', $user);
            // The reset link reached their inbox, so the address works (2.21.0).
            if (\App\Cms\Security\EmailConfirmation::pending($user)) {
                \App\Cms\Security\EmailConfirmation::confirm($user);
            }
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'password' => $status === Password::INVALID_TOKEN
                    ? 'This password reset link is invalid or has expired. Please request a new one.'
                    : __($status),
            ]);
        }

        return redirect()->route('login')->with('status', 'Password changed. Sign in with your new password.');
    }

    /**
     * Admin action: email a reset link to a user (Users → Send password reset).
     */
    public function sendForUser(User $user)
    {
        $this->authorizePermission('user.edit', $user);

        try {
            $status = Password::broker()->sendResetLink(['email' => $user->email]);
        } catch (Throwable $e) {
            Log::error('Password reset email failed: '.$e->getMessage(), ['exception' => $e]);

            return back()->with('error', 'The email could not be sent: '.$e->getMessage().' — check Configuration → Email.');
        }

        return back()->with(
            $status === Password::RESET_LINK_SENT ? 'success' : 'error',
            $status === Password::RESET_LINK_SENT ? "Password reset link sent to {$user->email}." : 'Please wait a minute before sending another reset link.'
        );
    }
}
