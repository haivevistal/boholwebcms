<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Content;

use App\Cms\Install\OldNames;
use App\Models\Entry;
use App\Models\Term;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Closure;

/**
 * Navigation menus (Design and Branding → Navigation).
 *
 * Menus are stored in the `nav_menus` option, location assignments in
 * `navigation:locations` (location => menu id). Items point at content
 * (an entry of any public type, a term of any public taxonomy) or are custom
 * links; titles and URLs of content items are resolved when the menu is
 * rendered, so renaming a page or changing permalinks never breaks a menu.
 *
 * Stored item: { id, type: entry_type|taxonomy|custom, object, object_id,
 *                title ('' = use the content's title), url (custom only),
 *                target ('' | '_blank'), classes, children: [...] }
 *
 * Hooks:
 *   filter nav_menu_locations       (array location => label)
 *   filter nav_menu_sources         (panels in the "Add menu items" column)
 *   filter nav_menu_item            ($item, $stored, $location)  — return null to hide
 *   filter cms_nav_menu_items       ($items, $location, $menu)
 *   filter nav_menu_item_url        ($url, $stored)              — custom item types
 *   action cms_nav_menu_saved       ($id, $menu)
 *   action cms_nav_menu_deleted     ($id)
 */
class NavMenus
{
    public const OPTION = 'nav_menus';

    public const LOCATIONS_OPTION = 'nav_menu_locations';

    public const MAX_DEPTH = 6;

    public const MAX_ITEMS = 500;

    /** @var array<string,string> locations registered in code (Navigation::location) */
    protected array $registered = [];

    /** @var Closure|null (array $stored items) => array<string,array{title:string,url:string}> keyed "type:object:id" */
    protected ?Closure $resolver = null;

    public function setResolver(?Closure $resolver): void
    {
        $this->resolver = $resolver;
    }

    /* ------------------------------------------------------------ locations */

    public function registerLocation(string $location, string $label): void
    {
        $this->registered[$location] = $label;
    }

    /** All menu locations: template.json "menus" of the active template stack + registered ones. */
    public function locations(): array
    {
        $locations = [];
        try {
            foreach (app(\App\Cms\Extensions\TemplateManager::class)->stack() as $template) {
                $locations = array_merge($locations, (array) ($template['menus'] ?? []));
            }
        } catch (\Throwable) {
            // no template yet (installer, tests)
        }

        return (array) Hook::process('navigation:locations', array_merge($locations, $this->registered));
    }

    /** @return array<string,int> location => menu id */
    public function assignments(): array
    {
        $map = Setting::get(self::LOCATIONS_OPTION, []);

        return is_array($map) ? array_map('intval', array_filter($map)) : [];
    }

    public function assign(string $location, ?int $menuId): void
    {
        $map = $this->assignments();
        if ($menuId) {
            $map[$location] = $menuId;
        } else {
            unset($map[$location]);
        }
        Setting::set(self::LOCATIONS_OPTION, $map);
    }

    /** Replace every location assigned to $menuId with exactly $locations. */
    public function assignMenuTo(int $menuId, array $locations): void
    {
        $valid = array_keys($this->locations());
        $map = array_filter($this->assignments(), fn ($id) => $id !== $menuId);
        foreach ($locations as $location) {
            if (in_array($location, $valid, true)) {
                $map[$location] = $menuId;
            }
        }
        Setting::set(self::LOCATIONS_OPTION, $map);
    }

    /* ---------------------------------------------------------------- CRUD */

    /** @return array<int,array{id:int,name:string,items:array}> */
    public function all(): array
    {
        $menus = Setting::get(self::OPTION, []);
        $menus = is_array($menus) ? array_values(array_filter($menus, 'is_array')) : [];
        foreach ($menus as &$menu) {
            $menu['items'] = static::upgradeItems((array) ($menu['items'] ?? []));
        }
        unset($menu);
        usort($menus, fn ($a, $b) => strnatcasecmp($a['name'] ?? '', $b['name'] ?? ''));

        return $menus;
    }

    public function get(int $id): ?array
    {
        foreach ($this->all() as $menu) {
            if ((int) $menu['id'] === $id) {
                return $menu;
            }
        }

        return null;
    }

