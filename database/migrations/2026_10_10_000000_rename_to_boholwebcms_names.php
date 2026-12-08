<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

use App\Cms\Install\NamesUpgrade;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * 2.0: settings, permissions and pending scheduled tasks move to the
 * BoholwebCMS names (site_title, settings.manage, entry:saved …).
 * Safe on fresh installs and when run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $log = (new NamesUpgrade)->run();
        if ($log) {
            Log::info('BoholwebCMS 2.0 names upgrade', $log);
        }

        foreach ([\App\Cms\Support\Options::class, \App\Cms\Support\Permissions::class] as $cache) {
            if (app()->bound($cache)) {
                app($cache)->flush();
            }
        }
    }

    public function down(): void
    {
        // Not reversible: 2.0 code only understands the new names.
    }
};
