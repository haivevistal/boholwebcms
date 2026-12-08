<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Extensions\ExtensionManager;

/**
 * Helpers for extension code: lifecycle callbacks, paths and URLs.
 *
 *   Extension::onActivate(__FILE__, fn () => Setting::add('my_option', 1));
 *   Asset::script('my-ext', Extension::url(__FILE__, 'assets/app.js'));
 */
final class Extension
{
    public static function onActivate(string $file, callable $callback): void
    {
        if ($key = app(ExtensionManager::class)->keyForFile($file)) {
            Hook::on("extension:activate:{$key}", $callback);
        }
    }

    public static function onDeactivate(string $file, callable $callback): void
    {
        if ($key = app(ExtensionManager::class)->keyForFile($file)) {
            Hook::on("extension:deactivate:{$key}", $callback);
        }
    }

    public static function onUninstall(string $file, callable $callback): void
    {
        if ($key = app(ExtensionManager::class)->keyForFile($file)) {
            Hook::on("extension:uninstall:{$key}", $callback);
        }
    }

    /** Is an extension active? Accepts "folder/main.php" or just "folder". */
    public static function active(string $key): bool
    {
        $manager = app(ExtensionManager::class);
        if (! str_contains($key, '/') && ! str_ends_with($key, '.php')) {
            foreach ($manager->activeKeys() as $active) {
                if (str_starts_with($active, $key.'/')) {
                    return true;
                }
            }

            return false;
        }

        return $manager->isActive($key);
    }

    /** "folder/main.php" for the extension that contains $file. */
    public static function key(string $file): string
    {
        return app(ExtensionManager::class)->keyForFile($file) ?? basename($file);
    }

    /** Folder of $file, with a trailing slash. */
    public static function path(string $file): string
    {
        return rtrim(dirname($file), '/').'/';
    }

    /** Public URL of a file inside an extension: Extension::url(__FILE__, 'assets/app.js') */
    public static function url(string $file, string $path = ''): string
    {
        $root = realpath((string) config('cms.extensions_path')) ?: (string) config('cms.extensions_path');
        $dir = realpath(dirname($file)) ?: dirname($file);
        $relative = trim(str_replace('\\', '/', substr($dir, strlen($root))), '/');

        return Site::contentUrl('extensions/'.$relative.($path !== '' ? '/'.ltrim($path, '/') : ''));
    }
}