    public function create(string $name): array
    {
        $menus = $this->all();
        $id = max([0, ...array_map(fn ($m) => (int) $m['id'], $menus)]) + 1;
        $menu = ['id' => $id, 'name' => $this->cleanName($name, $id), 'items' => []];
        $menus[] = $menu;
        Setting::set(self::OPTION, array_values($menus));
        Hook::trigger('navigation:saved', $id, $menu);

        return $menu;
    }

    /** Save name + items (tree, or a flat list with `depth`, as sent by the editor). */
    public function update(int $id, string $name, array $items, bool $flat = false): array
    {
        $menus = $this->all();
        $found = false;
        foreach ($menus as &$menu) {
            if ((int) $menu['id'] === $id) {
                $menu['name'] = $this->cleanName($name, $id);
                $menu['items'] = $flat ? static::fromFlat($items) : static::sanitizeTree($items);
                $saved = $menu;
                $found = true;
            }
        }
        unset($menu);
        if (! $found) {
            throw new \RuntimeException('Menu not found.');
        }
        Setting::set(self::OPTION, array_values($menus));
        Hook::trigger('navigation:saved', $id, $saved);

        return $saved;
    }

    public function delete(int $id): void
    {
        Setting::set(self::OPTION, array_values(array_filter($this->all(), fn ($m) => (int) $m['id'] !== $id)));
        Setting::set(self::LOCATIONS_OPTION, array_filter($this->assignments(), fn ($m) => $m !== $id));
        Hook::trigger('navigation:deleted', $id);
    }

    /* ------------------------------------------------------------ rendering */

    public function hasMenu(string $location): bool
    {
        $id = $this->assignments()[$location] ?? null;

        return $id && $this->get($id);
    }

    /**
     * Items for a location, ready for templates: [{id,title,url,target,classes,
     * type,object,object_id,children}], or null when no menu is assigned.
     */
    public function itemsFor(string $location): ?array
    {
        $id = $this->assignments()[$location] ?? null;
        $menu = $id ? $this->get($id) : null;
        if (! $menu) {
            return null;
        }

        $resolved = $this->resolve($menu['items']);
        $items = $this->build($menu['items'], $resolved, $location);

        return (array) Hook::process('navigation:items', $items, $location, $menu);
    }

    /** Rendered items of a menu by id (e.g. for the Navigation Menu widget). */
    public function itemsForMenu(int $id, string $context = 'widget'): array
    {
        $menu = $this->get($id);
        if (! $menu) {
            return [];
        }

        return $this->build($menu['items'], $this->resolve($menu['items']), $context);
    }

    /** Items of a menu by id with resolved titles/URLs (for the editor). */
    public function itemsForEditor(array $menu): array
    {
        $resolved = $this->resolve($menu['items'] ?? []);

        return static::toFlat($menu['items'] ?? [], function (array $item) use ($resolved) {
            $key = static::key($item);
            $info = $key ? ($resolved[$key] ?? null) : null;

            return [
                'original_title' => $info['title'] ?? ($item['type'] === 'custom' ? '' : null),
                'resolved_url' => $info['url'] ?? ($item['url'] ?? ''),
                'missing' => $key !== null && $info === null,
            ];
        });
    }

    protected function build(array $items, array $resolved, string $location): array
    {
        $out = [];
        foreach ($items as $item) {
            $children = $this->build($item['children'] ?? [], $resolved, $location);
            $key = static::key($item);

            if ($key !== null) {
                $info = $resolved[$key] ?? null;
                if ($info === null) {
                    // Content was deleted or unpublished: hide it, keep its children.
                    array_push($out, ...$children);
                    continue;
                }
                $title = $item['title'] !== '' ? $item['title'] : $info['title'];
                $url = $info['url'];
            } else {
                $title = $item['title'];
                $url = (string) Hook::process('navigation:item_url', $item['url'], $item);
            }

            $rendered = Hook::process('navigation:item', [
                'id' => $item['id'],
                'title' => $title,
                'url' => $url,
                'target' => $item['target'],
                'classes' => $item['classes'],
                'type' => $item['type'],
                'object' => $item['object'],
                'object_id' => $item['object_id'],
                'children' => $children,
            ], $item, $location);

            if (is_array($rendered)) {
                $out[] = $rendered;
            }
        }

        return $out;
    }

