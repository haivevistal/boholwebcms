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
 * A file revision or a snapshot of an extension or template (App\Cms\Extensions\PackageHistory).
 *
 * @property int $id
 * @property string $type
 * @property string $slug
 * @property string $kind
 * @property ?string $path
 * @property ?string $version
 * @property ?string $content
 * @property ?string $archive
 * @property int $size
 * @property string $hash
 * @property ?string $note
 */
class PackageRevision extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'package_revisions';

    protected $fillable = ['type', 'slug', 'kind', 'path', 'version', 'author_id', 'content', 'archive', 'size', 'hash', 'note'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'size' => 'integer'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
