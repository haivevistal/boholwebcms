<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Works out what the current front-end request is (front page, a single entry, an archive,
 * search, 404 …). It listens to the CMS request resolver and template hierarchy, and falls
 * back to matching the URL against permalinks.
 */

namespace FlexiBuild;

final class Context
{
    private static ?array $resolved = null;
    private static array $hierarchy = [];
    private static ?array $current = null;
    /** More descriptions of the page from other front-end hooks (front:context, front:query, front:props). */
    private static array $extra = [];

    public static function captureResolved($resolved)
    {
        try {
            self::$resolved = self::toArray($resolved);
            self::$current = null;
        } catch (\Throwable) {
        }

        return $resolved;
    }

    /** front:context / front:query / front:props — the same resolved view in other shapes (kind, templates …). */
    public static function captureExtra($value)
    {
        try {
            $a = self::toArray($value);
            if (is_array($a) && $a) {
                self::$extra[] = $a;
                if (count(self::$extra) > 6) {
                    array_shift(self::$extra);
                }
                self::$current = null;
            }
        } catch (\Throwable) {
        }

        return $value;
    }

    public static function captureHierarchy($list)
    {
        if (is_array($list) && $list) {
            self::$hierarchy = array_values(array_filter($list, 'is_string'));
            self::$current = null;
        }

        return $list;
    }

    /** The Template view names the CMS resolved for this page (front:views). */
    public static function hierarchy(): array
    {
        return self::$hierarchy;
    }

    /** Explicitly set the context (used by previews and tests). */
    public static function set(array $ctx): void
    {
        self::$current = self::fill($ctx);
    }

    public static function current(...$hints): array
    {
        if (self::$current !== null && ! $hints) {
            return self::$current;
        }
        $ctx = [];
        $sources = array_merge([self::$resolved], self::$extra, array_map(fn ($h) => self::toArray($h), $hints));
        foreach ($sources as $src) {
            if (! is_array($src)) {
                continue;
            }
            self::scan($src, $ctx);
        }
        // Hierarchy tells us the view type.
        foreach (self::$hierarchy as $view) {
            if ($view === 'front-page') {
                $ctx['is_front'] = true;
            } elseif ($view === '404') {
                $ctx['view'] = $ctx['view'] ?? '404';
            } elseif ($view === 'search') {
                $ctx['view'] = $ctx['view'] ?? 'search';
            } elseif (preg_match('/^(archive|category|tag|taxonomy|term|author|date|home|list)/', $view)) {
                $ctx['view'] = $ctx['view'] ?? 'archive';
                if (preg_match('/^archive-(.+)$/', $view, $m)) {
                    $ctx['archive']['entry_type'] = $m[1];
                }
                if ($view === 'home') {
                    $ctx['archive']['entry_type'] = 'entry';
                    $ctx['is_blog'] = true;
                    $ctx['view'] = 'archive'; // the blog index, even when the CMS also names the page's own views
                }
            } elseif (preg_match('/^(single|page|singular)/', $view)) {
                $ctx['view'] = $ctx['view'] ?? 'singular';
            }
        }
        if (empty($ctx['view']) && empty($ctx['entry'])) {
            self::fromUrl($ctx);
        }
        $ctx = self::fill($ctx);
        $ctx = (array) Compat::process('flexibuild:context', $ctx);
        if (! $hints) {
            self::$current = $ctx;
        }

        return $ctx;
    }

    public static function forEntry(?array $entry, array $extra = []): array
    {
        return self::fill(['entry' => $entry, 'view' => $entry ? 'singular' : 'unknown'] + $extra);
    }

