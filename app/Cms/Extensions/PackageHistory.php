<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Extensions;

use App\Cms\Content\Revisions;
use App\Models\PackageRevision;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Setting;
use FilesystemIterator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * History of extensions and templates.
 *
 *  - File revisions: every save in the Template / Extension File Editor keeps the file's text (and the text it
 *    replaced), so one file can be compared and put back. Kept: Configuration → Writing → Revisions to keep.
 *  - Snapshots: before a package's folder is replaced — an update, an uploaded zip with "replace", a directory
 *    install, the bundled refresh, or a restore — its files are zipped to storage/app/package-history, so the whole
 *    extension or template can go back to that version. Kept: Configuration → Writing → Package versions to keep.
 *
 * Restoring never touches the database: an extension's data and migrations stay as they are.
 */
class PackageHistory
{
    public const DEFAULT_SNAPSHOTS = 3;

    /** Folders never put in a snapshot. */
    public const EXCLUDE = ['node_modules', '.git'];

    private ?string $nextNote = null;

    private bool $restoring = false;

    public function register(): void
    {
        // ZipInstaller is about to replace an installed folder.
        Hook::on('package:replacing', function (string $destination) {
            if ($this->restoring) {
                return;
            }
            try {
                if ($found = $this->identify($destination)) {
                    $this->snapshot($found[0], $found[1], $this->nextNote ?? __('Before it was replaced'));
                }
            } catch (Throwable $e) {
                if (function_exists('report')) {
                    report($e);
                }
            } finally {
                $this->nextNote = null;
            }
        });
        // Deleted for good: its history goes too.
        Hook::on('extension:deleted', fn ($key) => is_string($key) && $this->forget('extension', str_contains($key, '/') ? explode('/', $key)[0] : basename($key, '.php')));
        Hook::on('template:deleted', fn ($slug) => is_string($slug) && $this->forget('template', $slug));
    }

    /** The note for the next snapshot (e.g. "Before updating to 2.1.0"). */
    public function noteNext(string $note): void
    {
        $this->nextNote = $note;
    }

    public static function snapshotsToKeep(): int
    {
        return max(0, (int) Hook::process('package_history:snapshots_keep', (int) Setting::get('package_snapshots_keep', self::DEFAULT_SNAPSHOTS)));
    }

    /**
     * Where a package lives.
     *
     * @return array{type: string, slug: string, name: string, version: string, base: string, root: string, folder: bool, key: string}|null
     */
    public function locate(string $type, string $slug): ?array
    {
        if ($type === 'template') {
            $t = app(TemplateManager::class)->get($slug);

            return $t ? ['type' => 'template', 'slug' => $slug, 'name' => (string) $t['name'], 'version' => (string) ($t['version'] ?? ''), 'base' => $t['dir'], 'root' => $t['dir'], 'folder' => true, 'key' => $slug] : null;
        }
        if ($type === 'extension') {
            foreach (app(ExtensionManager::class)->all() as $key => $e) {
                if ($e['slug'] === $slug) {
                    return ['type' => 'extension', 'slug' => $slug, 'name' => (string) $e['name'], 'version' => (string) ($e['version'] ?? ''),
                        'base' => $e['is_folder'] ? $e['dir'] : $e['file'], 'root' => $e['is_folder'] ? $e['dir'] : dirname($e['file']), 'folder' => (bool) $e['is_folder'], 'key' => $key];
                }
            }
        }

        return null;
    }

    /** [type, slug] of the installed package at this path, or null. */
    public function identify(string $path): ?array
    {
        $real = realpath($path) ?: $path;
        foreach (['extension' => app(ExtensionManager::class)->path(), 'template' => app(TemplateManager::class)->path()] as $type => $root) {
            $root = rtrim(realpath($root) ?: $root, '/');
            if (dirname($real) === $root) {
                $slug = basename($real, '.php');

                return $this->locate($type, $slug) ? [$type, $slug] : null;
            }
        }

        return null;
    }

    /* ------------------------------------------------------------ files */

