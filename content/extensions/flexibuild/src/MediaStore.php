<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Files uploaded from inside the builder become real Media Library items, so they can be picked as featured images
 * and found in Media Library like any other upload. Older builder uploads (FlexiBuild 2.9 and earlier stored them only
 * on disk, under storage/app/public/flexibuild/) are added to the library in small batches.
 */

namespace FlexiBuild;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage as Disk;

final class MediaStore
{
    private const IMAGE = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

    /**
     * Add a file on the public disk ($relPath, e.g. "2026/11/truck.jpg") to the Media Library.
     * Returns the media item ['id', 'url', 'title', 'alt', 'mime', 'width', 'height'] or null when the core has no library.
     */
    public static function add(string $relPath, string $title = '', string $mime = ''): ?array
    {
        $disk = Disk::disk('public');
        $abs = $disk->path($relPath);
        if (! is_file($abs)) {
            return null;
        }
        $title = $title !== '' ? $title : ucwords(trim(str_replace(['-', '_'], ' ', pathinfo($relPath, PATHINFO_FILENAME))));
        $mime = $mime !== '' ? $mime : (string) (@mime_content_type($abs) ?: 'application/octet-stream');
        $size = in_array(strtolower(pathinfo($abs, PATHINFO_EXTENSION)), self::IMAGE, true) ? @getimagesize($abs) : null;

        $custom = Compat::process('flexibuild:media:add', null, $relPath, $title, $mime);
        if (is_array($custom)) {
            return $custom;
        }

        // 1. A core service that adds a file to the library, if the core has one.
        foreach ((array) Compat::process('flexibuild:media:services', ['App\\Cms\\Media\\MediaLibrary', 'App\\Cms\\Media\\MediaManager', 'App\\Cms\\Support\\MediaLibrary']) as $cls) {
            if (! class_exists($cls)) {
                continue;
            }
            foreach (['addFromPath', 'importFile', 'addFile', 'fromPath'] as $m) {
                if (! method_exists($cls, $m)) {
                    continue;
                }
                try {
                    $obj = (new \ReflectionMethod($cls, $m))->isStatic() ? $cls::$m($abs, basename($abs), ['title' => $title]) : app($cls)->{$m}($abs, basename($abs), ['title' => $title]);
                    if ($obj) {
                        return self::item($obj, $size);
                    }
                } catch (\Throwable) {
                }
            }
        }

        // 2. A row in the media table, with the columns that table has.
        $cls = self::modelClass();
        if (! $cls) {
            return null;
        }
        try {
            $model = new $cls();
            $table = $model->getTable();
            $cols = array_flip(Schema::getColumnListing($table));
            $url = $disk->url($relPath);
            $vals = [];
            $set = function (array $names, $v) use (&$vals, $cols) {
                foreach ($names as $n) {
                    if (isset($cols[$n])) {
                        $vals[$n] = $v;

                        return;
                    }
                }
            };
            $set(['title', 'name'], $title);
            $set(['filename', 'file_name', 'original_name'], basename($relPath));
            $set(['path', 'file', 'file_path', 'disk_path'], $relPath);
            $set(['disk'], 'public');
            $set(['url'], $url);
            $set(['mime_type', 'mime'], $mime);
            $set(['size', 'filesize'], (int) @filesize($abs));
            $set(['width'], (int) ($size[0] ?? 0));
            $set(['height'], (int) ($size[1] ?? 0));
            $set(['alt', 'alt_text'], '');
            $set(['user_id', 'author_id', 'uploaded_by'], Compat::userId() ?: null);
            foreach (['created_at', 'updated_at'] as $c) {
                if (isset($cols[$c])) {
                    $vals[$c] = now();
                }
            }
            $vals = (array) Compat::process('flexibuild:media:values', $vals, $relPath, $cols);
            foreach ($vals as $k => $v) {
                $model->{$k} = $v;
            }
            $model->save();
            // Thumbnails and other sizes the way the core makes them.
            foreach (['App\\Cms\\Support\\ImageProcessor', 'App\\Cms\\Media\\ImageProcessor'] as $proc) {
                if ($size && class_exists($proc)) {
                    foreach (['generateSizes', 'regenerate', 'makeSizes', 'process'] as $m) {
                        if (method_exists($proc, $m)) {
                            try {
                                (new \ReflectionMethod($proc, $m))->isStatic() ? $proc::$m($model) : app($proc)->{$m}($model);
                            } catch (\Throwable) {
                            }
                            break 2;
                        }
                    }
                }
            }
            Compat::trigger('media:added', $model);

            return self::item($model->fresh() ?: $model, $size);
        } catch (\Throwable $e) {
            Compat::trigger('flexibuild:media:add_failed', $relPath, $e->getMessage());

            return null;
        }
    }

