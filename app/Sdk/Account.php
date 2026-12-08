<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Support\Permissions;
use App\Models\User;

/**
 * The signed-in user and permission checks.
 *
 *   if (Account::can('settings.manage')) { … }
 *   Account::can('entry.edit', $entry);   // checks entries.edit / entries.edit_others
 */
final class Account
{
    public static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    public static function id(): int
    {
        return (int) (auth()->id() ?? 0);
    }

    public static function loggedIn(): bool
    {
        return auth()->check();
    }

    /** Does the signed-in user have a permission? */
    public static function can(string $permission, mixed ...$args): bool
    {
        return app(Permissions::class)->userCan(static::user(), $permission, ...$args);
    }

    /** Does a given user have a permission? */
    public static function allows(User|int|null $user, string $permission, mixed ...$args): bool
    {
        if (is_int($user)) {
            $user = User::find($user);
        }

        return app(Permissions::class)->userCan($user, $permission, ...$args);
    }

    /**
     * Why this email address can't be used, or null when it looks fine (2.21.0): format, typos in well-known
     * providers, throwaway inboxes, blocked domains, a domain without a mail server. Use it in your own sign-up forms,
     * or the validation rule "cms_email".
     */
    public static function emailProblem(string $email): ?string
    {
        return \App\Cms\Security\EmailCheck::problem($email);
    }

    /**
     * For extensions with their own sign-up form (2.21.0): hold the new account back until the link sent to its email
     * is opened, when "Confirm new accounts" is on. Returns true when the account now waits for confirmation (don't
     * log it in); false when confirmation is off or the email couldn't be sent (go ahead as before).
     */
    public static function requireEmailConfirmation(User|int $user): bool
    {
        $user = is_int($user) ? User::find($user) : $user;

        return $user && \App\Cms\Security\EmailConfirmation::enabled() && \App\Cms\Security\EmailConfirmation::start($user);
    }

    /** False while the account still has to open its confirmation link (2.21.0). */
    public static function emailConfirmed(User|int|null $user = null): bool
    {
        $user = $user === null ? self::user() : (is_int($user) ? User::find($user) : $user);

        return ! \App\Cms\Security\EmailConfirmation::pending($user);
    }

    public static function meta(int $userId, string $key, mixed $default = null): mixed
    {
        return User::find($userId)?->getMeta($key, $default) ?? $default;
    }

    public static function setMeta(int $userId, string $key, mixed $value): void
    {
        User::find($userId)?->setMeta($key, $value);
    }

    public static function forgetMeta(int $userId, string $key): void
    {
        User::find($userId)?->deleteMeta($key);
    }
}
