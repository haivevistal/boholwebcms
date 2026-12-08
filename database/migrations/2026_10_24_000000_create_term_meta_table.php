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

/** Term meta (2.15): extra fields on categories, tags and other taxonomies. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('term_meta')) {
            return;
        }
        Schema::create('term_meta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained('terms')->cascadeOnDelete();
            $table->string('meta_key', 191)->index();
            $table->longText('meta_value')->nullable();
            $table->unique(['term_id', 'meta_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('term_meta');
    }
};
