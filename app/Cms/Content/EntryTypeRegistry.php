<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Content;

use App\Sdk\Hook;
use App\Sdk\I18n;
use Illuminate\Support\Str;

/**
 *   Content::registerType('product', [
 *       'label' => 'Products',
 *       'labels' => ['singular' => 'Product'],
 *       'public' => true,
 *       'archive' => true,
 *       'url' => ['slug' => 'shop'],
 *       'icon' => 'shopping-bag',
 *       'features' => ['title', 'editor', 'excerpt', 'thumbnail'],
 *       'taxonomies' => ['product_cat'],
 *   ]);
 *
 * A registered type automatically gets an admin menu (list + editor), front-end
 * single/archive URLs and template hierarchy entries (single-product, archive-product).
 */
class EntryTypeRegistry
{
    /** @var array<string, array> */
    protected array $types = [];

    public function register(string $name, array $args = []): array
    {
        $name = Str::lower($name);
        $label = $args['label'] ?? Str::headline(Str::plural($name));
        $singular = $args['labels']['singular'] ?? Str::headline(Str::singular($label));

        $defaults = [
            'name' => $name,
            'label' => $label,
            'description' => '',
            'public' => true,
            'admin_ui' => null,
            'in_menu' => null,
            'icon' => 'file-text',
            'menu_order' => null,
            'menu_group' => 'general', // sidebar heading: general, apps, administration, or one added with Panel::group()
            'hierarchical' => false,
            'archive' => false,
            'url' => ['slug' => $name],
            'features' => ['title', 'editor', 'author', 'thumbnail', 'excerpt', 'comments'],
            'taxonomies' => [],
            'permission_type' => 'entry',
            'permissions' => [],
            'searchable' => null,
            'in_api' => null,     // REST API (/api/v1/{api_path}); defaults to admin_ui
            'api_path' => null,   // entries, pages, products …
            'sitemap' => null,    // listed in /sitemap.xml; defaults to public
            'revisions' => null,  // keep revisions (Configuration → Writing); defaults to admin_ui
            'builtin' => false,
        ];

        $type = array_replace($defaults, $args);
        $type['admin_ui'] ??= $type['public'];
        $type['in_menu'] ??= $type['admin_ui'];
        $type['searchable'] ??= (bool) $type['public'];
        $type['in_api'] ??= $type['admin_ui'];
        $type['sitemap'] ??= (bool) $type['public'];
        $type['revisions'] ??= (bool) $type['admin_ui'];
        $type['api_path'] ??= match ($name) { 'entry' => 'entries', 'page' => 'pages', default => Str::plural($name) };
        if ($type['url'] !== false) {
            $type['url'] = array_merge(['slug' => $name], (array) $type['url']);
        }

        $type['labels'] = array_merge([
            'plural' => $label,
            'singular' => $singular,
            'add' => 'Add '.$singular,
            'add_title' => 'Add New '.$singular,
            'edit_title' => 'Edit '.$singular,
            'new_title' => 'New '.$singular,
            'view_title' => 'View '.$singular,
            'search' => 'Search '.$label,
            'empty' => 'No '.Str::lower($label).' found.',
            'all' => 'All '.$label,
            'menu' => $label,
        ], $args['labels'] ?? []);

        $plural = $type['permission_type'] === 'entry' ? 'entries' : ($type['permission_type'] === 'page' ? 'pages' : Str::plural($type['permission_type']));
        $type['permissions'] = array_merge([
            'edit' => "{$plural}.edit",
            'edit_others' => "{$plural}.edit_others",
            'publish' => "{$plural}.publish",
            'delete' => "{$plural}.delete",
            'delete_others' => "{$plural}.delete_others",
            'read_private' => "{$plural}.read_private",
        ], $type['permissions']);

        $type = Hook::process('entry_type:args', $type, $name);

        $this->types[$name] = $type;

        // Remember custom permissions so the Roles screen can assign them.
        if (! in_array($type['permission_type'], ['entry', 'page'], true)) {
            Hook::modify('access:permissions', function ($groups) use ($type) {
                $groups[$type['label']] = array_values($type['permissions']);

                return $groups;
            });
        }

        Hook::trigger('entry_type:registered', $name, $type);

        return $type;
    }

    public function unregister(string $name): void
    {
        unset($this->types[$name]);
    }

    public function get(string $name): ?array
    {
        return $this->types[$name] ?? null;
    }

    public function exists(string $name): bool
    {
        return isset($this->types[$name]);
    }

    /** @return array<string, array> */
    public function all(): array
    {
        return $this->types;
    }

    /** @return array<string, array> */
    public function public(): array
    {
        return array_filter($this->types, fn ($t) => $t['public']);
    }

    public function has(string $name, string $feature): bool
    {
        return in_array($feature, $this->types[$name]['features'] ?? [], true);
    }

    /**
     * Entry type whose URL slug matches the first URL segment.
     */
    public function byUrlSlug(string $slug): ?array
    {
        foreach ($this->types as $type) {
            if ($type['builtin'] || ! $type['public'] || $type['url'] === false) {
                continue;
            }
            if (($type['url']['slug'] ?? null) === $slug) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Strip callbacks before sending a type definition to the browser.
     */
    public function forClient(string $name): ?array
    {
        $type = $this->get($name);
        if (! $type) {
            return null;
        }

        return [
            'name' => $type['name'],
            'label' => __($type['label']),
            'labels' => I18n::strings(['labels' => $type['labels']])['labels'],
            'hierarchical' => $type['hierarchical'],
            'features' => array_values($type['features']),
            'taxonomies' => array_values($type['taxonomies']),
            'public' => $type['public'],
            'icon' => $type['icon'],
        ];
    }
}