    /** Keep a file's text (unless it is the same as its newest revision). */
    public function recordFile(string $type, string $slug, string $path, string $contents, ?string $note = null): ?PackageRevision
    {
        if (Revisions::keep() <= 0) {
            return null;
        }
        $hash = hash('sha256', $contents);
        $latest = $this->fileRevisions($type, $slug, $path)->first();
        if ($latest && $latest->hash === $hash) {
            return null;
        }
        $rev = PackageRevision::create([
            'type' => $type, 'slug' => $slug, 'kind' => 'file', 'path' => $path, 'version' => $this->locate($type, $slug)['version'] ?? null,
            'author_id' => Account::id() ?: null, 'content' => $contents, 'size' => strlen($contents), 'hash' => $hash, 'note' => $note,
        ]);
        $ids = PackageRevision::where(['type' => $type, 'slug' => $slug, 'kind' => 'file', 'path' => $path])->orderByDesc('id')->skip(Revisions::keep())->take(10_000)->pluck('id')->all();
        if ($ids) {
            PackageRevision::whereIn('id', $ids)->delete();
        }
        Hook::trigger('package_history:file_recorded', $rev);

        return $rev;
    }

    /** Newest first. */
    public function fileRevisions(string $type, string $slug, string $path)
    {
        return PackageRevision::where(['type' => $type, 'slug' => $slug, 'kind' => 'file', 'path' => $path])->orderByDesc('id')->get();
    }

    /** Before saving in the editor: keep what is on disk now if the history doesn't have it (first edit, or changed by FTP/an update). */
    public function beforeEdit(string $type, string $slug, string $path, string $onDisk): void
    {
        $first = ! $this->fileRevisions($type, $slug, $path)->first();
        $this->recordFile($type, $slug, $path, $onDisk, $first ? __('Before the first edit') : __('Changed outside the editor'));
    }

    /* -------------------------------------------------------- snapshots */

    /** Zip the package as it is now. Null when snapshots are off, nothing changed since the last one, or it is too big. */
    public function snapshot(string $type, string $slug, ?string $note = null): ?PackageRevision
    {
        $keep = self::snapshotsToKeep();
        $pkg = $this->locate($type, $slug);
        if ($keep <= 0 || ! $pkg || ! file_exists($pkg['base']) || ! class_exists(ZipArchive::class)) {
            return null;
        }
        $files = self::listFiles($pkg['base']);
        $bytes = array_sum(array_map('filesize', $files));
        if ($bytes > (int) Hook::process('package_history:max_bytes', 150 * 1024 * 1024, $type, $slug)) {
            return null;
        }
        $hash = self::treeHash($pkg['base'], $files);
        $latest = PackageRevision::where(['type' => $type, 'slug' => $slug, 'kind' => 'snapshot'])->orderByDesc('id')->first();
        if ($latest && $latest->hash === $hash && is_file(storage_path('app/'.$latest->archive))) {
            return null;
        }

        $relative = 'package-history/'.$type.'/'.$slug.'/'.date('Ymd-His').'-'.preg_replace('/[^0-9A-Za-z.-]/', '', $pkg['version'] ?: 'unknown').'-'.Str::lower(Str::random(6)).'.zip';
        $zipPath = storage_path('app/'.$relative);
        File::ensureDirectoryExists(dirname($zipPath));
        self::zip($pkg['base'], $files, $zipPath, $pkg['folder'] ? $slug : null);

        $rev = PackageRevision::create([
            'type' => $type, 'slug' => $slug, 'kind' => 'snapshot', 'version' => $pkg['version'] ?: null, 'author_id' => Account::id() ?: null,
            'archive' => $relative, 'size' => (int) filesize($zipPath), 'hash' => $hash, 'note' => $note,
        ]);
        foreach (PackageRevision::where(['type' => $type, 'slug' => $slug, 'kind' => 'snapshot'])->orderByDesc('id')->skip($keep)->take(1000)->get() as $old) {
            $this->deleteSnapshot($old);
        }
        Hook::trigger('package_history:snapshot', $rev);

        return $rev;
    }

