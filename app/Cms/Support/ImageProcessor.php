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
use App\Sdk\Setting;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Generates intermediate image sizes with GD (thumbnail, medium, large and
 * any size added with Content::imageSize()).
 */
class ImageProcessor
{
    protected array $extraSizes = [];

    public function addSize(string $name, int $width, int $height, bool $crop = false): void
    {
        $this->extraSizes[$name] = compact('width', 'height', 'crop');
    }

    public function sizes(): array
    {
        $sizes = [
            'thumbnail' => [
                'width' => (int) Setting::get('thumbnail_width', 150),
                'height' => (int) Setting::get('thumbnail_height', 150),
                'crop' => (bool) Setting::get('thumbnail_crop', true),
            ],
            'medium' => ['width' => (int) Setting::get('medium_width', 300), 'height' => (int) Setting::get('medium_height', 300), 'crop' => false],
            'large' => ['width' => (int) Setting::get('large_width', 1024), 'height' => (int) Setting::get('large_height', 1024), 'crop' => false],
        ];

        return Hook::process('media:image_sizes', array_merge($sizes, $this->extraSizes));
    }

    /**
     * @return array{width: int|null, height: int|null, sizes: array}
     */
    public function process(string $disk, string $path, string $mime): array
    {
        $result = ['width' => null, 'height' => null, 'sizes' => []];

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true) || ! function_exists('imagecreatefromstring')) {
            return $result;
        }

        try {
            $contents = Storage::disk($disk)->get($path);
            // Never decode an image bigger than the limit (files stored before 2.15.1, imports): it could exhaust memory.
            $info = @getimagesizefromstring($contents);
            if (! is_array($info) || ($info[0] ?? 0) * ($info[1] ?? 0) > \App\Cms\Support\Uploads::maxPixels()) {
                return is_array($info) ? ['width' => $info[0] ?: null, 'height' => $info[1] ?: null, 'sizes' => []] : $result;
            }
            $src = @imagecreatefromstring($contents);
            if (! $src) {
                return $result;
            }

            $w = imagesx($src);
            $h = imagesy($src);
            $result['width'] = $w;
            $result['height'] = $h;

            $info = pathinfo($path);
            foreach ($this->sizes() as $name => $size) {
                $tw = max(0, (int) $size['width']);
                $th = max(0, (int) $size['height']);
                if (($tw === 0 && $th === 0) || ($w <= $tw && $h <= $th)) {
                    continue;
                }

                [$dst, $dw, $dh] = $size['crop'] && $tw && $th
                    ? $this->crop($src, $w, $h, $tw, $th)
                    : $this->fit($src, $w, $h, $tw ?: PHP_INT_MAX, $th ?: PHP_INT_MAX);

                $file = $info['dirname'].'/'.$info['filename'].'-'.$dw.'x'.$dh.'.'.$info['extension'];

                ob_start();
                match ($mime) {
                    'image/png' => imagepng($dst, null, 8),
                    'image/gif' => imagegif($dst),
                    'image/webp' => imagewebp($dst, null, 82),
                    default => imagejpeg($dst, null, 82),
                };
                Storage::disk($disk)->put($file, (string) ob_get_clean());
                imagedestroy($dst);

                $result['sizes'][$name] = ['path' => $file, 'width' => $dw, 'height' => $dh];
            }

            imagedestroy($src);
        } catch (Throwable $e) {
            report($e);
        }

        return $result;
    }

    /**
     * One more copy of an image, $width pixels wide (same shape), as WebP when this server can write it (2.20.1).
     * Used for srcset widths between the standard sizes. Returns ['path', 'width', 'height', 'mime'] or null.
     */
    public function variant(string $disk, string $path, string $mime, int $width): ?array
    {
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || ! function_exists('imagecreatefromstring') || $width < 16) {
            return null;
        }
        try {
            $contents = Storage::disk($disk)->get($path);
            $info = @getimagesizefromstring((string) $contents);
            if (! is_array($info) || $info[0] <= $width || $info[0] * $info[1] > \App\Cms\Support\Uploads::maxPixels()) {
                return null;
            }
            $src = @imagecreatefromstring($contents);
            if (! $src) {
                return null;
            }
            [$dst, $dw, $dh] = $this->fit($src, imagesx($src), imagesy($src), $width, PHP_INT_MAX);
            imagedestroy($src);
            $webp = function_exists('imagewebp');
            $p = pathinfo($path);
            $file = $p['dirname'].'/'.$p['filename'].'-'.$dw.'x'.$dh.'.'.($webp ? 'webp' : $p['extension']);
            ob_start();
            match (true) {
                $webp => imagewebp($dst, null, 84),
                $mime === 'image/png' => imagepng($dst, null, 8),
                default => imagejpeg($dst, null, 82),
            };
            Storage::disk($disk)->put($file, (string) ob_get_clean());
            imagedestroy($dst);

            return ['path' => $file, 'width' => $dw, 'height' => $dh, 'mime' => $webp ? 'image/webp' : $mime];
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    protected function fit($src, int $w, int $h, int $maxW, int $maxH): array
    {
        $ratio = min($maxW / $w, $maxH / $h, 1);
        $dw = max(1, (int) round($w * $ratio));
        $dh = max(1, (int) round($h * $ratio));
        $dst = $this->canvas($dw, $dh);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dw, $dh, $w, $h);

        return [$dst, $dw, $dh];
    }

    protected function crop($src, int $w, int $h, int $tw, int $th): array
    {
        $scale = max($tw / $w, $th / $h);
        $cropW = (int) round($tw / $scale);
        $cropH = (int) round($th / $scale);
        $x = (int) round(($w - $cropW) / 2);
        $y = (int) round(($h - $cropH) / 2);
        $dst = $this->canvas($tw, $th);
        imagecopyresampled($dst, $src, 0, 0, $x, $y, $tw, $th, $cropW, $cropH);

        return [$dst, $tw, $th];
    }

    protected function canvas(int $w, int $h)
    {
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));

        return $img;
    }
}
