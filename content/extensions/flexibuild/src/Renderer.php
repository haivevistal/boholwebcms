<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Server-side rendering. The editor compiles each design to static HTML + CSS; parts that
 * depend on the request (loops, menus, entry content, shortcodes, widget areas, global blocks,
 * display conditions, server-rendered elements) are left as placeholders:
 *
 *     <!--flx:dyn:{nodeId}:{base64 json settings}-->inner template<!--/flx:dyn:{nodeId}-->
 *
 * and `{{ tokens }}` (dynamic data) are resolved here for the current context.
 */

namespace FlexiBuild;

final class Renderer
{
    private const PLACEHOLDER = '/<!--flx:dyn:([A-Za-z0-9_-]+):([A-Za-z0-9+\/=]*)-->(.*?)<!--\/flx:dyn:\1-->/s';
    private const TOKEN = '/\{\{\s*([a-z][a-z0-9_]*(?:\.[A-Za-z0-9_\-]+)*)(?:\s*:\s*([^|}]+?))?(?:\s*\|\s*([^}]*?))?\s*\}\}/';

    private static array $stack = [];
    private static bool $globalPrinted = false;
    private static array $fontsPrinted = [];
    private static array $blockCssPrinted = [];

    /** Render a builder document (entry or template) to HTML for the given context. */
    public static function document(array $doc, array $ctx, array $opts = []): string
    {
        $key = $doc['kind'].':'.$doc['id'];
        if (in_array($key, self::$stack, true) || count(self::$stack) > 8) {
            return '';
        }
        if (! Pro::active() && $doc['kind'] === 'template' && Pro::isProKind((string) $doc['type'])) {
            return ''; // headers, footers, layouts, global blocks and popups need Pro
        }
        self::$stack[] = $key;
        try {
            $html = self::process(Pro::active() ? (string) $doc['html'] : Pro::stripDoc($doc), $ctx);
            if (Compat::option('flexibuild_shortcodes', '1')) {
                $html = Compat::renderShortcodes($html);
            }
            $out = '';
            if (empty($opts['no_assets'])) {
                $out .= self::assets($doc, ! empty($opts['inline_css']));
            }
            $cls = 'flx-doc flx-doc--'.$doc['type'].' flx-doc-'.$doc['kind'].'-'.$doc['id'];
            if (! empty($opts['bleed'])) {
                $cls .= ' flx-doc--bleed'; // break out of the template's content column to the full page width
            }
            $style = '';
            if ($doc['type'] === 'header') {
                $s = (array) $doc['settings'];
                foreach (['sticky', 'overlay', 'shrink', 'hideOnScroll' => 'hide'] as $k => $c) {
                    $key2 = is_int($k) ? $c : $k;
                    if (! empty($s[$key2])) {
                        $cls .= ' flx-header--'.$c;
                    }
                }
                if (! empty($s['stickyBg']) && is_string($s['stickyBg'])) {
                    $style = ' style="--flx-sticky-bg:'.Compat::esc(preg_replace('/[^#a-zA-Z0-9(),.%\s-]/', '', $s['stickyBg'])).'"';
                }
            }
            $tag = $opts['tag'] ?? 'div';
            $out .= '<'.$tag.' class="'.Compat::esc($cls).'" data-flx-doc="'.Compat::esc($key).'"'.$style.'>'.$html.'</'.$tag.'>';

            return (string) Compat::process('flexibuild:render:html', $out, $doc, $ctx);
        } finally {
            array_pop(self::$stack);
        }
    }

    /** CSS, fonts and (once per page) the global stylesheet for a document. */
    public static function assets(array $doc, bool $forceCss = false): string
    {
        $out = '';
        if (! self::$globalPrinted) {
            self::$globalPrinted = true;
            $out .= Frontend::globalHead(false);
        }
        $out .= self::fontsLink((array) $doc['fonts']);
        $css = self::upgradeCss(trim((string) $doc['css']));
        if ($css !== '' && ($forceCss || ! isset(self::$queued[$doc['kind'].'-'.$doc['id']]))) {
            $out .= '<style id="flx-css-'.Compat::esc($doc['kind'].'-'.$doc['id']).'">'.self::safeCss($css).'</style>';
        }

        return $out;
    }

    public static function fontsLink(array $fonts): string
    {
        $url = self::fontsUrl($fonts);

        return $url === '' ? '' : '<link rel="stylesheet" href="'.Compat::esc($url).'">';
    }

