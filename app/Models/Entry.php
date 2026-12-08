<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Models;

use App\Cms\Support\Permalinks;
use App\Models\Concerns\HasMeta;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Safe;
use App\Sdk\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Entries, pages and every custom entry type share this table .
 */
class Entry extends Model
{
    use HasMeta;

    public const STATUSES = [
        'publish' => 'Published',
        'future' => 'Scheduled',
        'draft' => 'Draft',
        'pending' => 'Pending Review',
        'private' => 'Private',
        'trash' => 'Trash',
    ];

    /** The table's column default is still 'post' on upgraded sites. */
    protected $attributes = ['type' => 'entry'];

    protected $fillable = [
        'type', 'status', 'title', 'slug', 'content', 'excerpt', 'author_id', 'parent_id', 'menu_order',
        'template', 'comment_status', 'featured_media_id', 'password', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'menu_order' => 'integer',
            'comment_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Entry $entry) {
            $entry->type = (string) ($entry->type ?: 'entry');
            if (! $entry->slug) {
                $entry->slug = Str::slug($entry->title) ?: (string) Str::uuid();
            }
            $entry->slug = static::uniqueSlug($entry);

            if ($entry->status === 'publish' && ! $entry->published_at) {
                $entry->published_at = now();
            }
            if ($entry->status === 'publish' && $entry->published_at && $entry->published_at->isFuture()) {
                $entry->status = 'future';
            }
        });
    }

    /**
     * A date with a time-zone offset ("2026-11-13T21:00:00+08:00", from an import or the API) is converted to the
     * site's storage time zone instead of keeping its clock time, so it isn't hours off (2.17.1).
     */
    public function setPublishedAtAttribute($value): void
    {
        if (is_string($value) && preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', trim($value))) {
            try {
                $value = \Illuminate\Support\Carbon::parse($value)->setTimezone(config('app.timezone', 'UTC'));
            } catch (\Throwable) {
            }
        }
        $this->attributes['published_at'] = $value === null || $value === '' ? null : $this->fromDateTime($value);
    }

    /* ---------------------------------------------------------------- */

    public function meta(): HasMany
    {
        return $this->hasMany(EntryMeta::class, 'entry_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Entry::class, 'parent_id');
    }

    public function featuredMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'featured_media_id');
    }

    public function terms(): BelongsToMany
    {
        return $this->belongsToMany(Term::class, 'term_relationships', 'entry_id', 'term_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(EntryRevision::class, 'entry_id')->orderByDesc('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'entry_id');
    }

    /* ---------------------------------------------------------------- */

    public function scopeOfType(Builder $q, string $type): Builder
    {
        return $q->where('type', $type);
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'publish')->where(fn ($w) => $w->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    /**
     * Visible on the front end for the current visitor.
     */
    public function scopeVisible(Builder $q): Builder
    {
        if (Account::can('entries.read_private')) {
            return $q->whereIn('status', ['publish', 'private'])->where(fn ($w) => $w->whereNull('published_at')->orWhere('published_at', '<=', now()));
        }

        return $q->published();
    }

    public function getPermalinkAttribute(): string
    {
        return app(Permalinks::class)->entry($this);
    }

    public function isPubliclyViewable(): bool
    {
        if ($this->status === 'publish' && (! $this->published_at || ! $this->published_at->isFuture())) {
            return true;
        }

        return $this->status === 'private' && Account::can('entry.read', $this);
    }

    /* ---------------------------------------------------------------- */

    public function termsOf(string $taxonomy)
    {
        return $this->terms->where('taxonomy', $taxonomy)->values();
    }

    /**
     * Replace this entry's terms for one taxonomy and refresh term counts.
     *
     * @param  array<int, int|string>  $terms  term ids, or names (created when missing)
     * @param  bool  $byName  treat every value as a name (used for tags, where "2024" is a name)
     */
    public function setTerms(string $taxonomy, array $terms, bool $byName = false): void
    {
        $ids = [];
        foreach ($terms as $term) {
            if (! $byName && is_numeric($term)) {
                $ids[] = (int) $term;
            } elseif (is_string($term) && trim($term) !== '') {
                $ids[] = Term::firstOrCreate(
                    ['taxonomy' => $taxonomy, 'slug' => Str::slug($term)],
                    ['name' => trim($term)]
                )->id;
            }
        }

        $current = $this->terms()->where('taxonomy', $taxonomy)->pluck('terms.id')->all();
        $this->terms()->detach(array_diff($current, $ids));
        $this->terms()->syncWithoutDetaching($ids);
        $this->unsetRelation('terms');

        Term::recount(array_unique(array_merge($current, $ids)));
    }

    public function excerptText(int $words = 55): string
    {
        $excerpt = $this->excerpt ?: Safe::words((string) $this->content, $words, '…');

        return Hook::process('entry:excerpt', $excerpt, $this);
    }

    /**
     * Data passed to templates. Content is run through "entry:content" (shortcodes
     * are executed here, on the server).
     */
    public function toFrontArray(bool $withContent = true): array
    {
        $this->loadMissing(['author', 'featuredMedia', 'terms']);

        $protected = $this->password && ! session()->get('entry_password_'.$this->id);

        $data = [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'slug' => $this->slug,
            'title' => Hook::process('entry:title', $this->title, $this),
            'excerpt' => $protected ? '' : $this->excerptText(),
            'content' => $withContent
                ? ($protected ? null : Hook::process('entry:content', (string) $this->content, $this))
                : null,
            'password_required' => $protected,
            'permalink' => $this->permalink,
            'date' => $this->published_at?->toIso8601String() ?? $this->created_at?->toIso8601String(),
            'date_formatted' => Site::date($this->published_at ?? $this->created_at),
            'modified' => $this->updated_at?->toIso8601String(),
            'author' => $this->author?->toPublicArray(),
            'featured_image' => $this->featuredMedia?->toFrontArray(),
            'template' => $this->template,
            'parent_id' => $this->parent_id,
            'menu_order' => $this->menu_order,
            'comment_status' => $this->comment_status,
            'comment_count' => $this->comment_count,
            'sticky' => $this->isSticky(),
            'terms' => $this->terms->groupBy('taxonomy')->map(fn ($terms) => $terms->map(fn (Term $t) => $t->toFrontArray())->values())->all(),
            'meta' => (object) Hook::process('entry:public_meta', [], $this),
        ];

        return Hook::process('entry:data', $data, $this);
    }

    /* Sticky entries (2.18.0) ------------------------------------------ */

    /** Ids of sticky entries, kept in the sticky_entries setting (newest first). */
    public static function stickyIds(): array
    {
        $ids = \App\Sdk\Setting::get('sticky_entries', []);

        return array_values(array_unique(array_filter(array_map('intval', is_array($ids) ? $ids : []))));
    }

    /** Types whose entries can be made sticky. */
    public static function stickyTypes(): array
    {
        return (array) Hook::process('entry:sticky_types', ['entry']);
    }

    public function isSticky(): bool
    {
        return $this->id && in_array((int) $this->id, static::stickyIds(), true);
    }

    /** Stick or unstick; fires entry:stuck / entry:unstuck when it changes. */
    public function setSticky(bool $sticky): void
    {
        if (! $this->id || ($sticky && ! in_array($this->type, static::stickyTypes(), true))) {
            return;
        }
        $ids = static::stickyIds();
        $was = in_array((int) $this->id, $ids, true);
        if ($was === $sticky) {
            return;
        }
        $ids = $sticky ? array_merge([(int) $this->id], $ids) : array_values(array_diff($ids, [(int) $this->id]));
        \App\Sdk\Setting::set('sticky_entries', $ids);
        Hook::trigger($sticky ? 'entry:stuck' : 'entry:unstuck', $this);
    }

    /** Order a query with sticky entries first. */
    public static function orderStickyFirst($query): void
    {
        $ids = static::stickyIds();
        if (! $ids) {
            return;
        }
        $base = $query instanceof Builder ? $query->getQuery() : $query;
        $column = $base->getGrammar()->wrap('entries.id');
        $query->orderByRaw('CASE WHEN '.$column.' IN ('.implode(',', $ids).') THEN 0 ELSE 1 END');
    }

    /* ---------------------------------------------------------------- */

    public static function uniqueSlug(Entry $entry): string
    {
        $base = Str::slug($entry->slug) ?: 'entry';
        $slug = $base;
        $i = 2;

        $reserved = Hook::process('entry:reserved_slugs', ['admin', 'login', 'logout', 'register', 'content', 'storage', 'cms-ajax', 'page', 'feed', 'author', 'search']);

        while (
            (in_array($slug, $reserved, true) && $entry->type === 'page' && ! $entry->parent_id)
            || static::where('type', $entry->type)
                ->where('slug', $slug)
                ->where('parent_id', $entry->parent_id)
                ->when($entry->exists, fn ($q) => $q->where('id', '!=', $entry->id))
                ->exists()
        ) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /**
     * Query builder for Content::entries(). Keys: type, status, limit, offset,
     * sort, direction, include, exclude, author, parent, search,
     * meta (['key' => …, 'value' => …, 'compare' => '=']), term, taxonomy.
     */
    public static function queryFromArgs(array $args): Builder
    {
        $args = array_merge([
            'type' => 'entry', 'status' => 'publish', 'limit' => 10, 'offset' => 0,
            'sort' => 'published_at', 'direction' => 'desc',
        ], $args);

        $q = static::query()->with(['author', 'featuredMedia', 'terms']);

        $q->whereIn('type', array_map('strval', (array) $args['type']));
        if ($args['status'] !== 'any') {
            $q->whereIn('status', (array) $args['status']);
        }
        if ($args['status'] === 'publish') {
            $q->where(fn ($w) => $w->whereNull('published_at')->orWhere('published_at', '<=', now()));
        }
        if (! empty($args['include'])) {
            $q->whereIn('id', (array) $args['include']);
        }
        if (! empty($args['exclude'])) {
            $q->whereNotIn('id', (array) $args['exclude']);
        }
        if (! empty($args['author'])) {
            $q->where('author_id', $args['author']);
        }
        if (array_key_exists('parent', $args)) {
            $q->where('parent_id', $args['parent'] ?: null);
        }
        if (! empty($args['search'])) {
            $q->whereSearch(['title', 'content', 'excerpt'], (string) $args['search']);
        }
        if (! empty($args['meta']['key'])) {
            $meta = (array) $args['meta'];
            $q->whereHas('meta', function ($m) use ($meta) {
                $m->where('meta_key', $meta['key']);
                if (array_key_exists('value', $meta)) {
                    $compare = in_array($meta['compare'] ?? '=', ['=', '!=', '<', '>', '<=', '>=', 'like'], true) ? ($meta['compare'] ?? '=') : '=';
                    $m->where('meta_value', $compare, $meta['value']);
                }
            });
        }
        if (! empty($args['term'])) {
            $terms = (array) $args['term'];
            $q->whereHas('terms', function ($t) use ($terms, $args) {
                if (! empty($args['taxonomy'])) {
                    $t->where('taxonomy', (string) $args['taxonomy']);
                }
                $t->where(fn ($w) => $w->whereIn('terms.id', array_filter($terms, 'is_numeric'))->orWhereIn('terms.slug', $terms));
            });
        }

        // sticky: 'first' puts sticky entries first, 'only' lists just them, 'exclude' leaves them out (2.18.0).
        $sticky = $args['sticky'] ?? null;
        if ($sticky === 'only') {
            $q->whereIn('id', static::stickyIds() ?: [0]);
        } elseif ($sticky === 'exclude' && static::stickyIds()) {
            $q->whereNotIn('id', static::stickyIds());
        } elseif ($sticky === 'first') {
            static::orderStickyFirst($q);
        }

        $sort = in_array($args['sort'], ['published_at', 'created_at', 'updated_at', 'title', 'menu_order', 'id', 'comment_count'], true) ? $args['sort'] : 'published_at';
        $q->orderBy($sort, strtolower((string) $args['direction']) === 'asc' ? 'asc' : 'desc');

        if ((int) $args['limit'] > 0) {
            $q->limit((int) $args['limit'])->offset((int) $args['offset']);
        }

        return Hook::process('entries:query', $q, $args);
    }

    /**
     * Create/update an entry from a plain array (Content::save()).
     */
    public static function insertFromArray(array $data): Entry
    {
        $entry = ! empty($data['id']) ? static::findOrFail($data['id']) : new static(['type' => 'entry', 'status' => 'draft']);
        $update = $entry->exists;

        $data = Hook::process('entry:before_save', $data, $entry);

        $entry->fill(array_intersect_key($data, array_flip($entry->getFillable())));
        if (! $entry->author_id) {
            $entry->author_id = Account::id() ?: User::orderBy('id')->value('id');
        }
        $entry->save();

        foreach ($data['terms'] ?? [] as $taxonomy => $terms) {
            $entry->setTerms($taxonomy, (array) $terms);
        }
        foreach ($data['meta'] ?? [] as $key => $value) {
            $entry->setMeta($key, $value);
        }

        Hook::trigger("entry:saved:{$entry->type}", $entry, $update);
        Hook::trigger('entry:saved', $entry, $update);

        return $entry;
    }
}
