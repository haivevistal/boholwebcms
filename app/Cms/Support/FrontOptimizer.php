<?php

/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

namespace App\Cms\Support;

use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Faster front-end pages (2.20.0), for every site and template, switched on in Settings → Performance:
 *
 * - Stylesheets: the site's own CSS files that follow each other in <head> (core, template, extensions) are joined
 *   and minified into one file under public/cache/front/, so the browser makes one request instead of a dozen.
 *   A file is rebuilt only when one of its parts changes.
 * - Google Fonts: the font files are downloaded once to this server (public/cache/front/fonts/), their CSS is put
 *   straight into the page with font-display: swap, and the Latin fonts are preloaded. No requests to Google, and
 *   text shows at once. The first visit after a change still uses Google while the copy is made in the background.
 *
 * Filters: front:optimize (bool $on, string $html) — false leaves a page alone; front:combine_css (bool $join,
 * string $href) — false keeps one stylesheet out of the joined file. Settings: perf_combine_css, perf_local_fonts.
 */
final class FrontOptimizer
{
    public const DIR = 'cache/front';

    private const LINK = '#<link\b[^>]*\brel=["\']stylesheet["\'][^>]*>#i';

    private const FONT_HOSTS = ['fonts.googleapis.com', 'fonts.gstatic.com'];

    public static function process(string $html): string
    {
        try {
            if (! Hook::process('front:optimize', true, $html)) {
                return $html;
            }
            $preload = '';
            if (Setting::get('perf_local_fonts', true)) {
                [$html, $preload] = self::localFonts($html);
            }
            if (Setting::get('perf_combine_css', true)) {
                $html = self::combine($html);
            }

            return $preload.$html;
        } catch (Throwable $e) {
            report($e);

            return $html;
        }
    }

    /** "/cache/front/x.css" (with the folder the site lives in, if any). */
    private static function path(string $relative): string
    {
        return rtrim((string) parse_url(asset('/'), PHP_URL_PATH), '/').'/'.ltrim($relative, '/');
    }

    public static function dir(string $sub = ''): string
    {
        return public_path(self::DIR.($sub !== '' ? '/'.$sub : ''));
    }

    /** Clear Cache, and daily for files not used in 30 days. */
    public static function clear(int $olderThanDays = 0): int
    {
        $n = 0;
        foreach ([self::dir(), self::dir('fonts')] as $dir) {
            foreach (is_dir($dir) ? (glob($dir.'/*.*') ?: []) : [] as $f) {
                if ($olderThanDays === 0 || @fileatime($f) < time() - $olderThanDays * 86400) {
                    $n += @unlink($f) ? 1 : 0;
                }
            }
        }

        return $n;
    }

    /* ── stylesheets ──────────────────────────────────────────────────── */

