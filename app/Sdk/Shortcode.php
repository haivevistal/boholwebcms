<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Shortcodes\ShortcodeManager;

/**
 * [tag attr="value"]content[/tag] shortcodes.
 *
 *   Shortcode::add('year', fn () => date('Y'));
 *   Shortcode::add('button', fn (array $attrs, ?string $content) => …);
 *   $attrs = Shortcode::attributes(['url' => '#'], $attrs, 'button');
 */
final class Shortcode
{
    public static function add(string $tag, callable $callback): void
    {
        app(ShortcodeManager::class)->add($tag, $callback);
    }

    public static function remove(string $tag): void
    {
        app(ShortcodeManager::class)->remove($tag);
    }

    public static function clear(): void
    {
        app(ShortcodeManager::class)->removeAll();
    }

    public static function exists(string $tag): bool
    {
        return app(ShortcodeManager::class)->exists($tag);
    }

    /** Does the text use the shortcode? */
    public static function usedIn(?string $content, string $tag): bool
    {
        return app(ShortcodeManager::class)->has((string) $content, $tag);
    }

    /**
     * Replace shortcodes in text with their output. $skipHtml is "mixed" so
     * the method can be used directly as a filter that passes extra values;
     * only a real true skips shortcodes inside HTML attributes.
     */
    public static function render(?string $content, mixed $skipHtml = false): string
    {
        return app(ShortcodeManager::class)->process((string) $content, $skipHtml === true);
    }

    public static function strip(?string $content): string
    {
        return app(ShortcodeManager::class)->strip((string) $content);
    }

    /** Merge the attributes given to a shortcode with its defaults (filter: shortcode.attributes:{tag}). */
    public static function attributes(array $defaults, array|string|null $attrs, string $tag = ''): array
    {
        return app(ShortcodeManager::class)->atts($defaults, $attrs, $tag);
    }

    public static function parse(string $text): array
    {
        return app(ShortcodeManager::class)->parseAtts($text);
    }
}
