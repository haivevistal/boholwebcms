<?php
/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */

namespace FlexiBuild;

/**
 * FlexiBuild styles first. On front-end pages that show FlexiBuild designs, the site's stylesheets (the template's and
 * the combined CMS bundle) are loaded into a CSS cascade layer, `flx-site`. Unlayered styles always beat layered ones,
 * whatever their specificity, so FlexiBuild's own CSS (front-end runtime, Global Styles, each design's CSS) wins over
 * template rules such as `.entry-content a { text-decoration: underline }`. Template-only parts of the page keep their
 * look: inside the layer the stylesheets keep their usual order and specificity.
 *
 * Settings → "Give FlexiBuild styles priority" (option flexibuild_css_priority, on by default);
 * modifier `flexibuild:css_priority` (bool, $html) to switch it per page; `flexibuild:css_priority:skip` (bool, $href)
 * to keep one stylesheet out of the layer.
 */
final class Priority
{
    public const LAYER = 'flx-site';

    public static function register(): void
    {
        Guard::on('cms:init', function () {
            if (! function_exists('app')) {
                return;
            }
            try {
                app('router')->pushMiddlewareToGroup('web', self::class);
            } catch (\Throwable) {
            }
        });
    }

    public static function enabled(): bool
    {
        return (string) Compat::option('flexibuild_css_priority', '1') === '1';
    }

    /** Laravel middleware. */
    public function handle($request, \Closure $next)
    {
        $response = $next($request);
        try {
            if (! self::enabled() || strtoupper($request->method()) !== 'GET' || $request->ajax() || $request->expectsJson()) {
                return $response;
            }
            $path = '/'.ltrim((string) $request->path(), '/');
            if (preg_match('#^/(admin|flexibuild/(edit|canvas|api)|api/|cms-ajax|cms-webhook)#', $path)) {
                return $response;
            }
            if (! $response instanceof \Illuminate\Http\Response || ! str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
                return $response;
            }
            $html = (string) $response->getContent();
            if ($html === '' || ! str_contains($html, 'flx-doc') || str_contains($html, 'data-flx-priority')) {
                return $response;
            }
            if (! Compat::process('flexibuild:css_priority', true, $html)) {
                return $response;
            }
            $out = self::apply($html, Compat::assetUrl('assets/frontend.css'));
            if ($out !== $html) {
                $response->setContent($out);
                $response->headers->remove('Content-Length');
            }
        } catch (\Throwable $e) {
            // never break a page over styling
        }

        return $response;
    }

    /** Move the head's stylesheets into the flx-site layer and load FlexiBuild's runtime CSS unlayered after them. */
    public static function apply(string $html, string $frontendCss): string
    {
        $end = stripos($html, '</head>');
        if ($end === false) {
            return $html;
        }
        $head = substr($html, 0, $end);
        $own = strtok($frontendCss, '?');
        $moved = 0;
        $head = preg_replace_callback('#<link\b[^>]*>#i', function ($m) use ($own, &$moved) {
            $tag = $m[0];
            if (! preg_match('#\brel=["\']?stylesheet\b#i', $tag) || ! preg_match('#\bhref=("([^"]*)"|\'([^\']*)\')#i', $tag, $h)) {
                return $tag;
            }
            $href = html_entity_decode($h[2] !== '' ? $h[2] : ($h[3] ?? ''), ENT_QUOTES);
            if ($href === '' || preg_match('#\bmedia=["\']?(print|speech)#i', $tag) || preg_match('#\bdisabled\b#i', $tag)) {
                return $tag;
            }
            // Fonts and FlexiBuild's own files stay as they are.
            if (str_contains($href, 'fonts.googleapis.com') || str_contains($href, 'fonts.bunny.net') || strtok($href, '?') === $own || str_contains($href, '/flexibuild/assets/')) {
                return $tag;
            }
            if (Compat::process('flexibuild:css_priority:skip', false, $href)) {
                return $tag;
            }
            $media = preg_match('#\bmedia=("([^"]*)"|\'([^\']*)\')#i', $tag, $mm) ? trim($mm[2] !== '' ? $mm[2] : ($mm[3] ?? '')) : '';
            $media = $media !== '' && strtolower($media) !== 'all' ? ' '.$media : '';
            $moved++;

            return '<style data-flx-layered>@import url("'.str_replace(['"', '\\', "\n"], ['%22', '%5C', ''], $href).'") layer('.self::LAYER.')'.$media.';</style>';
        }, $head) ?? $head;
        if (! $moved) {
            return $html;
        }
        // The layer is declared first so its place in the cascade never depends on load order; FlexiBuild's runtime
        // stylesheet (often inside the combined bundle above) is loaded again, unlayered, so it outranks the site.
        $decl = '<style data-flx-priority>@layer '.self::LAYER.';</style>';
        $first = strpos($head, '<style data-flx-layered>');
        $head = substr($head, 0, $first).$decl.substr($head, $first);
        // …placed right after the last moved stylesheet, i.e. before Global Styles and the designs' own CSS, as before.
        $link = '<link rel="stylesheet" href="'.Compat::esc($frontendCss).'" data-flx-unlayered>';
        $at = strrpos($head, '<style data-flx-layered>');
        $close = $at === false ? false : strpos($head, '</style>', $at);
        $head = $close === false ? $head.$link : substr($head, 0, $close + 8).$link.substr($head, $close + 8);

        return $head.substr($html, $end);
    }
}
