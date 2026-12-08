<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Support\ImageEditor;
use App\Cms\Support\ImageProcessor;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\Media;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class MediaController extends Controller
{
    public const BLOCKED_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'cgi', 'pl', 'py', 'sh', 'bash', 'exe', 'bat', 'cmd', 'com',
        'jsp', 'asp', 'aspx', 'htaccess', 'htpasswd', 'ini', 'shtml', 'html', 'htm', 'xhtml', 'js', 'mjs', 'hta', 'svgz',
    ];

    public function index(Request $request)
    {
        return Inertia::render('Media/Index', [
            'media' => $this->query($request)->paginate(app(\App\Cms\Admin\ViewOptions::class)->perPage('media', 40))->withQueryString()->through(fn ($m) => $this->present($m)),
            'filters' => $request->only(['s', 'type', 'm', 'attached', 'folder']),
            'folders' => $this->folders()->enabled() ? $this->folders()->tree() : null,
            'unfiledCount' => $this->folders()->enabled() ? $this->folders()->unfiledCount() : 0,
            'totalCount' => Media::count(),
            'months' => Media::orderByDesc('created_at')->pluck('created_at')->map(fn ($d) => $d?->format('Y-m'))->filter()->unique()->values(),
            // The real limit: the CMS setting, or PHP's upload_max_filesize / post_max_size when they are lower.
            'maxUploadKb' => min((int) config('cms.media.max_upload_kb'), intdiv(\App\Cms\Support\Uploads::maxBytes() ?: PHP_INT_MAX, 1024)),
            'allowed' => config('cms.media.allowed_mimes'),
        ]);
    }

    /**
     * Used by the media picker modal.
     */
    public function json(Request $request)
    {
        $page = $this->query($request)->paginate(30)->through(fn ($m) => $this->present($m))->toArray();
        // The picker's folder filter (2.18.0).
        if ((int) $request->query('page', 1) === 1) {
            $page['folders'] = $this->folders()->enabled() ? $this->folders()->tree() : null;
        }

        return response()->json($page);
    }

    public function store(Request $request, ImageProcessor $images)
    {
        $this->validateUpload($request);
        $request->validate([
            'entry_id' => 'nullable|integer',
            'folder_id' => 'nullable|integer',
        ]);

        $file = $request->file('file');
        $disk = config('cms.media.disk', 'public');
        $dir = trim(config('cms.media.directory', 'media'), '/');
        if (Setting::get('uploads_by_month', true)) {
            $dir .= '/'.now()->format('Y/m');
        }

        $original = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $ext = strtolower($file->getClientOriginalExtension());
        abort_if($ext === '' || in_array($ext, self::BLOCKED_EXTENSIONS, true), 422, 'This file type is not allowed.');
        $base = Str::slug($original) ?: 'file';
        $name = $base.'.'.$ext;
        $i = 1;
        while (Storage::disk($disk)->exists($dir.'/'.$name)) {
            $name = $base.'-'.$i++.'.'.$ext;
        }

        $path = \App\Cms\Support\Uploads::store($file, $dir, $name, $disk);
        $mime = $file->getMimeType() ?: 'application/octet-stream';

        $meta = $images->process($disk, $path, $mime);

        $media = Media::create(Hook::process('media:data', [
            'user_id' => Account::id(),
            'title' => Str::headline($original),
            'filename' => $name,
            'path' => $path,
            'disk' => $disk,
            'mime_type' => $mime,
            'size' => $file->getSize(),
            'width' => $meta['width'],
            'height' => $meta['height'],
            'sizes' => $meta['sizes'],
            // Uploaded from an entry's editor: "Uploaded to" that entry (2.18.0).
            'entry_id' => $this->attachableEntry($request->input('entry_id')),
            'folder_id' => $this->folders()->enabled() && $request->filled('folder_id') && \App\Models\MediaFolder::whereKey((int) $request->input('folder_id'))->exists() ? (int) $request->input('folder_id') : null,
        ]));

        Hook::trigger('media:added', $media);

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json($this->present($media));
        }

        return back()->with('success', 'File uploaded.');
    }

    public function update(Request $request, Media $media)
    {
        // Someone else's file needs the "edit others" permission (as in the REST API).
        abort_if(! Account::can('entries.edit_others') && (int) $media->user_id !== Account::id(), 403, 'You can only edit your own files.');
        $data = $request->validate([
            'title' => 'nullable|string|max:255',
            'alt' => 'nullable|string|max:255',
            'caption' => 'nullable|string',
            'description' => 'nullable|string',
        ]);
        $media->update($data);
        Hook::trigger('media:updated', $media);

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json($this->present($media));
        }

        return back()->with('success', 'Media updated.');
    }

    /**
     * Edit image: rotate, flip, crop and scale (JPEG, PNG, GIF and WebP). mode=replace changes this item and keeps
     * the original for Restore; mode=copy adds a new item. Answers with the item that holds the edited image.
     */
    public function editImage(Request $request, Media $media, ImageEditor $editor)
    {
        $this->authorizeEdit($media);
        $request->validate([
            'mode' => 'required|in:replace,copy',
            'rotate' => 'nullable|integer|in:0,90,180,270',
            'flip_h' => 'nullable|boolean',
            'flip_v' => 'nullable|boolean',
            'crop' => 'nullable|array',
            'crop.x' => 'required_with:crop|integer|min:0',
            'crop.y' => 'required_with:crop|integer|min:0',
            'crop.width' => 'required_with:crop|integer|min:1',
            'crop.height' => 'required_with:crop|integer|min:1',
            'width' => 'nullable|integer|min:1|max:20000',
        ]);
        try {
            $result = $editor->edit($media, $request->only(['rotate', 'flip_h', 'flip_v', 'crop', 'width']), $request->input('mode'));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->present($result->fresh()));
    }

    /** Puts back the image as it was uploaded. */
    public function restoreImage(Media $media, ImageEditor $editor)
    {
        $this->authorizeEdit($media);
        try {
            $editor->restore($media);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->present($media->fresh()));
    }

    protected function authorizeEdit(Media $media): void
    {
        abort_if(! Account::can('entries.edit_others') && (int) $media->user_id !== Account::id(), 403, 'You can only edit your own files.');
    }

    public function destroy(Media $media)
    {
        $this->deleteMedia($media);

        return back()->with('success', 'File deleted from the media library.');
    }

    public function bulkDestroy(Request $request)
    {
        $ids = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer'])['ids'];
        $items = Media::whereIn('id', $ids)->get();
        $items->each(fn ($m) => $this->deleteMedia($m));

        return back()->with('success', $items->count().' file(s) deleted.');
    }

    /* Shared upload rules ---------------------------------------------- */

    protected function validateUpload(Request $request): void
    {
        $allowed = Hook::process('media:allowed_types', config('cms.media.allowed_mimes'));
        if (! Account::can('media.unfiltered_upload')) {
            // SVG can carry scripts — only trusted users may upload it.
            $allowed = implode(',', array_diff(explode(',', $allowed), ['svg']));
        }

        // Executable/server-config types are never allowed, even if an extension adds them.
        $allowed = implode(',', array_diff(array_map('strtolower', array_map('trim', explode(',', $allowed))), self::BLOCKED_EXTENSIONS));

        \App\Cms\Support\Uploads::check($request, 'file');
        $request->validate([
            // `extensions` checks the file name, `mimes` checks the real content —
            // both must match, so "shell.php" disguised as a PNG is rejected.
            'file' => 'bail|required|file|max:'.(int) config('cms.media.max_upload_kb').'|extensions:'.$allowed.'|mimes:'.$allowed,
        ]);
    }

    /** An entry id the current user may attach files to, or null. */
    protected function attachableEntry($id): ?int
    {
        $entry = $id ? Entry::find((int) $id) : null;

        return $entry && $entry->status !== 'trash' && Account::can('entry.edit', $entry) ? $entry->id : null;
    }

    protected function folders(): \App\Cms\Media\MediaFolders
    {
        return app(\App\Cms\Media\MediaFolders::class);
    }

    /* Replace file (2.18.0) ---------------------------------------------- */

    /**
     * Upload a new file in place of this one. Same kind of file: it keeps its address, so every page
     * using it shows the new one. Different file type: it gets a new name and links in entries are updated.
     * Hooks: media:replacing ($media, $file) before, media:replaced ($media, $oldPaths, $oldUrl) after.
     */
    public function replace(Request $request, Media $media, ImageProcessor $images)
    {
        $this->authorizeEdit($media);
        $this->validateUpload($request);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        abort_if($ext === '' || in_array($ext, self::BLOCKED_EXTENSIONS, true), 422, 'This file type is not allowed.');
        Hook::trigger('media:replacing', $media, $file);

        $disk = $media->disk;
        $oldUrl = $media->url;
        $oldPath = $media->path;
        $oldPaths = array_merge([$media->path], array_column(array_values((array) $media->sizes), 'path'), ImageEditor::originalPaths($media));
        $oldExt = strtolower(pathinfo($media->path, PATHINFO_EXTENSION));
        $dir = trim(dirname($media->path), '.');

        if ($ext === $oldExt) {
            $name = basename($media->path);
        } else {
            $base = pathinfo($media->path, PATHINFO_FILENAME);
            $name = $base.'.'.$ext;
            $i = 1;
            while (Storage::disk($disk)->exists(($dir !== '' ? $dir.'/' : '').$name)) {
                $name = $base.'-'.$i++.'.'.$ext;
            }
        }

        // Old resized copies and an edited image's original go; the new file brings new sizes.
        Storage::disk($disk)->delete(array_values(array_filter(array_diff($oldPaths, [$oldPath]))));
        if ($ext !== $oldExt) {
            Storage::disk($disk)->delete($oldPath);
        }
        $path = \App\Cms\Support\Uploads::store($file, $dir, $name, $disk);
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $meta = $images->process($disk, $path, $mime);

        $media->forceFill([
            'filename' => $name,
            'path' => $path,
            'mime_type' => $mime,
            'size' => $file->getSize(),
            'width' => $meta['width'],
            'height' => $meta['height'],
            'sizes' => $meta['sizes'],
            'original' => null,
        ])->save();
        $media->touch();

        // A new address: point entries at it (full file and every size).
        $updated = 0;
        if ($path !== $oldPath) {
            $map = [$oldPath => $path];
            foreach ($oldPaths as $p) {
                if ($p !== $oldPath && preg_match('/-(\d+x\d+)\.[a-z0-9]+$/i', $p)) {
                    $map[$p] = $path; // a size that no longer exists: use the full file
                }
            }
            foreach (Entry::where(function ($q) use ($map) {
                foreach (array_keys($map) as $old) {
                    $q->orWhereSearch('content', $old);
                }
            })->get(['id', 'content']) as $entry) {
                $content = strtr((string) $entry->content, $map);
                if ($content !== $entry->content) {
                    Entry::whereKey($entry->id)->update(['content' => $content]);
                    $updated++;
                }
            }
        }

        Hook::trigger('media:replaced', $media, $oldPaths, $oldUrl);
        $message = $path === $oldPath
            ? __('File replaced. It keeps the same address, so everywhere it is used now shows the new file.')
            : __('File replaced with a new name.').($updated ? ' '.trans_choice('{1} 1 entry was updated to use it.|[2,*] :count entries were updated to use it.', $updated, ['count' => $updated]) : '');

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['media' => $this->present($media->fresh()), 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    /* Uploaded to / used in (2.18.0) -------------------------------------- */

    /** Where a file is used: entries with it as the featured image or in their content. */
    public function usage(Media $media)
    {
        $paths = array_values(array_unique(array_filter(array_merge([$media->path], array_column(array_values((array) $media->sizes), 'path')))));
        $entries = Entry::where('status', '!=', 'trash')
            ->where(function ($q) use ($media, $paths) {
                $q->where('featured_media_id', $media->id);
                foreach ($paths as $p) {
                    $q->orWhereSearch('content', $p);
                }
            })
            ->orderByDesc('updated_at')->limit(25)->get(['id', 'title', 'type', 'status', 'featured_media_id']);

        $rows = $entries->map(fn ($e) => [
            'id' => $e->id,
            'title' => $e->title ?: __('(no title)'),
            'type' => $e->type,
            'how' => (int) $e->featured_media_id === $media->id ? 'featured' : 'content',
            'edit_url' => '/admin/content/'.$e->type.'/'.$e->id.'/edit',
        ])->values()->all();

        return response()->json(['used_in' => Hook::process('media:usage', $rows, $media)]);
    }

    /** Attach to an entry, or detach (entry_id empty). */
    public function attach(Request $request, Media $media)
    {
        $this->authorizeEdit($media);
        $request->validate(['entry_id' => 'nullable|integer']);
        $id = $request->filled('entry_id') ? $this->attachableEntry($request->input('entry_id')) : null;
        abort_if($request->filled('entry_id') && ! $id, 422, 'You can’t attach files to that item.');
        $media->forceFill(['entry_id' => $id])->save();
        Hook::trigger($id ? 'media:attached' : 'media:detached', $media, $id);

        return response()->json(['media' => $this->present($media->fresh())]);
    }

    /** Entries to attach a file to, by title. */
    public function attachSearch(Request $request)
    {
        $s = trim((string) $request->query('s'));
        $rows = Entry::where('status', '!=', 'trash')
            ->when($s !== '', fn ($q) => $q->whereSearch('title', $s))
            ->orderByDesc('updated_at')->limit(20)->get(['id', 'title', 'type', 'status', 'author_id'])
            ->filter(fn ($e) => Account::can('entry.edit', $e))
            ->map(fn ($e) => ['id' => $e->id, 'title' => $e->title ?: __('(no title)'), 'type' => $e->type, 'status' => $e->status])->values();

        return response()->json(['entries' => $rows]);
    }

    /* Folders (2.18.0) ------------------------------------------------------ */

    public function folderStore(Request $request)
    {
        abort_unless($this->folders()->enabled(), 404);
        $data = $request->validate(['name' => 'required|string|max:191', 'parent_id' => 'nullable|integer|exists:media_folders,id']);
        $folder = \App\Models\MediaFolder::create(['name' => trim($data['name']), 'parent_id' => $data['parent_id'] ?? null]);
        Hook::trigger('media:folder_created', $folder);

        return back()->with('success', __('Folder created.'));
    }

    public function folderUpdate(Request $request, \App\Models\MediaFolder $folder)
    {
        abort_unless($this->folders()->enabled(), 404);
        $data = $request->validate(['name' => 'required|string|max:191', 'parent_id' => 'nullable|integer|exists:media_folders,id']);
        $parent = $data['parent_id'] ?? null;
        // Not into itself or one of its own folders.
        if ($parent && in_array((int) $parent, $this->folders()->withChildren($folder->id), true)) {
            $parent = $folder->parent_id;
        }
        $folder->update(['name' => trim($data['name']), 'parent_id' => $parent]);
        Hook::trigger('media:folder_renamed', $folder);

        return back()->with('success', __('Folder saved.'));
    }

    /** Delete a folder: its files and folders move up to its parent (nothing is deleted). */
    public function folderDestroy(\App\Models\MediaFolder $folder)
    {
        abort_unless($this->folders()->enabled(), 404);
        Media::where('folder_id', $folder->id)->update(['folder_id' => $folder->parent_id]);
        \App\Models\MediaFolder::where('parent_id', $folder->id)->update(['parent_id' => $folder->parent_id]);
        Hook::trigger('media:folder_deleted', $folder);
        $folder->delete();

        return back()->with('success', __('Folder deleted. Its files were moved up a level.'));
    }

    /** Move files into a folder ("none" or empty: out of every folder). */
    public function move(Request $request)
    {
        abort_unless($this->folders()->enabled(), 404);
        $data = $request->validate(['ids' => 'required|array|max:1000', 'ids.*' => 'integer', 'folder_id' => 'nullable|integer|exists:media_folders,id']);
        $folderId = $data['folder_id'] ?? null;
        $ids = Media::whereIn('id', $data['ids'])->get()->filter(fn ($m) => Account::can('entries.edit_others') || (int) $m->user_id === Account::id())->pluck('id')->all();
        Media::whereIn('id', $ids)->update(['folder_id' => $folderId]);
        Hook::trigger('media:moved', $ids, $folderId);

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['moved' => count($ids)]);
        }

        return back()->with('success', trans_choice('{1} 1 file moved.|[2,*] :count files moved.', count($ids), ['count' => count($ids)]));
    }

    protected function deleteMedia(Media $media): void
    {
        abort_unless(Account::can('entries.delete_others') || (int) $media->user_id === Account::id(), 403);

        Hook::trigger('media:deleted', $media);

        $paths = [$media->path];
        foreach ((array) $media->sizes as $size) {
            $paths[] = $size['path'];
        }
        $paths = array_merge($paths, ImageEditor::originalPaths($media)); // an edited image's original
        Storage::disk($media->disk)->delete(array_values(array_filter($paths)));
        Entry::where('featured_media_id', $media->id)->update(['featured_media_id' => null]);
        $media->delete();
    }

    protected function query(Request $request)
    {
        $q = Media::query()->with(['entry:id,title,type,status', 'user:id,name'])->latest();
        if ($s = trim((string) $request->query('s'))) {
            $q->whereSearch(['title', 'filename', 'alt'], $s);
        }
        match ($request->query('type')) {
            'image' => $q->where('mime_type', 'like', 'image/%'),
            'video' => $q->where('mime_type', 'like', 'video/%'),
            'audio' => $q->where('mime_type', 'like', 'audio/%'),
            'document' => $q->where('mime_type', 'not like', 'image/%')->where('mime_type', 'not like', 'video/%')->where('mime_type', 'not like', 'audio/%'),
            default => null,
        };
        if ($m = $request->query('m')) {
            [$y, $mo] = array_pad(explode('-', $m), 2, null);
            if ($y && $mo) {
                $q->whereYear('created_at', (int) $y)->whereMonth('created_at', (int) $mo);
            }
        }
        // Uploaded to an entry or not (2.18.0).
        if ($request->filled('entry')) {
            $q->where('entry_id', (int) $request->query('entry'));
        }
        match ($request->query('attached')) {
            'attached' => $q->whereNotNull('entry_id'),
            'unattached' => $q->whereNull('entry_id'),
            default => null,
        };
        if (($folder = $request->query('folder')) !== null && $folder !== '' && $this->folders()->enabled()) {
            $folder === 'none'
                ? $q->whereNull('folder_id')
                : $q->whereIn('folder_id', $request->boolean('subfolders', true) ? $this->folders()->withChildren((int) $folder) : [(int) $folder]);
        }

        return Hook::process('media:query', $q, $request);
    }

    protected function present(Media $m): array
    {
        return [
            'id' => $m->id,
            'title' => $m->title,
            'alt' => $m->alt,
            'caption' => $m->caption,
            'description' => $m->description,
            'filename' => $m->filename,
            'mime_type' => $m->mime_type,
            'is_image' => $m->is_image,
            'url' => $m->url,
            // ?v= so a replaced or edited image shows its new version straight away in the admin (2.18.0).
            'thumb' => $m->is_image ? $m->sizeUrl('thumbnail').'?v='.$m->updated_at?->timestamp : null,
            'medium' => $m->is_image ? $m->sizeUrl('medium').'?v='.$m->updated_at?->timestamp : null,
            'sizes' => $m->sizeUrls(),
            'width' => $m->width,
            'height' => $m->height,
            'size' => $m->size,
            'size_human' => $this->human($m->size),
            'date' => Site::date($m->created_at),
            'uploaded_by' => $m->user?->name,
            // Edit Image: only JPEG, PNG, GIF and WebP, and only for people who may edit the file.
            'editable' => ImageEditor::canEdit($m) && (Account::can('entries.edit_others') || (int) $m->user_id === Account::id()),
            'edited' => ! empty($m->original),
            'version' => $m->updated_at?->timestamp,
            'entry_id' => $m->entry_id,
            'uploaded_to' => $m->entry_id && ($e = $m->entry) ? [
                'id' => $e->id,
                'title' => $e->title ?: __('(no title)'),
                'edit_url' => '/admin/content/'.$e->type.'/'.$e->id.'/edit',
            ] : null,
            'folder_id' => $m->folder_id,
            'can_edit' => Account::can('entries.edit_others') || (int) $m->user_id === Account::id(),
        ];
    }

    protected function human(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $size = (float) $bytes;
        while ($size >= 1024 && $i < 3) {
            $size /= 1024;
            $i++;
        }

        return round($size, $i ? 1 : 0).' '.$units[$i];
    }
}
