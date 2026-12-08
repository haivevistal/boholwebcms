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

/**
 * Revisions: a copy of an entry's title, content, excerpt and revisioned meta after every save that changed them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('entry_revisions')) {
            return;
        }
        Schema::create('entry_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained('entries')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 255)->default('');
            $table->longText('content')->nullable();
            $table->text('excerpt')->nullable();
            $table->longText('meta')->nullable();        // JSON: the revisioned meta keys and their values
            $table->string('hash', 64);                  // sha256 of the fields above, to skip saves that changed nothing
            $table->string('note', 255)->nullable();     // e.g. "Restored from the revision of 8 Oct 2026 10:32"
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['entry_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entry_revisions');
    }
};
