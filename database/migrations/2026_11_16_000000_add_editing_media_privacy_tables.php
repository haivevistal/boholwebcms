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
 * 2.18.0: autosaves, media "uploaded to" and folders, login sessions, and personal data requests.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('entry_autosaves')) {
            Schema::create('entry_autosaves', function (Blueprint $table) {
                $table->id();
                $table->foreignId('entry_id')->constrained('entries')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('title', 255)->default('');
                $table->longText('content')->nullable();
                $table->text('excerpt')->nullable();
                $table->timestamps();
                $table->unique(['entry_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('media_folders')) {
            Schema::create('media_folders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('parent_id')->nullable()->index();
                $table->string('name', 191);
                $table->integer('sort')->default(0);
                $table->timestamps();
            });
        }

        Schema::table('media', function (Blueprint $table) {
            if (! Schema::hasColumn('media', 'entry_id')) {
                $table->unsignedBigInteger('entry_id')->nullable()->index();
            }
            if (! Schema::hasColumn('media', 'folder_id')) {
                $table->unsignedBigInteger('folder_id')->nullable()->index();
            }
        });

        if (! Schema::hasTable('user_sessions')) {
            Schema::create('user_sessions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('token', 64)->unique();     // sha256 of a random value kept in the session
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('last_active_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'revoked_at']);
            });
        }

        if (! Schema::hasTable('privacy_requests')) {
            Schema::create('privacy_requests', function (Blueprint $table) {
                $table->id();
                $table->string('type', 20);                 // export | erase
                $table->string('email', 191)->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('status', 20)->default('pending'); // pending | confirmed | completed | failed
                $table->string('token', 64)->nullable();    // sha256 of the confirmation key
                $table->string('file', 255)->nullable();    // export zip, relative to storage/app/privacy
                $table->json('log')->nullable();
                $table->unsignedBigInteger('requested_by')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_requests');
        Schema::dropIfExists('user_sessions');
        Schema::dropIfExists('media_folders');
        Schema::dropIfExists('entry_autosaves');
        Schema::table('media', function (Blueprint $table) {
            foreach (['entry_id', 'folder_id'] as $column) {
                if (Schema::hasColumn('media', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
