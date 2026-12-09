<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Updates;

use RuntimeException;
use ZipArchive;

/**
 * Low-level file work for a core update: extract a release package, check
 * it, and swap the core folders in place with a backup + automatic rollback.
 *
 * Only the "core paths" are replaced (app/, vendor/, config/, …). Everything
 * site-specific is left alone: .env, storage/ (uploads, logs, sessions),
 * content/ (extensions & templates), public/storage and anything else not listed.
 *
 * Plain PHP (no Laravel) so it can be tested standalone and keeps working
 * while the files of the running application are being replaced.
 */
class CoreUpdater
{
    /** Default list of paths (relative to the project root) owned by the core. */
    public const CORE_PATHS = [
        'app',
        'bootstrap/app.php',
        'bootstrap/providers.php',
        'bootstrap/preinstall.php',
        'bootstrap/ssr',    // server-side rendering bundle (2.21.2)
        'config',
        'database/migrations',
        'database/seeders',
        'database/factories',
        'lang',
        'resources',
        'routes',
        'template-kit',
        'theme-kit',        // pre-1.3 name: removed on update
        'tools',
        'vendor',
        'public/build',
        'public/index.php',
        'public/.htaccess',
        'artisan',
        'composer.json',
        'composer.lock',
        'package.json',
        'package-lock.json',
        'vite.config.js',
        '.env.example',
        'CHANGELOG.md',
        'LICENSE',
        'NOTICE.md',
        'README.md',
    ];

    /** Files every release package must contain. */
    public const REQUIRED_FILES = ['artisan', 'bootstrap/app.php', 'config/cms.php', 'vendor/autoload.php', 'public/index.php', 'public/build/manifest.json'];

    /** @param  array<int,string>  $corePaths */
    public function __construct(
        protected string $basePath,
        protected array $corePaths = self::CORE_PATHS,
    ) {
        $this->basePath = rtrim($basePath, '/\\');
    }

    public function corePaths(): array
    {
        return $this->corePaths;
    }

    /* ------------------------------------------------------------------ */

