<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Api;

use App\Models\ApiKey;
use App\Models\User;
use App\Sdk\Hook;
use Illuminate\Support\Str;

/**
 * API keys: each user can create keys for apps and scripts in
 * Profile → API Keys. A key is shown once; only an HMAC of it is stored.
 *
 *   Authorization: Bearer bwcms_…                       (the key alone)
 *   Authorization: Basic base64(username:bwcms_…)        (HTTP Basic)
 *
 * Keys can be read-only (GET requests only) and can expire.
 */
class ApiKeys
{
    public const PREFIX = 'bwcms_';

    public const ACCESS = ['full' => 'Full access (read and write, limited by the user’s role)', 'read' => 'Read only'];

    /** @return array{0: ApiKey, 1: string} the record and the plain key (show it once) */
    /**
     * May this user have API keys? Accounts that can only sign in and edit their own profile (Subscribers) get none;
     * extensions decide for their own roles with the "api_keys:allowed" modifier ($allowed, $user).
     */
    public static function allowedFor(User $user): bool
    {
        $perms = app(\App\Cms\Support\Permissions::class)->rolePermissions((string) $user->role);
        $allowed = in_array('*', $perms, true) || array_diff($perms, ['site.read']) !== [];

        return (bool) Hook::process('api_keys:allowed', $allowed, $user);
    }

    public function create(User $user, string $name, string $access = 'full', ?\DateTimeInterface $expires = null): array
    {
        $random = Str::random(40);
        $key = self::PREFIX.$random;
        $record = ApiKey::create([
            'user_id' => $user->id,
            'name' => mb_substr(trim($name) ?: 'API key', 0, 100),
            'prefix' => substr($random, 0, 12),
            'hash' => static::hash($key),
            'scopes' => $access === 'read' ? ['read'] : null,
            'expires_at' => $expires,
        ]);
        Hook::trigger('api_key:created', $record, $user);

        return [$record, $key];
    }

    /** The key's record when it is valid (and belongs to $login, when given). */
    public function verify(string $key, ?string $login = null): ?ApiKey
    {
        $key = preg_replace('/\s+/', '', $key);
        if (! str_starts_with($key, self::PREFIX) || strlen($key) < strlen(self::PREFIX) + 20) {
            return null;
        }
        $prefix = substr($key, strlen(self::PREFIX), 12);
        $hash = static::hash($key);
        foreach (ApiKey::with('user')->where('prefix', $prefix)->get() as $record) {
            if (! hash_equals($record->hash, $hash) || ! $record->user) {
                continue;
            }
            if ($record->expires_at && $record->expires_at->isPast()) {
                return null;
            }
            if ($login !== null && strcasecmp($record->user->username, $login) !== 0 && strcasecmp($record->user->email, $login) !== 0) {
                return null;
            }
            // Keys of accounts that may no longer have keys (e.g. the role changed) stop working.
            if (! static::allowedFor($record->user)) {
                return null;
            }

            return $record;
        }

        return null;
    }

    public function touch(ApiKey $record, ?string $ip): void
    {
        // At most once a minute, so busy API clients don't write on every request.
        if (! $record->last_used_at || $record->last_used_at->lt(now()->subMinute())) {
            $record->forceFill(['last_used_at' => now(), 'last_ip' => $ip ? mb_substr($ip, 0, 45) : null])->saveQuietly();
        }
    }

    public function isReadOnly(ApiKey $record): bool
    {
        return ($record->scopes ?? null) === ['read'];
    }

    public function revoke(ApiKey $record): void
    {
        $record->delete();
        Hook::trigger('api_key:revoked', $record);
    }

    public static function hash(string $key): string
    {
        return hash_hmac('sha256', $key, (string) config('app.key'));
    }
}
