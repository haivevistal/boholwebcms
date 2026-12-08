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
 * History of extensions and templates: file revisions from the file editors (kind "file", the text in `content`)
 * and snapshots of a whole package taken before it is replaced (kind "snapshot", a zip in storage/app/package-history).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('package_revisions')) {
            return;
        }
        Schema::create('package_revisions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);                  // extension | template
            $table->string('slug', 191);
            $table->string('kind', 20);                  // file | snapshot
            $table->string('path', 500)->nullable();     // file: the file inside the package
            $table->string('version', 50)->nullable();   // the package version at the time
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->longText('content')->nullable();     // file: its text
            $table->string('archive', 500)->nullable();  // snapshot: zip path relative to storage/app
            $table->unsignedBigInteger('size')->default(0);
            $table->string('hash', 64);
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['type', 'slug', 'kind', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_revisions');
    }
};
