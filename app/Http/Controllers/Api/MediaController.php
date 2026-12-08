<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Api;

use App\Cms\Api\RestError;
use App\Cms\Api\RestServer;
use App\Cms\Support\ImageProcessor;
use App\Http\Controllers\Admin\MediaController as AdminMedia;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\Media;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Safe;
use App\Sdk\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * /api/v1/media — the media library. Upload with multipart/form-data
 * (field "file") or a raw body plus "Content-Disposition: attachment; filename=photo.jpg".
 */
class MediaController extends Controller
{
    public function index(Request $request)
    {
        $q = Media::query();
        if ($s = trim((string) $request->query('search', ''))) {
            $q->whereSearch(['title', 'filename', 'alt'], $s);
        }
        if ($type = $request->query('kind')) {
            match ($type) {
                'image' => $q->where('mime_type', 'like', 'image/%'),
                'video' => $q->where('mime_type', 'like', 'video/%'),
                'audio' => $q->where('mime_type', 'like', 'audio/%'),
                default => $q->where('mime_type', 'not like', 'image/%')->where('mime_type', 'not like', 'video/%')->where('mime_type', 'not like', 'audio/%'),
            };
        }
        if ($mime = $request->query('mime')) {
            $q->where('mime_type', (string) $mime);
        }
        if ($request->filled('ids')) {
            $q->whereIn('id', array_map('intval', explode(',', (string) $request->query('ids'))));
        }
        $q->orderBy(in_array($request->query('sort'), ['id', 'title'], true) ? $request->query('sort') : 'created_at', strtolower((string) $request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc');
        $page = $q->paginate(RestServer::perPage($request), ['*'], 'page', max(1, (int) $request->query('page', 1)));

        return RestServer::paginated($page, array_map([static::class, 'present'], $page->items()), $request);
    }

    public function show(Request $request, int $id)
    {
        $media = Media::find($id);

        return $media ? response()->json(RestServer::fields(static::present($media), $request)) : RestError::notFound('media')->toResponse();
    }

    public function store(Request $request)
    {
        if (! Account::can('media.upload')) {
            return RestError::forbidden(__('You don’t have permission to upload files.'))->toResponse();
        }

        $file = $request->file('file');
        if (! $file && $request->getContent() !== '') {
            // Raw body upload: Content-Disposition: attachment; filename="photo.jpg"
            if (! preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', (string) $request->header('Content-Disposition'), $m)) {
                return RestServer::error('missing_filename', __('Send the file name in a Content-Disposition header.'), 400);
            }
            $tmp = tempnam(sys_get_temp_dir(), 'cmsup');
            file_put_contents($tmp, $request->getContent());
            $file = new UploadedFile($tmp, basename(rawurldecode($m[1])), null, null, true);
        }
        if ($file instanceof UploadedFile && ! $file->isValid()) {
            try {
                \App\Cms\Support\Uploads::check($request, 'file');
            } catch (\Illuminate\Validation\ValidationException $e) {
                return RestServer::error('upload_failed', (string) collect($e->errors())->flatten()->first(), $file->getError() === UPLOAD_ERR_INI_SIZE ? 413 : 400);
            }
        }
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return RestServer::error('empty_upload', __('No file was sent.'), 400);
        }

        $allowed = Hook::process('media:allowed_types', config('cms.media.allowed_mimes'));
        $allowed = array_diff(array_map('strtolower', array_map('trim', explode(',', (string) $allowed))), AdminMedia::BLOCKED_EXTENSIONS);
        if (! Account::can('media.unfiltered_upload')) {
            $allowed = array_diff($allowed, ['svg']);
        }
        $ext = strtolower($file->getClientOriginalExtension());
        $guessed = strtolower((string) $file->guessExtension());
        $same = $ext === $guessed || (in_array($ext, ['jpg', 'jpeg'], true) && in_array($guessed, ['jpg', 'jpeg'], true)) || ($ext === 'svg' && $guessed === 'svg');
        if ($ext === '' || ! in_array($ext, $allowed, true) || ! $same) {
            return RestServer::error('invalid_file_type', __('This file type is not allowed.'), 400, ['allowed' => array_values($allowed)]);
        }
        if ($file->getSize() > (int) config('cms.media.max_upload_kb', 20480) * 1024) {
            return RestServer::error('file_too_large', __('The file is larger than the upload limit.'), 413);
        }

        $disk = config('cms.media.disk', 'public');
        $dir = trim(config('cms.media.directory', 'media'), '/').(Setting::get('uploads_by_month', true) ? '/'.now()->format('Y/m') : '');
        $base = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file';
        $name = $base.'.'.$ext;
        for ($i = 1; Storage::disk($disk)->exists($dir.'/'.$name); $i++) {
            $name = $base.'-'.$i.'.'.$ext;
        }
        $path = \App\Cms\Support\Uploads::store($file, $dir, $name, $disk);
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $meta = app(ImageProcessor::class)->process($disk, $path, $mime);

        $media = Media::create(Hook::process('media:data', [
            'user_id' => Account::id(),
            'title' => $request->input('title') ? Safe::text((string) $request->input('title')) : Str::headline($base),
            'alt' => $request->input('alt') ? Safe::text((string) $request->input('alt')) : null,
            'caption' => $request->input('caption') ? Safe::text((string) $request->input('caption')) : null,
            'filename' => $name,
            'path' => $path,
            'disk' => $disk,
            'mime_type' => $mime,
            'size' => $file->getSize(),
            'width' => $meta['width'],
            'height' => $meta['height'],
            'sizes' => $meta['sizes'],
        ]));
        Hook::trigger('media:added', $media);

        return response()->json(static::present($media), 201);
    }

    public function update(Request $request, int $id)
    {
        $media = Media::find($id);
        if (! $media) {
            return RestError::notFound('media')->toResponse();
        }
        if (! Account::can('entries.edit_others') && (int) $media->user_id !== Account::id()) {
            return RestError::forbidden()->toResponse();
        }
        $data = $request->validate(['title' => 'sometimes|nullable|string|max:255', 'alt' => 'sometimes|nullable|string|max:255', 'caption' => 'sometimes|nullable|string', 'description' => 'sometimes|nullable|string']);
        foreach (['title' => 'title', 'alt' => 'alt', 'caption' => 'caption', 'description' => 'description'] as $in => $column) {
            if (array_key_exists($in, $data)) {
                $media->{$column} = $in === 'description' ? Safe::richText((string) $data[$in]) : Safe::text((string) $data[$in]);
            }
        }
        $media->save();
        Hook::trigger('media:updated', $media);

        return response()->json(static::present($media));
    }

    public function destroy(Request $request, int $id)
    {
        $media = Media::find($id);
        if (! $media) {
            return RestError::notFound('media')->toResponse();
        }
        if (! Account::can('entries.delete_others') && (int) $media->user_id !== Account::id()) {
            return RestError::forbidden()->toResponse();
        }
        if (! filter_var($request->query('force', $request->input('force', false)), FILTER_VALIDATE_BOOLEAN)) {
            return RestServer::error('trash_not_supported', __('Media files can’t be trashed. Add force=true to delete.'), 501);
        }
        $previous = static::present($media);
        Hook::trigger('media:deleted', $media);
        $paths = [$media->path];
        foreach ((array) $media->sizes as $size) {
            $paths[] = $size['path'];
        }
        Storage::disk($media->disk)->delete($paths);
        Entry::where('featured_media_id', $media->id)->update(['featured_media_id' => null]);
        $media->delete();

        return response()->json(['deleted' => true, 'previous' => $previous]);
    }

    public static function present(Media $m): array
    {
        $type = str_starts_with((string) $m->mime_type, 'image/') ? 'image' : (str_starts_with((string) $m->mime_type, 'video/') ? 'video' : (str_starts_with((string) $m->mime_type, 'audio/') ? 'audio' : 'file'));

        return (array) Hook::process('api:media:response', [
            'id' => $m->id,
            'title' => (string) $m->title,
            'alt' => (string) $m->alt,
            'caption' => (string) $m->caption,
            'description' => (string) $m->description,
            'kind' => $type,
            'mime' => $m->mime_type,
            'url' => $m->url,
            'filename' => $m->filename,
            'size' => (int) $m->size,
            'width' => $m->width,
            'height' => $m->height,
            'sizes' => (object) $m->sizeUrls(),
            'uploaded_by' => $m->user_id,
            'created_at' => $m->created_at?->toIso8601String(),
            'updated_at' => $m->updated_at?->toIso8601String(),
            'links' => ['self' => url('/api/v1/media/'.$m->id)],
        ], $m);
    }
}