    /** Google Fonts stylesheet URL for the fonts not loaded yet ('' when none). Marks them as loaded. */
    public static function fontsUrl(array $fonts): string
    {
        if (! Compat::option('flexibuild_google_fonts', '1')) {
            return '';
        }
        $fonts = array_diff(array_unique(array_filter($fonts, fn ($f) => is_string($f) && preg_match('/^[A-Za-z0-9 ]{2,60}$/', $f))), self::$fontsPrinted, Globals::systemFonts(), Globals::customFamilies());
        if (! $fonts) {
            return '';
        }
        self::$fontsPrinted = array_merge(self::$fontsPrinted, $fonts);
        $families = implode('&', array_map(fn ($f) => 'family='.str_replace(' ', '+', $f).':ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400', $fonts));

        return 'https://fonts.googleapis.com/css2?'.$families.'&display=swap';
    }

    /** Documents whose CSS already went to <head> through Asset::inlineStyle(). */
    private static array $queued = [];

    /**
     * Put a document's CSS and fonts in <head> (Asset::inlineStyle / Asset::style) instead of
     * printing <style> inside <body> — BoholwebCMS pages are valid HTML (no <style> in <body>).
     */
    public static function queueHead(array $doc): void
    {
        $key = $doc['kind'].'-'.$doc['id'];
        if (isset(self::$queued[$key])) {
            return;
        }
        $css = self::upgradeCss(trim((string) $doc['css']));
        if ($css !== '' && ! Compat::inlineStyle('flexibuild-'.$key, self::safeCss($css))) {
            return;
        }
        self::$queued[$key] = true;
        if (($url = self::fontsUrl((array) $doc['fonts'])) !== '') {
            Compat::style('flexibuild-fonts-'.$key, $url);
        }
    }

    public static function markFontsPrinted(array $fonts): void
    {
        self::$fontsPrinted = array_merge(self::$fontsPrinted, $fonts);
    }

    public static function markGlobalPrinted(): void
    {
        self::$globalPrinted = true;
    }

    /**
     * Designs saved before 2.4.5 used single element classes (.flx-n-x), which lost to Global styles
     * such as `.flx-doc h2`. Give them the same priority as new designs (.flx-n-x.flx-n-x).
     */
    public static function upgradeCss(string $css): string
    {
        if ($css === '' || str_starts_with($css, '/*flx:2*/')) {
            return $css;
        }

        return preg_replace('/\.flx-n-([a-z0-9]+)(?![a-z0-9-])/i', '.flx-n-$1.flx-n-$1', $css) ?? $css;
    }

    public static function safeCss(string $css): string
    {
        return str_ireplace(['</style', '<script'], ['<\/style', '&lt;script'], $css);
    }

    /** Resolve placeholders and tokens. */
    public static function process(string $html, array $ctx): string
    {
        if ($html === '') {
            return '';
        }
        $html = preg_replace_callback(self::PLACEHOLDER, function ($m) use ($ctx) {
            $settings = json_decode((string) base64_decode($m[2]), true) ?: [];

            try {
                return self::dynamic((string) ($settings['kind'] ?? ''), $settings, $m[3], $ctx, $m[1]);
            } catch (\Throwable $e) {
                return Compat::can('templates.customize') || Compat::can('settings.manage')
                    ? '<div class="flx-error">FlexiBuild: '.Compat::esc($e->getMessage()).'</div>'
                    : '';
            }
        }, $html) ?? $html;

        $html = self::tokens($html, $ctx);
        if (str_contains($html, 'flx-entry-meta__item')) {
            // Drop meta items whose dynamic value came out empty, and the separators around them.
            $html = preg_replace('#<span class="flx-entry-meta__item">(?:<svg\b[^>]*>(?:(?!</svg>).)*</svg>)?\s*</span>#s', '', $html) ?? $html;
            $sep = '<span class="flx-entry-meta__sep">[^<]*</span>';
            $html = preg_replace('#'.$sep.'(?=\s*(?:'.$sep.'|</div>))#', '', $html) ?? $html;
            $html = preg_replace('#(class="[^"]*\bflx-entry-meta\b[^"]*"[^>]*>)\s*'.$sep.'#', '$1', $html) ?? $html;
        }

        return $html;
    }

