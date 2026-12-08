<?php

namespace App\Cms\Security;

use App\Models\User;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * "Confirm your email" for new accounts (2.21.0).
 *
 * Only accounts that were asked to confirm are held back — marked with the user meta "email_unconfirmed" — so users
 * an administrator or an extension creates, and every account that existed before, are not affected. A held-back
 * account can't sign in until the link in the email is opened. Extensions with their own sign-up form call
 * App\Sdk\Account::requireEmailConfirmation($user) to do the same.
 *
 * Hooks: event email:confirmation_sent ($user), event email:confirmed ($user), filter email:confirmation_message
 * (['subject' => …, 'body' => …], $user, $url).
 */
class EmailConfirmation
{
    public const META = 'email_unconfirmed';

    public const HOURS = 72;

    public static function enabled(): bool
    {
        return (bool) Setting::get('require_email_confirmation', true);
    }

    public static function pending(?User $user): bool
    {
        if (! $user || $user->email_verified_at) {
            return false;
        }
        try {
            return (bool) $user->getMeta(self::META);
        } catch (Throwable) {
            return false;
        }
    }

    /** Hold the account back and send the link. False when the email couldn't be sent (the account is then let in). */
    public static function start(User $user): bool
    {
        $user->setMeta(self::META, time());
        if (self::send($user)) {
            return true;
        }
        // No working mail on this site: don't lock people out of an account they can never confirm.
        $user->deleteMeta(self::META);

        return false;
    }

    public static function url(User $user): string
    {
        return URL::temporarySignedRoute('email.confirm', now()->addHours(self::HOURS), [
            'id' => $user->getKey(),
            'hash' => sha1(strtolower((string) $user->email)),
        ]);
    }

    public static function send(User $user): bool
    {
        $url = self::url($user);
        $site = (string) Setting::get('site_title', config('app.name'));
        $message = Hook::process('email:confirmation_message', [
            'subject' => __('Confirm your email for :site', ['site' => $site]),
            'body' => __("Hi :name,\n\nThanks for signing up at :site. Open this link to confirm your email address and activate your account:\n\n:url\n\nThe link works for :hours hours. If you didn't sign up, ignore this email and the account stays inactive.\n\n— :site", [
                'name' => $user->name ?: $user->username, 'site' => $site, 'url' => $url, 'hours' => self::HOURS,
            ]),
        ], $user, $url);
        try {
            Mail::raw((string) $message['body'], fn ($m) => $m->to($user->email)->subject((string) $message['subject']));
            $user->setMeta('email_confirmation_sent', time());
            Hook::trigger('email:confirmation_sent', $user);

            return true;
        } catch (Throwable $e) {
            Log::warning('Couldn’t send the email confirmation to '.$user->email.': '.$e->getMessage());

            return false;
        }
    }

    /** Send again, at most once every 2 minutes per account. */
    public static function resend(User $user): bool
    {
        $last = (int) $user->getMeta('email_confirmation_sent', 0);

        return $last > time() - 120 ? true : self::send($user);
    }

    public static function confirm(User $user): void
    {
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->deleteMeta(self::META);
        $user->deleteMeta('email_confirmation_sent');
        Hook::trigger('email:confirmed', $user);
    }
}
