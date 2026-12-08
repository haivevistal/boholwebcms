<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Auth;

use App\Models\User;
use App\Sdk\Hook;
use App\Sdk\Setting;

/**
 * Two-factor authentication for every account: an authenticator app (TOTP) plus one-time recovery codes.
 *
 * Users turn it on in their profile; Configuration → General → Security can require it for roles
 * (those users are sent to their profile to set it up before they can use the admin).
 *
 * Hooks — modifiers: `auth:two_factor_required` (bool, $user), `auth:two_factor_issuer` (site name);
 * events: `auth:two_factor_enabled`, `auth:two_factor_disabled` ($user, $by), `auth:two_factor_challenge` ($user),
 * `auth:two_factor_failed` ($user), `auth:two_factor_recovery_used` ($user, $remaining).
 */
final class TwoFactor
{
    public const RECOVERY_CODES = 8;

    /** Session key for a login that passed the password and waits for the code. */
    public const PENDING = 'auth.two_factor';

    /** Minutes to type the code after the password. */
    public const PENDING_MINUTES = 10;

    /** Wrong codes allowed for one password login. */
    public const MAX_ATTEMPTS = 5;

    public static function enabled(?User $user): bool
    {
        return $user && $user->two_factor_confirmed_at && (string) $user->two_factor_secret !== '';
    }

    /** @return list<string> role slugs that must use two-factor */
    public static function requiredRoles(): array
    {
        return array_values(array_filter(array_map('strval', (array) Setting::get('two_factor_roles', []))));
    }

    public static function required(?User $user): bool
    {
        return $user !== null && (bool) Hook::process('auth:two_factor_required', in_array((string) $user->role, self::requiredRoles(), true), $user);
    }

    /** Required for this user but not set up yet. */
    public static function mustSetUp(?User $user): bool
    {
        return self::required($user) && ! self::enabled($user);
    }

    public static function issuer(): string
    {
        return (string) Hook::process('auth:two_factor_issuer', (string) (Setting::get('site_title') ?: config('app.name')));
    }

    /** Turn it on with a secret the user has proved they can read (see confirm in the profile). Returns the new recovery codes. */
    public static function enable(User $user, string $secret, int $step): array
    {
        $codes = self::generateRecoveryCodes();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map([self::class, 'hash'], $codes),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
        ])->save();
        Hook::trigger('auth:two_factor_enabled', $user);

        return $codes;
    }

    public static function disable(User $user, ?User $by = null): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
        Hook::trigger('auth:two_factor_disabled', $user, $by);
    }

    /** New recovery codes (the old ones stop working). */
    public static function regenerateRecoveryCodes(User $user): array
    {
        $codes = self::generateRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => array_map([self::class, 'hash'], $codes)])->save();

        return $codes;
    }

    public static function recoveryCodesLeft(User $user): int
    {
        return count((array) $user->two_factor_recovery_codes);
    }

    /**
     * Check a code from the app or a recovery code. Returns 'app', 'recovery' or null.
     * App codes can't be used twice; recovery codes are used up.
     */
    public static function verify(User $user, string $code): ?string
    {
        if (! self::enabled($user)) {
            return null;
        }
        $code = trim($code);
        $digits = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{6}$/', $digits)) {
            $last = $user->two_factor_last_step !== null ? (int) $user->two_factor_last_step : null;
            $step = Totp::verify((string) $user->two_factor_secret, $digits, $last);
            if ($step === null) {
                return null;
            }
            $user->forceFill(['two_factor_last_step' => $step])->save();

            return 'app';
        }

        $hash = self::hash($code);
        $left = (array) $user->two_factor_recovery_codes;
        foreach ($left as $i => $stored) {
            if (is_string($stored) && hash_equals($stored, $hash)) {
                unset($left[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($left)])->save();
                Hook::trigger('auth:two_factor_recovery_used', $user, count($left));

                return 'recovery';
            }
        }

        return null;
    }

    /** @return list<string> like "k7f2m-9qw4x" */
    public static function generateRecoveryCodes(int $count = self::RECOVERY_CODES): array
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789'; // no 0/o, 1/l/i
        $codes = [];
        while (count($codes) < $count) {
            $c = '';
            for ($i = 0; $i < 10; $i++) {
                $c .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $codes[substr($c, 0, 5).'-'.substr($c, 5)] = true;
        }

        return array_keys($codes);
    }

    /** Recovery codes are kept only as hashes; typing is forgiving about case, spaces and the dash. */
    public static function hash(string $code): string
    {
        return hash('sha256', strtolower((string) preg_replace('/[\s-]/', '', $code)));
    }
}