    /** Put a snapshot back. The current files are kept as a snapshot first, so this can be undone. */
    public function restoreSnapshot(PackageRevision $rev): array
    {
        if (config('cms.disallow_file_mods')) {
            throw new RuntimeException(__('Changing extension and template files is disabled (CMS_DISALLOW_FILE_MODS).'));
        }
        $pkg = $this->locate($rev->type, $rev->slug) ?? throw new RuntimeException(__('That package is no longer installed.'));
        $zipPath = storage_path('app/'.$rev->archive);
        if ($rev->kind !== 'snapshot' || ! is_file($zipPath)) {
            throw new RuntimeException(__('The saved copy is missing.'));
        }
        $this->snapshot($rev->type, $rev->slug, __('Before restoring version :version', ['version' => $rev->version ?: '?']));

        $tmp = storage_path('app/tmp/restore-'.Str::random(12));
        File::ensureDirectoryExists($tmp);
        $this->restoring = true;
        try {
            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true || ! $zip->extractTo($tmp)) {
                throw new RuntimeException(__('The saved copy could not be opened.'));
            }
            $zip->close();
            if ($pkg['folder']) {
                $source = $tmp.'/'.$rev->slug;
                if (! is_dir($source)) {
                    throw new RuntimeException(__('The saved copy is not a :type folder.', ['type' => $rev->type]));
                }
                $aside = $tmp.'-current';
                if (! @rename($pkg['base'], $aside)) {
                    File::copyDirectory($pkg['base'], $aside);
                    File::deleteDirectory($pkg['base']);
                }
                try {
                    if (! @rename($source, $pkg['base'])) {
                        File::copyDirectory($source, $pkg['base']) || throw new RuntimeException(__('Could not write the files.'));
                    }
                    File::deleteDirectory($aside);
                } catch (Throwable $e) {
                    File::deleteDirectory($pkg['base']);
                    @rename($aside, $pkg['base']) || File::copyDirectory($aside, $pkg['base']);
                    throw $e;
                }
            } else {
                $file = $tmp.'/'.basename($pkg['base']);
                is_file($file) && copy($file, $pkg['base']) || throw new RuntimeException(__('Could not write the file.'));
            }
        } finally {
            $this->restoring = false;
            File::deleteDirectory($tmp);
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
        }
        $rev->type === 'extension' ? app(ExtensionManager::class)->all(true) : app(TemplateManager::class)->all(true);
        $now = $this->locate($rev->type, $rev->slug);
        Hook::trigger('package_history:restored', $rev, $pkg['version'], $now['version'] ?? '');

        return ['name' => $pkg['name'], 'from' => $pkg['version'], 'to' => $now['version'] ?? ($rev->version ?? '')];
    }

    public function snapshots(string $type, string $slug)
    {
        return PackageRevision::where(['type' => $type, 'slug' => $slug, 'kind' => 'snapshot'])->orderByDesc('id')->get();
    }

    public function deleteSnapshot(PackageRevision $rev): void
    {
        if ($rev->archive && ! str_contains($rev->archive, '..')) {
            @unlink(storage_path('app/'.$rev->archive));
        }
        $rev->delete();
    }

    /** Remove a package's whole history (when it is deleted). */
    public function forget(string $type, string $slug): void
    {
        foreach (PackageRevision::where(['type' => $type, 'slug' => $slug, 'kind' => 'snapshot'])->get() as $rev) {
            $this->deleteSnapshot($rev);
        }
        PackageRevision::where(['type' => $type, 'slug' => $slug])->delete();
        if (preg_match('/^[a-z0-9_.-]+$/i', $slug)) {
            File::deleteDirectory(storage_path('app/package-history/'.$type.'/'.$slug));
        }
    }

    /* ------------------------------------------------------------ helpers */

    /** @return list<string> absolute paths, sorted (a single-file extension: just that file) */
    public static function listFiles(string $base): array
    {
        if (is_file($base)) {
            return [$base];
        }
        $out = [];
        $it = new RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            fn ($f) => ! ($f->isDir() && in_array($f->getFilename(), self::EXCLUDE, true)) && ! $f->isLink(),
        ));
        foreach ($it as $f) {
            if ($f->isFile()) {
                $out[] = $f->getPathname();
            }
        }
        sort($out);

        return $out;
    }

    /** Changes when any file's name or content changes. */
    public static function treeHash(string $base, array $files): string
    {
        $ctx = hash_init('sha256');
        $prefix = is_file($base) ? dirname($base) : $base;
        foreach ($files as $f) {
            hash_update($ctx, substr($f, strlen($prefix) + 1)."\0".hash_file('sha256', $f)."\n");
        }

        return hash_final($ctx);
    }

    /** Zip the files; a folder package goes inside a top folder named $folder. */
    public static function zip(string $base, array $files, string $zipPath, ?string $folder): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create '.$zipPath);
        }
        $prefix = is_file($base) ? dirname($base) : $base;
        foreach ($files as $f) {
            $rel = str_replace('\\', '/', substr($f, strlen($prefix) + 1));
            $zip->addFile($f, $folder ? $folder.'/'.$rel : $rel);
        }
        if (! $zip->close()) {
            throw new RuntimeException('Could not write '.$zipPath);
        }
    }
}
