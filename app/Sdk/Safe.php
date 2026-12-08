<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Support\HtmlSanitizer;
use Illuminate\Support\Str;

/**
 * Escaping output and cleaning input.
 *
 *   echo '<a href="'.Safe::url($link).'">'.Safe::html($label).'</a>';
 *   $name = Safe::text($request->input('name'));
 */
final class Safe
{
    /** Text for HTML content. */
    public static function html(mixed $text): string
    {
        return e((string) $text);
    }

    /** Text for an HTML attribute value. */
    public static function attr(mixed $text): string
    {
        return e((string) $text);
    }

    /** A URL for href/src; javascript:, data: and vbscript: URLs become ''. */
    public static function url(?string $url): string
    {
        $url = trim((string) $url);
        // Browsers ignore tabs, new lines and other control characters in a URL ("java\tscript:"), so check without them,
        // and allow only safe schemes.
        $plain = (string) preg_replace('/[\x00-\x20\x7F]+/', '', html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || preg_match('#^(javascript|data|vbscript):#i', $plain)) {
            return '';
        }
        if (preg_match('#^([a-z][a-z0-9+.\-]*):#i', $plain, $m) && ! in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel', 'ftp', 'sms'], true)) {
            return '';
        }

        return e((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $url));
    }

    /** Text inside a JavaScript string literal. */
    public static function js(mixed $text): string
    {
        return trim((string) json_encode((string) $text, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), '"');
    }

    /** One line of plain text: tags removed, whitespace collapsed. */
    public static function text(mixed $text): string
    {
        return trim((string) preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $text)));
    }

    /** Plain text that keeps its line breaks. */
    public static function multiline(mixed $text): string
    {
        return trim(strip_tags((string) $text));
    }

    /** "Hello World!" → "hello-world" */
    public static function slug(mixed $text): string
    {
        return Str::slug((string) $text);
    }

    /** Lowercase letters, numbers, dashes and underscores only. */
    public static function key(mixed $key): string
    {
        return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key));
    }

    /** HTML limited to the safe tags allowed in entries (filter: html.allowed_tags). */
    public static function richText(?string $html): string
    {
        return app(HtmlSanitizer::class)->clean((string) $html);
    }

    /** ' selected' when the values match (for <option>). */
    public static function selected(mixed $value, mixed $current = true): string
    {
        return (string) $value === (string) $current ? ' selected' : '';
    }

    /** ' checked' when the values match (for checkboxes and radios). */
    public static function checked(mixed $value, mixed $current = true): string
    {
        return (string) $value === (string) $current ? ' checked' : '';
    }

    /** Plain-text excerpt of at most $words words. */
    public static function words(string $text, int $words = 55, string $more = '…'): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', strip_tags(Shortcode::strip($text))));

        return Str::words($text, $words, $more);
    }
}