    /** @return array<string,array{title:string,url:string}> keyed by static::key() */
    protected function resolve(array $items): array
    {
        if ($this->resolver) {
            return ($this->resolver)($items);
        }

        $entryIds = [];
        $termIds = [];
        static::walk($items, function ($item) use (&$entryIds, &$termIds) {
            if ($item['type'] === 'entry_type' && $item['object_id']) {
                $entryIds[] = $item['object_id'];
            } elseif ($item['type'] === 'taxonomy' && $item['object_id']) {
                $termIds[] = $item['object_id'];
            }
        });

        $map = [];
        if ($entryIds) {
            foreach (Entry::whereIn('id', array_unique($entryIds))->where('status', 'publish')->get(['id', 'type', 'title', 'slug', 'parent_id', 'published_at']) as $entry) {
                $map['entry_type:'.$entry->type.':'.$entry->id] = ['title' => (string) $entry->title, 'url' => $entry->permalink];
            }
        }
        if ($termIds) {
            foreach (Term::whereIn('id', array_unique($termIds))->get() as $term) {
                $map['taxonomy:'.$term->taxonomy.':'.$term->id] = ['title' => (string) $term->name, 'url' => $term->link];
            }
        }

        return $map;
    }

    /* ----------------------------------------------------- "add items" panels */

    /**
     * Panels for the editor's left column: one per public entry type and
     * taxonomy. Extensions can add their own with the `navigation:sources` filter.
     */
    public function sources(): array
    {
        $sources = [];
        foreach (app(EntryTypeRegistry::class)->public() as $name => $type) {
            if ($name === 'attachment' || ($type['show_in_nav_menus'] ?? true) === false) {
                continue;
            }
            $query = Entry::where('type', $name)->where('status', 'publish');
            $query = ($type['hierarchical'] ?? false) ? $query->orderBy('menu_order')->orderBy('title') : $query->orderByDesc('published_at');
            $sources[] = [
                'key' => 'entry_type:'.$name,
                'label' => $type['label'] ?? ucfirst($name),
                'singular' => $type['labels']['singular'] ?? $type['label'] ?? ucfirst($name),
                'items' => $query->limit(300)->get(['id', 'title', 'parent_id'])
                    ->map(fn ($p) => ['type' => 'entry_type', 'object' => $name, 'object_id' => $p->id, 'title' => (string) $p->title, 'parent_id' => $p->parent_id])
                    ->all(),
            ];
        }
        foreach (app(TaxonomyRegistry::class)->all() as $name => $tax) {
            if (! ($tax['public'] ?? true) || ($tax['show_in_nav_menus'] ?? true) === false) {
                continue;
            }
            $sources[] = [
                'key' => 'taxonomy:'.$name,
                'label' => $tax['label'] ?? ucfirst($name),
                'singular' => $tax['labels']['singular'] ?? $tax['label'] ?? ucfirst($name),
                'items' => Term::where('taxonomy', $name)->orderBy('name')->limit(300)->get(['id', 'name', 'parent_id'])
                    ->map(fn ($t) => ['type' => 'taxonomy', 'object' => $name, 'object_id' => $t->id, 'title' => (string) $t->name, 'parent_id' => $t->parent_id])
                    ->all(),
            ];
        }

        return array_values((array) Hook::process('navigation:sources', $sources));
    }

    /* ------------------------------------------------- pure helpers (tested) */

    /** Items saved before 1.4 use 'post_type' / 'post' / 'post_tag'. */
    public static function upgradeItems(array $items): array
    {
        foreach ($items as &$item) {
            if (! is_array($item)) {
                continue;
            }
            if (($item['type'] ?? null) === 'post_type') {
                $item['type'] = 'entry_type';
            }
            if (isset($item['object']) && is_string($item['object'])) {
                $item['object'] = ($item['type'] ?? null) === 'taxonomy'
                    ? OldNames::taxonomy($item['object'])
                    : OldNames::type($item['object']);
            }
            $item['children'] = static::upgradeItems((array) ($item['children'] ?? []));
        }

        return $items;
    }

        public static function key(array $item): ?string
    {
        return in_array($item['type'] ?? null, ['entry_type', 'taxonomy'], true) && ! empty($item['object_id'])
            ? $item['type'].':'.$item['object'].':'.(int) $item['object_id']
            : null;
    }

