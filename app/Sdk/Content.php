<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Content\TaxonomyRegistry;
use App\Cms\Support\ImageProcessor;
use App\Cms\Support\Permalinks;
use App\Models\Entry;
use App\Models\Term;
use Illuminate\Support\Collection;

/**
 * Entry types, taxonomies, entries, terms and their URLs.
 *
 *   Content::registerType('product', [
 *       'label' => 'Products', 'labels' => ['singular' => 'Product'],
 *       'archive' => true, 'url' => ['slug' => 'shop'], 'icon' => 'shopping-bag',
 *       'features' => ['title', 'editor', 'excerpt', 'thumbnail'],
 *       'taxonomies' => ['product_cat'],
 *   ]);
 *   $latest = Content::entries(['type' => 'product', 'limit' => 4, 'sort' => 'published_at', 'direction' => 'desc']);
 */
final class Content
{
    public static function registerType(string $name, array $args = []): array
    {
        $type = app(EntryTypeRegistry::class)->register($name, $args);
        foreach ($type['taxonomies'] as $taxonomy) {
            app(TaxonomyRegistry::class)->attach($taxonomy, $type['name']);
        }

        return $type;
    }

    public static function registerTaxonomy(string $name, string|array $entryTypes, array $args = []): array
    {
        return app(TaxonomyRegistry::class)->register($name, $entryTypes, $args);
    }

    /** Use an existing taxonomy for another entry type. */
    public static function attachTaxonomy(string $taxonomy, string $entryType): void
    {
        app(TaxonomyRegistry::class)->attach($taxonomy, $entryType);
    }

    public static function typeExists(string $name): bool
    {
        return app(EntryTypeRegistry::class)->exists($name);
    }

    public static function taxonomyExists(string $name): bool
    {
        return app(TaxonomyRegistry::class)->exists($name);
    }

    /** The definition of an entry type, or null. */
    public static function type(string $name): ?array
    {
        return app(EntryTypeRegistry::class)->get($name);
    }

    /** Names of the registered entry types. */
    public static function types(bool $publicOnly = false): array
    {
        $registry = app(EntryTypeRegistry::class);

        return array_keys($publicOnly ? $registry->public() : $registry->all());
    }

    /** Names of the taxonomies an entry type uses. */
    public static function taxonomiesOf(string $entryType): array
    {
        return array_keys(app(TaxonomyRegistry::class)->forType($entryType));
    }

    /** Does an entry type have a feature (title, editor, thumbnail, comments …)? */
    public static function typeHas(string $entryType, string $feature): bool
    {
        return app(EntryTypeRegistry::class)->has($entryType, $feature);
    }

    public static function entry(int|Entry|null $entry): ?Entry
    {
        return $entry instanceof Entry ? $entry : ($entry ? Entry::find($entry) : null);
    }

    /**
     * Find entries. Keys: type, status, limit, offset, sort, direction, include,
     * exclude, author, parent, search, meta_key, meta_value, term (id|slug), taxonomy.
     */
    public static function entries(array $query = []): Collection
    {
        return Entry::queryFromArgs($query)->get();
    }

    /** Create an entry, or update one when 'id' is given. */
    public static function save(array $data): Entry
    {
        return Entry::insertFromArray($data);
    }

    public static function meta(int $entryId, string $key, mixed $default = null): mixed
    {
        return Entry::find($entryId)?->getMeta($key, $default) ?? $default;
    }

    public static function setMeta(int $entryId, string $key, mixed $value): void
    {
        Entry::find($entryId)?->setMeta($key, $value);
    }

    public static function forgetMeta(int $entryId, string $key): void
    {
        Entry::find($entryId)?->deleteMeta($key);
    }

    /** A category's, tag's or other term's field value (2.15). */
    public static function termMeta(int $termId, string $key, mixed $default = null): mixed
    {
        return Term::find($termId)?->getMeta($key, $default) ?? $default;
    }

    public static function setTermMeta(int $termId, string $key, mixed $value): void
    {
        Term::find($termId)?->setMeta($key, $value);
    }

    public static function forgetTermMeta(int $termId, string $key): void
    {
        Term::find($termId)?->deleteMeta($key);
    }

    /** Public URL of an entry. */
    public static function url(int|Entry $entry): ?string
    {
        $entry = static::entry($entry);

        return $entry ? $entry->permalink : null;
    }

    public static function termUrl(int|Term $term): ?string
    {
        $term = $term instanceof Term ? $term : Term::find($term);

        return $term ? app(Permalinks::class)->term($term) : null;
    }

    public static function archiveUrl(string $entryType): ?string
    {
        return app(Permalinks::class)->archive($entryType);
    }

    /** Terms of one taxonomy attached to an entry. */
    public static function termsOf(int|Entry $entry, string $taxonomy): Collection
    {
        $entry = static::entry($entry);

        return $entry ? $entry->terms->where('taxonomy', $taxonomy)->values() : collect();
    }

    /** Terms of a taxonomy. Keys: parent, non_empty, sort (name), direction (asc). */
    public static function terms(string $taxonomy, array $query = []): Collection
    {
        $q = Term::where('taxonomy', $taxonomy);
        if (array_key_exists('parent', $query)) {
            $q->where('parent_id', $query['parent'] ?: null);
        }
        if (! empty($query['non_empty'])) {
            $q->where('count', '>', 0);
        }
        $sort = in_array($query['sort'] ?? 'name', ['name', 'slug', 'count', 'id'], true) ? ($query['sort'] ?? 'name') : 'name';

        return $q->orderBy($sort, strtolower((string) ($query['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc')->get();
    }

    /** An extra size generated for uploaded images. */
    public static function imageSize(string $name, int $width, int $height, bool $crop = false): void
    {
        app(ImageProcessor::class)->addSize($name, $width, $height, $crop);
    }
}
