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
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Explains a failed upload before validation looks at the file. When PHP refuses an upload (most often because it is
 * larger than upload_max_filesize — 2 MB on a fresh PHP install, e.g. XAMPP, Laragon or MAMP), the file has no
 * temporary path, and checking its type then fails with "Path must not be empty". This says what happened instead.
 */
final class Uploads
{
    public static function check(Request $request, string $field): void
    {
        // The whole request was larger than post_max_size: PHP drops every field.
        $length = (int) $request->server('CONTENT_LENGTH');
        $postMax = self::bytes((string) ini_get('post_max_size'));
        if ($length > 0 && $postMax > 0 && $length > $postMax && ! $request->hasFile($field)) {
            self::fail($field, __('The file is larger than this server accepts (post_max_size = :post). Raise post_max_size and upload_max_filesize in php.ini, restart the web server, and try again.', [
                'post' => (string) ini_get('post_max_size'),
            ]));
        }

        $file = $request->file($field);
        if (! $file instanceof UploadedFile || $file->isValid()) {
            return; // missing (the "required" rule says so) or fine
        }

        $message = match ($file->getError()) {
            UPLOAD_ERR_INI_SIZE => __('“:name” is larger than this server allows (upload_max_filesize = :max). Raise upload_max_filesize and post_max_size in php.ini, restart the web server, and try again.', [
                'name' => $file->getClientOriginalName(), 'max' => (string) ini_get('upload_max_filesize'),
            ]),
            UPLOAD_ERR_FORM_SIZE => __('“:name” is larger than the form allows.', ['name' => $file->getClientOriginalName()]),
            UPLOAD_ERR_PARTIAL => __('“:name” was only partly uploaded. Try again.', ['name' => $file->getClientOriginalName()]),
            UPLOAD_ERR_NO_FILE => __('No file was uploaded.'),
            UPLOAD_ERR_NO_TMP_DIR => __('The server has no temporary folder for uploads. Set upload_tmp_dir in php.ini to a folder the web server can write to.'),
            UPLOAD_ERR_CANT_WRITE => __('The server could not save the upload to its temporary folder. Check that the disk isn’t full and that upload_tmp_dir is writable.'),
            UPLOAD_ERR_EXTENSION => __('A PHP extension on the server stopped the upload.'),
            default => __('The upload failed (error :code).', ['code' => $file->getError()]),
        };

        self::fail($field, (string) Hook::process('media:upload_error', $message, $file->getError(), $file));
    }

    /**
     * The uploaded file's temporary path. realpath() can fail for PHP's temp folder on Windows (Laragon, XAMPP —
     * a junction, a short 8.3 name or a folder outside open_basedir), which makes getRealPath() false and Laravel's
     * storeAs() fail with "Path must not be empty"; the path PHP gave still works.
     */
    public static function path(UploadedFile $file): string
    {
        foreach ([$file->getRealPath(), $file->getPathname()] as $candidate) {
            if (is_string($candidate) && $candidate !== '' && @is_file($candidate) && @is_readable($candidate)) {
                return $candidate;
            }
        }
        throw ValidationException::withMessages(['file' => __('The server could not read the uploaded file from its temporary folder (:dir). Check upload_tmp_dir in php.ini: it must be a folder that exists and that PHP may read and write.', [
            'dir' => (string) (ini_get('upload_tmp_dir') ?: sys_get_temp_dir()),
        ])]);
    }

    /** Saves the upload to a disk as $dir/$name (like storeAs(), without needing realpath()). Returns the stored path. */
    public static function store(UploadedFile $file, string $dir, string $name, string $disk): string
    {
        $path = trim($dir, '/').'/'.$name;
        self::checkPixels(self::path($file));
        $stream = @fopen(self::path($file), 'rb');
        if (! $stream) {
            throw ValidationException::withMessages(['file' => __('The server could not open the uploaded file.')]);
        }
        try {
            if (! \Illuminate\Support\Facades\Storage::disk($disk)->writeStream($path, $stream)) {
                throw ValidationException::withMessages(['file' => __('The file could not be saved to the media folder. Check that storage/app/public is writable.')]);
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return $path;
    }

    /** Largest image (width × height) that is accepted: decoding a bigger one can use gigabytes of memory. */
    public static function maxPixels(): int
    {
        return (int) Hook::process('media:max_pixels', 40_000_000);
    }

    /** Refuse an image whose header declares more pixels than maxPixels() — a tiny file can claim 30000 × 30000. */
    public static function checkPixels(string $file): void
    {
        $info = @getimagesize($file);
        if (is_array($info) && ($info[0] ?? 0) > 0 && ($info[1] ?? 0) > 0 && $info[0] * $info[1] > self::maxPixels()) {
            throw ValidationException::withMessages(['file' => __('This image is :w × :h pixels — too large to process. Resize it to at most :mp megapixels (e.g. 6000 × 6000) and upload it again.', [
                'w' => $info[0], 'h' => $info[1], 'mp' => intdiv(self::maxPixels(), 1_000_000),
            ])]);
        }
    }

    /** "2M" → 2097152 */
    public static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $n = (float) $value;

        return (int) match (strtolower(substr($value, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }

    /** The largest upload PHP accepts here, in bytes (the smaller of upload_max_filesize and post_max_size). */
    public static function maxBytes(): int
    {
        $sizes = array_filter([self::bytes((string) ini_get('upload_max_filesize')), self::bytes((string) ini_get('post_max_size'))]);

        return $sizes ? min($sizes) : 0;
    }

    private static function fail(string $field, string $message): void
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
