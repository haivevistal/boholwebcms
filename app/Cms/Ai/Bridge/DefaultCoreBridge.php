<?php

/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Bridge;

use App\Cms\Ai\Template\TemplateFiles;
use App\Cms\Content\NavMenus;
use App\Cms\Extensions\TemplateManager;
use App\Cms\ContentBlocks\ContentBlockManager;
use App\Models\Entry;
use App\Sdk\Content;
use App\Sdk\Extension;
use App\Sdk\Hook;
use App\Sdk\Setting;

/**
 * BoholwebAI ↔ core: templates (TemplateManager), menus (NavMenus: `nav_menus`, `nav_menu_locations`),
 * widgets (ContentBlockManager: `widgets`), Configuration → Reading (`home_shows`, `home_page`, `entries_page`) and
 * FlexiBuild's entry meta.
 */
class DefaultCoreBridge implements CoreBridge
{
    /** Widget "Show on" values the AI uses → ContentBlockManager::VISIBILITY keys. */
    private const VISIBILITY = [
        'everywhere' => 'everywhere', 'front_page' => 'front', 'not_front_page' => 'not_front',
        'singular' => 'entries', 'entries' => 'entries', 'pages' => 'pages', 'lists' => 'lists',
    ];

    private function templatesManager(): TemplateManager
    {
        return app(TemplateManager::class);
    }

    public function activeTemplate(): string
    {
        return $this->templatesManager()->activeSlug();
    }

    public function activateTemplate(string $slug): void
    {
        if (! TemplateFiles::validSlug($slug)) {
            throw new BridgeException("Invalid template slug {$slug}.");
        }
        $tm = $this->templatesManager();
        $tm->all(true); // the folder may be newer than this request's cache
        try {
            $tm->switch($slug);
        } catch (\Throwable $e) {
            throw new BridgeException('Activating the template failed: '.$e->getMessage(), 0, $e);
        }
        Hook::trigger('boholwebai:template:activated', $slug);
    }

    public function templatesPath(): string
    {
        return $this->templatesManager()->path();
    }

    public function templates(): array
    {
        $active = $this->activeTemplate();
        $out = [];
        foreach ($this->templatesManager()->all(true) as $slug => $t) {
            $out[] = [
                'slug' => $slug,
                'name' => $t['name'],
                'version' => $t['version'],
                'active' => $slug === $active,
                'ai' => is_file($t['dir'].'/'.TemplateFiles::MARKER),
                'parent' => $t['parent'],
                'menus' => $t['menus'],
                'regions' => $t['regions'],
            ];
        }

        return $out;
    }

    public function activeTemplateSetting(): string
    {
        return 'active_template';
    }

    /** @return array<int,array> the template and its parents, parent first */
    private function stack(?string $slug): array
    {
        $tm = $this->templatesManager();
        $tm->all(true);

        return $tm->stack($slug ?? $this->activeTemplate());
    }

    public function menuLocations(?string $templateSlug = null): array
    {
        $locations = [];
        foreach ($this->stack($templateSlug) as $t) {
            $locations = array_merge($locations, (array) ($t['menus'] ?? []));
        }

        return (array) Hook::process('navigation:locations', $locations);
    }

    public function widgetAreas(?string $templateSlug = null): array
    {
        $areas = [];
        foreach ($this->stack($templateSlug) as $t) {
            $areas = array_merge($areas, (array) ($t['regions'] ?? []));
        }

        return $areas;
    }

    public function widgetTypes(): array
    {
        $wm = app(ContentBlockManager::class);
        $out = [];
        foreach ($wm->types() as $id => $t) {
            $fields = [];
            foreach ((array) ($t['fields'] ?? []) as $f) { // raw definitions: no choice lists are queried
                if (is_array($f) && ($f['name'] ?? '') !== '' && $f['name'] !== '_visibility') {
                    $fields[] = $f['name'].(isset($f['type']) ? ' ('.$f['type'].')' : '');
                }
            }
            $out[$id] = ['name' => (string) ($t['name'] ?? $id), 'description' => (string) ($t['description'] ?? ''), 'fields' => $fields];
        }

        return $out;
    }

    public function saveWidgets(string $area, array $widgets): void
    {
        $wm = app(ContentBlockManager::class);
        $state = $wm->state();
        $list = [];
        foreach ($widgets as $w) {
            $type = (string) ($w['type'] ?? '');
            if (! $wm->type($type)) {
                continue;
            }
            $settings = (array) ($w['settings'] ?? []);
            $settings['_visibility'] = self::VISIBILITY[$w['show_on'] ?? 'everywhere'] ?? 'everywhere';
            $list[] = ['id' => $wm->newId($type), 'type' => $type, 'settings' => $wm->sanitize($type, $settings)];
        }
        $state['areas'][$area] = $list;
        Setting::set(ContentBlockManager::OPTION, $state);
        Hook::trigger('content_blocks:saved', $state);
    }

    public function reading(): array
    {
        return [
            'mode' => Setting::get('home_shows', 'entries') === 'page' ? 'page' : 'entries',
            'front_page_id' => ((int) Setting::get('home_page', 0)) ?: null,
            'blog_page_id' => ((int) Setting::get('entries_page', 0)) ?: null,
        ];
    }

    public function setReading(string $mode, ?int $frontPageId, ?int $blogPageId): void
    {
        Setting::set('home_shows', $mode === 'page' ? 'page' : 'entries');
        Setting::set('home_page', $frontPageId ?: 0);
        Setting::set('entries_page', $blogPageId ?: 0);
    }

    /* ── Menus ──────────────────────────────────────────────────────────────────────────── */

    private function navMenus(): NavMenus
    {
        return app(NavMenus::class);
    }