    /** Remove placeholders, keeping their static inner HTML (used for the fallback copy in entry content). */
    public static function stripPlaceholders(string $html): string
    {
        $prev = null;
        while ($prev !== $html) {
            $prev = $html;
            $html = preg_replace(self::PLACEHOLDER, '$3', $html) ?? $html;
        }

        return preg_replace(self::TOKEN, '', $html) ?? $html;
    }

    // ------------------------------------------------------------------ dynamic parts

    public static function dynamic(string $kind, array $s, string $inner, array $ctx, string $nodeId): string
    {
        $pre = Compat::process('flexibuild:render:dynamic:before', null, $kind, $s, $inner, $ctx, $nodeId);
        if ($pre !== null) {
            return (string) $pre;
        }
        $html = match ($kind) {
            'cond' => (! Pro::active() || Conditions::elementMatches((array) ($s['conditions'] ?? []), $ctx)) ? self::process($inner, $ctx) : '',
            'loop' => self::loop($s, $inner, $ctx, $nodeId),
            'menu' => self::menu($s),
            'entry_content' => self::entryContent($ctx),
            'shortcode' => Compat::renderShortcodes(self::tokens((string) ($s['code'] ?? ''), $ctx, false)),
            'region' => Compat::renderWidgetArea((string) ($s['name'] ?? 'sidebar')),
            'block' => self::block((int) ($s['id'] ?? 0), $ctx),
            'element' => Elements::render((string) ($s['type'] ?? ''), (array) ($s['content'] ?? []), $s, $ctx, self::process($inner, $ctx)),
            'breadcrumbs' => self::breadcrumbs($s, $ctx),
            'terms' => self::terms($s, $ctx),
            'archive_pagination' => self::archivePagination($ctx),
            'video_embed' => self::videoEmbed($s, $ctx),
            'entry_list' => Loops::entryList($s, $ctx),
            'term_loop' => Pro::active() ? Loops::termLoop($s, $inner, $ctx) : '',
            'repeater' => Pro::active() ? Loops::repeater($s, $inner, $ctx) : '',
            'flex' => Pro::active() ? Loops::flex($s, $inner, $ctx) : '',
            'adjacent' => Pro::active() ? Loops::adjacent($s, $ctx) : '',
            default => self::process($inner, $ctx),
        };

        return (string) Compat::process('flexibuild:render:dynamic:'.$kind, $html, $s, $inner, $ctx, $nodeId);
    }

