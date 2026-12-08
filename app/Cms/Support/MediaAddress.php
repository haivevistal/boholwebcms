<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Support;

use App\Sdk\Hook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps media links on the address the site is being visited at (2.20.4).
 *
 * Laravel builds upload links from APP_URL. When APP_URL doesn't match the address in the browser, every image is
 * broken: a local site installed at http://localhost or http://127.0.0.1:8000 and opened at https://mysite.test, or a
 * site moved from http to https. This follows the current address when:
 *  - it is the same host as APP_URL and the visit is over https (APP_URL still says http) — never the other way; or
 *  - the site is local: the visited host is local (localhost, 127.0.0.1, *.test, *.local, *.localhost, …) and APP_URL
 *    is local too, or APP_ENV=local.
 * A live site whose APP_URL is its public address is never changed, so a forged Host header can't move its links.
 * Change the decision with the `media:base_url` modifier ($url, $request, $appUrl).
 */
class MediaAddress
{
    public const LOCAL_SUFFIXES = ['.test', '.local', '.localhost', '.lan', '.internal', '.home.arpa'];

    public static function apply(?Request $request = null): void
    {
        if (app()->runningInConsole()) {
            return;
        }
        $request ??= request();
        $disk = (string) config('cms.media.disk', 'public');
        if ((string) config("filesystems.disks.{$disk}.driver") !== 'local') {
            return;
        }

        $appUrl = rtrim((string) config('app.url'), '/');
        $base = self::baseFor($request, $appUrl, app()->environment('local'));
        $base = Hook::process('media:base_url', $base, $request, $appUrl);
        if (! is_string($base) || $base === '') {
            return;
        }

        config(["filesystems.disks.{$disk}.url" => rtrim($base, '/').'/storage']);
        Storage::forgetDisk($disk);
    }

    /** The site address media links should use, or null to keep APP_URL. */
    public static function baseFor(Request $request, string $appUrl, bool $localEnv = false): ?string
    {
        $current = rtrim($request->getSchemeAndHttpHost().$request->getBaseUrl(), '/');
        if ($current === '' || strcasecmp($current, $appUrl) === 0) {
            return null;
        }

        $appHost = strtolower((string) parse_url($appUrl, PHP_URL_HOST));
        $host = strtolower($request->getHost());

        // Same site, now on https.
        if ($appHost !== '' && $appHost === $host && $request->isSecure() && str_starts_with(strtolower($appUrl), 'http://')) {
            return $current;
        }

        if (self::isLocal($host) && ($localEnv || $appHost === '' || self::isLocal($appHost))) {
            return $current;
        }

        return null;
    }

    public static function isLocal(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));
        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return true;
        }
        if (str_starts_with($host, '127.')) {
            return true;
        }
        foreach (self::LOCAL_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Try to (re)create public/storage → storage/app/public (2.20.5). Replaces a link that leads nowhere (copied or
     * unzipped from another computer); never touches a real folder that has files in it. Tried at most every
     * 10 minutes. Returns whether the link works afterwards.
     */
    public static function repairLink(bool $force = false): bool
    {
        if (self::linkWorks()) {
            return true;
        }
        if (! $force && ! \Illuminate\Support\Facades\Cache::add('cms:storage_link_repair', 1, 600)) {
            return false;
        }

        $link = public_path('storage');
        $target = storage_path('app/public');
        try {
            if (! is_dir($target)) {
                @mkdir($target, 0775, true);
            }
            if (is_link($link) || (is_file($link) && filesize($link) < 1024)) {
                // A dead link, or the text file a zip leaves on Windows where the link was.
                @unlink($link) || @rmdir($link);
            } elseif (is_dir($link) && count(array_diff((array) @scandir($link), ['.', '..', '.gitignore'])) === 0) {
                @rmdir($link);
            }
            if (! file_exists($link)) {
                app('files')->link($target, $link); // symlink, or a junction on Windows
            }
        } catch (\Throwable) {
        }
        clearstatcache(true);

        return self::linkWorks();
    }

    /** Does public/storage reach storage/app/public? */
    public static function linkWorks(): bool
    {
        $link = realpath(public_path('storage'));
        $target = realpath(storage_path('app/public'));

        return $link !== false && $target !== false && $link === $target;
    }
}
