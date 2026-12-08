<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boholwebai_conversations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('title', 190)->default('');
            $t->string('provider', 40);
            $t->string('model', 120);
            $t->unsignedBigInteger('build_id')->nullable();
            $t->string('source', 20)->default('chat');           // chat | mcp
            $t->json('state')->nullable();                         // pending tool results, turn counters
            $t->unsignedBigInteger('tokens_in')->default(0);
            $t->unsignedBigInteger('tokens_out')->default(0);
            $t->timestamps();
        });

        Schema::create('boholwebai_messages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('conversation_id')->index();
            $t->string('role', 16);                                // user | assistant
            $t->longText('content');                               // neutral JSON blocks
            $t->longText('raw')->nullable();                       // provider output to replay
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('boholwebai_builds', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('conversation_id')->nullable()->index();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('template_slug', 60)->nullable();
            $t->string('status', 30)->default('draft');            // draft | awaiting_approval | active | rolled_back | discarded | failed
            $t->json('plan')->nullable();                          // pages, menus, widgets, reading
            $t->json('snapshot')->nullable();                      // site state before activation
            $t->json('log')->nullable();
            $t->timestamp('activated_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boholwebai_builds');
        Schema::dropIfExists('boholwebai_messages');
        Schema::dropIfExists('boholwebai_conversations');
    }
};
