<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Admin;

use App\Sdk\Account;
use App\Sdk\Hook;

/**
 * Per-user "View Options" (the tab at the top right of admin screens).
 *
 * Stored in the user meta `screen_options` (its storage name since 2.0), one entry per screen id:
 *   dashboard        hidden widgets, collapsed widgets, widget order per column
 *   edit-{type}      hidden list columns, items per page
 *   any other id     extensions can use the same storage for their own screens
 *
 *   $opts = app(ViewOptions::class)->get('edit-page');
 *   $opts['per_page'], $opts['hidden'], $opts['collapsed'], $opts['order'], $opts['settings']
 *
 * Every admin screen has the tab (2.16.2). Boxes, list columns and help text are found on the page itself:
 *   <section data-view-box="my-box" data-view-label="My box">  a box people can hide
 *   <table data-view-columns>…<th>Price</th>…                     its columns (all but the first) can be hidden
 *   <p class="pm-help"> or data-view-help                        hidden with "Help text"
 *
 * Modifiers: admin:view_options:defaults ($defaults, $screen), admin:view_options ($options, $screen)
 * Event:     admin:view_options:saved ($screen, $options, $userId)
 */
class ViewOptions
{
    public const META_KEY = 'screen_options'; // storage key kept so saved choices carry over

    public const MAX_PER_PAGE = 999;

    public function defaults(string $screen): array
    {
        return (array) Hook::process('admin:view_options:defaults', [
            'hidden' => [],      // element / column ids
            'collapsed' => [],   // dashboard boxes shown closed
            'order' => null,     // ['normal' => [ids], 'side' => [ids]]
            'per_page' => null,  // null = the screen's default
            'settings' => [],    // screen-specific choices, e.g. ['size' => 'large'] (scalars only)
        ], $screen);
    }

    public function get(string $screen, ?int $userId = null): array
    {
        $userId ??= Account::id();
        $all = $userId ? Account::meta((int) $userId, self::META_KEY, []) : [];
        $saved = is_array($all) && is_array($all[$screen] ?? null) ? $all[$screen] : [];

        return (array) Hook::process('admin:view_options', array_merge($this->defaults($screen), $saved), $screen);
    }

    /** Merge and save (only the keys passed are changed). */
    public function save(string $screen, array $data, ?int $userId = null): array
    {
        $userId ??= Account::id();
        $screen = static::screenId($screen);
        if (! $userId || $screen === '') {
            return [];
        }

        $all = Account::meta((int) $userId, self::META_KEY, []);
        $all = is_array($all) ? $all : [];
        $current = is_array($all[$screen] ?? null) ? $all[$screen] : [];

        if (array_key_exists('hidden', $data)) {
            $current['hidden'] = static::ids($data['hidden']);
        }
        if (array_key_exists('collapsed', $data)) {
            $current['collapsed'] = static::ids($data['collapsed']);
        }
        if (array_key_exists('order', $data)) {
            $order = is_array($data['order']) ? $data['order'] : [];
            $current['order'] = $order ? [
                'normal' => static::ids($order['normal'] ?? []),
                'side' => static::ids($order['side'] ?? []),
            ] : null;
        }
        if (array_key_exists('settings', $data)) {
            $settings = is_array($current['settings'] ?? null) ? $current['settings'] : [];
            foreach (array_slice(is_array($data['settings']) ? $data['settings'] : [], 0, 30, true) as $key => $value) {
                $key = substr(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $key), 0, 40);
                if ($key === '') {
                    continue;
                }
                if ($value === null) {
                    unset($settings[$key]);
                } elseif (is_bool($value) || is_int($value) || is_float($value)) {
                    $settings[$key] = $value;
                } elseif (is_string($value)) {
                    $settings[$key] = substr($value, 0, 100);
                }
            }
            $current['settings'] = $settings;
        }
        if (array_key_exists('per_page', $data)) {
            $n = (int) $data['per_page'];
            $current['per_page'] = $n > 0 ? min($n, self::MAX_PER_PAGE) : null;
        }

        $all[$screen] = $current;
        Account::setMeta((int) $userId, self::META_KEY, $all);
        Hook::trigger('admin:view_options:saved', $screen, $current, $userId);

        return array_merge($this->defaults($screen), $current);
    }

    /** Items per page for a list screen. */
    public function perPage(string $screen, int $default = 20): int
    {
        $n = (int) ($this->get($screen)['per_page'] ?? 0);

        return $n > 0 ? min($n, self::MAX_PER_PAGE) : $default;
    }

    /** Every screen's saved options for a user (shared with the admin as the `viewOptions` prop). */
    public function all(?int $userId = null): array
    {
        $userId ??= Account::id();
        $all = $userId ? Account::meta((int) $userId, self::META_KEY, []) : [];

        return is_array($all) ? $all : [];
    }

    public static function screenId(string $screen): string
    {
        return substr(preg_replace('/[^a-z0-9_\-]/', '', strtolower($screen)), 0, 80);
    }

    protected static function ids(mixed $list): array
    {
        $out = [];
        foreach (array_slice((array) $list, 0, 200) as $id) {
            if (is_scalar($id) && ($id = substr(preg_replace('/[^A-Za-z0-9_\-:.]/', '', (string) $id), 0, 100)) !== '') {
                $out[] = $id;
            }
        }

        return array_values(array_unique($out));
    }
}
