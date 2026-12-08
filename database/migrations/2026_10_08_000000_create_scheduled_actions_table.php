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
 * 1.6: Tools → Scheduled Tasks (a queue of events to trigger later).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('scheduled_actions')) {
            Schema::create('scheduled_actions', function (Blueprint $table) {
                $table->id();
                $table->string('hook', 191)->index();
                $table->text('args')->nullable();          // JSON list
                $table->string('args_hash', 64)->index();  // to find "the same" action quickly
                $table->string('group', 100)->default('')->index();
                $table->string('status', 20)->default('pending')->index();
                $table->timestamp('scheduled_at')->nullable()->index();
                $table->unsignedInteger('interval')->nullable(); // seconds, for recurring actions
                $table->unsignedTinyInteger('priority')->default(10);
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->string('claim', 40)->nullable()->index();
                $table->timestamp('last_attempt_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'scheduled_at']);
            });
        }
        if (! Schema::hasTable('scheduled_action_logs')) {
            Schema::create('scheduled_action_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('action_id')->constrained('scheduled_actions')->cascadeOnDelete();
                $table->text('message');
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_action_logs');
        Schema::dropIfExists('scheduled_actions');
    }
};