    private static function loop(array $s, string $inner, array $ctx, string $nodeId): string
    {
        $source = $s['source'] ?? 'query';
        $n = max(1, min(100, (int) ($s['number'] ?? 6)));
        $page = max(1, (int) (function_exists('request') ? request()->query('flxp-'.$nodeId, 1) : 1));
        $items = [];
        $hasMore = false;

        if ($source === 'main') {
            $items = $ctx['entries'] ?? [];
            if (! $items && ($ctx['view'] ?? '') !== 'singular') {
                $items = Compat::entries(['type' => $ctx['archive']['entry_type'] ?? 'entry', 'number' => $n, 'search' => $ctx['search'] ?? '', 's' => $ctx['search'] ?? '']);
            }
        } else {
            $args = [
                'type' => $s['type'] ?? 'entry',
                'number' => $n + 1,
                'offset' => (int) ($s['offset'] ?? 0) + ($page - 1) * $n,
                'orderby' => $s['orderby'] ?? 'date',
                'order' => $s['order'] ?? 'desc',
            ];
            if ($source === 'related' && ! empty($ctx['entry'])) {
                $args['type'] = $ctx['entry']['type'];
                $args['exclude'] = [(int) $ctx['entry']['id']];
            }
            if (! empty($s['exclude_current']) && ! empty($ctx['entry'])) {
                $args['exclude'] = array_merge($args['exclude'] ?? [], [(int) $ctx['entry']['id']]);
            }
            if (! empty($s['ids'])) {
                $args['include'] = array_map('intval', array_filter(explode(',', (string) $s['ids'])));
                $args['orderby'] = $args['orderby'] === 'date' ? 'include' : $args['orderby'];
            }
            if (! empty($s['taxonomy']) && ! empty($s['terms'])) {
                $terms = array_map('trim', explode(',', (string) $s['terms']));
                $args['tax_query'] = [['taxonomy' => $s['taxonomy'], 'field' => 'slug', 'terms' => $terms]];
                $args[$s['taxonomy']] = implode(',', $terms);
                if (in_array($s['taxonomy'], ['category', 'entry_tag', 'tag'], true)) {
                    $args[$s['taxonomy'] === 'category' ? 'category_name' : 'tag'] = implode(',', $terms);
                }
            }
            if (! empty($s['search'])) {
                $args['search'] = $args['s'] = (string) $s['search'];
            }
            $args = (array) Compat::process('flexibuild:loop:query', $args, $s, $ctx, $nodeId);
            $items = Compat::entries($args);
            $hasMore = count($items) > $n;
            $items = array_slice($items, 0, $n);
        }
        $items = (array) Compat::process('flexibuild:loop:items', $items, $s, $ctx, $nodeId);

        if (! $items) {
            $empty = trim((string) ($s['empty'] ?? ''));

            return $empty === '' ? '' : '<div class="flx-loop__empty">'.Compat::esc($empty).'</div>';
        }
        $out = '';
        foreach (array_values($items) as $i => $item) {
            $itemCtx = ['entry' => $item, 'view' => 'singular', 'loop' => ['index' => $i + 1, 'count' => count($items)], 'parent' => $ctx] + $ctx;
            $itemCtx['entry'] = $item;
            $out .= self::process($inner, $itemCtx);
        }
        $html = '<div class="flx-loop__items">'.$out.'</div>';
        if (! empty($s['pagination']) && $source !== 'main' && ($hasMore || $page > 1)) {
            $html .= '<nav class="flx-loop__pagination">';
            $base = function_exists('request') ? request()->url() : '';
            $query = function_exists('request') ? request()->query() : [];
            if ($page > 1) {
                $html .= '<a class="flx-loop__prev" href="'.Compat::esc($base.'?'.http_build_query(['flxp-'.$nodeId => $page - 1] + $query)).'">'.Compat::esc($s['prev_text'] ?? '← Previous').'</a>';
            }
            $html .= '<span class="flx-loop__page">'.$page.'</span>';
            if ($hasMore) {
                $html .= '<a class="flx-loop__next" href="'.Compat::esc($base.'?'.http_build_query(['flxp-'.$nodeId => $page + 1] + $query)).'">'.Compat::esc($s['next_text'] ?? 'Next →').'</a>';
            }
            $html .= '</nav>';
        }

        return $html;
    }

    private static function menu(array $s): string
    {
        $items = Compat::navMenuItems((string) ($s['location'] ?? 'primary'));
        $items = self::markActive($items);
        $items = (array) Compat::process('flexibuild:menu:items', $items, $s);
        if (! $items) {
            return Compat::can('templates.customize')
                ? '<ul class="flx-menu__list"><li class="flx-menu__item"><a class="flx-menu__link" href="#">No menu assigned to “'.Compat::esc((string) ($s['location'] ?? 'primary')).'”</a></li></ul>'
                : '';
        }
        $walk = function (array $items, int $depth) use (&$walk): string {
            $html = '<ul class="'.($depth ? 'flx-menu__sub' : 'flx-menu__list').'">';
            foreach ($items as $it) {
                $has = ! empty($it['children']);
                $cls = 'flx-menu__item'.($has ? ' flx-menu__item--parent' : '').(! empty($it['active']) ? ' is-active' : '').($it['classes'] ? ' '.$it['classes'] : '');
                $html .= '<li class="'.Compat::esc($cls).'"><a class="flx-menu__link" href="'.Compat::escUrl($it['url']).'"'.($it['target'] ? ' target="'.Compat::esc($it['target']).'" rel="noopener"' : '').'>'.Compat::esc($it['title']).'</a>';
                if ($has) {
                    $html .= '<button type="button" class="flx-menu__caret" aria-label="Open submenu" aria-expanded="false"></button>'.$walk($it['children'], $depth + 1);
                }
                $html .= '</li>';
            }

            return $html.'</ul>';
        };

        return $walk($items, 0);
    }

