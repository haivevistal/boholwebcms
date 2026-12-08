<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Support;

use App\Cms\Content\EntryTypeRegistry;
use App\Models\Entry;
use App\Models\Role;
use App\Models\User;
use App\Sdk\Hook;
use Throwable;

/**
 * Roles and permissions.
 *
 *   Account::can('settings.manage');
 *   Account::can('entry.edit', $entry);   // → entries.edit (own) or entries.edit_others
 *   Hook::modify('access:check', fn (bool $allowed, string $permission, ?User $user, array $args) => …);
 *
 * Permissions are "area.action" names. A role holds a list of them; "*" means all.
 */
class Permissions
{
    /** @var array<string, array<int, string>>|null slug => permissions */
    protected ?array $roles = null;

    public const CORE = [
        'General' => ['site.read'],
        'Entries' => ['entries.edit', 'entries.edit_others', 'entries.edit_published', 'entries.publish', 'entries.delete', 'entries.delete_others', 'entries.delete_published', 'entries.read_private'],
        'Pages' => ['pages.edit', 'pages.edit_others', 'pages.edit_published', 'pages.publish', 'pages.delete', 'pages.delete_others', 'pages.delete_published', 'pages.read_private'],
        'Taxonomies & Comments' => ['terms.manage', 'comments.moderate'],
        'Media Library' => ['media.upload', 'html.unfiltered', 'media.unfiltered_upload'],
        'Design and Branding' => ['templates.switch', 'templates.customize', 'templates.edit_files', 'templates.install', 'templates.update', 'templates.delete'],
        'Extensions' => ['extensions.activate', 'extensions.edit_files', 'extensions.install', 'extensions.update', 'extensions.delete'],
        'Users' => ['users.list', 'users.create', 'users.edit', 'users.delete', 'users.promote', 'roles.manage'],
        'Tools & Settings' => ['settings.manage', 'tools.import', 'tools.export', 'privacy.manage', 'core.update', 'tools.clear_cache', 'tools.site_audit', 'tools.system_status'],
    ];

    /** Tools that "settings.manage" also opens (each has its own permission since 2.20.11). */
    public const MASTER_TOOLS = ['tools.clear_cache', 'tools.site_audit', 'tools.system_status'];

    public const DEFAULT_ROLES = [
        'administrator' => ['name' => 'Administrator', 'permissions' => ['*']],
        'editor' => ['name' => 'Editor', 'permissions' => [
            'site.read', 'comments.moderate', 'terms.manage', 'media.upload', 'html.unfiltered',
            'entries.edit', 'entries.edit_others', 'entries.edit_published', 'entries.publish', 'entries.delete', 'entries.delete_others', 'entries.delete_published', 'entries.read_private',
            'pages.edit', 'pages.edit_others', 'pages.edit_published', 'pages.publish', 'pages.delete', 'pages.delete_others', 'pages.delete_published', 'pages.read_private',
        ]],
        'author' => ['name' => 'Author', 'permissions' => [
            'site.read', 'media.upload', 'entries.edit', 'entries.edit_published', 'entries.publish', 'entries.delete', 'entries.delete_published',
        ]],
        'contributor' => ['name' => 'Contributor', 'permissions' => ['site.read', 'entries.edit', 'entries.delete']],
        'subscriber' => ['name' => 'Subscriber', 'permissions' => ['site.read']],
    ];

    /**
     * Every known permission, grouped for the Roles screen (extensions add groups with the "access:permissions" filter).
     */
    public function all(): array
    {
        $groups = self::CORE;
        try {
            $pages = app(\App\Cms\Admin\SettingsRegistry::class)->pagePermissions();
            if ($pages) {
                $groups['Configuration'] = $pages; // one box per Configuration page (2.20.11)
            }
        } catch (Throwable) {
        }

        return self::normalizeGroups(Hook::process('access:permissions', $groups));
    }