    private static function fill(array $ctx): array
    {
        $entry = $ctx['entry'] ?? null;
        if ($entry && ! isset($entry['id'])) {
            $entry = Compat::normalizeEntry($entry);
        }
        $ctx['entry'] = $entry;
        $ctx['view'] = $ctx['view'] ?? ($entry ? 'singular' : 'unknown');
        $ctx['is_front'] = (bool) ($ctx['is_front'] ?? false);
        if ($entry && ! $ctx['is_front']) {
            $front = Compat::frontPageId();
            $ctx['is_front'] = $front && $front === (int) $entry['id'];
        }
        // The page chosen under Configuration → Reading as the entries (blog) page lists the latest entries:
        // it is the blog index — an archive of entries — even though the CMS resolves it as that page.
        if ($entry && ! $ctx['is_front'] && ($blogId = Compat::entriesPageId()) && $blogId === (int) $entry['id']) {
            $ctx['is_blog'] = true;
            $ctx['view'] = in_array($ctx['view'], ['singular', 'unknown', ''], true) ? 'archive' : $ctx['view'];
            $ctx['archive'] = ($ctx['archive'] ?? []) + ['entry_type' => 'entry', 'title' => (string) ($entry['title'] ?? '')];
        }
        if (! empty($ctx['is_blog']) && in_array($ctx['view'], ['unknown', ''], true)) {
            $ctx['view'] = 'archive';
            $ctx['archive'] = ($ctx['archive'] ?? []) + ['entry_type' => 'entry'];
        }
        $ctx['entry_type'] = ($ctx['view'] === 'archive' ? ($ctx['archive']['entry_type'] ?? null) : null) ?? $entry['type'] ?? ($ctx['archive']['entry_type'] ?? null);
        $ctx['archive'] = $ctx['archive'] ?? [];
        $ctx['search'] = (string) ($ctx['search'] ?? (function_exists('request') ? (string) request()->query('s', '') : ''));
        $ctx['path'] = $ctx['path'] ?? (function_exists('request') ? '/'.ltrim(request()->path(), '/') : '/');
        $ctx['entries'] = $ctx['entries'] ?? [];

        return $ctx;
    }

    private static function scan(array $src, array &$ctx, int $depth = 0): void
    {
        if ($depth > 3) {
            return;
        }
        // A term (category, tag …) passed as the queried object is an archive, not an entry.
        foreach (['term', 'taxonomy_term', 'queried_term', 'queried_object', 'category', 'tag'] as $k) {
            if (! empty($src[$k]) && (is_array($src[$k]) || is_object($src[$k]))) {
                $t = (array) (is_object($src[$k]) && method_exists($src[$k], 'toArray') ? $src[$k]->toArray() : $src[$k]);
                if (! empty($t['taxonomy']) && isset($t['slug'])) {
                    $ctx['view'] = 'archive';
                    $ctx['archive']['taxonomy'] = (string) $t['taxonomy'];
                    $ctx['archive']['term'] = (string) $t['slug'];
                    $ctx['archive']['term_id'] = (int) ($t['id'] ?? 0);
                    $ctx['archive']['title'] = (string) ($t['name'] ?? $ctx['archive']['title'] ?? '');
                }
            }
        }
        // The view the CMS resolved: view.templates (the hierarchy, e.g. ["archive-entry", "archive", "index"]) and view.kind.
        if (! self::$hierarchy && ! empty($src['templates']) && is_array($src['templates'])) {
            self::$hierarchy = array_values(array_filter($src['templates'], 'is_string'));
        }
        if (! empty($src['kind']) && is_string($src['kind'])) {
            $kind = strtolower($src['kind']);
            if (in_array($kind, ['404', 'not_found', 'notfound', 'error'], true)) {
                $ctx['view'] = '404';
            } elseif ($kind === 'search') {
                $ctx['view'] = 'search';
            } elseif (in_array($kind, ['home', 'blog', 'index', 'entries', 'entries_page', 'posts'], true)) {
                $ctx['view'] = 'archive';
                $ctx['is_blog'] = true;
                $ctx['archive']['entry_type'] = $ctx['archive']['entry_type'] ?? 'entry';
            } elseif (in_array($kind, ['archive', 'type_archive', 'entry_type_archive', 'post_type_archive', 'taxonomy', 'term', 'category', 'tag', 'author', 'date'], true)) {
                $ctx['view'] = 'archive';
                foreach (['entry_type', 'type', 'post_type'] as $tk) {
                    if (in_array($kind, ['archive', 'type_archive', 'entry_type_archive', 'post_type_archive'], true) && ! empty($src[$tk]) && is_string($src[$tk])) {
                        $ctx['archive']['entry_type'] = $src[$tk];
                        break;
                    }
                }
            } elseif (in_array($kind, ['front', 'front_page'], true)) {
                $ctx['is_front'] = true;
            } elseif (in_array($kind, ['single', 'singular', 'page', 'entry'], true)) {
                $ctx['view'] = $ctx['view'] ?? 'singular';
            }
        }
        if (! empty($src['archive']) && is_array($src['archive'])) {
            $ctx['view'] = $ctx['view'] ?? 'archive';
            $ctx['archive'] = $src['archive'] + ($ctx['archive'] ?? []);
        }
        foreach (['entry', 'post', 'page', 'queried_object'] as $k) {
            if (($ctx['view'] ?? '') === 'archive' && $k === 'queried_object') {
                continue;
            }
            if (empty($ctx['entry']) && ! empty($src[$k]) && (is_array($src[$k]) || is_object($src[$k]))) {
                $e = Compat::normalizeEntry($src[$k]);
                if ($e && $e['id']) {
                    $ctx['entry'] = $e;
                }
            }
        }
        foreach (['entries', 'posts', 'items'] as $k) {
            if (empty($ctx['entries']) && ! empty($src[$k]) && (is_array($src[$k]) || $src[$k] instanceof \Traversable)) {
                $list = $src[$k] instanceof \Traversable ? iterator_to_array($src[$k], false) : $src[$k];
                if (isset($list['data']) && is_array($list['data'])) {
                    $list = $list['data'];
                }
                $norm = [];
                foreach ($list as $row) {
                    if (is_array($row) || is_object($row)) {
                        $e = Compat::normalizeEntry($row);
                        if ($e && $e['id']) {
                            $norm[] = $e;
                        }
                    }
                }
                if ($norm) {
                    $ctx['entries'] = $norm;
                }
            }
        }
        if (! empty($src['is_404']) || (($src['type'] ?? null) === '404')) {
            $ctx['view'] = '404';
        }
        if (! empty($src['is_search']) || isset($src['search_query'])) {
            $ctx['view'] = 'search';
            $ctx['search'] = (string) ($src['search_query'] ?? '');
        }
        if (! empty($src['is_front_page']) || ! empty($src['is_front'])) {
            $ctx['is_front'] = true;
        }
        if (! empty($src['term']) && (is_array($src['term']) || is_object($src['term']))) {
            $t = (array) (is_object($src['term']) && method_exists($src['term'], 'toArray') ? $src['term']->toArray() : $src['term']);
            $ctx['view'] = 'archive';
            $ctx['archive']['taxonomy'] = $t['taxonomy'] ?? '';
            $ctx['archive']['term'] = $t['slug'] ?? '';
            $ctx['archive']['term_id'] = (int) ($t['id'] ?? 0);
            $ctx['archive']['title'] = $t['name'] ?? '';
        }
        if (! empty($src['archive_title'])) {
            $ctx['archive']['title'] = (string) $src['archive_title'];
        }
        foreach (['view', 'props', 'query', 'data', 'context', 'page'] as $k) {
            if ($k === 'page' && (isset($src[$k]['id']) || isset($src[$k]['slug']))) {
                continue; // an entry, not a wrapper
            }
            if (! empty($src[$k]) && is_array($src[$k])) {
                self::scan($src[$k], $ctx, $depth + 1);
            }
        }
    }