    public function menus(): array
    {
        $byMenu = [];
        foreach ($this->navMenus()->assignments() as $location => $id) {
            $byMenu[$id][] = $location;
        }

        return array_map(fn ($m) => [
            'id' => (int) $m['id'],
            'name' => (string) $m['name'],
            'locations' => $byMenu[(int) $m['id']] ?? [],
            'items' => $m['items'],
        ], $this->navMenus()->all());
    }

    public function saveMenu(string $name, string $location, array $items): int|string
    {
        $nav = $this->navMenus();
        $menu = null;
        foreach ($nav->all() as $m) {
            if (strcasecmp((string) $m['name'], $name) === 0) {
                $menu = $m;
                break;
            }
        }
        $menu ??= $nav->create($name);
        $nav->update((int) $menu['id'], $name, $this->menuItems($items));
        $nav->assign($location, (int) $menu['id']);

        return (int) $menu['id'];
    }

    /** BoholwebAI items → NavMenus stored items. */
    private function menuItems(array $items): array
    {
        $out = [];
        foreach ($items as $i) {
            $item = ['title' => (string) ($i['title'] ?? ''), 'target' => (string) ($i['target'] ?? ''), 'classes' => (string) ($i['classes'] ?? '')];
            if (! empty($i['entry_id']) && ($entry = Entry::find((int) $i['entry_id']))) {
                $item += ['type' => 'entry_type', 'object' => $entry->type, 'object_id' => (int) $entry->id];
            } else {
                $item += ['type' => 'custom', 'object' => 'custom', 'url' => (string) ($i['url'] ?? '#')];
            }
            $item['children'] = $this->menuItems((array) ($i['children'] ?? []));
            $out[] = $item;
        }

        return $out;
    }

    public function deleteMenu(int|string $id): void
    {
        $this->navMenus()->delete((int) $id);
    }

    /* ── Snapshot / restore: the exact settings activation touches ─────────────────────── */

    private const SNAPSHOT_SETTINGS = ['active_template', NavMenus::OPTION, NavMenus::LOCATIONS_OPTION, ContentBlockManager::OPTION, 'home_shows', 'home_page', 'entries_page'];

    public function snapshot(): array
    {
        $settings = [];
        foreach (self::SNAPSHOT_SETTINGS as $name) {
            $settings[$name] = Setting::get($name);
        }

        return [
            'template' => $this->activeTemplate(),
            'reading' => $this->reading(),
            'menus' => $this->menus(),
            'settings' => $settings,
            'taken_at' => now()->toIso8601String(),
        ];
    }

    public function restore(array $snapshot): void
    {
        $settings = (array) ($snapshot['settings'] ?? []);
        $template = (string) ($snapshot['template'] ?? '');
        if ($template !== '' && $template !== $this->activeTemplate()) {
            $this->activateTemplate($template);
        }
        foreach (self::SNAPSHOT_SETTINGS as $name) {
            if ($name !== 'active_template' && array_key_exists($name, $settings)) {
                Setting::set($name, $settings[$name]);
            }
        }
        Hook::trigger('boholwebai:restored', $snapshot);
    }

    /* ── FlexiBuild ─────────────────────────────────────────────────────────────────────── */

    public function flexibuild(): array
    {
        $dir = rtrim((string) config('cms.extensions_path'), '/').'/flexibuild';
        $installed = is_dir($dir);
        $active = $installed && Extension::active('flexibuild') && class_exists('FlexiBuild');
        $version = null;
        if ($installed && is_file($main = $dir.'/flexibuild.php')
            && preg_match('/^\s*\*\s*Version:\s*(\S+)/mi', (string) file_get_contents($main, false, null, 0, 4096), $m)) {
            $version = $m[1];
        }

        return [
            'state' => $active ? 'active' : ($installed ? 'inactive' : 'missing'),
            'version' => $version,
            'editor' => $active && method_exists('FlexiBuild', 'editorUrl'),
        ];
    }

    /**
     * ADAPTER — FlexiBuild's storage (meta keys and the tree format) lives in the FlexiBuild extension, not in core.
     * The page keeps working without this: its standard content is the same HTML.
     */
    public function saveFlexiBuild(int $entryId, array $tree, string $html, string $css = ''): void
    {
        $tree = Hook::process('boholwebai:flexibuild:tree', $tree, $entryId);
        // FlexiBuild's own storage when it has one (it keeps a revision and runs its save hooks) — 2.24.0.
        if (class_exists('FlexiBuild\\Storage') && method_exists('FlexiBuild\\Storage', 'save')) {
            \FlexiBuild\Storage::save('entry', $entryId, [
                'data' => $tree, 'html' => $html, 'css' => $css, 'fonts' => [],
                'settings' => ['mode' => 'template', 'width' => 'full'],
            ]);
        } else {
            // The element list itself, as FlexiBuild reads it (not wrapped in {version, tree}).
            Content::setMeta($entryId, '_flx_data', json_encode($tree, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            Content::setMeta($entryId, '_flx_html', $html);
            Content::setMeta($entryId, '_flx_css', $css);
            Content::setMeta($entryId, '_flx_fonts', '[]');
            Content::setMeta($entryId, '_flx_settings', json_encode(['mode' => 'template', 'width' => 'full']));
            Content::setMeta($entryId, '_flx_enabled', '1');
        }
        Hook::trigger('boholwebai:flexibuild:saved', $entryId, $tree);
    }

    public function flexibuildEditorUrl(int $entryId): ?string
    {
        if ($this->flexibuild()['state'] !== 'active') {
            return null;
        }
        try {
            return \FlexiBuild::editorUrl($entryId, 'entry');
        } catch (\Throwable) {
            return null;
        }
    }
}
