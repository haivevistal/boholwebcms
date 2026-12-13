<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use FlexiBuild\Storage;

if (! class_exists(Storage::class)) {
    require_once __DIR__.'/../src/Compat.php';
    require_once __DIR__.'/../src/Storage.php';
}

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('flx_templates')) {
            Schema::create('flx_templates', fn (Blueprint $t) => Storage::templatesSchema($t));
        }
        if (! Schema::hasTable('flx_revisions')) {
            Schema::create('flx_revisions', fn (Blueprint $t) => Storage::revisionsSchema($t));
        }
        if (! Schema::hasTable('flx_form_submissions')) {
            Schema::create('flx_form_submissions', fn (Blueprint $t) => Storage::submissionsSchema($t));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('flx_form_submissions');
        Schema::dropIfExists('flx_revisions');
        Schema::dropIfExists('flx_templates');
    }
};
