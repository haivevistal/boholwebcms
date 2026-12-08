<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Extensions;

use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Templates (site designs) live in content/templates/{slug} and are described
 * by template.json:
 *
 * {
 *   "name": "Aurora", "version": "1.0.0", "author": "…", "description": "…",
 *   "screenshot": "screenshot.png",
 *   "script": "dist/template.js",       // prebuilt React bundle (see template-kit/)
 *   "style": "dist/template.css",
 *   "parent": null,                     // child templates: slug of the parent template
 *   "page_layouts": {"full-width": "Full Width"},
 *   "regions": {"sidebar": "Sidebar", "footer": "Footer"},
 *   "menus": {"primary": "Primary Menu"},
 *   "customizer": [ {"id": "colors", "title": "Colors", "controls": [
 *        {"id": "accent_color", "label": "Accent colour", "type": "color", "default": "#4f46e5"} ]} ]
 * }
 *
 * functions.php (optional) is loaded on every request while the template is
 * active, so templates can add hooks & shortcodes.
 */
class TemplateManager
{
    protected ?array $cache = null;

    protected bool $functionsLoaded = false;

    public function __construct(protected string $path) {}

    public function path(string $append = ''): string
    {
        return rtrim($this->path, '/').($append !== '' ? '/'.ltrim($append, '/') : '');
    }

