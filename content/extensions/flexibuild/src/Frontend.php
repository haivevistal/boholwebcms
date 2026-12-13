<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Front-end integration:
 *  - "Inside template" pages: the builder output replaces the entry content (the_content),
 *    so the active Template keeps its header, footer and sidebar.
 *  - "Canvas" / "Blank" pages, matching Site Layouts, and (optionally) FlexiBuild headers/footers
 *    render a full document of their own, bypassing the active Template.
 *  - Popups and global styles are printed on every page.
 */

namespace FlexiBuild;

final class Frontend
{
    private static array $pending = [];
    private static bool $popupsPrinted = false;
    private static bool $fullPage = false;
    private static bool $inlinedGlobals = false;

    public static function register(): void
    {
        Guard::modify('front:resolve', [Context::class, 'captureResolved'], 999);
        Guard::modify('front:views', [Context::class, 'captureHierarchy'], 999);
        Guard::modify('front:context', [Context::class, 'captureExtra'], 999);
        Guard::modify('front:query', [Context::class, 'captureExtra'], 999);
        Guard::modify('entry:content', [self::class, 'markContent'], 1);
        Guard::modify('entry:content', [self::class, 'renderContent'], 9999);
        Guard::on('front:before_render', [self::class, 'templateRedirect'], 5);
        Guard::on('front:assets', [self::class, 'enqueue']);
        Guard::on('front:head', [self::class, 'printHead']);
        Guard::on('front:footer', [self::class, 'printFooter']);
        Guard::modify('front:props', [self::class, 'popupProps'], 60);
        Guard::modify('front:props', [self::class, 'swapProps'], 61);
    }

    // ------------------------------------------------------------------ content filter (inside-template mode)

    public static function markContent($content, $entry = null)
    {
        if (! is_string($content) || ! str_contains($content, '<!--flexibuild:')) {
            return $content;
        }
        if (! preg_match('/<!--flexibuild:(\d+)-->/', $content, $m)) {
            return $content;
        }
        $id = (int) $m[1];
        if (! Storage::isBuilderEntry($id)) {
            return preg_replace('/<!--flexibuild:\d+-->\s*/', '', $content);
        }
        // Replace everything with a token; the real HTML goes in at the very end of the filter
        // chain so other content filters (autop, sanitizers) never touch builder markup.
        $token = '<!--flx-render:'.$id.':'.count(self::$pending).'-->';
        self::$pending[$token] = $id;

        return $token;
    }

    public static function renderContent($content, $entry = null)
    {
        if (! is_string($content) || ! str_contains($content, '<!--flx-render:')) {
            return $content;
        }

        return preg_replace_callback('/<!--flx-render:(\d+):(\d+)-->/', function ($m) {
            $doc = Storage::load('entry', (int) $m[1]);
            if (! $doc) {
                return '';
            }
            $ctx = Context::current();
            if (empty($ctx['entry']) || (int) $ctx['entry']['id'] !== (int) $doc['id']) {
                $ctx = Context::forEntry($doc['entry']) + $ctx;
                $ctx['entry'] = $doc['entry'];
            }

            $width = $doc['settings']['width'] ?? 'full';

            return Renderer::document($doc, $ctx, ['bleed' => (bool) Compat::process('flexibuild:full_width', $width !== 'contained', $doc)]);
        }, $content);
    }

    // ------------------------------------------------------------------ full page

    public static function templateRedirect($a = null, $b = null): void
    {
        if (self::isAdminRequest()) {
            return;
        }
        $ctx = Context::current(...array_filter([$a, $b], fn ($x) => $x !== null));
        $plan = self::plan($ctx);
        if (! $plan) {
            return;
        }
        if (function_exists('request') && request()->header('X-Inertia')) {
            // Front-end navigation through Inertia: force a full visit so our document loads.
            Compat::respond(response('', 409)->header('X-Inertia-Location', request()->fullUrl()));

            return;
        }
        $html = self::fullDocument($ctx, $plan);
        $status = ($ctx['view'] ?? '') === '404' ? 404 : 200;
        Compat::respond(response($html, $status)->header('Content-Type', 'text/html; charset=UTF-8'));
    }

