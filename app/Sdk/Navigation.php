<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Content\NavMenus;

/**
 * Menu locations (Design and Branding → Navigation). Templates also list them in template.json.
 */
final class Navigation
{
    public static function location(string $location, string $label): void
    {
        app(NavMenus::class)->registerLocation($location, $label);
    }

    /** @param array<string,string> $locations location => label */
    public static function locations(array $locations): void
    {
        foreach ($locations as $location => $label) {
            static::location($location, $label);
        }
    }

    /** Is a menu assigned to the location? */
    public static function assigned(string $location): bool
    {
        return app(NavMenus::class)->hasMenu($location);
    }

    /** Items of the menu assigned to a location, or null when none is assigned. */
    public static function items(string $location): ?array
    {
        return app(NavMenus::class)->itemsFor($location);
    }
}
