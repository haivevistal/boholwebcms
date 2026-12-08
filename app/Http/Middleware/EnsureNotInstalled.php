<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Middleware;

use App\Sdk\Site;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locks the web installer once BoholwebCMS is installed.
 * To reinstall, delete storage/app/.cms-installed (and the database tables).
 */
class EnsureNotInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Site::installed() || self::alreadyHasSite()) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'BoholwebCMS is already installed.'], 403)
                : redirect('/admin');
        }

        return $next($request);
    }

    /**
     * The "installed" marker file can go missing (a restore or copy that skipped storage/). If the configured database
     * already holds accounts, this is an installed site: put the marker back and keep the installer shut, so nobody
     * can run it to make themselves an administrator (2.21.1).
     */
    protected static function alreadyHasSite(): bool
    {
        if (! config('app.key')) {
            return false;
        }
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('users') && \Illuminate\Support\Facades\DB::table('users')->exists()) {
                $marker = (string) config('cms.installed_marker');
                @mkdir(dirname($marker), 0755, true);
                @file_put_contents($marker, date('c')."\n");

                return true;
            }
        } catch (\Throwable) {
            // No database yet (a real new install) — or the site's database is down: then keep the installer shut too.
            return (bool) env('CMS_INSTALLED_AT') || (env('DB_CONNECTION', 'sqlite') !== 'sqlite' && env('DB_HOST') && env('DB_DATABASE') && env('DB_USERNAME'));
        }

        return false;
    }
}