    /**
     * Marks the menu item for the page being viewed as active when the CMS menu
     * data does not say so. An exact path match wins; otherwise the longest item
     * path that the current path sits under (e.g. /journal for /journal/a-post).
     * The home item only matches the home page. Parents of an active item are
     * marked active too.
     */
    private static function markActive(array $items): array
    {
        $norm = function (string $url): ?string {
            $p = parse_url($url);
            if ($p === false) {
                return null;
            }
            if (! empty($p['host']) && function_exists('request') && strcasecmp($p['host'], (string) request()->getHost()) !== 0) {
                return null;
            }
            if (($p['path'] ?? '') === '' && (! empty($p['fragment']) || $url === '#')) {
                return null;
            }

            return '/'.trim(rawurldecode((string) ($p['path'] ?? '/')), '/');
        };
        $current = function_exists('request') ? '/'.trim(rawurldecode((string) request()->path()), '/') : null;
        $current = (string) Compat::process('flexibuild:menu:current_path', $current);
        if ($current === '') {
            return $items;
        }
        $any = false;
        $best = null;
        $bestLen = -1;
        $scan = function (array $list, array $trail) use (&$scan, &$any, &$best, &$bestLen, $norm, $current) {
            foreach ($list as $k => $it) {
                if (! empty($it['active'])) {
                    $any = true;
                }
                $path = $norm((string) ($it['url'] ?? ''));
                if ($path !== null) {
                    $len = $path === $current ? PHP_INT_MAX : (($path !== '/' && str_starts_with($current, $path.'/')) ? strlen($path) : -1);
                    if ($len > $bestLen) {
                        $bestLen = $len;
                        $best = array_merge($trail, [$k]);
                    }
                }
                if (! empty($it['children'])) {
                    $scan($it['children'], array_merge($trail, [$k, 'children']));
                }
            }
        };
        $scan($items, []);
        if ($any || $best === null) {
            return $items;
        }
        $ref = &$items;
        foreach ($best as $i => $key) {
            $ref = &$ref[$key];
            if ($key !== 'children') {
                $ref['active'] = true;
            }
        }
        unset($ref);

        return $items;
    }

    private static function entryContent(array $ctx): string
    {
        $entry = $ctx['entry'] ?? null;
        if (! $entry) {
            return '';
        }
        if (Storage::isBuilderEntry((int) $entry['id']) && ($doc = Storage::load('entry', (int) $entry['id']))) {
            return self::document($doc, $ctx);
        }
        $content = (string) $entry['content'];
        $key = 'entry:'.$entry['id'];
        if (in_array($key, self::$stack, true)) {
            return '';
        }
        self::$stack[] = $key;
        try {
            return (string) Compat::process('entry:content', $content, $entry['raw']);
        } finally {
            array_pop(self::$stack);
        }
    }

    private static function block(int $id, array $ctx): string
    {
        $doc = $id ? Storage::load('template', $id) : null;
        if (! $doc || $doc['status'] !== 'publish') {
            return '';
        }

        return self::document($doc, $ctx);
    }

    private static function breadcrumbs(array $s, array $ctx): string
    {
        $sep = '<span class="flx-breadcrumbs__sep">'.Compat::esc((string) ($s['separator'] ?? '/')).'</span>';
        $crumbs = ['<a href="'.Compat::esc(Compat::homeUrl('/')).'">'.Compat::esc((string) ($s['home'] ?? 'Home')).'</a>'];
        $entry = $ctx['entry'] ?? null;
        if ($entry && empty($ctx['is_front'])) {
            $parents = [];
            $pid = (int) $entry['parent_id'];
            $guard = 0;
            while ($pid && $guard++ < 10 && ($p = Compat::entry($pid))) {
                array_unshift($parents, '<a href="'.Compat::esc($p['url']).'">'.Compat::esc($p['title']).'</a>');
                $pid = (int) $p['parent_id'];
            }
            $crumbs = array_merge($crumbs, $parents, ['<span aria-current="page">'.Compat::esc($entry['title']).'</span>']);
        } elseif (($ctx['view'] ?? '') === 'search') {
            $crumbs[] = '<span>Search: '.Compat::esc($ctx['search']).'</span>';
        } elseif (! empty($ctx['archive']['title'])) {
            $crumbs[] = '<span>'.Compat::esc($ctx['archive']['title']).'</span>';
        } elseif (($ctx['view'] ?? '') === '404') {
            $crumbs[] = '<span>Not found</span>';
        }
        $crumbs = (array) Compat::process('flexibuild:breadcrumbs', $crumbs, $ctx);

        return '<nav class="flx-breadcrumbs__nav" aria-label="Breadcrumb">'.implode($sep, $crumbs).'</nav>';
    }