    /** Decide whether FlexiBuild renders the whole document for this request. */
    public static function plan(array $ctx): ?array
    {
        $entry = $ctx['entry'] ?? null;
        if ($entry && $entry['status'] !== 'publish' && ! Compat::can('entry.edit', $entry['raw'] ?? $entry['id'])) {
            return null;
        }
        $mode = 'template';
        $doc = null;
        if ($entry && ($ctx['view'] ?? '') === 'singular' && Storage::isBuilderEntry((int) $entry['id'])) {
            $doc = Storage::load('entry', (int) $entry['id']);
            $mode = $doc['settings']['mode'] ?? 'template';
        }
        $layout = Conditions::pick('layout', $ctx);
        $header = $mode === 'blank' ? null : Conditions::pick('header', $ctx);
        $footer = $mode === 'blank' ? null : Conditions::pick('footer', $ctx);
        // FlexiBuild draws the whole page for Canvas/Blank pages and Site Layouts. Everywhere else the
        // Template draws the page and FlexiBuild headers/footers are swapped in (see swapParts()).
        $full = in_array($mode, ['canvas', 'blank'], true) || $layout;
        $plan = $full ? compact('mode', 'doc', 'layout', 'header', 'footer') : null;

        return Compat::process('flexibuild:page:plan', $plan, $ctx);
    }

    /**
     * Where FlexiBuild headers (or footers — each has its own setting) replace the Template's own:
     * 'swap'    — on every page (default),
     * 'builder' — only on pages built with FlexiBuild,
     * 'canvas'  — only on Canvas/Blank pages and pages using a Site Layout (FlexiBuild draws those anyway).
     */
    public static function headerScope(string $part = 'header'): string
    {
        $part = $part === 'footer' ? 'footer' : 'header';
        $s = (string) Compat::option('flexibuild_'.$part.'_scope', '');
        if ($s === '' && $part === 'footer') {
            $s = (string) Compat::option('flexibuild_header_scope', ''); // 2.4.6 – 2.4.8: one setting for both
        }
        if ($s === 'everywhere' || ! in_array($s, ['swap', 'builder', 'canvas'], true)) {
            $s = 'swap';
        }

        return (string) Compat::process('flexibuild:'.$part.'_scope', $s);
    }

    /** Does the header/footer setting put a FlexiBuild one on this Template-drawn page? */
    public static function swapAllowed(string $part, array $ctx): bool
    {
        $scope = self::headerScope($part);
        if ($scope === 'swap') {
            return true;
        }
        if ($scope === 'builder') {
            $entry = $ctx['entry'] ?? null;

            return $entry && (($ctx['view'] ?? 'singular') === 'singular' || ! empty($ctx['is_front'])) && Storage::isBuilderEntry((int) $entry['id']);
        }

        return false;
    }