    /**
     * Group => list of permission names, whatever shape extensions used: a list (['shop.manage']), a map of
     * permission => label (['shop.manage' => 'Manage the shop']), label => permission, a single string, or nested lists.
     * Anything else is dropped, so one extension can't break the Roles screen.
     *
     * @return array<string, list<string>>
     */
    /** Every known permission as one flat list (what "*" means when it has to be written out). */
    public function flat(): array
    {
        return array_values(array_unique(array_merge(...array_values($this->all() ?: [[]]))));
    }

    /**
     * Only the administrator role may hold "*" (every permission). Any other role that has it — for example one
     * created with "Copy permissions from: Administrator" before 2.16.3 — gets it written out as the list of known
     * permissions, so unticking one on the Roles screen actually removes it.
     */
    public function explicit(array $caps, string $roleSlug): array
    {
        if ($roleSlug === 'administrator' || ! in_array('*', $caps, true)) {
            return array_values(array_unique($caps));
        }

        return array_values(array_unique(array_merge(array_diff($caps, ['*']), $this->flat())));
    }

    public static function normalizeGroups(mixed $groups): array
    {
        $out = [];
        foreach (is_array($groups) ? $groups : [] as $group => $list) {
            // [group => ['label' => 'Overwatch', 'permissions' => [...]]] (2.20.11): the label names the group and only
            // the "permissions" list holds permissions — before, "label" and "permissions" showed as two boxes.
            if (is_array($list) && array_key_exists('permissions', $list) && (is_array($list['permissions']) || is_string($list['permissions']))) {
                if (is_string($list['label'] ?? null) && trim($list['label']) !== '') {
                    $group = trim(strip_tags($list['label']));
                }
                $list = $list['permissions'];
            }
            $names = [];
            $collect = function ($items) use (&$collect, &$names) {
                foreach (is_array($items) ? $items : [$items] as $key => $value) {
                    if (is_array($value)) {
                        is_string($key) && self::looksLikePermission($key) ? $names[] = $key : $collect($value);
                    } elseif (is_string($key) && self::looksLikePermission($key)) {
                        $names[] = $key;
                    } elseif (is_string($value) && self::looksLikePermission($value)) {
                        $names[] = $value;
                    }
                }
            };
            $collect($list);
            $names = array_values(array_unique($names));
            if ($names) {
                $label = is_string($group) && $group !== '' ? $group : 'Other';
                $out[$label] = array_values(array_unique([...($out[$label] ?? []), ...$names]));
            }
        }

        return $out;
    }