    private static function terms(array $s, array $ctx): string
    {
        $entry = $ctx['entry'] ?? null;
        if (! $entry) {
            return '';
        }
        $out = [];
        foreach (Compat::termsOf($entry, (string) ($s['taxonomy'] ?? 'category'), ! empty($s['link'])) as $t) {
            $name = Compat::esc($t['name']);
            $out[] = $t['url'] !== '' ? '<a class="flx-terms__term" href="'.Compat::esc($t['url']).'">'.$name.'</a>' : '<span class="flx-terms__term">'.$name.'</span>';
        }

        return implode('<span class="flx-terms__sep">'.Compat::esc((string) ($s['separator'] ?? ', ')).'</span>', $out);
    }

    private static function archivePagination(array $ctx): string
    {
        return (string) Compat::process('flexibuild:archive_pagination', '', $ctx);
    }

    // ------------------------------------------------------------------ tokens

    public static function tokens(string $html, array $ctx, bool $escape = true): string
    {
        if (! str_contains($html, '{{')) {
            return $html;
        }

        return preg_replace_callback(self::TOKEN, function ($m) use ($ctx, $escape) {
            $key = $m[1];
            $arg = isset($m[2]) ? trim($m[2]) : '';
            $fallback = isset($m[3]) ? html_entity_decode(trim($m[3]), ENT_QUOTES, 'UTF-8') : '';
            $encode = $arg === 'url'; // {{token:url}} — the value URL-encoded (e.g. a map address)
            [$value, $raw] = Pro::active() ? self::token($key, $encode ? '' : $arg, $ctx) : [null, false]; // dynamic data is Pro
            if ($encode && $value !== null && $value !== '') {
                return rawurlencode((string) $value);
            }
            if ($value === null || $value === '') {
                $value = $fallback;
                $raw = false;
            }

            return ($raw || ! $escape) ? (string) $value : Compat::esc((string) $value);
        }, $html) ?? $html;
    }

    /** A YouTube / Vimeo embed whose address comes from dynamic data. */
    private static function videoEmbed(array $s, array $ctx): string
    {
        $url = trim(html_entity_decode(self::tokens((string) ($s['url'] ?? ''), $ctx, false)));
        $p = [];
        if (! empty($s['autoplay'])) {
            array_push($p, 'autoplay=1', 'mute=1', 'muted=1');
        }
        if (! empty($s['loop'])) {
            $p[] = 'loop=1';
        }
        if (isset($s['controls']) && ! $s['controls']) {
            $p[] = 'controls=0';
        }
        $src = '';
        if (($s['source'] ?? 'youtube') === 'vimeo') {
            if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
                $src = 'https://player.vimeo.com/video/'.$m[1].'?'.implode('&', $p);
            }
        } elseif (preg_match('~(?:youtu\.be/|v=|embed/|shorts/)([\w-]{6,})~', $url, $m)) {
            if (! empty($s['loop'])) {
                $p[] = 'playlist='.$m[1];
            }
            $src = 'https://www.youtube-nocookie.com/embed/'.$m[1].'?rel=0&'.implode('&', $p);
        }

