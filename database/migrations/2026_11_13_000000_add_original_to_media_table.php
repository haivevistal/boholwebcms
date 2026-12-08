<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Media image editing (2.16.6): the original file of an edited image, so it can be restored. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('media', 'original')) {
            return;
        }
        Schema::table('media', function (Blueprint $table) {
            $table->json('original')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('media', 'original')) {
            Schema::table('media', function (Blueprint $table) {
                $table->dropColumn('original');
            });
        }
    }
};