    private static function looksLikePermission(string $s): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_.:|-]{2,100}$/', $s) && ! str_contains($s, ' ');
    }

    /** True when the role $role has a permission $user lacks (so $user may not hand it out). 2.21.1 */
    public function roleOutranks(string $role, User $user): bool
    {
        $mine = (array) Hook::process('access:user_permissions', $this->rolePermissions($user->role ?? 'subscriber'), $user);
        if (in_array('*', $mine, true)) {
            return false;
        }
        $theirs = $this->rolePermissions($role);
        if (in_array('*', $theirs, true)) {
            return true;
        }
        if (in_array('settings.manage', $mine, true)) {
            $theirs = array_filter($theirs, fn ($p) => ! str_starts_with($p, 'settings.') && ! in_array($p, self::MASTER_TOOLS, true));
        }

        return (bool) array_diff($theirs, $mine);
    }

    /** True when $target can do something $actor can't (2.21.1). */
    public function outranks(User $target, User $actor): bool
    {
        if ((int) $target->id === (int) $actor->id) {
            return false;
        }

        return $this->roleOutranks((string) ($target->role ?? 'subscriber'), $actor);
    }

    public function rolePermissions(string $role): array
    {
        $this->loadRoles();

        return $this->roles[$role] ?? [];
    }

    public function roles(): array
    {
        $this->loadRoles();

        return $this->roles;
    }

    public function flush(): void
    {
        $this->roles = null;
    }

    public function userCan(?User $user, string $permission, mixed ...$args): bool
    {
        if (! $user) {
            return (bool) Hook::process('access:check', false, $permission, null, $args);
        }

        $required = $this->resolve($permission, $user, $args);
        $granted = (array) Hook::process('access:user_permissions', $this->rolePermissions($user->role ?? 'subscriber'), $user);

        $allowed = true;
        foreach ($required as $need) {
            // "settings.manage" opens every Configuration page ("settings.general", "settings.email", …).
            $master = (str_starts_with($need, 'settings.') || in_array($need, self::MASTER_TOOLS, true)) && in_array('settings.manage', $granted, true);
            if ($need === 'never' || (! $master && ! in_array('*', $granted, true) && ! in_array($need, $granted, true))) {
                $allowed = false;
                break;
            }
        }

        return (bool) Hook::process('access:check', $allowed, $permission, $user, $args);
    }

    /**
     * Turn a permission about one object ("entry.edit" for an entry, "user.edit"
     * for a user) into the role permissions it needs (entries.edit or
     * entries.edit_others, …). Plain permissions resolve to themselves.
     *
     * @return array<int, string>
     */
    public function resolve(string $permission, User $user, array $args): array
    {
        $entry = $args[0] ?? null;
        if (is_numeric($entry)) {
            $entry = Entry::find($entry);
        }

        $types = app(EntryTypeRegistry::class);

        $needed = match ($permission) {
            'entry.edit', 'entry.delete', 'entry.publish', 'entry.read' => (function () use ($permission, $entry, $user, $types) {
                if (! $entry instanceof Entry) {
                    return ['never'];
                }
                $type = $types->get($entry->type);
                $p = $type['permissions'] ?? [];
                $own = (int) $entry->author_id === (int) $user->id;

                return match ($permission) {
                    'entry.edit' => [$own ? ($p['edit'] ?? 'entries.edit') : ($p['edit_others'] ?? 'entries.edit_others')],
                    'entry.delete' => [$own ? ($p['delete'] ?? 'entries.delete') : ($p['delete_others'] ?? 'entries.delete_others')],
                    'entry.publish' => [$p['publish'] ?? 'entries.publish'],
                    'entry.read' => $entry->status === 'private' && ! $own ? [$p['read_private'] ?? 'entries.read_private'] : ['site.read'],
                };
            })(),
            'user.edit', 'user.delete' => (function () use ($permission, $args, $user) {
                $target = $args[0] ?? null;
                $targetId = $target instanceof User ? $target->id : (int) $target;
                if ($permission === 'user.edit' && $targetId === (int) $user->id) {
                    return ['site.read'];
                }
                // Nobody may edit or delete an account that can do more than they can (2.21.1): someone with
                // users.edit could otherwise change an administrator's email or password, reset their two-factor or
                // make an API key for them, and take the site over.
                $targetUser = $target instanceof User ? $target : ($targetId ? User::find($targetId) : null);
                if ($targetUser && $this->outranks($targetUser, $user)) {
                    return ['never'];
                }

                return [$permission === 'user.edit' ? 'users.edit' : 'users.delete'];
            })(),
            'comment.edit' => ['comments.moderate'],
            default => [$permission],
        };

        return (array) Hook::process('access:map', $needed, $permission, $user, $args);
    }

    protected function loadRoles(): void
    {
        if ($this->roles !== null) {
            return;
        }

        $this->roles = [];
        try {
            foreach (Role::all() as $role) {
                $this->roles[$role->slug] = array_values((array) ($role->capabilities ?? []));
            }
        } catch (Throwable) {
            // Table missing (not installed) — fall back to defaults.
        }

        if (! $this->roles) {
            foreach (self::DEFAULT_ROLES as $slug => $def) {
                $this->roles[$slug] = $def['permissions'];
            }
        }
    }
}
