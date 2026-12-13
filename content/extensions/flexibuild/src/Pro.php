<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Free and Pro. FlexiBuild Free has the elements and features other builders give away
 * (layout, basic, media and interactive elements, global styles, page modes, revisions,
 * saved sections). A FlexiBuild Pro license key — held by the small "FlexiBuild Pro" extension
 * sold on the Marketplace (Extensions → FlexiBuild Pro → License), checked with the CMS's
 * License::valid() — unlocks the rest: the theme builder (headers, footers,
 * site layouts), global blocks, popups, forms, dynamic data, display conditions, the
 * dynamic/site elements and custom fonts.
 *
 * Without a valid key, Pro features stop entirely: Pro elements are removed from pages,
 * Pro templates are not applied, tokens show their fallback, forms don't accept submissions.
 */

namespace FlexiBuild;

final class Pro
{
    /** Elements in FlexiBuild Free (the core layout, content, media and interactive elements). */
    public const FREE_ELEMENTS = [
        'section', 'div', 'columns', 'column', 'spacer', 'divider',
        'heading', 'text', 'button', 'button-group', 'image', 'icon', 'icon-box', 'icon-list',
        'social-icons', 'star-rating', 'alert', 'testimonial',
        'video', 'gallery', 'map', 'image-slider', 'entry-list',
        'tabs', 'accordion', 'counter', 'progress',
        'code', 'shortcode', 'widget-area',
    ];

    /** Elements that need FlexiBuild Pro. */
    public const PRO_ELEMENTS = [
        'pricing', 'slider', 'adv-slider', 'countdown', 'form',
        'menu', 'site-logo', 'search-form', 'global-block',
        'entry-title', 'entry-content', 'featured-image', 'entry-excerpt', 'entry-meta', 'entry-terms',
        'archive-title', 'breadcrumbs', 'entry-loop',
        'term-loop', 'repeater-loop', 'flex-content', 'flex-layout', 'author-box', 'adjacent-entries',
    ];

    /** Template kinds that need Pro (Saved Sections stay free). */
    public const PRO_KINDS = ['header', 'footer', 'layout', 'block', 'popup'];

    /** What Pro adds — shown on upgrade screens. */
    public const FEATURES = [
        'Theme builder: Headers, Footers and Site Layouts with display conditions',
        'Popups with triggers and frequency limits',
        'Forms with email notifications, storage and CSV export',
        'Global Blocks — edit once, update everywhere',
        'Dynamic data ({{tokens}}) and loop builders: Entry Loop, Term Loop, Repeater Field, Flexible Content',
        'Entry Title/Content/Meta, Author Box, Adjacent Entries, Breadcrumbs',
        'Element display conditions',
        'Advanced Slider (fade, zoom, flip and Ken Burns effects, video backgrounds, animated text, thumbnails, progress bar)',
        'Menu, Site Logo, Search Form, Slider / Carousel, Pricing Table and Countdown elements',
        'Custom font uploads',
    ];

    private static ?bool $active = null;