    /** Joins each run of local stylesheets (only whitespace between them) into one minified file. */
    private static function combine(string $html): string
    {
        if (! preg_match_all(self::LINK, $html, $m, PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        $runs = [];
        $run = [];
        $lastEnd = null;
        foreach ($m[0] as [$tag, $pos]) {
            $file = self::localCss($tag);
            $gapOk = $lastEnd !== null && trim(substr($html, $lastEnd, $pos - $lastEnd)) === '';
            if (! $file || ! $gapOk) {
                if (count($run) > 1) {
                    $runs[] = $run;
                }
                $run = [];
            }
            if ($file) {
                $run[] = ['tag' => $tag, 'pos' => $pos, 'file' => $file['path'], 'url' => $file['url']];
            }
            $lastEnd = $pos + strlen($tag);
        }
        if (count($run) > 1) {
            $runs[] = $run;
        }
        // Replace from the end so earlier offsets stay right.
        foreach (array_reverse($runs) as $run) {
            $bundle = self::bundle($run);
            if (! $bundle) {
                continue;
            }
            $start = $run[0]['pos'];
            $last = end($run);
            $end = $last['pos'] + strlen($last['tag']);
            $html = substr($html, 0, $start).'<link rel="stylesheet" id="cms-combined-css" href="'.e($bundle).'">'.substr($html, $end);
        }

        return $html;
    }

    /** The file behind a <link> when it is this site's own CSS for all media, else null. */
    private static function localCss(string $tag): ?array
    {
        if (! preg_match('#\bhref=["\']([^"\']+)["\']#i', $tag, $h)) {
            return null;
        }
        if (preg_match('#\bmedia=["\']([^"\']*)["\']#i', $tag, $md) && ! in_array(strtolower(trim($md[1])), ['', 'all', 'screen'], true)) {
            return null;
        }
        if (preg_match('#\b(integrity|crossorigin|disabled)\b#i', $tag)) {
            return null;
        }
        $href = html_entity_decode($h[1], ENT_QUOTES);
        $u = parse_url($href);
        if (! $u || empty($u['path']) || ! str_ends_with(strtolower($u['path']), '.css')) {
            return null;
        }
        if (! empty($u['host']) && strcasecmp($u['host'], (string) request()->getHost()) !== 0 && strcasecmp($u['host'], (string) parse_url((string) config('app.url'), PHP_URL_HOST)) !== 0) {
            return null;
        }
        if (! Hook::process('front:combine_css', true, $href)) {
            return null;
        }
        $public = realpath(public_path());
        $path = realpath(public_path(ltrim(rawurldecode($u['path']), '/')));
        if (! $path || ! $public || ! str_starts_with($path, $public.DIRECTORY_SEPARATOR) || ! is_file($path)) {
            return null;
        }

        return ['path' => $path, 'url' => $u['path']];
    }

    private static function bundle(array $run): ?string
    {
        $sig = '';
        foreach ($run as $r) {
            $sig .= $r['file'].'|'.@filemtime($r['file']).'|'.@filesize($r['file']).';';
        }
        $name = substr(md5($sig.config('cms.version')), 0, 16).'.css';
        $file = self::dir($name);
        if (! is_file($file)) {
            $css = '';
            foreach ($run as $r) {
                $part = (string) @file_get_contents($r['file']);
                if (preg_match('/@import\b/i', $part)) {
                    return null; // @import must come first in a file: leave this group as it is
                }
                $css .= '/* '.basename($r['file']).' */'."\n".self::rebase(preg_replace('/^\xEF\xBB\xBF|@charset\s+["\'][^"\']*["\']\s*;/i', '', $part), dirname($r['url']))."\n";
            }
            if (! self::write($file, '@charset "UTF-8";'.self::minify($css))) {
                return null;
            }
        }
        @touch($file);

        return self::path(self::DIR.'/'.$name).'?v='.substr($name, 0, 8);
    }

    /** Relative url(...) in a stylesheet made absolute, so it still works from the joined file. */
    public static function rebase(string $css, string $baseDir): string
    {
        $baseDir = '/'.trim($baseDir, '/');

        return preg_replace_callback('#url\(\s*(["\']?)([^"\')]+)\1\s*\)#i', function ($m) use ($baseDir) {
            $u = trim($m[2]);
            if ($u === '' || preg_match('#^(data:|https?:|//|/|\#|about:)#i', $u)) {
                return $m[0];
            }
            $parts = [];
            foreach (explode('/', $baseDir.'/'.$u) as $seg) {
                if ($seg === '' || $seg === '.') {
                    continue;
                }
                if ($seg === '..') {
                    array_pop($parts);
                } else {
                    $parts[] = $seg;
                }
            }

            return 'url('.$m[1].'/'.implode('/', $parts).$m[1].')';
        }, $css);
    }

    /** Careful minifying: comments (not /*! … *\/) and extra whitespace; strings are left as they are. */
    public static function minify(string $css): string
    {
        $strings = [];
        $css = preg_replace_callback('#("(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\')#s', function ($m) use (&$strings) {
            $strings[] = $m[0];

            return "\x01".(count($strings) - 1)."\x01";
        }, $css);
        $css = preg_replace('#/\*(?!!).*?\*/#s', '', $css);
        $css = preg_replace('/\s+/', ' ', $css);
        $css = preg_replace('/\s*([{};,>])\s*/', '$1', $css);
        $css = str_replace(';}', '}', $css);

        return trim(preg_replace_callback("#\x01(\d+)\x01#", fn ($m) => $strings[(int) $m[1]], $css));
    }

    private static function write(string $file, string $content): bool
    {
        $dir = dirname($file);
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            return false;
        }
        $tmp = $file.'.'.bin2hex(random_bytes(4)).'.tmp';

        return @file_put_contents($tmp, $content) !== false && @rename($tmp, $file);
    }

    /* ── Google Fonts ─────────────────────────────────────────────────── */

    /** @return array{0: string, 1: string} the head without Google's links, and the preload tags */
    private static function localFonts(string $html): array
    {
        if (! preg_match_all(self::LINK, $html, $m) ) {
            return [$html, ''];
        }
        $preload = [];
        $changed = false;
        foreach ($m[0] as $tag) {
            if (! preg_match('#\bhref=["\'](https?://fonts\.googleapis\.com/css2?\?[^"\']+)["\']#i', $tag, $h)) {
                continue;
            }
            $href = html_entity_decode($h[1], ENT_QUOTES);
            $local = self::fontCss($href);
            if ($local === null) {
                continue; // not copied yet: Google serves it this time
            }
            $html = str_replace($tag, '<style id="cms-fonts-'.substr(md5($href), 0, 6).'">'.$local['css'].'</style>', $html);
            $preload = array_merge($preload, $local['preload']);
            $changed = true;
        }
        if ($changed) {
            // Nothing is fetched from Google any more.
            $html = preg_replace('#<link\b[^>]*\brel=["\'](?:preconnect|dns-prefetch)["\'][^>]*\bhref=["\']https?://(?:'.implode('|', array_map('preg_quote', self::FONT_HOSTS)).')/?["\'][^>]*>#i', '', $html);
        }
        $tags = '';
        foreach (array_slice(array_unique($preload), 0, 4) as $font) {
            $tags .= '<link rel="preload" href="'.e($font).'" as="font" type="font/woff2" crossorigin>'."\n";
        }

        return [$html, $tags];
    }

    /** The local copy of a Google Fonts stylesheet, or null while it is being made (after this request). */
    private static function fontCss(string $href): ?array
    {
        $key = substr(md5($href), 0, 16);
        $file = self::dir('fonts/'.$key.'.json');
        if (is_file($file)) {
            $data = json_decode((string) @file_get_contents($file), true);
            if (is_array($data) && isset($data['css'])) {
                return $data;
            }
        }
        if (Cache::has('cms-fonts-wait:'.$key)) {
            return null;
        }
        Cache::put('cms-fonts-wait:'.$key, 1, 3600); // one try an hour
        app()->terminating(fn () => self::download($href, $file));

        return null;
    }

    /** Downloads the CSS and its woff2 files from Google (as a modern browser would get them). */
    public static function download(string $href, string $file): bool
    {
        try {
            $res = Http::timeout(8)->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36'])->get($href);
            if (! $res->ok() || ! str_contains($res->body(), '@font-face')) {
                return false;
            }

            return self::saveFonts($res->body(), $file, fn (string $url) => ($r = Http::timeout(8)->get($url))->ok() ? $r->body() : null);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Turns Google's CSS into local CSS: fonts saved next to it, font-display: swap, Latin fonts preloaded. */
    public static function saveFonts(string $css, string $file, callable $fetch): bool
    {
        $dir = dirname($file);
        $preload = [];
        $blocks = preg_split('#(?=/\*\s*[a-z0-9\-\[\]\s]+\s*\*/\s*@font-face)|(?<=})\s*(?=@font-face)#i', $css);
        $out = '';
        foreach ($blocks as $block) {
            $label = preg_match('#^/\*\s*([^*]+?)\s*\*/#', $block, $lm) ? strtolower($lm[1]) : '';
            $ok = true;
            $block = preg_replace_callback('#url\((["\']?)(https://fonts\.gstatic\.com/[^"\')]+)\1\)#i', function ($m) use ($dir, $fetch, &$ok, &$preload, $label) {
                $ext = strtolower(pathinfo(parse_url($m[2], PHP_URL_PATH) ?: '', PATHINFO_EXTENSION)) ?: 'woff2';
                $name = substr(md5($m[2]), 0, 16).'.'.preg_replace('/[^a-z0-9]/', '', $ext);
                $path = $dir.'/'.$name;
                if (! is_file($path)) {
                    $bytes = $fetch($m[2]);
                    if (! is_string($bytes) || $bytes === '' || ! self::write($path, $bytes)) {
                        $ok = false;

                        return $m[0];
                    }
                }
                $url = self::path(self::DIR.'/fonts/'.$name); // site-relative: works on www and non-www alike
                if ($label === 'latin' && $ext === 'woff2') {
                    $preload[] = $url;
                }

                return 'url('.$url.')';
            }, $block);
            if (! $ok) {
                return false;
            }
            if (str_contains($block, '@font-face') && ! preg_match('/font-display\s*:/i', $block)) {
                $block = preg_replace('/@font-face\s*\{/i', '@font-face{font-display:swap;', $block);
            }
            $out .= $block;
        }

        return self::write($file, json_encode(['css' => self::minify($out), 'preload' => array_values(array_unique($preload))], JSON_UNESCAPED_SLASHES));
    }
}
