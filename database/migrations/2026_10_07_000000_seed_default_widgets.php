<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

use App\Cms\ContentBlocks\ContentBlockManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1.5: widgets. Sites updated from an earlier version get the sidebar they
 * already showed (Search, Recent Entries, Categories) as real, editable widgets.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('options') || DB::table('options')->where('name', ContentBlockManager::OPTION)->exists()) {
            return;
        }
        // Fresh installs save their own defaults right after migrating.
        if (! DB::table('options')->where('name', 'blogname')->exists()) {
            return;
        }
        DB::table('options')->insert([
            'name' => ContentBlockManager::OPTION,
            'value' => json_encode(ContentBlockManager::defaultState(), JSON_UNESCAPED_SLASHES),
            'autoload' => true,
        ]);
    }

    public function down(): void
    {
        DB::table('options')->where('name', ContentBlockManager::OPTION)->delete();
    }
};
