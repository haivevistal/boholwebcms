<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Auth;

use App\Cms\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function showLogin(Request $request)
    {
        if (! Site::installed()) {
            return redirect()->route('install.notice');
        }

        return Inertia::render('Auth/Login', [
            'canRegister' => (bool) Setting::get('allow_registration'),
            'redirectTo' => $request->query('return_to'),
            'loginMessage' => Hook::process('auth:login_message', null),
            'status' => session('status'),
        ]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'login' => 'required|string',
            'password' => 'required|string',
            'remember' => 'nullable|boolean',
            'return_to' => 'nullable|string',
        ]);

        $field = filter_var($data['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        // Brute-force protection per account + IP (in addition to the route throttle).
        $throttleKey = 'login:'.Str::lower($data['login']).'|'.$request->ip();
        // …and per account from anywhere (2.21.1): attackers spread over many addresses still get 20 tries an hour.
        $accountKey = 'login-account:'.sha1(Str::lower($data['login']));
        if (RateLimiter::tooManyAttempts($accountKey, 20)) {
            throw ValidationException::withMessages([
                'login' => 'Too many failed login attempts for this account. Try again in '.ceil(RateLimiter::availableIn($accountKey) / 60).' minutes, or reset your password.',
            ]);
        }
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'login' => 'Too many failed login attempts. Try again in '.RateLimiter::availableIn($throttleKey).' seconds.',
            ]);
        }

        // Extensions can veto (2FA, captcha, lockouts...) by returning a string error.
        $error = Hook::process('auth:attempt', null, $data['login'], $request);
        if (is_string($error)) {
            throw ValidationException::withMessages(['login' => $error]);
        }

        $credentials = [$field => $data['login'], 'password' => $data['password']];
        $remember = (bool) ($data['remember'] ?? false);
        $provider = Auth::getProvider();
        $user = $provider->retrieveByCredentials([$field => $data['login']]);
        if (! $user || ! $provider->validateCredentials($user, $credentials)) {
            RateLimiter::hit($throttleKey, 60);
            RateLimiter::hit($accountKey, 3600);
            Hook::trigger('auth:login_failed', $data['login']);
            throw ValidationException::withMessages(['login' => 'The username/email or password you entered is incorrect.']);
        }
        RateLimiter::clear($throttleKey);
        RateLimiter::clear($accountKey);
        if ($user instanceof User && \App\Cms\Security\EmailConfirmation::pending($user)) {
            \App\Cms\Security\EmailConfirmation::resend($user);
            throw ValidationException::withMessages(['login' => __('Confirm your email first: open the link we sent to :email. We just sent it again; check your spam folder too.', ['email' => self::maskEmail((string) $user->email)])]);
        }
        if (method_exists($provider, 'rehashPasswordIfRequired')) {
            $provider->rehashPasswordIfRequired($user, $credentials);
        }

        // Two-factor: the password was right; now the code from the app (or a recovery code).
        if ($user instanceof User && TwoFactor::enabled($user)) {
            $request->session()->regenerate();
            $request->session()->put(TwoFactor::PENDING, [
                'id' => $user->getAuthIdentifier(),
                'remember' => $remember,
                'return_to' => $data['return_to'] ?? null,
                'expires' => time() + TwoFactor::PENDING_MINUTES * 60,
                'attempts' => 0,
            ]);
            Hook::trigger('auth:two_factor_challenge', $user);

            return redirect()->route('login.two-factor');
        }

        return $this->completeLogin($request, $user, $remember, $data['return_to'] ?? null);
    }

    /** Step 2 of a login with two-factor on: the code form. */
    public function showTwoFactor(Request $request)
    {
        if (! $this->pendingUser($request)) {
            return redirect()->route('login')->with('status', __('Log in again — the code step timed out.'));
        }

        return Inertia::render('Auth/TwoFactorChallenge', ['minutes' => TwoFactor::PENDING_MINUTES]);
    }

    public function twoFactor(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:32']);
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->with('status', __('Log in again — the code step timed out.'));
        }
        $pending = (array) $request->session()->get(TwoFactor::PENDING);

        // Wrong codes per account, across logins and addresses (2.21.1): someone who has the password can't keep
        // logging in again to guess the 6-digit code.
        $codeKey = 'two-factor-account:'.$user->getAuthIdentifier();
        if (RateLimiter::tooManyAttempts($codeKey, 15)) {
            $request->session()->forget(TwoFactor::PENDING);

            return redirect()->route('login')->withErrors(['login' => __('Too many wrong codes for this account. Try again in :m minutes.', ['m' => (int) ceil(RateLimiter::availableIn($codeKey) / 60)])]);
        }

        $used = TwoFactor::verify($user, $data['code']);
        if ($used === null) {
            RateLimiter::hit($codeKey, 3600);
            $pending['attempts'] = (int) ($pending['attempts'] ?? 0) + 1;
            Hook::trigger('auth:two_factor_failed', $user);
            if ($pending['attempts'] >= TwoFactor::MAX_ATTEMPTS) {
                $request->session()->forget(TwoFactor::PENDING);

                return redirect()->route('login')->withErrors(['login' => __('Too many wrong codes. Log in again.')]);
            }
            $request->session()->put(TwoFactor::PENDING, $pending);
            throw ValidationException::withMessages(['code' => __('That code isn’t right. Check the time on your phone, or use a recovery code.')]);
        }

        $request->session()->forget(TwoFactor::PENDING);
        RateLimiter::clear($codeKey);
        if ($used === 'recovery') {
            $left = TwoFactor::recoveryCodesLeft($user);
            $request->session()->flash('info', $left
                ? __('You used a recovery code; :n left. Make new ones in your profile if you’ve lost your phone.', ['n' => $left])
                : __('That was your last recovery code. Make new ones in your profile now.'));
        }

        return $this->completeLogin($request, $user, (bool) ($pending['remember'] ?? false), $pending['return_to'] ?? null);
    }

    /** The account waiting for its code, while the step hasn't timed out. */
    protected function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(TwoFactor::PENDING);
        if (! is_array($pending) || (int) ($pending['expires'] ?? 0) < time()) {
            $request->session()->forget(TwoFactor::PENDING);

            return null;
        }
        $user = User::find($pending['id'] ?? 0);

        return $user && TwoFactor::enabled($user) ? $user : null;
    }

    protected function completeLogin(Request $request, $user, bool $remember, ?string $returnTo)
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        Hook::trigger('auth:login', $request->user());

        $default = Account::can('entries.edit') ? route('admin.dashboard') : (Account::can('site.read') ? route('admin.profile') : url('/'));
        $redirect = Hook::process('auth:login_redirect', $this->safeRedirect($returnTo) ?? $default, $request->user());

        // Leaving the admin SPA for the templated front end needs a full page load.
        return str_starts_with($redirect, url('/admin')) ? redirect()->intended($redirect) : Inertia::location($redirect);
    }

    public function showRegister()
    {
        abort_unless(Setting::get('allow_registration'), 404);

        return Inertia::render('Auth/Register');
    }

    public function register(Request $request)
    {
        abort_unless(Setting::get('allow_registration'), 404);

        $data = $request->validate([
            'username' => 'required|alpha_dash|min:3|max:60|unique:users,username',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        // Is it an address mail can reach? (format, typos like gmial.com, throwaway inboxes, domain without mail) — 2.21.0
        if ($problem = \App\Cms\Security\EmailCheck::problem($data['email'])) {
            throw ValidationException::withMessages(['email' => $problem]);
        }

        $errors = Hook::process('auth:register_errors', [], $data, $request);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $user = User::create([
            'username' => $data['username'],
            'name' => $data['username'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => self::signupRole(),
        ]);

        Hook::trigger('user:created', $user);

        // Confirm the email first: the account can sign in once the link in the email is opened (2.21.0).
        if (\App\Cms\Security\EmailConfirmation::enabled() && \App\Cms\Security\EmailConfirmation::start($user)) {
            return redirect()->route('login')->with('status', __('Almost done! We sent a link to :email. Open it to confirm your email, then log in. Check your spam folder if it isn’t there in a few minutes.', ['email' => $user->email]));
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('admin.profile')->with('success', 'Welcome! Your account has been created.');
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        try {
            app(\App\Cms\Security\UserSessions::class)->end($request);
        } catch (\Throwable) {
            // the sessions table may not exist yet
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Hook::trigger('auth:logout', $user);

        return Inertia::location(Hook::process('auth:logout_redirect', url('/')));
    }

    /**
     * Logout link usable from templates: /logout?_token={csrf}
     */
    public function logoutGet(Request $request)
    {
        abort_unless(hash_equals((string) $request->session()->token(), (string) $request->query('_token')), 419);

        return $this->logout($request);
    }

    /** The link from the "confirm your email" message. */
    public function confirmEmail(Request $request, int $id, string $hash)
    {
        $user = User::find($id);
        if (! $user || ! hash_equals(sha1(strtolower((string) $user->email)), $hash)) {
            return redirect()->route('login')->withErrors(['login' => __('That confirmation link isn’t valid. Log in to get a new one.')]);
        }
        if (\App\Cms\Security\EmailConfirmation::pending($user) || ! $user->email_verified_at) {
            \App\Cms\Security\EmailConfirmation::confirm($user);
        }
        if (! Auth::check() && ! TwoFactor::enabled($user)) {
            Auth::login($user);
            $request->session()->regenerate();
            Hook::trigger('auth:login', $user);
            $to = Hook::process('auth:login_redirect', Account::can('entries.edit') ? route('admin.dashboard') : (Account::can('site.read') ? route('admin.profile') : url('/')), $user);

            return (str_starts_with($to, url('/admin')) ? redirect($to) : redirect()->away($to))->with('success', __('Thanks — your email is confirmed and your account is active.'));
        }

        return redirect()->route('login')->with('status', __('Your email is confirmed. Log in to continue.'));
    }

    /**
     * The role for a new sign-up: the setting, unless that role could manage the site (2.21.1) — a slip in
     * Configuration → General must never let strangers register as administrators.
     */
    protected static function signupRole(): string
    {
        $role = (string) Setting::get('new_user_role', 'subscriber');
        $perms = app(\App\Cms\Support\Permissions::class)->rolePermissions($role);
        $risky = ['*', 'roles.manage', 'users.edit', 'users.promote', 'users.create', 'users.delete', 'extensions.install', 'extensions.edit_files',
            'extensions.activate', 'templates.install', 'templates.edit_files', 'settings.manage', 'core.update', 'html.unfiltered', 'media.unfiltered_upload', 'tools.import'];
        if (! $perms || array_intersect($risky, $perms)) {
            return \App\Models\Role::where('slug', 'subscriber')->exists() ? 'subscriber' : $role;
        }

        return $role;
    }

    /** an***@gmail.com */
    protected static function maskEmail(string $email): string
    {
        [$l, $d] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($l, 0, 2).str_repeat('*', max(1, min(6, mb_strlen($l) - 2))).'@'.$d;
    }

    protected function safeRedirect(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return url($url);
        }

        // Same scheme, host and port as the site — not just a matching prefix ("https://site.com.evil.net", "https://site.com@evil.net").
        $site = parse_url(url('/'));
        $to = parse_url($url);
        if (! is_array($to) || ! is_array($site) || isset($to['user']) || isset($to['pass'])) {
            return null;
        }
        $same = strtolower((string) ($to['scheme'] ?? '')) === strtolower((string) ($site['scheme'] ?? ''))
            && strtolower((string) ($to['host'] ?? '')) === strtolower((string) ($site['host'] ?? ''))
            && (int) ($to['port'] ?? 0) === (int) ($site['port'] ?? 0);

        return $same ? $url : null;
    }
}