    public static function fullDocument(array $ctx, array $plan): string
    {
        self::$fullPage = true;
        Renderer::markGlobalPrinted();
        $entry = $ctx['entry'] ?? null;

        // Body first (collects fonts), then head.
        $body = '';
        Compat::trigger('flexibuild:page:before', $ctx, $plan);
        if ($plan['header']) {
            $body .= Renderer::document($plan['header'], $ctx, ['tag' => 'header']);
        }
        $main = '';
        if ($plan['layout']) {
            $main = Renderer::document($plan['layout'], $ctx);
        } elseif ($plan['doc']) {
            $main = Renderer::document($plan['doc'], $ctx);
        } else {
            $main = self::fallbackMain($ctx);
        }
        $body .= '<main id="flx-main" class="flx-main">'.$main.'</main>';
        if ($plan['footer']) {
            $body .= Renderer::document($plan['footer'], $ctx, ['tag' => 'footer']);
        }
        $body .= self::popups($ctx);
        $body .= self::editLink($ctx, $plan);
        $body .= self::debugPanel($ctx);
        Compat::trigger('flexibuild:page:after', $ctx, $plan);
        // Valid HTML: move the designs' <style> and font <link> tags from <body> to <head>.
        $moved = '';
        $body = preg_replace_callback('#<style id="flx-css-[^"]*">.*?</style>|<link rel="stylesheet" href="https://fonts\.googleapis\.com/[^"]*">#s', function ($m) use (&$moved) {
            $moved .= $m[0];

            return '';
        }, $body) ?? $body;

        $title = self::documentTitle($ctx);
        $cmsHead = Compat::capture('front:head');
        $cmsFooter = Compat::capture('front:footer');
        $lang = function_exists('app') ? str_replace('_', '-', app()->getLocale()) : 'en';
        $bodyClass = 'flx-page flx-view-'.($ctx['view'] ?? 'unknown').($entry ? ' flx-entry-'.$entry['id'].' flx-type-'.$entry['type'] : '').($ctx['is_front'] ? ' flx-front' : '');
        $bodyClass = (string) Compat::process('flexibuild:page:body_class', $bodyClass, $ctx);

        $head = '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<title>'.Compat::esc($title).'</title>'
            .'<meta name="csrf-token" content="'.Compat::esc(Compat::csrf()).'">';
        $desc = $entry ? trim(Renderer::token('entry.excerpt', '25', $ctx)[0] ?? '') : Compat::siteInfo('description');
        if ($desc !== '') {
            $head .= '<meta name="description" content="'.Compat::esc($desc).'">';
        }
        if ($entry) {
            $head .= '<link rel="canonical" href="'.Compat::esc($entry['url']).'">';
        }
        $head .= $cmsHead;
        $head .= self::globalHead(true).$moved;
        $head = (string) Compat::process('flexibuild:page:head', $head, $ctx);

        $html = '<!doctype html><html lang="'.Compat::esc($lang).'"><head>'.$head.'</head>'
            .'<body class="'.Compat::esc($bodyClass).'">'.$body
            .'<script src="'.Compat::esc(Compat::assetUrl('assets/frontend.js')).'" defer></script>'
            .$cmsFooter.'</body></html>';

        return (string) Compat::process('flexibuild:page:html', $html, $ctx, $plan);
    }

    private static function documentTitle(array $ctx): string
    {
        $site = Compat::siteInfo('name');
        $entry = $ctx['entry'] ?? null;
        $title = match (true) {
            ! empty($ctx['is_front']) => $site.(Compat::siteInfo('description') ? ' – '.Compat::siteInfo('description') : ''),
            $entry !== null => $entry['title'].' – '.$site,
            ($ctx['view'] ?? '') === 'search' => 'Search results for “'.$ctx['search'].'” – '.$site,
            ($ctx['view'] ?? '') === '404' => 'Page not found – '.$site,
            ! empty($ctx['archive']['title']) => $ctx['archive']['title'].' – '.$site,
            default => $site,
        };

        return (string) Compat::process('front:title', $title);
    }

    private static function fallbackMain(array $ctx): string
    {
        $entry = $ctx['entry'] ?? null;
        $out = '<div class="flx-fallback flx-container">';
        if ($entry && ($ctx['view'] ?? '') === 'singular') {
            $out .= '<h1 class="flx-fallback__title">'.Compat::esc($entry['title']).'</h1>';
            $out .= '<div class="flx-fallback__content">'.Compat::process('entry:content', $entry['content'], $entry['raw']).'</div>';
        } elseif (($ctx['view'] ?? '') === '404') {
            $out .= '<h1>Page not found</h1><p>Sorry, we couldn’t find that page.</p>';
        } else {
            $out .= '<h1 class="flx-fallback__title">'.Compat::esc(Renderer::token('archive.title', '', $ctx)[0] ?? '').'</h1>';
            foreach ($ctx['entries'] ?? [] as $e) {
                $out .= '<article class="flx-fallback__item"><h2><a href="'.Compat::esc($e['url']).'">'.Compat::esc($e['title']).'</a></h2><p>'
                    .Compat::esc(Renderer::token('entry.excerpt', '', ['entry' => $e])[0] ?? '').'</p></article>';
            }
        }

        return $out.'</div>';
    }

