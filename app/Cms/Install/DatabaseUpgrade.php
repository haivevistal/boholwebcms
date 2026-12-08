<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Install;

use App\Cms\Support\Options;
use App\Sdk\Hook;
use App\Sdk\Site;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Brings the database up to date when the core files were replaced by hand
 * (FTP, git pull, a new zip) instead of with the one-click updater, which
 * runs the migrations itself.
 *
 * At boot, once per version (remembered in storage/app/.cms-db-version), it
 * compares database/migrations with the `migrations` table and runs the
 * missing ones — e.g. the 2.0 migration that converts 1.x settings and
 * permissions — before anything reads them.
 *
 * Event: `core:database_upgraded` (array $migrations).
 */
class DatabaseUpgrade
{
    public static function flagFile(): string
    {
        return storage_path('app/.cms-db-version');
    }

    public static function ensure(): void
    {
        $version = Site::version();
        if (@file_get_contents(static::flagFile()) === $version) {
            return;
        }

        try {
            if (! Schema::hasTable('migrations')) {
                return; // not installed yet
            }
            $pending = static::pending();
            if ($pending) {
                $lock = fopen(storage_path('app/.cms-schema.lock'), 'c');
                if (! $lock || ! flock($lock, LOCK_EX)) {
                    return;
                }
                try {
                    if (static::pending()) {
                        @set_time_limit(0);
                        Artisan::call('migrate', ['--force' => true]);
                        app(Options::class)->flush();
                        Log::info('BoholwebCMS '.$version.': database updated after a manual file update', $pending);
                        Hook::trigger('core:database_upgraded', $pending);
                    }
                } finally {
                    flock($lock, LOCK_UN);
                    fclose($lock);
                }
            }
            @file_put_contents(static::flagFile(), $version);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Core migrations that have not run yet. @return array<int, string> */
    public static function pending(): array
    {
        $files = array_map(fn ($f) => basename($f, '.php'), glob(database_path('migrations/*.php')) ?: []);
        $ran = DB::table('migrations')->pluck('migration')->all();

        return array_values(array_diff($files, $ran));
    }
}
