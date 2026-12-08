<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Support;

use App\Models\Media;
use App\Sdk\Account;
use App\Sdk\Hook;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Edits images in the Media Library: rotate, flip, crop and scale, with GD.
 *
 * Operations run in this order: rotate (clockwise) → flip → crop → scale. Crop values are pixels of the
 * rotated and flipped image; scale is the new width (the height follows, never larger than the image).
 *
 * "Replace" keeps the very first original file and remembers it in media.original, so Restore original
 * always goes back to the upload. Old addresses keep working: each edit is saved under a new file name.
 *
 * Hooks: modifiers media:edit_image_operations ($ops, $media) and media:edit_image_gd ($image, $ops, $media)
 * (draw on the result, e.g. a watermark); events media:image_edited ($media, $ops, $mode) and
 * media:image_restored ($media).
 */
class ImageEditor
{
    public const MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    public function __construct(protected ImageProcessor $images) {}

    /** Whether this file can be edited here (a JPEG, PNG, GIF or WebP, and GD is available). */
    public static function canEdit(Media $media): bool
    {
        return in_array($media->mime_type, self::MIMES, true) && function_exists('imagecreatefromstring');
    }

    /** Cleans what the browser sent: ['rotate' => 0|90|180|270, 'flip_h', 'flip_v', 'crop' => [x,y,width,height]|null, 'width' => int|null]. */
    public static function normalize(array $in): array
    {
        $rotate = ((int) ($in['rotate'] ?? 0) % 360 + 360) % 360;
        $crop = null;
        if (is_array($in['crop'] ?? null)) {
            $c = array_map('intval', array_intersect_key($in['crop'], array_flip(['x', 'y', 'width', 'height'])));
            if (($c['width'] ?? 0) > 0 && ($c['height'] ?? 0) > 0) {
                $crop = ['x' => max(0, $c['x'] ?? 0), 'y' => max(0, $c['y'] ?? 0), 'width' => $c['width'], 'height' => $c['height']];
            }
        }

        return [
            'rotate' => in_array($rotate, [0, 90, 180, 270], true) ? $rotate : 0,
            'flip_h' => (bool) ($in['flip_h'] ?? false),
            'flip_v' => (bool) ($in['flip_v'] ?? false),
            'crop' => $crop,
            'width' => ! empty($in['width']) ? max(1, (int) $in['width']) : null,
        ];
    }

    public static function changes(array $ops): bool
    {
        return $ops['rotate'] || $ops['flip_h'] || $ops['flip_v'] || $ops['crop'] || $ops['width'];
    }

    /**
     * Applies the operations. $mode "replace" changes this item; "copy" adds a new one and leaves this one alone.
     * Returns the item that holds the edited image.
     */
    public function edit(Media $media, array $ops, string $mode = 'replace'): Media
    {
        if (! self::canEdit($media)) {
            throw new RuntimeException('Only JPEG, PNG, GIF and WebP images can be edited.');
        }
        $ops = Hook::process('media:edit_image_operations', self::normalize($ops), $media);
        if (! self::changes($ops)) {
            throw new RuntimeException('Nothing to save: rotate, flip, crop or scale the image first.');
        }

        $disk = Storage::disk($media->disk);
        $contents = $disk->get($media->path);
        $info = $contents === null ? false : @getimagesizefromstring($contents);
        if (! is_array($info)) {
            throw new RuntimeException('The image file could not be read.');
        }
        if ($info[0] * $info[1] > Uploads::maxPixels()) {
            throw new RuntimeException('This image is too large to edit here.');
        }
        $img = @imagecreatefromstring($contents);
        if (! $img) {
            throw new RuntimeException('The image file could not be read.');
        }

        $img = $this->apply($img, $ops);
        $img = Hook::process('media:edit_image_gd', $img, $ops, $media);

        $path = $this->newPath($media, $mode === 'copy' ? '-edited' : '-e'.now()->format('ymdHis'));
        $disk->put($path, $this->encode($img, (string) $media->mime_type));
        $w = imagesx($img);
        $h = imagesy($img);
        imagedestroy($img);
        $meta = $this->images->process($media->disk, $path, (string) $media->mime_type);
        $fields = [
            'filename' => basename($path),
            'path' => $path,
            'size' => (int) $disk->size($path),
            'width' => $w,
            'height' => $h,
            'sizes' => $meta['sizes'],
        ];

        if ($mode === 'copy') {
            $copy = Media::create(Hook::process('media:data', $fields + [
                'user_id' => Account::id(),
                'title' => Str::limit(trim(($media->title ?: pathinfo($media->filename, PATHINFO_FILENAME)).' (edited)'), 250, ''),
                'alt' => $media->alt,
                'caption' => $media->caption,
                'description' => $media->description,
                'disk' => $media->disk,
                'mime_type' => $media->mime_type,
            ]));
            Hook::trigger('media:added', $copy);
            Hook::trigger('media:image_edited', $copy, $ops, 'copy');

            return $copy;
        }

        if ($media->original) {
            // Already edited: the previous edit isn't needed any more (the first original is kept).
            $this->deleteFiles($media->disk, $media->path, (array) $media->sizes);
        } else {
            $fields['original'] = [
                'filename' => $media->filename, 'path' => $media->path, 'size' => $media->size,
                'width' => $media->width, 'height' => $media->height, 'sizes' => $media->sizes,
            ];
        }
        $media->forceFill($fields)->save();
        Hook::trigger('media:image_edited', $media, $ops, 'replace');

        return $media;
    }

