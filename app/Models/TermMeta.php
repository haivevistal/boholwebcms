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

class TermMeta extends Model
{
    protected $table = 'term_meta';

    public $timestamps = false;

    protected $fillable = ['term_id', 'meta_key', 'meta_value'];
}