    /** Validate one stored item (without children). Returns null when unusable. */
    public static function sanitizeItem(array $raw): ?array
    {
        $raw = static::upgradeItems([$raw])[0];
        $type = in_array($raw['type'] ?? '', ['entry_type', 'taxonomy', 'custom'], true) ? $raw['type'] : 'custom';
        $object = preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) ($raw['object'] ?? ''))) ?: ($type === 'custom' ? 'custom' : '');
        $objectId = (int) ($raw['object_id'] ?? 0) ?: null;
        $title = trim(strip_tags(html_entity_decode((string) ($raw['title'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $title = mb_substr($title, 0, 200);
        $url = $type === 'custom' ? static::safeUrl((string) ($raw['url'] ?? '')) : '';
        $classes = implode(' ', array_slice(array_filter(preg_split('/\s+/', preg_replace('/[^A-Za-z0-9_\-\s]/', '', (string) ($raw['classes'] ?? '')))), 0, 10));
        $id = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($raw['id'] ?? '')) ?: 'i'.bin2hex(random_bytes(5));

        if ($type !== 'custom' && (! $objectId || $object === '')) {
            return null;
        }
        if ($type === 'custom' && ($url === null || $title === '')) {
            return null;
        }

        return [
            'id' => mb_substr($id, 0, 40),
            'type' => $type,
            'object' => $object,
            'object_id' => $type === 'custom' ? null : $objectId,
            'title' => $title,
            'url' => (string) $url,
            'target' => ($raw['target'] ?? '') === '_blank' ? '_blank' : '',
            'classes' => $classes,
        ];
    }

    /**
     * Allow http(s), mailto:, tel:, root-relative, relative and #anchors.
     * Rejects javascript:, data: and other schemes (XSS).
     */
    public static function safeUrl(string $url): ?string
    {
        $url = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $url));
        if ($url === '' || mb_strlen($url) > 2000) {
            return null;
        }
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $url, $m)) {
            return in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true) ? $url : null;
        }

        return $url; // "/about", "about", "#top", "?q=x", "//cdn…" (protocol-relative)
    }

    public static function sanitizeTree(array $items, int $depth = 0, int &$count = 0): array
    {
        $out = [];
        foreach ($items as $raw) {
            if (! is_array($raw) || $count >= self::MAX_ITEMS) {
                continue;
            }
            $item = static::sanitizeItem($raw);
            if (! $item) {
                continue;
            }
            $count++;
            $item['children'] = $depth + 1 < self::MAX_DEPTH ? static::sanitizeTree((array) ($raw['children'] ?? []), $depth + 1, $count) : [];
            $out[] = $item;
        }

        return $out;
    }

    /** Flat list with `depth` (the editor's format) → tree. Depth jumps are clamped. */
    public static function fromFlat(array $flat): array
    {
        $nodes = [];
        $prevDepth = -1;
        foreach ($flat as $raw) {
            if (! is_array($raw) || count($nodes) >= self::MAX_ITEMS) {
                continue;
            }
            $item = static::sanitizeItem($raw);
            if (! $item) {
                continue;
            }
            // Never deeper than one level below the previous item, never past MAX_DEPTH.
            $depth = max(0, min((int) ($raw['depth'] ?? 0), $prevDepth + 1, self::MAX_DEPTH - 1));
            $nodes[] = ['depth' => $depth, 'item' => $item];
            $prevDepth = $depth;
        }
        $i = 0;

        return static::buildLevel($nodes, $i, 0);
    }

    protected static function buildLevel(array $nodes, int &$i, int $depth): array
    {
        $out = [];
        while ($i < count($nodes) && $nodes[$i]['depth'] >= $depth) {
            $item = $nodes[$i]['item'];
            $i++;
            $item['children'] = $i < count($nodes) && $nodes[$i]['depth'] > $depth ? static::buildLevel($nodes, $i, $depth + 1) : [];
            $out[] = $item;
        }

        return $out;
    }

    /** Tree → flat list with `depth`; $extra adds fields per item. */
    public static function toFlat(array $items, ?Closure $extra = null, int $depth = 0): array
    {
        $out = [];
        foreach ($items as $item) {
            $children = $item['children'] ?? [];
            unset($item['children']);
            $row = $item + ['depth' => $depth];
            if ($extra) {
                $row += $extra($item);
            }
            $out[] = $row;
            array_push($out, ...static::toFlat($children, $extra, $depth + 1));
        }

        return $out;
    }

    public static function walk(array $items, Closure $fn): void
    {
        foreach ($items as $item) {
            $fn($item);
            static::walk($item['children'] ?? [], $fn);
        }
    }

    protected function cleanName(string $name, int $id): string
    {
        $name = trim(strip_tags($name));

        return $name !== '' ? mb_substr($name, 0, 100) : 'Menu '.$id;
    }
}