    /**
     * Safely extract the release zip into $workDir and return the folder that
     * holds the package (zips may wrap everything in one top-level folder).
     */
    public function extract(string $zipPath, string $workDir, int $maxFiles = 60000, int $maxBytes = 600 * 1024 * 1024): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is required to install updates.');
        }
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('The downloaded update is not a valid zip archive.');
        }

        try {
            if ($zip->numFiles > $maxFiles) {
                throw new RuntimeException("The update package contains too many files (limit {$maxFiles}).");
            }
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $total += (int) ($zip->statIndex($i)['size'] ?? 0);
                $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if ($name === '' || str_starts_with($name, '/') || preg_match('#(^|/)\.\.(/|$)#', $name) || preg_match('#^[a-zA-Z]:#', $name)) {
                    throw new RuntimeException("Unsafe path in update package: {$name}");
                }
            }
            if ($total > $maxBytes) {
                throw new RuntimeException('The update package is too large when extracted.');
            }

            self::deleteDirectory($workDir);
            self::ensureDirectory($workDir);
            if (! $zip->extractTo($workDir)) {
                throw new RuntimeException('Could not extract the update package (is the storage folder writable?).');
            }
        } finally {
            $zip->close();
        }

        self::deleteDirectory($workDir.'/__MACOSX');
        $entries = array_values(array_diff(scandir($workDir) ?: [], ['.', '..']));

        return count($entries) === 1 && is_dir($workDir.'/'.$entries[0]) ? $workDir.'/'.$entries[0] : $workDir;
    }

    /** Make sure the package is a complete BoholwebCMS release of $expectedVersion. */
    public function validate(string $packageRoot, ?string $expectedVersion = null): string
    {
        foreach (self::REQUIRED_FILES as $file) {
            if (! is_file($packageRoot.'/'.$file)) {
                throw new RuntimeException("The update package is incomplete (missing {$file}).");
            }
        }
        $version = self::readVersion($packageRoot);
        if ($version === null) {
            throw new RuntimeException('Could not read the version number from the update package.');
        }
        if ($expectedVersion !== null && $version !== $expectedVersion) {
            throw new RuntimeException("The package contains version {$version}, but {$expectedVersion} was expected.");
        }

        return $version;
    }

    /**
     * Things that would make the swap fail, as human-readable messages.
     *
     * @return array<int,string>
     */
    public function problems(int $packageBytes = 0): array
    {
        $problems = [];
        $dirs = [$this->basePath];
        foreach ($this->corePaths as $path) {
            $full = $this->basePath.'/'.$path;
            $dirs[] = dirname($full);
            if (is_dir($full)) {
                $dirs[] = $full;
            }
        }
        foreach (array_unique($dirs) as $dir) {
            if (is_dir($dir) && ! is_writable($dir)) {
                $problems[] = 'Not writable by the web server: '.$this->relative($dir).'/';
            }
        }
        if ($packageBytes > 0 && function_exists('disk_free_space')) {
            $free = @disk_free_space($this->basePath);
            // zip + extracted copy + headroom
            if ($free !== false && $free < $packageBytes * 4) {
                $problems[] = sprintf('Not enough free disk space (need about %d MB).', ceil($packageBytes * 4 / 1048576));
            }
        }

        return $problems;
    }

    /**
     * Replace the core paths with the ones from $packageRoot. The current
     * files are moved into $backupDir first; if anything fails, everything
     * done so far is rolled back and the exception is rethrown.
     *
     * @return array<int,array{path:string,backup:bool,installed:bool}> journal
     */
    public function swap(string $packageRoot, string $backupDir): array
    {
        self::ensureDirectory($backupDir);
        $journal = [];

        try {
            foreach ($this->corePaths as $path) {
                $old = $this->basePath.'/'.$path;
                $new = $packageRoot.'/'.$path;
                $entry = ['path' => $path, 'backup' => false, 'installed' => false];

                if (! file_exists($new) && ! file_exists($old)) {
                    continue;
                }
                if (file_exists($old) || is_link($old)) {
                    $bak = $backupDir.'/'.$path;
                    self::ensureDirectory(dirname($bak));
                    self::move($old, $bak);
                    $entry['backup'] = true;
                }
                $journal[] = $entry;
                if (file_exists($new)) {
                    self::ensureDirectory(dirname($old));
                    self::move($new, $old);
                    $journal[count($journal) - 1]['installed'] = true;
                }
            }
        } catch (\Throwable $e) {
            $this->rollback($journal, $backupDir);
            throw new RuntimeException('Updating files failed and the previous version was restored: '.$e->getMessage(), 0, $e);
        }

        file_put_contents($backupDir.'/.journal.json', json_encode($journal, JSON_PRETTY_PRINT));
        $this->clearBootstrapCache();

        return $journal;
    }

    /** Put back everything recorded in $journal (newest first). */
    public function rollback(array $journal, string $backupDir): void
    {
        foreach (array_reverse($journal) as $entry) {
            $old = $this->basePath.'/'.$entry['path'];
            if ($entry['installed']) {
                self::delete($old);
            }
            if ($entry['backup'] && file_exists($backupDir.'/'.$entry['path'])) {
                self::ensureDirectory(dirname($old));
                self::move($backupDir.'/'.$entry['path'], $old);
            }
        }
        $this->clearBootstrapCache();
    }

    /** Cached config/routes/services must be rebuilt from the new code. */
    public function clearBootstrapCache(): void
    {
        foreach (glob($this->basePath.'/bootstrap/cache/*.php') ?: [] as $file) {
            @unlink($file);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    /* ------------------------------------------------------------------ */

    public static function readVersion(string $root): ?string
    {
        $config = @file_get_contents($root.'/config/cms.php');

        return $config && preg_match("/'version'\s*=>\s*'([^']+)'/", $config, $m) ? $m[1] : null;
    }

    public static function move(string $from, string $to): void
    {
        if (@rename($from, $to)) {
            return;
        }
        // rename() fails across file systems: copy, then remove the source.
        if (is_dir($from) && ! is_link($from)) {
            self::copyDirectory($from, $to);
            self::deleteDirectory($from);
        } else {
            if (! @copy($from, $to)) {
                throw new RuntimeException('Could not move '.$from.' to '.$to);
            }
            @chmod($to, fileperms($from) & 0777);
            @unlink($from);
        }
    }

    public static function copyDirectory(string $from, string $to): void
    {
        self::ensureDirectory($to);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $item) {
            $target = $to.'/'.substr($item->getPathname(), strlen($from) + 1);
            if ($item->isDir()) {
                self::ensureDirectory($target);
            } elseif (! @copy($item->getPathname(), $target)) {
                throw new RuntimeException('Could not copy '.$item->getPathname());
            }
        }
    }

    public static function delete(string $path): void
    {
        if (is_dir($path) && ! is_link($path)) {
            self::deleteDirectory($path);
        } elseif (file_exists($path) || is_link($path)) {
            @unlink($path);
        }
    }

    public static function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        if (is_link($dir)) {
            @unlink($dir);

            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    public static function ensureDirectory(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException('Could not create folder '.$dir);
        }
    }

    protected function relative(string $path): string
    {
        $rel = ltrim(substr($path, strlen($this->basePath)), '/\\');

        return $rel === '' ? '(site root)' : $rel;
    }
}
