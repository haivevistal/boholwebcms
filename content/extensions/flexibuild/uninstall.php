<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Runs when the extension is deleted: removes its tables and options. Entry meta (_flx_*) is
 * removed too; page content keeps the last static copy of each design.
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

defined('CMS_LOADED') || exit;

foreach (['flx_templates', 'flx_revisions', 'flx_form_submissions'] as $table) {
    try {
        Schema::dropIfExists($table);
    } catch (\Throwable) {
    }
}
foreach (['flexibuild_global', 'flexibuild_global_css', 'flexibuild_global_fonts', 'flexibuild_entry_types', 'flexibuild_google_fonts', 'flexibuild_shortcodes', 'flexibuild_override_template', 'flexibuild_header_scope', 'flexibuild_swap_header', 'flexibuild_swap_footer', 'flexibuild_scope_v2', 'flexibuild_footer_scope'] as $opt) {
    if (class_exists('App\\Sdk\\Setting')) {
        App\Sdk\Setting::forget($opt);
    }
}
foreach (['entry_meta', 'post_meta'] as $metaTable) {
    try {
        if (Schema::hasTable($metaTable)) {
            DB::table($metaTable)->where('meta_key', 'like', '\_flx\_%')->delete();
            break;
        }
    } catch (\Throwable) {
    }
}
try {
    \Illuminate\Support\Facades\Storage::disk('public')->deleteDirectory('flexibuild');
} catch (\Throwable) {
}
