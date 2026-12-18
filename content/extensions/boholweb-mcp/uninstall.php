<?php

defined('CMS_UNINSTALL_EXTENSION') || exit;

use App\Sdk\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

foreach (['bwmcp_activity', 'bwmcp_tokens', 'bwmcp_connections'] as $table) {
    Schema::dropIfExists($table);
}
DB::table('migrations')->where('migration', '2026_12_18_000000_create_bwmcp_tables')->delete();
if (Setting::get('bwmcp_discovery_file')) {
    foreach (['oauth-protected-resource/mcp', 'oauth-authorization-server'] as $name) {
        @unlink(public_path('.well-known/'.$name));
    }
    @rmdir(public_path('.well-known/oauth-protected-resource'));
}
foreach (['bwmcp_paused', 'bwmcp_max_access', 'bwmcp_discovery_file'] as $name) {
    Setting::forget($name);
}