    public function all(bool $fresh = false): array
    {
        if ($this->cache !== null && ! $fresh) {
            return $this->cache;
        }

        $templates = [];
        foreach (is_dir($this->path) ? scandir($this->path) : [] as $entry) {
            if ($entry[0] === '.' || ! is_dir($this->path($entry))) {
                continue;
            }
            if ($template = $this->read($entry)) {
                $templates[$entry] = $template;
            }
        }

        uasort($templates, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $this->cache = $templates;
    }

    public function get(string $slug): ?array
    {
        return $this->all()[$slug] ?? null;
    }

    public function activeSlug(): string
    {
        $slug = (string) Setting::get('active_template', config('cms.default_template'));

        return $this->get($slug) ? $slug : (array_key_first($this->all()) ?? $slug);
    }

    public function active(): ?array
    {
        return $this->get($this->activeSlug());
    }

    /**
     * Active template + parent chain, parent first.
     *
     * @return array<int, array>
     */
    public function stack(?string $slug = null): array
    {
        $stack = [];
        $template = $this->get($slug ?? $this->activeSlug());
        $guard = 0;
        while ($template && $guard++ < 5) {
            array_unshift($stack, $template);
            $template = $template['parent'] ? $this->get($template['parent']) : null;
        }

        return $stack;
    }

    public function switch(string $slug): void
    {
        $template = $this->get($slug) ?? throw new RuntimeException('Template not found.');
        if (BundledPackages::isLegacy($template)) {
            throw new RuntimeException(BundledPackages::legacyMessage($template, 'template'));
        }
        if ($template['parent'] && ! $this->get($template['parent'])) {
            throw new RuntimeException("This child template requires the parent template \"{$template['parent']}\".");
        }
        // template.json "cms", "php" and "dependencies" (extensions the template needs, e.g. a shop).
        if ($problems = Requirements::blocking($this->requirementProblems($slug))) {
            throw new RequirementsException(Requirements::messages($problems), $problems);
        }

        // Every PHP file of the template (and its parent) must at least parse.
        foreach ($this->stack($slug) as $t) {
            if ($syntax = Recovery::syntaxError($t['dir'])) {
                throw new RuntimeException("{$t['name']} could not be activated: {$syntax}");
            }
        }

        $old = $this->activeSlug();
        Setting::set('template_error', null);
        Hook::trigger('template:switched', $slug, $old);
        Setting::set('active_template', $slug);
        Setting::set('template_switched', $old);
    }

    /** What stops this template (and its parent) from being activated on this site. @return list<array> */
    public function requirementProblems(string $slug): array
    {
        $problems = [];
        $extensions = app(ExtensionManager::class)->bySlug();
        foreach ($this->stack($slug) as $t) {
            if (! empty($t['manifest'])) {
                array_push($problems, ...Requirements::check($t['manifest'], $extensions, Site::version(), PHP_VERSION, 'activate'));
            }
        }

        return $problems;
    }

    /**
     * Load functions.php of the active template (and its parent).
     */
    public function loadFunctions(): void
    {
        if ($this->functionsLoaded) {
            return;
        }
        $this->functionsLoaded = true;

        // Child template functions run before the parent's.
        $bundled = app(BundledPackages::class);
        foreach (array_reverse($this->stack()) as $template) {
            // Official templates are brought up to date from resources/bundled;
            // templates made for an older major version are not loaded.
            $bundled->ensureCurrent('template', $template['slug']);
            $template = $this->get($template['slug']) ?? $template;
            if (BundledPackages::isLegacy($template)) {
                Setting::set('template_error', BundledPackages::legacyMessage($template, 'template'));

                continue;
            }
            $file = $template['dir'].'/functions.php';
            if (! is_file($file)) {
                continue;
            }
            try {
                Recovery::begin('boot', 'template', $template['slug']);
                (static function ($__file) {
                    require_once $__file;
                })($file);
                Recovery::end();
            } catch (Throwable $e) {
                Recovery::end();
                Log::error("Template {$template['slug']} functions.php failed: {$e->getMessage()}", ['exception' => $e]);
                // It would fail on every page: switch to another template (when there is one) and say why.
                if (! Recovery::apply(['type' => 'template', 'key' => $template['slug']], Recovery::describe($e), true, 'boot')) {
                    Setting::set('template_error', "{$template['name']}: ".RenamedApis::explain($e->getMessage())." ({$e->getFile()}:{$e->getLine()})");
                }
            }
        }

        if (Setting::get('template_switched')) {
            Hook::trigger('template:first_load', Setting::get('template_switched'));
            Setting::set('template_switched', null);
        }
    }

    public function delete(string $slug): void
    {
        if (config('cms.disallow_file_mods')) {
            throw new RuntimeException('Template installation and deletion is disabled (CMS_DISALLOW_FILE_MODS).');
        }
        $template = $this->get($slug) ?? throw new RuntimeException('Template not found.');
        if ($slug === $this->activeSlug()) {
            throw new RuntimeException('You cannot delete the active template.');
        }
        foreach ($this->all() as $other) {
            if ($other['parent'] === $slug && $other['slug'] === $this->activeSlug()) {
                throw new RuntimeException('This template is the parent of the active template.');
            }
        }

        Hook::trigger('template:deleting', $slug);
        File::deleteDirectory($template['dir']);
        Setting::forget('template_settings_'.$slug);
        $this->cache = null;
        Hook::trigger('template:deleted', $slug);
    }

    public function installZip(string $zipPath, bool $overwrite = false): string
    {
        if (config('cms.disallow_file_mods')) {
            throw new RuntimeException('Template installation is disabled (CMS_DISALLOW_FILE_MODS).');
        }

        $slug = app(ZipInstaller::class)->install($zipPath, $this->path, function (string $dir) {
            $manifest = static::manifestFile($dir);
            if (! $manifest) {
                return false;
            }
            $data = json_decode((string) file_get_contents($manifest), true);
            if (! is_array($data) || empty($data['name'])) {
                return false;
            }
            // CMS and PHP must fit before installing; missing extensions only stop activation.
            $m = Manifest::normalize($data, \Illuminate\Support\Str::slug(basename($dir)));
            $problems = array_values(array_filter(Requirements::check($m, app(ExtensionManager::class)->bySlug(), Site::version(), PHP_VERSION, 'install'),
                fn ($p) => in_array($p['code'], ['cms', 'php'], true)));
            if ($problems) {
                throw new RequirementsException(Requirements::messages($problems), $problems, $m);
            }

            return true;
        }, $overwrite);

        $this->cache = null;
        Hook::trigger('template:installed', $slug);

        return $slug;
    }

    /* ---------------------------------------------------------------------
     | Template settings (Customizer values)
     * ------------------------------------------------------------------- */

    public function settings(?string $slug = null): array
    {
        $slug ??= $this->activeSlug();
        $defaults = [];
        foreach ($this->stack($slug) as $template) {
            foreach ($template['customizer'] as $section) {
                foreach ($section['controls'] ?? [] as $control) {
                    if (($control['store'] ?? 'template') === 'template' && isset($control['id'])) {
                        $defaults[$control['id']] = $control['default'] ?? null;
                    }
                }
            }
        }

        $saved = (array) Setting::get('template_settings_'.$slug, []);

        return Hook::process('template:settings', array_merge($defaults, $saved), $slug);
    }

    public function setting(string $name, mixed $default = null): mixed
    {
        $values = $this->settings();

        return Hook::process("template:setting:{$name}", $values[$name] ?? $default);
    }

    public function saveSetting(string $name, mixed $value): void
    {
        $slug = $this->activeSlug();
        $values = (array) Setting::get('template_settings_'.$slug, []);
        $values[$name] = $value;
        Setting::set('template_settings_'.$slug, $values);
    }

    public function forgetSetting(string $name): void
    {
        $slug = $this->activeSlug();
        $values = (array) Setting::get('template_settings_'.$slug, []);
        unset($values[$name]);
        Setting::set('template_settings_'.$slug, $values);
    }

    /* ---------------------------------------------------------------------
     | Layout widths (Site Designer → Layout)
     * ------------------------------------------------------------------- */

    public const LAYOUT_DEFAULTS = ['width' => 1200, 'header' => 'contained', 'footer' => 'contained', 'content' => 'contained', 'content_width' => 820];

    /**
     * The layout defaults of the active template, or null when it doesn't support the layout settings.
     * A template opts in with "layout": true, or with its own defaults: "layout": {"width": 1280, "header": "full"}.
     * A child template inherits its parent's and can change them.
     */
    public function layoutDefaults(?string $slug = null): ?array
    {
        $defaults = null;
        foreach ($this->stack($slug) as $template) {
            $own = $template['layout'] ?? false;
            if ($own === false || $own === null) {
                continue;
            }
            $defaults = array_merge($defaults ?? self::LAYOUT_DEFAULTS, is_array($own) ? array_intersect_key($own, self::LAYOUT_DEFAULTS) : []);
        }

        return $defaults === null ? null : self::cleanLayout($defaults, self::LAYOUT_DEFAULTS);
    }

    /**
     * The widths to use: header, footer and content are "contained" (the site width), "full" (the whole window),
     * and content can also be "custom" (content_width). Null when the template doesn't support the settings.
     *
     * @return array{width: int, header: string, footer: string, content: string, content_width: int}|null
     */
    public function layout(?string $slug = null): ?array
    {
        $defaults = $this->layoutDefaults($slug);
        if ($defaults === null) {
            return null;
        }
        $saved = $this->settings($slug);
        $values = [];
        foreach (array_keys(self::LAYOUT_DEFAULTS) as $key) {
            $values[$key] = $saved['layout_'.$key] ?? $defaults[$key];
        }

        return Hook::process('template:layout', self::cleanLayout($values, $defaults), $slug ?? $this->activeSlug());
    }

    public static function cleanLayout(array $v, array $defaults): array
    {
        $px = fn ($n, $d) => is_numeric($n) ? max(320, min(3840, (int) $n)) : (int) $d;

        return [
            'width' => $px($v['width'] ?? null, $defaults['width']),
            'header' => in_array($v['header'] ?? '', ['contained', 'full'], true) ? $v['header'] : $defaults['header'],
            'footer' => in_array($v['footer'] ?? '', ['contained', 'full'], true) ? $v['footer'] : $defaults['footer'],
            'content' => in_array($v['content'] ?? '', ['contained', 'full', 'custom'], true) ? $v['content'] : $defaults['content'],
            'content_width' => $px($v['content_width'] ?? null, $defaults['content_width']),
        ];
    }

    /** CSS custom properties for a layout: --cms-site-width, --cms-header-width, --cms-footer-width, --cms-content-width. */
    public static function layoutCss(array $l): string
    {
        $site = $l['width'].'px';
        $content = match ($l['content']) {
            'full' => '100%',
            'custom' => $l['content_width'].'px',
            default => $site,
        };

        return ':root{--cms-site-width:'.$site.';--cms-header-width:'.($l['header'] === 'full' ? '100%' : $site)
            .';--cms-footer-width:'.($l['footer'] === 'full' ? '100%' : $site).';--cms-content-width:'.$content.'}';
    }

    /**
     * Page layouts offered by the active template (+ parent), filterable.
     * (Shown as "Layout" when editing a page; stored in the entry's `template` field.)
     */
    public function pageLayouts(string $entryType = 'page'): array
    {
        $layouts = [];
        foreach ($this->stack() as $template) {
            $layouts = array_merge($layouts, $template['page_layouts']);
        }

        return Hook::process('template:page_layouts', $layouts, $entryType);
    }

    /** The template.json of a template folder, or null. */
    public static function manifestFile(string $dir): ?string
    {
        return is_file($dir.'/template.json') ? $dir.'/template.json' : null;
    }

    public function regions(): array
    {
        $regions = [];
        foreach ($this->stack() as $template) {
            $regions = array_merge($regions, $template['regions']);
        }

        return $regions;
    }

    public function assetUrl(array $template, string $file): string
    {
        return Site::contentUrl('templates/'.$template['slug'].'/'.ltrim($file, '/'));
    }

    /* ------------------------------------------------------------------ */

    protected function read(string $slug): ?array
    {
        $dir = $this->path($slug);
        $manifest = static::manifestFile($dir);
        if (! $manifest) {
            return null;
        }

        $data = json_decode((string) file_get_contents($manifest), true);
        if (! is_array($data) || empty($data['name'])) {
            return null;
        }

        $screenshot = null;
        foreach ([$data['screenshot'] ?? null, 'screenshot.png', 'screenshot.jpg', 'screenshot.webp', 'screenshot.svg'] as $candidate) {
            if ($candidate && is_file($dir.'/'.$candidate)) {
                $screenshot = $candidate;
                break;
            }
        }

        return [
            'slug' => $slug,
            'dir' => $dir,
            'name' => $data['name'],
            'description' => $data['description'] ?? '',
            'version' => $data['version'] ?? '',
            'author' => $data['author'] ?? '',
            'author_uri' => $data['author_website'] ?? '',
            'uri' => $data['website'] ?? '',
            'update_uri' => (string) ($data['update_feed'] ?? ''),
            'text_domain' => (string) ($data['translation_domain'] ?? $slug),
            'domain_path' => (string) ($data['translations_folder'] ?? '/languages'),
            'requires' => (string) ($data['requires'] ?? (is_array($data['cms'] ?? null) ? ($data['cms']['min'] ?? '') : '')),
            'requires_php' => (string) ($data['requires_php'] ?? ''),
            'manifest' => $m = Manifest::normalize($data + ['slug' => $slug], $slug),
            'dependencies' => $m['dependencies'],
            'cms_range' => Manifest::cmsRange($m),
            'tags' => $data['tags'] ?? [],
            'parent' => $data['parent'] ?? null,
            'screenshot' => $screenshot,
            'script' => $data['script'] ?? 'dist/template.js',
            'style' => $data['style'] ?? 'dist/template.css',
            'page_layouts' => $data['page_layouts'] ?? [],
            'regions' => $data['regions'] ?? [],
            'menus' => $data['menus'] ?? ['primary' => 'Primary Menu'],
            'customizer' => $data['customizer'] ?? [],
            'layout' => $data['layout'] ?? false,
            'has_functions' => is_file($dir.'/functions.php'),
        ];
    }
}