    /** Puts the original file back and deletes the edited one. */
    public function restore(Media $media): Media
    {
        $o = (array) $media->original;
        if (empty($o['path']) || ! Storage::disk($media->disk)->exists($o['path'])) {
            throw new RuntimeException('There is no original to restore.');
        }
        $this->deleteFiles($media->disk, $media->path, (array) $media->sizes);
        $media->forceFill([
            'filename' => $o['filename'] ?? basename($o['path']),
            'path' => $o['path'],
            'size' => (int) ($o['size'] ?? 0),
            'width' => $o['width'] ?? null,
            'height' => $o['height'] ?? null,
            'sizes' => $o['sizes'] ?? [],
            'original' => null,
        ])->save();
        Hook::trigger('media:image_restored', $media);

        return $media;
    }

    /** The files of the original, for deleting them with the item. */
    public static function originalPaths(Media $media): array
    {
        $o = (array) $media->original;
        if (empty($o['path'])) {
            return [];
        }

        return array_merge([$o['path']], array_column(array_values((array) ($o['sizes'] ?? [])), 'path'));
    }

    /** rotate → flip → crop → scale. Public for tests. */
    public function apply($img, array $ops)
    {
        if ($ops['rotate']) {
            $clear = imagecolorallocatealpha($img, 0, 0, 0, 127);
            $rotated = imagerotate($img, -$ops['rotate'], $clear); // GD turns counter-clockwise
            imagedestroy($img);
            $img = $rotated;
            imagealphablending($img, false);
            imagesavealpha($img, true);
        }
        if ($ops['flip_h'] && $ops['flip_v']) {
            imageflip($img, IMG_FLIP_BOTH);
        } elseif ($ops['flip_h']) {
            imageflip($img, IMG_FLIP_HORIZONTAL);
        } elseif ($ops['flip_v']) {
            imageflip($img, IMG_FLIP_VERTICAL);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if ($c = $ops['crop']) {
            $x = min($c['x'], $w - 1);
            $y = min($c['y'], $h - 1);
            $cw = max(1, min($c['width'], $w - $x));
            $ch = max(1, min($c['height'], $h - $y));
            if ($cw !== $w || $ch !== $h) {
                $dst = $this->canvas($cw, $ch);
                imagecopy($dst, $img, 0, 0, $x, $y, $cw, $ch);
                imagedestroy($img);
                $img = $dst;
                [$w, $h] = [$cw, $ch];
            }
        }
        if ($ops['width'] && $ops['width'] < $w) {
            $nw = $ops['width'];
            $nh = max(1, (int) round($h * $nw / $w));
            $dst = $this->canvas($nw, $nh);
            imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($img);
            $img = $dst;
        }

        return $img;
    }

    protected function canvas(int $w, int $h)
    {
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));

        return $img;
    }

    protected function encode($img, string $mime): string
    {
        ob_start();
        match ($mime) {
            'image/png' => imagepng($img, null, 8),
            'image/gif' => imagegif($img),
            'image/webp' => imagewebp($img, null, 90),
            default => imagejpeg($img, null, 90),
        };

        return (string) ob_get_clean();
    }

    /** "photo.jpg" → "photo-e261113150405.jpg" next to it (or "-edited", "-edited-1" … for a copy). Earlier -e… parts are dropped. */
    protected function newPath(Media $media, string $suffix): string
    {
        $info = pathinfo($media->path);
        $dir = ($info['dirname'] ?? '.') === '.' ? '' : $info['dirname'].'/';
        $base = preg_replace('/-e\d{12}$/', '', $info['filename']);
        $ext = strtolower($info['extension'] ?? 'jpg');
        $name = $base.$suffix;
        for ($i = 1; Storage::disk($media->disk)->exists($dir.$name.'.'.$ext); $i++) {
            $name = $base.$suffix.'-'.$i;
        }

        return $dir.$name.'.'.$ext;
    }

    protected function deleteFiles(string $disk, string $path, array $sizes): void
    {
        Storage::disk($disk)->delete(array_values(array_filter(array_merge([$path], array_column(array_values($sizes), 'path')))));
    }
}
