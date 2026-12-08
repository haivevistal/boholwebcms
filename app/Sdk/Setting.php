<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Support\Options;

/**
 * Site settings stored in the database (Settings screens, extension settings).
 *
 *   Setting::get('site_title');
 *   Setting::set('shop_currency', 'PHP');
 */
final class Setting
{
    public static function get(string $name, mixed $default = null): mixed
    {
        return app(Options::class)->get($name, $default);
    }

    /** Save a value (creates the setting when it does not exist). */
    public static function set(string $name, mixed $value, ?bool $autoload = null): bool
    {
        return app(Options::class)->update($name, $value, $autoload);
    }

    /** Create a setting only when it does not exist yet. */
    public static function add(string $name, mixed $value, bool $autoload = true): bool
    {
        return app(Options::class)->add($name, $value, $autoload);
    }

    public static function forget(string $name): bool
    {
        return app(Options::class)->delete($name);
    }
}
