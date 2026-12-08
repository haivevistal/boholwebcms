<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One saved state of an entry (App\Cms\Content\Revisions).
 *
 * @property int $id
 * @property int $entry_id
 * @property ?int $author_id
 * @property string $title
 * @property ?string $content
 * @property ?string $excerpt
 * @property ?array $meta
 * @property string $hash
 * @property ?string $note
 */
class EntryRevision extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'entry_revisions';

    protected $fillable = ['entry_id', 'author_id', 'title', 'content', 'excerpt', 'meta', 'hash', 'note'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** The fields the way Revisions::payload() builds them. */
    public function payload(): array
    {
        return ['title' => (string) $this->title, 'content' => (string) $this->content, 'excerpt' => (string) $this->excerpt, 'meta' => (array) ($this->meta ?? [])];
    }
}
