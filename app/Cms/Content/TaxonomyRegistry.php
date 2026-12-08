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
 *   Content::registerTaxonomy('product_cat', 'product', [
 *       'label' => 'Product Categories',
 *       'hierarchical' => true,
 *       'url' => ['slug' => 'product-category'],
 *   ]);
 */
class TaxonomyRegistry
{
    /** @var array<string, array> */
    protected array $taxonomies = [];

    public function register(string $name, string|array $entryTypes, array $args = []): array
    {
        $label = $args['label'] ?? Str::headline(Str::plural($name));
        $singular = $args['labels']['singular'] ?? Str::headline(Str::singular($label));

        $tax = array_replace([
            'name' => $name,
            'label' => $label,
            'entry_types' => array_values((array) $entryTypes),
            'hierarchical' => false,
            'public' => true,
            'admin_ui' => true,
            'in_menu' => true,
            'list_column' => true,
            'url' => ['slug' => $name],
            'permission' => 'terms.manage',
            'in_api' => null,
            'api_path' => null,
            'sitemap' => null,
            'builtin' => false,
        ], $args);
        $tax['in_api'] ??= $tax['public'];
        $tax['sitemap'] ??= (bool) $tax['public'];
        $tax['api_path'] ??= match ($name) { 'category' => 'categories', 'entry_tag' => 'tags', default => str_replace('_', '-', Str::plural($name)) };

        if ($tax['url'] !== false) {
            $tax['url'] = array_merge(['slug' => $name], (array) $tax['url']);
        }

        $tax['labels'] = array_merge([
            'plural' => $label,
            'singular' => $singular,
            'add_title' => 'Add New '.$singular,
            'edit_title' => 'Edit '.$singular,
            'search' => 'Search '.$label,
            'menu' => $label,
            'empty' => 'No '.Str::lower($label).' found.',
        ], $args['labels'] ?? []);

        $tax = Hook::process('taxonomy:args', $tax, $name);
        $this->taxonomies[$name] = $tax;

        Hook::trigger('taxonomy:registered', $name, $tax);

        return $tax;
    }

    public function attach(string $taxonomy, string $entryType): void
    {
        if (isset($this->taxonomies[$taxonomy]) && ! in_array($entryType, $this->taxonomies[$taxonomy]['entry_types'], true)) {
            $this->taxonomies[$taxonomy]['entry_types'][] = $entryType;
        }
    }

    public function get(string $name): ?array
    {
        return $this->taxonomies[$name] ?? null;
    }

    public function exists(string $name): bool
    {
        return isset($this->taxonomies[$name]);
    }

    public function all(): array
    {
        return $this->taxonomies;
    }

    /** @return array<string, array> */
    public function forType(string $entryType): array
    {
        $declared = function_exists('app') && app()->bound(EntryTypeRegistry::class)
            ? (app(EntryTypeRegistry::class)->get($entryType)['taxonomies'] ?? [])
            : [];

        return array_filter(
            $this->taxonomies,
            fn ($t) => in_array($entryType, $t['entry_types'], true) || in_array($t['name'], $declared, true)
        );
    }

    public function byUrlSlug(string $slug): ?array
    {
        foreach ($this->taxonomies as $tax) {
            if ($tax['public'] && $tax['url'] !== false && ($tax['url']['slug'] ?? null) === $slug) {
                return $tax;
            }
        }

        return null;
    }

    public function forClient(string $name): ?array
    {
        $t = $this->get($name);

        return $t ? [
            'name' => $t['name'],
            'label' => __($t['label']),
            'labels' => I18n::strings(['labels' => $t['labels']])['labels'],
            'hierarchical' => $t['hierarchical'],
            'entry_types' => $t['entry_types'],
        ] : null;
    }
}
