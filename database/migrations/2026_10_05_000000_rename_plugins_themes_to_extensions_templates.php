<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

use App\Cms\Install\RenameUpgrade;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * 1.3: Plugins → Extensions, Themes → Templates (folders, options, capabilities).
 * Safe on fresh installs. (2.0 renames everything again: see NamesUpgrade.)
 */
return new class extends Migration
{
    public function up(): void
    {
        $log = (new RenameUpgrade(base_path()))->run();
        if ($log) {
            Log::info('BoholwebCMS 1.3 rename upgrade', $log);
        }

        if (function_exists('app') && app()->bound(\App\Cms\Support\Options::class)) {
            app(\App\Cms\Support\Options::class)->flush();
        }
    }

    public function down(): void
    {
        // Not reversible.
    }
};