    private static function fromUrl(array &$ctx): void
    {
        if (! function_exists('request')) {
            return;
        }
        $path = trim(request()->path(), '/');
        if ($path === '' || $path === '/') {
            $ctx['is_front'] = true;
            if ($id = Compat::frontPageId()) {
                $ctx['entry'] = Compat::entry($id);
                $ctx['view'] = 'singular';
            } else {
                $ctx['view'] = 'archive';
                $ctx['is_blog'] = true;
                $ctx['archive']['entry_type'] = 'entry';
            }

            return;
        }
        if (request()->query('s') !== null) {
            $ctx['view'] = 'search';

            return;
        }
        // Term, author and date archives by their usual URLs (/category/news, /tag/x, /author/ann, /2026/10).
        $bases = (array) Compat::process('flexibuild:taxonomy_bases', ['category' => 'category', 'categories' => 'category', 'tag' => 'tag', 'tags' => 'tag']);
        if (preg_match('#^([^/]+)/([^/]+)(?:/page/\d+)?$#', $path, $m) && isset($bases[$m[1]])) {
            $ctx['view'] = 'archive';
            $ctx['archive']['taxonomy'] = $bases[$m[1]];
            $ctx['archive']['term'] = $m[2];

            return;
        }
        if (preg_match('#^(author/[^/]+|\d{4}(/\d{2}){0,2})(/page/\d+)?$#', $path)) {
            $ctx['view'] = 'archive';

            return;
        }
        $slug = basename($path);
        foreach (array_keys(Compat::entryTypes()) as $type) {
            foreach (Compat::entries(['type' => $type, 'number' => 5, 'name' => $slug, 'slug' => $slug]) as $e) {
                if ($e['slug'] !== $slug) {
                    continue;
                }
                $p = trim((string) parse_url($e['url'], PHP_URL_PATH), '/');
                if ($p === $path) {
                    $ctx['entry'] = $e;
                    $ctx['view'] = 'singular';

                    return;
                }
            }
        }
    }

    private static function toArray($v)
    {
        if ($v === null) {
            return null;
        }
        if (is_array($v)) {
            return $v;
        }
        if (is_object($v) && method_exists($v, 'toArray')) {
            try {
                return $v->toArray();
            } catch (\Throwable) {
            }
        }

        return is_object($v) ? get_object_vars($v) : null;
    }
}
