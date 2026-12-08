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
use App\Sdk\Hook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Term extends Model
{
    use HasMeta;

    protected $fillable = ['taxonomy', 'name', 'slug', 'description', 'parent_id'];

    protected function casts(): array
    {
        return ['count' => 'integer'];
    }

    protected static function booted(): void
    {
        // Every way a term is deleted takes its fields with it (also on databases without foreign keys).
        static::deleting(fn (Term $term) => TermMeta::where('term_id', $term->id)->delete());
        static::saving(function (Term $term) {
            $base = Str::slug($term->slug ?: $term->name) ?: 'term';
            $slug = $base;
            $i = 2;
            while (static::where('taxonomy', $term->taxonomy)->where('slug', $slug)
                ->when($term->exists, fn ($q) => $q->where('id', '!=', $term->id))->exists()) {
                $slug = $base.'-'.$i++;
            }
            $term->slug = $slug;
        });
    }

    /** Extra fields (2.15): categories, tags and other terms keep key/value meta like entries and users. */
    public function meta(): HasMany
    {
        return $this->hasMany(TermMeta::class);
    }

    public function entries()
    {
        return $this->belongsToMany(Entry::class, 'term_relationships');
    }

    public function parent()
    {
        return $this->belongsTo(Term::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Term::class, 'parent_id');
    }

    public function getLinkAttribute(): string
    {
        return app(Permalinks::class)->term($this);
    }

    public function toFrontArray(): array
    {
        return [
            'id' => $this->id,
            'taxonomy' => $this->taxonomy,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'count' => $this->count,
            'parent_id' => $this->parent_id,
            'link' => $this->link,
            // Extensions choose which term fields templates and the API see.
            'meta' => (object) Hook::process('term:public_meta', [], $this),
        ];
    }

    /**
     * Recalculate the number of published entries per term.
     */
    public static function recount(array $ids): void
    {
        foreach (array_filter($ids) as $id) {
            $count = DB::table('term_relationships')
                ->join('entries', 'entries.id', '=', 'term_relationships.entry_id')
                ->where('term_relationships.term_id', $id)
                ->where('entries.status', 'publish')
                ->count();
            static::whereKey($id)->update(['count' => $count]);
        }
    }
}
