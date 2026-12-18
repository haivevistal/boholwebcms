<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bwmcp_connections')) {
            Schema::create('bwmcp_connections', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->index();
                $t->string('client_name', 120);
                $t->string('redirect_host', 190);
                $t->string('access', 10);
                $t->string('last_ip', 45)->nullable();
                $t->timestamp('last_used_at')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
        // Sign-in codes, access tokens and refresh tokens. Only keyed hashes are stored, never the tokens.
        if (! Schema::hasTable('bwmcp_tokens')) {
            Schema::create('bwmcp_tokens', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('connection_id')->index();
                $t->string('kind', 10);
                $t->string('hash', 64)->unique();
                $t->text('data')->nullable();
                $t->unsignedBigInteger('expires_at')->index();
                $t->unsignedBigInteger('used_at')->nullable();
            });
        }
        if (! Schema::hasTable('bwmcp_activity')) {
            Schema::create('bwmcp_activity', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('connection_id')->index();
                $t->unsignedBigInteger('user_id');
                $t->string('tool', 60);
                $t->string('summary', 300)->default('');
                $t->boolean('changes')->default(false);
                $t->boolean('ok')->default(true);
                $t->timestamp('created_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bwmcp_activity');
        Schema::dropIfExists('bwmcp_tokens');
        Schema::dropIfExists('bwmcp_connections');
    }
};