    private static function editLink(array $ctx, array $plan): string
    {
        if (! Compat::loggedIn() || ! Compat::can('html.unfiltered')) {
            return '';
        }
        $links = [];
        if ($plan['doc']) {
            $links[] = ['Edit page', Editor::url('entry', (int) $plan['doc']['id'])];
        }
        foreach (['layout' => 'Edit layout', 'header' => 'Edit header', 'footer' => 'Edit footer'] as $k => $label) {
            if (! empty($plan[$k])) {
                $links[] = [$label, Editor::url('template', (int) $plan[$k]['id'])];
            }
        }
        if (! $links) {
            return '';
        }
        $html = '<div class="flx-adminbar" data-flx-adminbar><button type="button" class="flx-adminbar__toggle" aria-label="FlexiBuild">F</button><div class="flx-adminbar__menu">';
        foreach ($links as [$label, $url]) {
            $html .= '<a href="'.Compat::esc($url).'">'.Compat::esc($label).'</a>';
        }

        return $html.'</div></div>';
    }

    // ------------------------------------------------------------------ popups

    public static function popups(array $ctx): string
    {
        if (self::$popupsPrinted) {
            return '';
        }
        self::$popupsPrinted = true;

        return self::popupsHtml($ctx);
    }

    /**
     * ?flx_debug=1 (people who can edit FlexiBuild templates): what FlexiBuild sees on this page and which
     * header / footer / site layout / popups match — to find out why a template does or doesn't apply.
     */
    public static function debugPanel(array $ctx): string
    {
        if (! function_exists('request') || ! request()->query('flx_debug') || ! (Compat::can('templates.customize') || Compat::can('settings.manage'))) {
            return '';
        }
        $a = $ctx['archive'] ?? [];
        $rows = [
            'Page type' => (string) ($ctx['view'] ?? '?').(! empty($ctx['is_front']) ? ' (front page)' : ''),
            'Entry' => ! empty($ctx['entry']) ? '#'.$ctx['entry']['id'].' '.$ctx['entry']['type'].' “'.$ctx['entry']['title'].'”' : '—',
            'Archive' => $a ? trim(($a['taxonomy'] ?? '').':'.($a['term'] ?? '').' '.($a['entry_type'] ?? ''), ': ') : '—',
            'Template views' => implode(', ', Context::hierarchy()) ?: '—',
        ];
        foreach (['layout' => 'Site layout', 'header' => 'Header', 'footer' => 'Footer'] as $kind => $label) {
            $all = [];
            foreach (Cache::published($kind) as $doc) {
                $all[] = $doc['title'].' #'.$doc['id'].': '.(Conditions::templateMatches((array) $doc['conditions'], $ctx) ? 'matches' : 'no match');
            }
            $pick = Conditions::pick($kind, $ctx);
            $rows[$label] = ($pick ? 'uses “'.$pick['title'].'”' : 'none').($all ? ' — '.implode('; ', $all) : '');
            if ($kind !== 'layout') {
                $rows[$label] .= ' · setting: '.self::headerScope($kind);
            }
        }
        $rows['Popups'] = implode(', ', array_map(fn ($d) => $d['title'], Conditions::all('popup', $ctx))) ?: '—';
        $html = '<div style="position:fixed;right:12px;bottom:12px;z-index:100001;max-width:520px;background:#111827;color:#e5e7eb;font:12px/1.5 ui-monospace,monospace;padding:12px 14px;border-radius:10px;box-shadow:0 10px 30px rgba(0,0,0,.4)"><b style="color:#a78bfa">FlexiBuild debug</b><table style="border-collapse:collapse;margin-top:6px">';
        foreach ($rows as $k => $v) {
            $html .= '<tr><td style="padding:2px 10px 2px 0;color:#9ca3af;vertical-align:top;white-space:nowrap">'.Compat::esc($k).'</td><td style="padding:2px 0">'.Compat::esc($v).'</td></tr>';
        }

        return $html.'</table></div>';
    }

