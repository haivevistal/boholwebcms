<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/*
|--------------------------------------------------------------------------
| BoholwebCMS developer API
|--------------------------------------------------------------------------
| The API lives in static classes under App\Sdk (Hook, Setting, Account,
| Panel, Content, Template, Extension, Asset, Shortcode, ContentBlock, Navigation, License,
| Rest, Cron, I18n, Safe, Site, Respond). They are also available without a
| `use` statement under their short names, so extension and template code
| can simply write:
|
|   Hook::on('entry:saved', fn (Entry $entry) => …);
|
| Strings are translated with Laravel's own __('Text', 'text-domain').
*/

spl_autoload_register(static function (string $class): void {
    static $sdk = ['Hook', 'Setting', 'Account', 'Panel', 'Content', 'Template', 'Extension', 'Asset', 'Shortcode', 'ContentBlock', 'Navigation', 'Rest', 'Cron', 'I18n', 'Safe', 'Site', 'Respond', 'License'];
    if (! str_contains($class, '\\') && in_array($class, $sdk, true)) {
        class_alias('App\\Sdk\\'.$class, $class);
    }
});

if (! function_exists('__')) {
    // Inside Laravel this is Laravel's __(), which BoholwebCMS teaches __('Text', 'domain').
    function __($text = null, $domain = 'default', $locale = null)
    {
        return $text === null ? null : app(\App\Cms\I18n\Translations::class)->translate((string) $text, is_string($domain) && $domain !== '' ? $domain : 'default');
    }
}
