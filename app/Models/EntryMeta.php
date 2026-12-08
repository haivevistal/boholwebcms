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

class EntryMeta extends Model
{
    protected $table = 'entry_meta';

    public $timestamps = false;

    protected $fillable = ['entry_id', 'meta_key', 'meta_value'];
}