    /** Is a valid FlexiBuild Pro license active on this site? */
    public static function active(): bool
    {
        if (self::$active !== null) {
            return self::$active;
        }
        $valid = false;
        try {
            $c = Compat::sdk('License');
            if ($c && method_exists($c, 'valid')) {
                foreach (self::slugs() as $slug) {
                    if ($c::valid($slug)) {
                        $valid = true;
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            Guard::report($e, 'license check');
        }

        return self::$active = (bool) Compat::process('flexibuild:pro', $valid);
    }

    /** Forget the cached answer (after a license change). */
    public static function reset(): void
    {
        self::$active = null;
    }

    /** Package slugs whose license key unlocks Pro (the FlexiBuild Pro key add-on first). */
    public static function slugs(): array
    {
        $s = Compat::process('flexibuild:license_slug', ['flexibuild-pro', 'flexibuild']);

        return array_values(array_filter(array_map('strval', (array) $s)));
    }

    public static function proElements(): array
    {
        return array_values((array) Compat::process('flexibuild:pro_elements', self::PRO_ELEMENTS));
    }

    public static function isProElement(string $type): bool
    {
        return in_array($type, self::proElements(), true);
    }

    public static function isProKind(string $kind): bool
    {
        return in_array($kind, (array) Compat::process('flexibuild:pro_kinds', self::PRO_KINDS), true);
    }

    /** Where to buy Pro. */
    public static function buyUrl(): string
    {
        return (string) Compat::process('flexibuild:pro_url', 'https://boholwebcms.com/marketplace/extensions/flexibuild-pro');
    }

    /**
     * Where the license key is entered: the core's Extensions screen (/admin/extensions), where "Add New Extension →
     * I have a license key" installs FlexiBuild Pro and each extension's License window manages its key.
     * (Panel::pageUrl() is only for pages extensions register, so it pointed at a page that doesn't exist.)
     */
    public static function licenseUrl(): string
    {
        return (string) Compat::process('flexibuild:license_url', Compat::url('/admin/extensions'));
    }

    // ------------------------------------------------------------------ front end

    /** IDs of the outermost Pro nodes in a tree. */
    public static function proNodeIds(array $nodes): array
    {
        $ids = [];
        foreach ($nodes as $n) {
            if (! is_array($n)) {
                continue;
            }
            if (self::isProElement((string) ($n['type'] ?? ''))) {
                $ids[] = (string) ($n['id'] ?? '');
                continue;
            }
            if (! empty($n['children']) && is_array($n['children'])) {
                array_push($ids, ...self::proNodeIds($n['children']));
            }
        }

        return array_values(array_filter($ids, fn ($id) => preg_match('/^[a-z0-9]{1,40}$/i', $id)));
    }

    /** Remove the Pro elements of a document from its compiled HTML (free mode). */
    public static function stripDoc(array $doc): string
    {
        $html = (string) $doc['html'];
        foreach (self::proNodeIds((array) ($doc['data'] ?? [])) as $id) {
            $html = self::removeElement($html, 'flx-n-'.$id);
        }

        return $html;
    }

    /** Remove the element whose class list has $class, with everything inside it. */
    public static function removeElement(string $html, string $class): string
    {
        $re = '/<([a-z][a-z0-9-]*)\b[^>]*\bclass="[^"]*(?<![\w-])'.preg_quote($class, '/').'(?=[\s"])[^"]*"[^>]*>/i';
        $guard = 0;
        while ($guard++ < 50 && preg_match($re, $html, $m, PREG_OFFSET_CAPTURE)) {
            $tag = strtolower($m[1][0]);
            $start = $m[0][1];
            $pos = $start + strlen($m[0][0]);
            $void = in_array($tag, ['img', 'input', 'br', 'hr', 'source', 'meta', 'link'], true) || str_ends_with($m[0][0], '/>');
            if ($void) {
                $html = substr($html, 0, $start).substr($html, $pos);
                continue;
            }
            $depth = 1;
            $scan = '/<(\/?)'.preg_quote($tag, '/').'\b[^>]*>/i';
            while ($depth > 0 && preg_match($scan, $html, $t, PREG_OFFSET_CAPTURE, $pos)) {
                $depth += $t[1][0] === '/' ? -1 : 1;
                $pos = $t[0][1] + strlen($t[0][0]);
            }
            if ($depth > 0) {
                break; // malformed: leave the rest alone
            }
            $html = substr($html, 0, $start).substr($html, $pos);
        }

        return $html;
    }

    /** Uploaded-font @font-face rules are a Pro feature. */
    public static function stripCustomFonts(string $css): string
    {
        return preg_replace('/@font-face\s*\{[^}]*\/flexibuild\/fonts\/[^}]*\}/i', '', $css) ?? $css;
    }

    // ------------------------------------------------------------------ admin

    /** Upgrade screen shown instead of a Pro admin screen. */
    public static function upsell(string $feature): string
    {
        $items = '';
        foreach (self::FEATURES as $f) {
            $items .= '<li>'.Compat::esc($f).'</li>';
        }

        return '<div class="pm-card flx-card flx-upsell"><span class="flx-badge pro">PRO</span>'
            .'<h2>'.Compat::esc($feature).' '.(str_ends_with($feature, 's') ? 'are' : 'is').' part of FlexiBuild Pro</h2>'
            .'<p class="pm-help flx-help">Enter your FlexiBuild Pro license key to unlock everything:</p><ul>'.$items.'</ul>'
            .'<div class="flx-inline" style="justify-content:center">'
            .'<a class="pm-btn pm-btn-primary flx-btn flx-btn--primary" href="'.Compat::esc(self::buyUrl()).'" target="_blank" rel="noopener">Get FlexiBuild Pro</a>'
            .'<a class="pm-btn flx-btn" href="'.Compat::esc(self::licenseUrl()).'">I have a license key</a></div></div>';
    }

    /** Data for the editor. */
    public static function editorConfig(): array
    {
        return [
            'active' => self::active(),
            'elements' => self::proElements(),
            'kinds' => array_values((array) Compat::process('flexibuild:pro_kinds', self::PRO_KINDS)),
            'features' => self::FEATURES,
            'buyUrl' => self::buyUrl(),
            'licenseUrl' => self::licenseUrl(),
        ];
    }
}
