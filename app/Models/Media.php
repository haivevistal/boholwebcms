<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Models;

use App\Sdk\Hook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    protected $table = 'media';

    protected $fillable = [
        'user_id', 'title', 'alt', 'caption', 'description', 'filename', 'path', 'disk', 'mime_type', 'size', 'width', 'height', 'sizes',
        'entry_id', 'folder_id',
    ];

    protected $appends = ['url', 'is_image'];

    /** The original of an edited image (see ImageEditor); not part of the public array. */
    protected $hidden = ['original'];

    protected function casts(): array
    {
        return ['sizes' => 'array', 'original' => 'array', 'size' => 'integer', 'width' => 'integer', 'height' => 'integer', 'entry_id' => 'integer', 'folder_id' => 'integer'];
    }

    /**
     * url and is_image are worked out from path and mime_type, never stored. An extension that copies an item and sets
     * $media->url (for example a watermarked version) made the save fail with "Unknown column 'url'" (2.20.5).
     */
    protected static function booted(): void
    {
        static::saving(function (Media $media) {
            foreach (['url', 'is_image'] as $computed) {
                if (array_key_exists($computed, $media->getAttributes())) {
                    $media->offsetUnset($computed);
                }
            }
        });
    }

    /** The entry it was uploaded to (2.18.0). */
    public function entry()
    {
        return $this->belongsTo(Entry::class, 'entry_id');
    }

    public function folder()
    {
        return $this->belongsTo(MediaFolder::class, 'folder_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getUrlAttribute(): string
    {
        return Hook::process('link:media', Storage::disk($this->disk)->url($this->path), $this);
    }

    public function getIsImageAttribute(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    public function sizeUrl(string $size): string
    {
        $path = $this->sizes[$size]['path'] ?? null;

        return $path ? Storage::disk($this->disk)->url($path) : $this->url;
    }

    public function sizeUrls(): array
    {
        $out = ['full' => $this->url];
        foreach ((array) $this->sizes as $name => $info) {
            if (! empty($info['path'])) {
                $out[$name] = Storage::disk($this->disk)->url($info['path']);
            }
        }

        return $out;
    }

    /**
     * "url 300w, url 1024w, url 1540w": this image in each saved size with the same shape (cropped thumbnails are
     * left out), for <img srcset>, so browsers download the smallest one that is sharp enough (2.20.0).
     */
    public function srcset(): string
    {
        if (! $this->width || ! $this->height || ! $this->is_image) {
            return '';
        }
        $ratio = $this->width / $this->height;
        $this->addSrcsetWidths();
        $set = [$this->width => $this->url];
        foreach ((array) $this->sizes as $info) {
            $w = (int) ($info['width'] ?? 0);
            $h = (int) ($info['height'] ?? 0);
            if ($w > 0 && $h > 0 && $w < $this->width && abs($w / $h - $ratio) / $ratio < 0.04 && ! empty($info['path'])) {
                $set[$w] = Storage::disk($this->disk)->url($info['path']);
            }
        }
        ksort($set);

        return count($set) > 1 ? implode(', ', array_map(fn ($w, $u) => $u.' '.$w.'w', array_keys($set), $set)) : '';
    }

    /** Widths every srcset should have (made once, as WebP; 2.20.1). Filter `media:srcset_widths`. */
    public const SRCSET_WIDTHS = [400, 600, 800];

    protected function addSrcsetWidths(): void
    {
        $sizes = (array) $this->sizes;
        $missing = [];
        foreach ((array) \App\Sdk\Hook::process('media:srcset_widths', self::SRCSET_WIDTHS, $this) as $w) {
            $w = (int) $w;
            if ($w > 0 && $w < $this->width && ! isset($sizes['w'.$w]) && ! isset($sizes['w'.$w.'-none'])) {
                $missing[] = $w;
            }
        }
        if (! $missing) {
            return;
        }
        $proc = app(\App\Cms\Support\ImageProcessor::class);
        foreach ($missing as $w) {
            $v = $proc->variant($this->disk, $this->path, (string) $this->mime_type, $w);
            // Remember a size that can't be made, so it isn't tried on every page.
            $sizes[$v ? 'w'.$w : 'w'.$w.'-none'] = $v ?: ['path' => '', 'width' => 0, 'height' => 0];
        }
        $this->sizes = $sizes;
        $this->saveQuietly();
    }

    public function toFrontArray(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'alt' => $this->alt ?: $this->title,
            'caption' => $this->caption,
            'width' => $this->width,
            'height' => $this->height,
            'mime_type' => $this->mime_type,
            'sizes' => $this->sizeUrls(),
        ];
    }
}
