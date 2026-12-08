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
 * API keys for the REST API (Profile → API Keys). Sites that ran 1.7 have the
 * same table as "application_passwords"; it is renamed in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('api_keys')) {
            return;
        }
        if (Schema::hasTable('application_passwords')) {
            Schema::rename('application_passwords', 'api_keys');
            if (Schema::hasColumn('api_keys', 'capabilities')) {
                Schema::table('api_keys', fn (Blueprint $table) => $table->renameColumn('capabilities', 'scopes'));
            }

            return;
        }
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('prefix', 12)->index();      // first characters, to find the key quickly
            $table->string('hash', 64);                 // HMAC-SHA256 of the full key
            $table->text('scopes')->nullable();         // JSON list to limit the key (null = all of the user's permissions)
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_keys');
    }
};
