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

/** A Media Library folder (2.18.0). Files keep their address when moved: folders only organise the library. */
class MediaFolder extends Model
{
    protected $table = 'media_folders';

    protected $fillable = ['parent_id', 'name', 'sort'];

    protected function casts(): array
    {
        return ['parent_id' => 'integer', 'sort' => 'integer'];
    }

    public function media()
    {
        return $this->hasMany(Media::class, 'folder_id');
    }
}
