<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Support;

/**
 * Copies the public files of extensions and templates (CSS, JS, images, fonts)
 * into public/content/… so the web server can serve them directly.
 *
 * Why: many nginx setups (CloudPanel, Forge, Ploi, …) have a rule like
 * `location ~* \.(css|js|png…)$ { try_files $uri =404; }` that answers
 * static-looking URLs from disk without ever asking PHP — so the
 * /content/{templates|extensions}/… route can't serve them and they 404.
 * With a real copy under public/, every server finds them.
 *
 * Only allow-listed static extensions are copied — never PHP or config
 * files. A copy is refreshed when its source file changes, and the whole
 * mirror is cleared when extensions/templates are activated, updated or deleted.
 * If public/content is a symlink to content/ (manual setup) nothing is
 * copied. Turn off with CMS_PUBLISH_ASSETS=false.
 */
class AssetPublisher
{
    protected const NEVER = ['composer.json', 'composer.lock', 'package.json', 'package-lock.json', 'template.json'];

    protected const MAX_FILES = 3000;

    /** @var array<string,bool> directories already handled in this request */
    protected static array $done = [];

    public static function enabled(): bool
    {
        return (bool) config('cms.publish_assets', true);
    }

    public static function root(): string
    {
        return public_path(trim(config('cms.content_url_prefix', 'content'), '/'));
    }

    /**
     * Make sure the file behind Site::contentUrl($relative) exists under public/.
     * $relative looks like "templates/aurora/dist/template.css".
     */
    public static function ensure(string $relative): void
    {
        $relative = ltrim(str_replace('\\', '/', strtok($relative, '?#') ?: ''), '/');
        if (! self::enabled() || ! preg_match('#^(templates|extensions)/[^/]+/.+\.([A-Za-z0-9]+)$#', $relative, $m) || str_contains($relative, '..')) {
            return;
        }
        if (! in_array(strtolower($m[2]), (array) config('cms.public_asset_extensions', []), true)) {
            return;
        }

        $root = self::root();
        if (is_link($root)) {
            return; // public/content → content/ symlink already serves everything
        }

        [$type, $rest] = explode('/', $relative, 2);
        $sourceRoot = rtrim((string) config($type === 'extensions' ? 'cms.extensions_path' : 'cms.templates_path'), '/');
        $source = $sourceRoot.'/'.$rest;
        if (! is_file($source)) {
            return;
        }

        $target = $root.'/'.$relative;
        if (is_file($target) && filemtime($target) >= filemtime($source) && filesize($target) === filesize($source)) {
            return;
        }

        // Copy the file's whole folder (static files only) so relative URLs
        // inside CSS — fonts, images, chunks — keep working.
        $dir = dirname($source);
        if (isset(self::$done[$dir])) {
            return;
        }
        self::$done[$dir] = true;

        try {
            self::mirror($dir, dirname($target), $sourceRoot);
        } catch (\Throwable $e) {
            // public/ not writable: fall back to the PHP route silently.
            if (function_exists('report')) {
                report($e);
            }
        }
    }

    /** Remove every published copy (they are re-created on demand). */
    public static function flush(): void
    {
        $root = self::root();
        self::$done = [];
        if (is_link($root) || ! is_dir($root)) {
            return;
        }
        foreach (['templates', 'extensions'] as $type) {
            \App\Cms\Updates\CoreUpdater::deleteDirectory($root.'/'.$type);
        }
    }

    protected static function mirror(string $from, string $to, string $sourceRoot): void
    {
        // Never mirror a whole extensions/ or templates/ folder.
        if (rtrim($from, '/') === rtrim($sourceRoot, '/')) {
            return;
        }
        $allowed = (array) config('cms.public_asset_extensions', []);
        $count = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS),
                // Skip symlinks and source/dependency folders.
                fn (\SplFileInfo $f) => ! $f->isLink() && ! ($f->isDir() && in_array($f->getFilename(), ['node_modules', 'src', 'vendor', '.git'], true))
            )
        );

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->isLink()) {
                continue;
            }
            $ext = strtolower($file->getExtension());
            if (! in_array($ext, $allowed, true) || in_array($file->getFilename(), self::NEVER, true)) {
                continue;
            }
            if (++$count > self::MAX_FILES) {
                break;
            }
            $dest = $to.'/'.substr($file->getPathname(), strlen($from) + 1);
            if (is_file($dest) && filemtime($dest) >= $file->getMTime() && filesize($dest) === $file->getSize()) {
                continue;
            }
            if (! is_dir(dirname($dest)) && ! @mkdir(dirname($dest), 0755, true) && ! is_dir(dirname($dest))) {
                throw new \RuntimeException('Cannot create '.dirname($dest));
            }
            if (! @copy($file->getPathname(), $dest)) {
                throw new \RuntimeException('Cannot copy '.$file->getPathname());
            }
            // 2.24.2: the copy keeps its source's time. A source dated in the future (a zip made in a timezone ahead of
            // the server's) otherwise always looked newer than its fresh copy, so it was copied again on every request
            // — and the joined stylesheet, named after its parts' times, got a new name each time.
            @touch($dest, $file->getMTime());
        }
    }
}