    /** Popups for this page: the published ones whose conditions match, plus ?flx_popup={id} for editors (preview). */
    public static function popupDocs(array $ctx): array
    {
        $docs = Conditions::all('popup', $ctx);
        $preview = function_exists('request') ? (int) request()->query('flx_popup', 0) : 0;
        if ($preview && ! in_array($preview, array_column($docs, 'id'), true) && Editor::canEdit('template', $preview)) {
            $doc = Storage::load('template', $preview);
            if ($doc && $doc['type'] === 'popup' && (Pro::active() || ! Pro::isProKind('popup'))) {
                $docs[] = $doc;
            }
        }

        return $docs;
    }

    /** Popup markup. $inlineCss: include each popup's CSS (Inertia visits, where <head> isn't sent again). */
    public static function popupsHtml(array $ctx, bool $inlineCss = false): string
    {
        $out = '';
        foreach (self::popupDocs($ctx) as $doc) {
            $s = (array) $doc['settings'];
            $cfg = [
                'id' => $doc['id'],
                'trigger' => $s['trigger'] ?? 'load',
                'delay' => (float) ($s['delay'] ?? 0),
                'scroll' => (int) ($s['scroll'] ?? 50),
                'selector' => (string) ($s['selector'] ?? ''),
                'inactivity' => (int) ($s['inactivity'] ?? 30),
                'frequency' => $s['frequency'] ?? 'session',
                'days' => (int) ($s['days'] ?? 7),
                'overlayClose' => ($s['overlayClose'] ?? true) !== false,
                'escClose' => ($s['escClose'] ?? true) !== false,
                'animation' => $s['animation'] ?? 'fade',
            ];
            $pos = preg_replace('/[^a-z-]/', '', (string) ($s['position'] ?? 'center'));
            $style = '--flx-popup-width:'.preg_replace('/[^0-9a-z%.]/i', '', (string) ($s['width'] ?? '560px')).';'
                .'--flx-popup-overlay:'.preg_replace('/[^0-9a-z#(),.% -]/i', '', (string) ($s['overlay'] ?? 'rgba(15,23,42,.6)')).';';
            $out .= '<div class="flx-popup flx-popup--'.$pos.' flx-popup--anim-'.Compat::esc((string) $cfg['animation']).'" id="flx-popup-'.$doc['id'].'" role="dialog" aria-modal="true" hidden data-flx-popup="'.Compat::esc(json_encode($cfg)).'" style="'.Compat::esc($style).'">'
                .'<div class="flx-popup__overlay" data-flx-popup-close-overlay></div>'
                .'<div class="flx-popup__box">'.(($s['closeButton'] ?? true) !== false ? '<button type="button" class="flx-popup__close" data-flx-popup-close aria-label="Close">×</button>' : '')
                .Renderer::document($doc, $ctx, $inlineCss ? ['inline_css' => true] : []).'</div></div>';
        }

        return $out;
    }

    /** front:props — popups for the page an Inertia visit lands on (the footer isn't sent again). */
    public static function popupProps($props)
    {
        if (! is_array($props) || self::isAdminRequest()) {
            return $props;
        }
        $props['flexibuild_popups'] = self::popupsHtml(Context::current(), true);

        return $props;
    }

    // ------------------------------------------------------------------ assets

