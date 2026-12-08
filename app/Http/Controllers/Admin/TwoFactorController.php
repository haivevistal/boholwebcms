<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Auth\Totp;
use App\Cms\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Sdk\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Profile → Two-factor authentication: set up (scan, confirm with a code), new recovery codes, turn off.
 * Users → Edit: reset someone's two-factor when they lost their phone and their recovery codes.
 */
class TwoFactorController extends Controller
{
    /** Session key for the secret being set up (saved on the account only once a code from it is confirmed). */
    public const SETUP = 'two_factor.setup';

    /** Session key for codes shown once after they are made. */
    public const SHOW_CODES = 'two_factor.codes';

    /** What the profile shows; $self is false when an admin looks at someone else. */
    public static function state(User $user, bool $self, Request $request): array
    {
        $state = [
            'enabled' => TwoFactor::enabled($user),
            'required' => TwoFactor::required($user),
            'confirmed_at' => $user->two_factor_confirmed_at?->toIso8601String(),
            'codes_left' => TwoFactor::enabled($user) ? TwoFactor::recoveryCodesLeft($user) : null,
            'self' => $self,
            'can_reset' => ! $self && Account::can('user.edit', $user),
        ];
        if ($self) {
            $secret = $request->session()->get(self::SETUP);
            if (! $state['enabled'] && is_string($secret) && $secret !== '') {
                $state['setup'] = [
                    'secret' => trim(chunk_split($secret, 4, ' ')),
                    'uri' => Totp::uri($secret, (string) ($user->email ?: $user->username), TwoFactor::issuer()),
                ];
            }
            // Recovery codes are shown once, right after they are made.
            $state['recovery_codes'] = $request->session()->pull(self::SHOW_CODES);
        }

        return $state;
    }

    /** Start: a new secret to scan. */
    public function start(Request $request)
    {
        $user = Account::user();
        if (TwoFactor::enabled($user)) {
            return back()->with('info', __('Two-factor authentication is already on.'));
        }
        $request->session()->put(self::SETUP, Totp::secret());

        return redirect()->to(route('admin.profile').'#two-factor');
    }

    public function cancel(Request $request)
    {
        $request->session()->forget(self::SETUP);

        return redirect()->to(route('admin.profile').'#two-factor');
    }

    /** Finish: the code the app shows proves it was scanned. */
    public function confirm(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:16']);
        $user = Account::user();
        $secret = $request->session()->get(self::SETUP);
        if (! is_string($secret) || $secret === '') {
            return redirect()->to(route('admin.profile').'#two-factor')->with('error', __('Start again: the setup expired.'));
        }
        $step = Totp::verify($secret, $data['code']);
        if ($step === null) {
            throw ValidationException::withMessages(['code' => __('That code isn’t right. Type the 6 digits the app shows now (check the time on your phone).')]);
        }

        $codes = TwoFactor::enable($user, $secret, $step);
        $request->session()->forget(self::SETUP);
        $request->session()->put(self::SHOW_CODES, $codes);

        return redirect()->to(route('admin.profile').'#two-factor')->with('success', __('Two-factor authentication is on. Save your recovery codes.'));
    }

    public function recoveryCodes(Request $request)
    {
        $user = Account::user();
        $this->checkPassword($request, $user);
        abort_unless(TwoFactor::enabled($user), 422);
        $request->session()->put(self::SHOW_CODES, TwoFactor::regenerateRecoveryCodes($user));

        return redirect()->to(route('admin.profile').'#two-factor')->with('success', __('New recovery codes made. The old ones no longer work.'));
    }

    public function disable(Request $request)
    {
        $user = Account::user();
        $this->checkPassword($request, $user);
        if (TwoFactor::required($user)) {
            return back()->with('error', __('Your role must use two-factor authentication, so it can’t be turned off. You can set it up again on a new phone by resetting it from another administrator’s account.'));
        }
        TwoFactor::disable($user, $user);

        return redirect()->to(route('admin.profile').'#two-factor')->with('success', __('Two-factor authentication is off.'));
    }

    /** An administrator resets someone else's (lost phone and recovery codes). They set it up again at their next login. */
    public function reset(User $user)
    {
        $this->authorizePermission('user.edit', $user);
        abort_if($user->id === Account::id(), 422, 'Turn your own off in your profile.');
        TwoFactor::disable($user, Account::user());

        return back()->with('success', __('Two-factor authentication was reset for :name.', ['name' => $user->name]));
    }

    protected function checkPassword(Request $request, User $user): void
    {
        $request->validate(['password' => 'required|string']);
        if (! Hash::check((string) $request->input('password'), (string) $user->password)) {
            throw ValidationException::withMessages(['password' => __('That password isn’t right.')]);
        }
    }
}
