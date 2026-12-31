<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Extensions;

use App\Sdk\Hook;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Safely extracts an uploaded extension/template .zip into a content directory.
 */
class ZipInstaller
{
    /**
     * @param  callable(string $dir): bool  $validate  receives the extracted package folder
     * @return string  the installed folder name
     */
    public function install(string $zipPath, string $targetRoot, callable $validate, bool $overwrite = false): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is required to install packages.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('The uploaded file is not a valid zip archive.');
        }

        // Reject zip bombs: too many entries or too much uncompressed data.
        $maxFiles = (int) Hook::process('package:zip_max_files', 10000);
        $maxBytes = (int) Hook::process('package:zip_max_bytes', 300 * 1024 * 1024);
        if ($zip->numFiles > $maxFiles) {
            $zip->close();
            throw new RuntimeException("The archive contains too many files (limit {$maxFiles}).");
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $total += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        if ($total > $maxBytes) {
            $zip->close();
            throw new RuntimeException('The archive is too large when extracted.');
        }

        // Reject path traversal and absolute paths before extracting anything.
        $roots = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if ($name === '' || str_starts_with($name, '/') || preg_match('#(^|/)\.\.(/|$)#', $name) || preg_match('#^[a-zA-Z]:#', $name)) {
                $zip->close();
                throw new RuntimeException("Unsafe path in archive: {$name}");
            }
            if (str_starts_with($name, '__MACOSX/')) {
                continue;
            }
            $roots[explode('/', $name)[0]] = true;
        }

        $tmp = storage_path('app/tmp/'.Str::random(16));
        File::ensureDirectoryExists($tmp);

        try {
            if (! $zip->extractTo($tmp)) {
                throw new RuntimeException('Could not extract the archive.');
            }
            $zip->close();
            File::deleteDirectory($tmp.'/__MACOSX');

            // Package either sits inside a single top-level folder or at the zip root.
            $entries = array_values(array_filter(scandir($tmp), fn ($e) => ! in_array($e, ['.', '..'], true)));
            if (count($entries) === 1 && is_dir($tmp.'/'.$entries[0])) {
                $folder = $entries[0];
                $source = $tmp.'/'.$folder;
            } else {
                $folder = Str::slug(pathinfo($zipPath, PATHINFO_FILENAME)) ?: 'package-'.Str::random(6);
                $source = $tmp;
            }

            $folder = Str::slug($folder) ?: $folder;

            if (! $validate($source)) {
                throw new RuntimeException('The package is not valid (missing required header/manifest).');
            }

            $destination = rtrim($targetRoot, '/').'/'.$folder;
            if (is_dir($destination)) {
                if (! $overwrite) {
                    throw new RuntimeException("Destination folder already exists: {$folder}. Delete it first or choose 'replace'.");
                }
                // Package history keeps a snapshot of the folder being replaced.
                Hook::trigger('package:replacing', $destination, $folder);
                File::deleteDirectory($destination);
            }

            File::ensureDirectoryExists($targetRoot);
            if (! File::moveDirectory($source, $destination)) {
                File::copyDirectory($source, $destination);
            }
            self::refreshCode($destination);
            Hook::trigger('package:installed', $folder, $destination);

            return $folder;
        } finally {
            File::deleteDirectory($tmp);
        }
    }

    /**
     * Make PHP run the new files. OPcache compares only a file's date, so a replaced file with the same date (zips
     * with fixed dates), or a server that never checks dates, would keep running the old code.
     */
    public static function refreshCode(string $dir): void
    {
        if (! function_exists('opcache_invalidate')) {
            return;
        }
        clearstatcache(true);
        try {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (strtolower($file->getExtension()) === 'php') {
                    @opcache_invalidate($file->getPathname(), true);
                }
            }
        } catch (\Throwable) {
            // The package is in place; an unreadable folder must not undo that.
        }
    }
}