    public static function enqueue(): void
    {
        Compat::style('flexibuild', Compat::assetUrl('assets/frontend.css'));
        Compat::script('flexibuild', Compat::assetUrl('assets/frontend.js'));
        if (($css = Globals::css()) !== '') {
            self::$inlinedGlobals = Compat::inlineStyle('flexibuild', $css);
        }
        if (self::isAdminRequest() || ! Compat::sdk('Asset')) {
            return;
        }
        // Styles of the designs on this page go to <head> (no <style> inside <body>).
        Guard::run('head styles', function () {
            $ctx = Context::current();
            $id = (int) ($ctx['entry']['id'] ?? 0);
            if ($id && Storage::isBuilderEntry($id) && ($doc = Storage::load('entry', $id))) {
                Renderer::queueHead($doc);
            }
            foreach (Conditions::all('popup', $ctx) as $doc) {
                Renderer::queueHead($doc);
            }
            if (! self::plan($ctx)) {
                foreach (['header', 'footer'] as $part) {
                    if (self::swapAllowed($part, $ctx) && ($doc = Conditions::pick($part, $ctx))) {
                        Renderer::queueHead($doc);
                    }
                }
            }
        });
    }

    /** Global head assets: frontend.css, global CSS, global fonts. */
    public static function globalHead(bool $full): string
    {
        $out = '';
        if ($full || ! Compat::sdk('Asset')) {
            $out .= '<link rel="stylesheet" href="'.Compat::esc(Compat::assetUrl('assets/frontend.css')).'">';
        }
        $fonts = Globals::fonts();
        $out .= Renderer::fontsLink($fonts);
        $css = Globals::css();
        if ($css !== '' && ($full || ! self::$inlinedGlobals)) {
            $out .= '<style id="flx-global-css">'.Renderer::safeCss($css).'</style>';
        }

        return $out;
    }

    public static function printHead(): void
    {
        if (self::$fullPage || self::isAdminRequest()) {
            return;
        }
        echo Renderer::fontsLink(Globals::fonts());
    }

    public static function printFooter(): void
    {
        if (self::$fullPage || self::isAdminRequest()) {
            return;
        }
        $ctx = Context::current();
        echo self::popups($ctx);
        echo self::debugPanel($ctx);
        $swap = self::swapParts($ctx);
        foreach ($swap as $part => $html) {
            if ($html !== null) {
                echo '<template id="flx-swap-'.$part.'">'.$html.'</template>';
            }
        }
        if ($swap) {
            echo '<script>window.FLX_SWAP='.json_encode(self::swapSelectors(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES).';</script>';
        }
    }

    /**
     * Swap mode, on a page the Template draws: the FlexiBuild header/footer that match it, rendered.
     * frontend.js puts them in place of the Template's own. Returns [] when nothing is swapped.
     */
    public static function swapParts(array $ctx, bool $inlineCss = false): array
    {
        $out = [];
        foreach (['header', 'footer'] as $part) {
            $doc = self::swapAllowed($part, $ctx) ? Conditions::pick($part, $ctx) : null;
            $out[$part] = $doc ? Renderer::document($doc, $ctx, ['tag' => $part] + ($inlineCss ? ['inline_css' => true] : [])) : null;
        }

        return array_filter($out, fn ($h) => $h !== null) ? $out : [];
    }

    /** CSS selectors for the Template's own header and footer (Settings → Headers & footers). */
    public static function swapSelectors(): array
    {
        return (array) Compat::process('flexibuild:swap_selectors', [
            'header' => trim((string) Compat::option('flexibuild_swap_header', '')),
            'footer' => trim((string) Compat::option('flexibuild_swap_footer', '')),
        ]);
    }

    /** front:props — header/footer for the page an Inertia visit lands on. */
    public static function swapProps($props)
    {
        if (! is_array($props) || self::isAdminRequest()) {
            return $props;
        }
        $parts = self::swapParts(Context::current(), true);
        $props['flexibuild_swap'] = $parts ? ['parts' => $parts, 'selectors' => self::swapSelectors()] : null;

        return $props;
    }

    public static function isAdminRequest(): bool
    {
        if (! function_exists('request')) {
            return false;
        }
        $p = trim(request()->path(), '/');

        return $p === 'admin' || str_starts_with($p, 'admin/') || str_starts_with($p, 'flexibuild/') || str_starts_with($p, 'install');
    }
}