        return $src === '' ? '' : '<iframe class="flx-video__media" src="'.Compat::esc($src).'" title="Video" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>';
    }

    /** @return array{0: ?string, 1: bool} value and whether it is trusted HTML */
    public static function token(string $key, string $arg, array $ctx): array
    {
        $pre = Compat::process('flexibuild:token', null, $key, $arg, $ctx);
        if ($pre !== null) {
            return is_array($pre) ? [(string) ($pre[0] ?? ''), (bool) ($pre[1] ?? false)] : [(string) $pre, false];
        }
        $parts = explode('.', $key);
        $root = array_shift($parts);
        $sub = $parts[0] ?? '';
        $entry = $ctx['entry'] ?? null;

        switch ($root) {
            case 'site':
                return [match ($sub) {
                    'title', 'name' => Compat::siteInfo('name'),
                    'tagline', 'description' => Compat::siteInfo('description'),
                    'url' => Compat::homeUrl('/'),
                    'logo' => Compat::siteLogo(),
                    default => null,
                }, false];
            case 'entry':
            case 'post':
                if (! $entry) {
                    return [null, false];
                }

                return self::entryToken($entry, $parts, $arg);
            case 'parent':
                $p = $ctx['parent']['entry'] ?? null;

                return $p ? self::entryToken($p, $parts, $arg) : [null, false];
            case 'loop':
                return [isset($ctx['loop'][$sub]) ? (string) $ctx['loop'][$sub] : null, false];
            case 'row':
                return Loops::rowToken($parts, $ctx);
            case 'term':
                return Loops::termToken($parts, $ctx);
            case 'author':
                return Loops::authorToken($parts, $ctx);
            case 'entryfield':
            case 'field':
                return Fields::entryFieldToken($parts, $ctx);
            case 'user':
                $u = Compat::user();

                return [match ($sub) {
                    'id' => (string) $u['id'], 'name', 'display_name' => $u['name'], 'email' => $u['email'],
                    'first_name' => explode(' ', $u['name'])[0] ?? '', default => null,
                }, false];
            case 'date':
                $now = new \DateTimeImmutable('now');

                return [match ($sub) {
                    'year' => $now->format('Y'),
                    'now', '' => Compat::formatDate($now->format('c'), $arg),
                    default => null,
                }, false];
            case 'archive':
                return [match ($sub) {
                    'title' => (string) ($ctx['archive']['title'] ?? (($ctx['view'] ?? '') === 'search' ? 'Search results for “'.$ctx['search'].'”' : (Compat::entryTypes()[$ctx['archive']['entry_type'] ?? ''] ?? ''))),
                    'description' => (string) ($ctx['archive']['description'] ?? ''),
                    default => null,
                }, false];
            case 'search':
                return [(string) ($ctx['search'] ?? ''), false];
            case 'request':
                if ($sub === 'param' && isset($parts[1]) && function_exists('request')) {
                    $v = request()->query($parts[1]);

                    return [is_scalar($v) ? (string) $v : null, false];
                }

                return [null, false];
            case 'option':
                $allowed = (array) Compat::process('flexibuild:setting_tokens', ['site_title', 'site_tagline', 'shop_currency']);

                return [in_array($sub, $allowed, true) ? (string) Compat::option($sub, '') : null, false];
        }

        return [null, false];
    }

    private static function entryToken(array $entry, array $parts, string $arg): array
    {
        $f = $parts[0] ?? 'title';
        switch ($f) {
            case 'id':
                return [(string) $entry['id'], false];
            case 'title':
                return [(string) Compat::process('entry:title', $entry['title'], $entry['raw']), false];
            case 'url':
            case 'permalink':
                return [$entry['url'], false];
            case 'slug':
            case 'type':
            case 'status':
                return [(string) $entry[$f], false];
            case 'excerpt':
                return self::excerptOf($entry, (int) ($arg ?: 30));
            case 'date':
            case 'modified':
                $raw = $entry[$f] ?: $entry['date'];
                if (! $raw) {
                    return ['', false];
                }
                try {
                    return [Compat::formatDate((string) $raw, $arg), false];
                } catch (\Throwable) {
                    return [(string) $raw, false];
                }
            case 'author':
                $name = '';
                if ($entry['author_id'] && class_exists('App\\Models\\User')) {
                    $u = \App\Models\User::query()->find($entry['author_id']);
                    $name = $u ? (string) ($u->display_name ?? $u->name ?? $u->username ?? '') : '';
                }

                return [$name, false];
            case 'featured_image':
            case 'image':
                return [$entry['featured_image'], false];
            case 'content':
                return [(string) Compat::process('entry:content', $entry['content'], $entry['raw']), true];
            case 'meta':
                $k = $parts[1] ?? '';
                if ($k === '' || str_starts_with($k, '_')) {
                    return [null, false];
                }
                $v = Compat::getMeta((int) $entry['id'], $k);

                return [is_scalar($v) ? (string) $v : (is_array($v) ? implode(', ', array_filter($v, 'is_scalar')) : null), false];
            case 'terms':
                return [implode(', ', array_column(Compat::termsOf($entry, $parts[1] ?? 'category'), 'name')), false];
            case 'comment_count':
                return [(string) ($entry['raw']->comment_count ?? $entry['raw']['comment_count'] ?? '0'), false];
        }

        return [null, false];
    }

    /** An entry's excerpt (or the start of its text), cut to a number of words. */
    public static function excerptOf(array $entry, int $words = 30): array
    {
        $ex = trim((string) $entry['excerpt']) ?: trim(html_entity_decode(strip_tags(self::stripPlaceholders(preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', (string) $entry['content']) ?? '')), ENT_QUOTES, 'UTF-8'));
        $ex = trim(preg_replace('/\s+/u', ' ', $ex) ?? $ex);
        $w = $ex === '' ? [] : (preg_split('/\s+/u', $ex) ?: []);

        return [count($w) > $words ? implode(' ', array_slice($w, 0, max(1, $words))).'…' : $ex, false];
    }

    /** Token catalogue shown in the editor's dynamic-data picker. */
    public static function tokenCatalogue(): array
    {
        return (array) Compat::process('flexibuild:tokens', [
            ['group' => 'Entry', 'token' => 'entry.title', 'label' => 'Title'],
            ['group' => 'Entry', 'token' => 'entry.url', 'label' => 'URL'],
            ['group' => 'Entry', 'token' => 'entry.excerpt', 'label' => 'Excerpt'],
            ['group' => 'Entry', 'token' => 'entry.date', 'label' => 'Publish date'],
            ['group' => 'Entry', 'token' => 'entry.modified', 'label' => 'Modified date'],
            ['group' => 'Entry', 'token' => 'entry.author', 'label' => 'Author name'],
            ['group' => 'Entry', 'token' => 'entry.featured_image', 'label' => 'Featured image URL'],
            ['group' => 'Entry', 'token' => 'entry.terms.category', 'label' => 'Categories'],
            ['group' => 'Entry', 'token' => 'entry.meta.KEY', 'label' => 'Other custom field (type its name)…'],
            ['group' => 'Entry', 'token' => 'entry.id', 'label' => 'ID'],
            ['group' => 'Site', 'token' => 'site.title', 'label' => 'Site title'],
            ['group' => 'Site', 'token' => 'site.tagline', 'label' => 'Tagline'],
            ['group' => 'Site', 'token' => 'site.url', 'label' => 'Home URL'],
            ['group' => 'Archive', 'token' => 'archive.title', 'label' => 'Archive title'],
            ['group' => 'Archive', 'token' => 'search', 'label' => 'Search query'],
            ['group' => 'User', 'token' => 'user.name', 'label' => 'Current user name'],
            ['group' => 'User', 'token' => 'user.email', 'label' => 'Current user email'],
            ['group' => 'Date', 'token' => 'date.year', 'label' => 'Current year'],
            ['group' => 'Date', 'token' => 'date.now', 'label' => 'Today'],
            ['group' => 'Loop', 'token' => 'loop.index', 'label' => 'Loop index'],
            ['group' => 'Author', 'token' => 'author.name', 'label' => 'Author name'],
            ['group' => 'Author', 'token' => 'author.bio', 'label' => 'Author bio'],
            ['group' => 'Author', 'token' => 'author.avatar', 'label' => 'Author photo URL'],
            ['group' => 'Author', 'token' => 'author.url', 'label' => 'Author page URL'],
            ['group' => 'Author', 'token' => 'author.website', 'label' => 'Author website'],
            ['group' => 'Term (Term Loop / category page)', 'token' => 'term.name', 'label' => 'Term name'],
            ['group' => 'Term (Term Loop / category page)', 'token' => 'term.url', 'label' => 'Term URL'],
            ['group' => 'Term (Term Loop / category page)', 'token' => 'term.count', 'label' => 'Number of entries'],
            ['group' => 'Term (Term Loop / category page)', 'token' => 'term.description', 'label' => 'Term description'],
            ['group' => 'Term (Term Loop / category page)', 'token' => 'term.image', 'label' => 'Term image URL'],
            ['group' => 'Term (Term Loop / category page)', 'token' => 'term.meta.KEY', 'label' => 'Term field (type its name)…'],
            ['group' => 'Row (Repeater / Flexible Content)', 'token' => 'row.KEY', 'label' => 'Sub field (type its name)…'],
            ['group' => 'Row (Repeater / Flexible Content)', 'token' => 'row.index', 'label' => 'Row number'],
            ['group' => 'Row (Repeater / Flexible Content)', 'token' => 'row.layout', 'label' => 'Layout name'],
            ['group' => 'Request', 'token' => 'request.param.KEY', 'label' => 'URL parameter'],
            ...Guard::run('field tokens', fn () => Fields::tokens(), []),
        ]);
    }

    /** Values for tokens in the editor preview. */
    public static function previewValues(array $ctx): array
    {
        $out = [];
        foreach (self::tokenCatalogue() as $t) {
            if (str_contains($t['token'], 'KEY')) {
                continue;
            }
            [$v] = self::token($t['token'], '', $ctx);
            if ($v !== null) {
                $out[$t['token']] = (string) $v;
            }
        }

        return $out;
    }
}
