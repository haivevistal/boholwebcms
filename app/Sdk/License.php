<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Updates\Licenses;

/**
 * License checks for paid extensions and templates.
 *
 *   if (! License::valid('my-extension')) {
 *       Panel::notice('My Extension needs a license key: Extensions → My Extension → License.', 'warning');
 *       return; // keep the free part working, switch off the paid part
 *   }
 *
 * The status is checked with the license server once a day; this call itself never makes a request.
 */
final class License
{
    /** Is there an active, unexpired license for the package on this site? */
    public static function valid(string $slug, string $type = 'extension'): bool
    {
        return app(Licenses::class)->valid($type, $slug);
    }

    /** status, expires_at, sites, message … (never the key), or null when no key was entered. */
    public static function status(string $slug, string $type = 'extension'): ?array
    {
        return app(Licenses::class)->forScreen($type, $slug);
    }

    /** Where the owner enters the key. */
    public static function settingsUrl(string $type = 'extension'): string
    {
        return url($type === 'template' ? '/admin/templates' : '/admin/extensions');
    }
}
