<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Seo;

use App\Models\Entry;
use App\Sdk\Hook;
use App\Sdk\Shortcode;

/**
 * Meta descriptions and "hide from search engines" for entries.
 *
 * Every public entry type gets a "Search engines" box in the editor (meta keys _meta_description and _noindex).
 * The description a page shows is the first of: the one written in that box, the excerpt, the start of the content
 * — and for lists, the term's or author's description — with the tagline as the last resort.
 */
final class Seo
{
    public const DESCRIPTION = '_meta_description';

    public const NOINDEX = '_noindex';

    /** Recommended length: Google shows about this many characters. */
    public const LENGTH = 160;

    /** Plain text: no tags or shortcodes, entities decoded, whitespace collapsed; cut at a word boundary to $max characters. */
    public static function clean(?string $text, int $max = self::LENGTH): string
    {
        $text = (string) $text;
        if ($text === '') {
            return '';
        }
        if (class_exists(Shortcode::class) && function_exists('app')) {
            try {
                $text = Shortcode::strip($text);
            } catch (\Throwable) {
                // shortcodes not booted (tests, CLI)
            }
        }
        $text = preg_replace('#<(script|style|template)\b[^>]*>.*?</\1>#is', ' ', $text) ?? $text;
        $text = preg_replace('#<(br|/p|/div|/li|/h[1-6])\b[^>]*>#i', ' ', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($max <= 0 || mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($cut, ' ');
        if ($space !== false && $space > $max * 0.6) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut, " \t,.;:–—-").'…';
    }

    /** The first candidate that has any text, cleaned. */
    public static function firstOf(?string ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            $clean = self::clean($candidate);
            if ($clean !== '') {
                return $clean;
            }
        }

        return '';
    }

    /** The description written in the entry's Search engines box ('' when none). */
    public static function written(Entry $entry): string
    {
        return trim((string) $entry->getMeta(self::DESCRIPTION, ''));
    }

    /** The description search engines get for this entry: written → excerpt → content ('' when it has no text at all). */
    public static function entryDescription(Entry $entry): string
    {
        $description = $entry->password
            ? self::firstOf(self::written($entry), (string) $entry->excerpt)   // never the protected content
            : self::firstOf(self::written($entry), (string) $entry->excerpt, (string) $entry->content);

        return (string) Hook::process('seo:entry_description', $description, $entry);
    }

    public static function noindex(Entry $entry): bool
    {
        $value = $entry->getMeta(self::NOINDEX, false);

        return (bool) Hook::process('seo:noindex', $value === true || $value === 1 || $value === '1', $entry);
    }

    /** What is saved from the editor, REST and GraphQL: plain text, at most 320 characters (no "…"). */
    public static function sanitizeDescription(mixed $value): string
    {
        $text = self::clean(is_scalar($value) ? (string) $value : '', 0);

        return mb_substr($text, 0, 320);
    }

    /* ── SEO title, social image, canonical (2.13) ─────────────────────────── */

    public const TITLE = '_seo_title';

    public const CANONICAL = '_canonical_url';

    public const IMAGE = '_social_image';

    /** Google shows about this many characters of a title. */
    public const TITLE_LENGTH = 60;

    /** Choices for Configuration → Reading → Title separator. */
    public const SEPARATORS = ['–', '—', '|', '·', '•', '»', '/', '~'];

    /** The SEO title typed in the entry's Search engines box ('' when none). */
    public static function writtenTitle(Entry $entry): string
    {
        return trim((string) $entry->getMeta(self::TITLE, ''));
    }

    /** The canonical address typed in the Search engines box ('' when none). */
    public static function writtenCanonical(Entry $entry): string
    {
        return trim((string) $entry->getMeta(self::CANONICAL, ''));
    }

    /** One line of plain text, at most 120 characters. */
    public static function sanitizeTitle(mixed $value): string
    {
        return mb_substr(self::clean(is_scalar($value) ? (string) $value : '', 0), 0, 120);
    }

    /** An absolute http(s) address, or ''. */
    public static function sanitizeUrl(mixed $value): string
    {
        $url = trim(is_scalar($value) ? (string) $value : '');
        if ($url === '' || ! preg_match('#^https?://[^\s/$.?\#][^\s<>"]*$#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return '';
        }

        return mb_substr($url, 0, 2000);
    }

    /** The separator from settings, limited to the offered ones. */
    public static function separator(?string $value): string
    {
        return in_array($value, self::SEPARATORS, true) ? $value : '–';
    }

    /** "Name – Site" (an SEO title typed in the box is used as is). */
    public static function documentTitle(string $name, string $site, string $separator = '–', string $written = ''): string
    {
        if (($written = trim($written)) !== '') {
            return $written;
        }
        $name = trim(strip_tags($name));

        return $name === '' ? $site : ($site === '' ? $name : $name.' '.$separator.' '.$site);
    }

    /** "@handle" for twitter:site from "handle", "@handle" or an x.com / twitter.com address ('' when not valid). */
    public static function twitterHandle(mixed $value): string
    {
        $v = trim(is_scalar($value) ? (string) $value : '');
        $v = (string) preg_replace('#^(https?://)?(www\.)?(twitter|x)\.com/#i', '', $v);
        $v = ltrim(trim($v, '/'), '@');

        return preg_match('/^[A-Za-z0-9_]{1,15}$/', $v) ? '@'.$v : '';
    }

    /** The verification code from what was pasted: the code itself or the whole <meta … content="…"> tag. */
    public static function verificationCode(mixed $value): string
    {
        $v = trim(is_scalar($value) ? (string) $value : '');
        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $v, $m)) {
            $v = $m[1];
        }

        return preg_match('/^[A-Za-z0-9_\-:.=+\/]{4,120}$/', $v) ? $v : '';
    }

    /**
     * robots.txt for the site. With "Discourage search engines" on, nothing is blocked here — the pages carry
     * "noindex" instead (a blocked page can't be seen to be noindex) — and no sitemap is announced.
     */
    public static function robotsTxt(?string $sitemapUrl, string $extra = '', bool $discouraged = false): string
    {
        // "/install$" and "/install/" block the installer only. A bare "/install" is a prefix rule, so it would also
        // hide every page whose address starts with "install" (for example /install-in-10-minutes) from search engines.
        $lines = ['User-agent: *', 'Disallow: /admin/', 'Disallow: /install$', 'Disallow: /install/'];
        if (trim($extra) !== '') {
            $lines[] = '';
            foreach (preg_split('/\R/', trim($extra)) as $line) {
                $lines[] = rtrim($line);
            }
        }
        if ($sitemapUrl && ! $discouraged) {
            $lines[] = '';
            $lines[] = 'Sitemap: '.$sitemapUrl;
        }

        return implode("\n", $lines)."\n";
    }
}