    /**
     * Add builder uploads that aren't in the Media Library yet (FlexiBuild 2.9 and earlier). Runs a few at a time
     * on admin pages until none are left. Returns how many were added.
     */
    public static function importOld(int $limit = 25): int
    {
        if (Compat::option('flexibuild_media_imported', '') === 'done') {
            return 0;
        }
        $cls = self::modelClass();
        $disk = Disk::disk('public');
        try {
            $files = $cls ? $disk->allFiles('flexibuild') : [];
        } catch (\Throwable) {
            $files = [];
        }
        $files = array_values(array_filter($files, fn ($f) => in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), [...self::IMAGE, 'mp4', 'webm'], true) && ! str_starts_with(basename($f), '.')));
        if (! $cls || ! $files) {
            Compat::updateOption('flexibuild_media_imported', 'done');

            return 0;
        }
        $known = self::knownPaths($cls, $files);
        $added = 0;
        $left = 0;
        foreach ($files as $f) {
            if (isset($known[$f])) {
                continue;
            }
            if ($added >= $limit) {
                $left++;
                continue;
            }
            if (self::add($f)) {
                $added++;
            } else {
                $known[$f] = true; // couldn't be added; don't retry forever
            }
        }
        if (! $left) {
            Compat::updateOption('flexibuild_media_imported', 'done');
        }

        return $added;
    }

    /** Which of these public-disk paths already have a media row (by path, url or file name). */
    private static function knownPaths(string $cls, array $files): array
    {
        $known = [];
        try {
            $table = (new $cls())->getTable();
            $cols = Schema::getColumnListing($table);
            $check = array_values(array_intersect(['path', 'file', 'file_path', 'disk_path', 'url', 'filename', 'file_name'], $cols));
            if (! $check) {
                return [];
            }
            foreach (array_chunk($files, 200) as $chunk) {
                $q = DB::table($table)->where(function ($w) use ($check, $chunk) {
                    foreach ($check as $c) {
                        $w->orWhereIn($c, $chunk)->orWhereIn($c, array_map('basename', $chunk));
                        if (in_array($c, ['url', 'path', 'file', 'file_path', 'disk_path'], true)) {
                            foreach ($chunk as $f) {
                                $w->orWhere($c, 'like', '%'.$f);
                            }
                        }
                    }
                });
                foreach ($q->get($check) as $row) {
                    foreach ($chunk as $f) {
                        foreach ($check as $c) {
                            $v = (string) ($row->{$c} ?? '');
                            if ($v !== '' && ($v === $f || $v === basename($f) || str_ends_with($v, $f))) {
                                $known[$f] = true;
                            }
                        }
                    }
                }
            }
        } catch (\Throwable) {
        }

        return $known;
    }

    public static function modelClass(): ?string
    {
        $cls = (string) Compat::process('flexibuild:media:class', '');
        if ($cls !== '' && class_exists($cls)) {
            return $cls;
        }
        foreach (['App\\Models\\Media', 'App\\Cms\\Models\\Media', 'App\\Models\\Attachment'] as $c) {
            if (class_exists($c)) {
                return $c;
            }
        }

        return null;
    }

    private static function item($m, $size = null): array
    {
        $a = is_object($m) && method_exists($m, 'toArray') ? $m->toArray() : (array) $m;

        return [
            'id' => (int) ($a['id'] ?? 0),
            'url' => Compat::mediaUrl($m),
            'title' => (string) ($a['title'] ?? $a['filename'] ?? ''),
            'alt' => (string) ($a['alt'] ?? $a['alt_text'] ?? ''),
            'mime' => (string) ($a['mime_type'] ?? $a['mime'] ?? ''),
            'width' => (int) ($a['width'] ?? $size[0] ?? 0),
            'height' => (int) ($a['height'] ?? $size[1] ?? 0),
        ];
    }

    /** @var array<string, string[]> */
    private static array $cols = [];

    /** Column names of a table (memoised; empty when unknown). */
    public static function columns(string $table): array
    {
        if (! isset(self::$cols[$table])) {
            try {
                self::$cols[$table] = array_map('strtolower', Schema::getColumnListing($table));
            } catch (\Throwable) {
                self::$cols[$table] = [];
            }
        }

        return self::$cols[$table];
    }

    /** A Media Library row as a picker item, or null when it isn't an image/video or has no usable address. */
    public static function listItem($m): ?array
    {
        try {
            $a = is_object($m) && method_exists($m, 'toArray') ? $m->toArray() : (array) $m;
        } catch (\Throwable) {
            $a = is_object($m) ? get_object_vars($m) : [];
        }
        $url = Compat::mediaUrl($m);
        if ($url === '') {
            $url = self::urlFromPath($a);
        }
        if ($url === '') {
            return null;
        }
        $mime = strtolower((string) ($a['mime_type'] ?? $a['mime'] ?? ''));
        $ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        if ($mime === '' || $mime === 'application/octet-stream') {
            $mime = in_array($ext, ['mp4', 'webm', 'mov', 'ogv'], true) ? 'video/'.$ext : (in_array($ext, [...self::IMAGE, 'svg', 'bmp', 'ico'], true) ? 'image/'.($ext === 'svg' ? 'svg+xml' : $ext) : '');
        }
        if (! str_starts_with($mime, 'image/') && ! str_starts_with($mime, 'video/')) {
            return null;
        }
        $meta = $a['meta'] ?? [];
        if (is_string($meta)) {
            $meta = json_decode($meta, true) ?: [];
        }
        $sizes = $a['sizes'] ?? ($meta['sizes'] ?? []);
        if (is_string($sizes)) {
            $sizes = json_decode($sizes, true) ?: [];
        }
        $thumb = '';
        foreach (['medium', 'medium_large', 'thumbnail', 'thumb', 'small', 'large'] as $k) {
            $v = is_array($sizes) ? ($sizes[$k] ?? null) : null;
            $v = is_array($v) ? ($v['url'] ?? '') : $v;
            if (is_string($v) && $v !== '') {
                $thumb = str_contains($v, '/') ? $v : dirname($url).'/'.$v;
                break;
            }
        }
        $title = (string) ($a['title'] ?? $a['filename'] ?? $a['file_name'] ?? $a['name'] ?? $a['original_name'] ?? '');

        return [
            'id' => (int) ($a['id'] ?? 0),
            'url' => $url,
            'thumb' => $thumb !== '' ? $thumb : $url,
            'title' => $title !== '' ? $title : basename((string) parse_url($url, PHP_URL_PATH)),
            'alt' => (string) ($a['alt'] ?? $a['alt_text'] ?? ''),
            'mime' => $mime,
            'width' => (int) ($a['width'] ?? 0),
            'height' => (int) ($a['height'] ?? 0),
        ];
    }

    private static function urlFromPath(array $a): string
    {
        foreach (['path', 'file', 'file_path', 'disk_path', 'filename', 'file_name'] as $k) {
            $p = $a[$k] ?? '';
            if (! is_string($p) || $p === '') {
                continue;
            }
            if (preg_match('#^https?://#i', $p) || str_starts_with($p, '/storage/') || str_starts_with($p, '/content/')) {
                return $p;
            }
            try {
                $root = rtrim(str_replace('\\', '/', Disk::disk('public')->path('')), '/');
                $p = str_replace('\\', '/', $p);
                if ($root !== '' && str_starts_with($p, $root.'/')) {
                    $p = substr($p, strlen($root) + 1);
                }
                $disk = (string) ($a['disk'] ?? 'public');

                return Disk::disk($disk !== '' ? $disk : 'public')->url(ltrim($p, '/'));
            } catch (\Throwable) {
                return '/storage/'.ltrim($p, '/');
            }
        }

        return '';
    }
}
