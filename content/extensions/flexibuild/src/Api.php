<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Routes: the editor, its canvas, the editor JSON API and the public form endpoint.
 */

namespace FlexiBuild;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Api
{
    public static function routes($router): void
    {
        $group = function ($r) {
            $r->get('/flexibuild/edit/{kind}/{id}', function ($kind, $id) {
                if (function_exists('request') && request()->header('X-Inertia')) {
                    return response('', 409)->header('X-Inertia-Location', request()->fullUrl());
                }

                return Editor::page((string) $kind, (int) $id);
            })->where(['kind' => '[a-z]+', 'id' => '[0-9]+']);
            $r->get('/flexibuild/canvas/{kind}/{id}', fn ($kind, $id) => Editor::canvas((string) $kind, (int) $id))
                ->where(['kind' => '[a-z]+', 'id' => '[0-9]+']);
            $r->post('/flexibuild/api/{action}', fn (Request $request, string $action) => self::dispatch($request, $action))
                ->where('action', '[a-z_]+');
            $r->post('/flexibuild/form', fn (Request $request) => Forms::submit($request));
            // Entries built with FlexiBuild, for the "FlexiBuild" badge in the admin's entry lists.
            $r->get('/flexibuild/builder-ids', function () {
                if (! Compat::loggedIn() || ! (Compat::can('html.unfiltered') || Compat::can('entries.edit') || Compat::can('pages.edit'))) {
                    return response()->json(['ids' => []], 403);
                }

                // The rows on screen are checked one by one, exactly like the row action and the front end decide.
                $asked = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string) request()->query('ids', '')))))), 0, 300);
                $items = [];
                foreach ($asked ?: Storage::builderIds() as $id) {
                    if (Storage::usesBuilder($id) && ($e = Compat::entry($id))) {
                        $items[(string) $id] = (string) $e['title'];
                    }
                }

                return response()->json(['items' => (object) $items, 'ids' => array_map('intval', array_keys($items)), 'label' => (string) Compat::process('flexibuild:state_label', 'FlexiBuild'), 'edit' => rtrim(Compat::url('/flexibuild/edit/entry'), '/').'/'])->header('Cache-Control', 'no-store');
            });
            // Quick check of which FlexiBuild version this site is running.
            $r->get('/flexibuild/ping', fn () => response()->json(['flexibuild' => FLEXIBUILD_VERSION, 'php' => PHP_VERSION])->header('Cache-Control', 'no-store'));
            // FlexiBuild's own CSS / JS / fonts, for servers where /content/extensions/… isn't reachable.
            $r->get('/flexibuild/asset/{path}', fn (string $path) => self::asset($path))->where('path', '[A-Za-z0-9_./-]+');
        };
        try {
            $router->middleware('web')->group($group);
        } catch (\Throwable) {
            $group($router);
        }
    }

    /** Serve a file from FlexiBuild's assets/ folder (CSS, JS, images, fonts only). */
    public static function asset(string $path)
    {
        $types = ['css' => 'text/css', 'js' => 'application/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf', 'json' => 'application/json'];
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $dir = realpath(FLEXIBUILD_DIR.'/assets');
        $file = realpath(FLEXIBUILD_DIR.'/'.ltrim($path, '/'));
        if (! isset($types[$ext]) || ! $dir || ! $file || ! str_starts_with($file, $dir.DIRECTORY_SEPARATOR) || ! is_file($file)) {
            abort(404);
        }

        return response()->file($file, [
            'Content-Type' => $types[$ext].(in_array($ext, ['css', 'js', 'svg', 'json'], true) ? '; charset=UTF-8' : ''),
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function dispatch(Request $request, string $action)
    {
        if (! Compat::loggedIn()) {
            return response()->json(['ok' => false, 'error' => 'Your session has expired. Log in again in another tab, then retry.'], 401);
        }
        $kind = (string) $request->input('kind', 'entry');
        $id = (int) $request->input('id', 0);
        $editorWide = ['media', 'media_upload', 'font_upload', 'font_delete', 'entries', 'library', 'library_get', 'library_save', 'global_save', 'preview_values', 'render'];
        $allowed = in_array($action, $editorWide, true)
            ? (Compat::can('html.unfiltered') && Compat::process('flexibuild:can_edit', true, 'any', 0))
            : Editor::canEdit($kind, $id);
        if (! $allowed) {
            return response()->json(['ok' => false, 'error' => 'You are not allowed to do this.'], 403);
        }
        if (! Pro::active() && ($why = self::needsPro($request, $action, $kind, $id))) {
            return response()->json(['ok' => false, 'pro' => true, 'error' => $why.' FlexiBuild Pro is required.'], 403);
        }
        $custom = Compat::process('flexibuild:api:'.$action, null, $request);
        if ($custom !== null) {
            return $custom instanceof \Symfony\Component\HttpFoundation\Response ? $custom : response()->json($custom);
        }

        try {
            return response()->json(match ($action) {
                'save' => self::save($request, $kind, $id),
                'load' => ['ok' => true, 'doc' => Storage::load($kind, $id)],
                'render' => self::render($request),
                'media' => self::media($request),
                'media_upload' => self::upload($request),
                'font_upload' => self::fontUpload($request),
                'font_delete' => self::fontDelete($request),
                'entries' => self::entries($request),
                'library' => self::library($request),
                'library_get' => self::libraryGet($request),
                'library_save' => self::librarySave($request),
                'global_save' => self::globalSave($request),
                'revisions' => ['ok' => true, 'revisions' => Storage::revisions($kind, $id)],
                'revision' => ['ok' => true, 'revision' => Storage::revision((int) $request->input('revision'), $kind, $id)],
                'preview_values' => self::previewValues($request),
                'disable' => self::disable($kind, $id),
                default => throw new \InvalidArgumentException('Unknown action'),
            });
        } catch (\InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            if (function_exists('report')) {
                report($e);
            }

            return response()->json(['ok' => false, 'error' => 'Server error: '.$e->getMessage()], 500);
        }
    }

    private static function json(Request $r, string $key)
    {
        // The editor also sends JSON values base64-encoded ({key}_b64), so input filters on the site
        // (sanitizers that strip "%", tags, quotes …) can't change CSS values like "radial-gradient(circle at 30% 20%, …)".
        $b = $r->input($key.'_b64');
        if (is_string($b) && $b !== '') {
            $raw = base64_decode($b, true);
            $d = $raw === false ? null : json_decode($raw, true);
            if (is_array($d)) {
                return $d;
            }
        }
        $v = $r->input($key);
        if (is_string($v)) {
            $d = json_decode($v, true);

            return is_array($d) ? $d : [];
        }

        return is_array($v) ? $v : [];
    }

    private static function save(Request $r, string $kind, int $id): array
    {
        if ($kind === 'global') {
            throw new \InvalidArgumentException('Use global_save.');
        }
        $payload = [
            'data' => self::json($r, 'data'),
            'html' => (string) $r->input('html', ''),
            'css' => (string) $r->input('css', ''),
            'fonts' => self::json($r, 'fonts'),
            'settings' => self::json($r, 'settings'),
            'conditions' => self::json($r, 'conditions'),
            'priority' => (int) $r->input('priority', 10),
            'title' => $r->input('title'),
            'status' => $r->input('status'),
        ];
        if (strlen($payload['html']) > 8_000_000) {
            throw new \InvalidArgumentException('The page is too large to save.');
        }
        $doc = Storage::save($kind, $id, $payload);
        $stored = Storage::load($kind, $id);
        $intact = $stored && Storage::sameData($stored['data'] ?? [], $payload['data']);
        if ($r->has('globals')) {
            Globals::save(self::json($r, 'globals'), (string) $r->input('globals_css', ''), self::json($r, 'globals_fonts'));
        }

        return ['ok' => true, 'saved_at' => now()->toIso8601String(), 'intact' => $intact, 'doc' => ['id' => $doc['id'], 'title' => $doc['title'], 'status' => $doc['status']]];
    }

    private static function render(Request $r): array
    {
        $entry = $r->input('preview_entry') ? Compat::entry((int) $r->input('preview_entry')) : null;
        $ctx = Context::forEntry($entry);
        $ctx = (array) Compat::process('flexibuild:preview:context', $ctx, $r);
        $out = [];
        foreach ((array) $r->input('items', []) as $key => $html) {
            if (is_string($html) && strlen($html) < 500_000) {
                $out[$key] = Renderer::process($html, $ctx);
                $out[$key] = Compat::renderShortcodes($out[$key]);
            }
        }

        return ['ok' => true, 'items' => (object) $out];
    }

    private static function previewValues(Request $r): array
    {
        $entry = Compat::entry((int) $r->input('entry'));

        return ['ok' => true, 'values' => Renderer::previewValues(Context::forEntry($entry)), 'entry' => $entry ? ['id' => $entry['id'], 'title' => $entry['title'], 'type' => $entry['type']] : null];
    }

    private static function disable(string $kind, int $id): array
    {
        if ($kind !== 'entry') {
            throw new \InvalidArgumentException('Only entries can be switched back.');
        }
        Storage::disable($id);

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ media

    /**
     * The editor's media picker: the site's Media Library (every image and video in it, not only the files
     * uploaded from FlexiBuild), newest first, 60 per page, searchable by title / file name / alt text.
     */
    private static function media(Request $r): array
    {
        $search = trim((string) $r->input('search', ''));
        $page = max(1, (int) $r->input('page', 1));
        $per = (int) Compat::process('flexibuild:media:per_page', 60);
        if ($page === 1) {
            Guard::run('media import', fn () => MediaStore::importOld(40));
        }
        $items = [];
        $more = false;
        $cls = MediaStore::modelClass();
        if ($cls) {
            try {
                $model = new $cls();
                $table = $model->getTable();
                $cols = MediaStore::columns($table);
                $q = $cls::query();
                if (method_exists($model, 'getKeyName')) {
                    $q->orderByDesc($model->getKeyName());
                }
                $mimeCol = in_array('mime_type', $cols, true) ? 'mime_type' : (in_array('mime', $cols, true) ? 'mime' : null);
                if ($mimeCol) { // images and videos only (rows without a type are kept and checked below)
                    $q->where(function ($w) use ($mimeCol) {
                        $w->where($mimeCol, 'like', 'image/%')->orWhere($mimeCol, 'like', 'video/%')
                            ->orWhereNull($mimeCol)->orWhere($mimeCol, '');
                    });
                }
                if ($search !== '') {
                    $searchable = array_values(array_intersect(['title', 'filename', 'file_name', 'name', 'original_name', 'alt', 'alt_text', 'caption', 'path', 'file', 'file_path'], $cols));
                    if ($searchable) {
                        $q->where(function ($w) use ($search, $searchable) {
                            foreach ($searchable as $col) {
                                $w->orWhere($col, 'like', '%'.$search.'%');
                            }
                        });
                    }
                }
                $rows = $q->skip(($page - 1) * $per)->take($per + 1)->get();
                $more = count($rows) > $per;
                foreach ($rows->take($per) as $m) {
                    $item = MediaStore::listItem($m);
                    if ($item) {
                        $items[] = $item;
                    }
                }
            } catch (\Throwable $e) {
                Guard::report($e, 'media list');
            }
        }
        // Files uploaded from inside the builder that couldn't be added to the Media Library.
        if ($page === 1 && Compat::option('flexibuild_media_imported', '') !== 'done') {
            $listed = array_flip(array_column($items, 'url'));
            try {
                $disk = \Illuminate\Support\Facades\Storage::disk('public');
                $files = $disk->allFiles('flexibuild');
                rsort($files);
                foreach (array_slice($files, 0, 120) as $f) {
                    if ($search !== '' && stripos($f, $search) === false) {
                        continue;
                    }
                    if (! isset($listed[$disk->url($f)]) && preg_match('/\.(jpe?g|png|gif|webp|avif|mp4|webm)$/i', $f)) {
                        $items[] = ['id' => 0, 'url' => $disk->url($f), 'thumb' => $disk->url($f), 'title' => basename($f), 'alt' => '', 'mime' => (preg_match('/\.(mp4|webm)$/i', $f) ? 'video/' : 'image/').pathinfo($f, PATHINFO_EXTENSION), 'width' => 0, 'height' => 0];
                    }
                }
            } catch (\Throwable) {
            }
        }

        return ['ok' => true, 'items' => Compat::process('flexibuild:media:items', $items, $r), 'more' => $more, 'page' => $page];
    }

    private static function upload(Request $r): array
    {
        $file = $r->file('file');
        if (! $file || ! $file->isValid()) {
            throw new \InvalidArgumentException('No file received.');
        }
        $custom = Compat::process('flexibuild:media:upload', null, $file);
        if (is_array($custom)) {
            return ['ok' => true, 'item' => $custom];
        }
        $ext = strtolower($file->getClientOriginalExtension());
        $allowed = (array) Compat::process('flexibuild:media:allowed_types', ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'mp4', 'webm']);
        if (! in_array($ext, $allowed, true) || in_array($ext, ['php', 'phtml', 'phar', 'html', 'htm', 'js', 'svg'], true)) {
            throw new \InvalidArgumentException('This file type is not allowed.');
        }
        $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true);
        if ($isImage && ! @getimagesize($file->getRealPath())) {
            throw new \InvalidArgumentException('The file is not a valid image.');
        }
        $max = (int) Compat::process('flexibuild:media:max_kb', 20480);
        if ($file->getSize() > $max * 1024) {
            throw new \InvalidArgumentException('The file is too large.');
        }
        $name = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file';
        $mime = (string) $file->getMimeType();
        $size = $isImage ? @getimagesize($file->getRealPath()) : null;
        // Stored like the Media Library's own uploads (public disk, year/month) and added to the library, so the
        // file can be picked as a featured image and shows in Media Library.
        $path = $file->storeAs(date('Y/m'), $name.'-'.Str::lower(Str::random(6)).'.'.$ext, 'public');
        $item = MediaStore::add($path, ucwords(str_replace('-', ' ', $name)), $mime);
        $url = $item['url'] ?? \Illuminate\Support\Facades\Storage::disk('public')->url($path);
        Compat::trigger('flexibuild:media:uploaded', $path, $url, $item);

        return ['ok' => true, 'item' => $item ?: ['id' => 0, 'url' => $url, 'title' => basename($path), 'alt' => '', 'mime' => $mime, 'width' => $size[0] ?? 0, 'height' => $size[1] ?? 0]];
    }

    // ------------------------------------------------------------------ fonts

    /** Signature bytes of each allowed font format — the real file content must match its extension. */
    private const FONT_MAGIC = ['woff2' => ['wOF2'], 'woff' => ['wOFF'], 'ttf' => ["\x00\x01\x00\x00", 'true'], 'otf' => ['OTTO', "\x00\x01\x00\x00"]];

    private static function fontUpload(Request $r): array
    {
        $file = $r->file('file');
        if (! $file || ! $file->isValid()) {
            throw new \InvalidArgumentException('No file received.');
        }
        $ext = strtolower($file->getClientOriginalExtension());
        $allowed = (array) Compat::process('flexibuild:fonts:allowed_types', array_keys(self::FONT_MAGIC));
        if (! isset(self::FONT_MAGIC[$ext]) || ! in_array($ext, $allowed, true)) {
            throw new \InvalidArgumentException('Fonts must be WOFF2, WOFF, TTF or OTF files.');
        }
        $maxKb = (int) Compat::process('flexibuild:fonts:max_kb', 8192);
        if ($file->getSize() > $maxKb * 1024) {
            throw new \InvalidArgumentException('The font file is too large (max '.round($maxKb / 1024).' MB).');
        }
        $head = (string) @file_get_contents($file->getRealPath(), false, null, 0, 4);
        if (! in_array($head, self::FONT_MAGIC[$ext], true)) {
            throw new \InvalidArgumentException('This file is not a valid '.strtoupper($ext).' font.');
        }
        $name = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'font';
        $path = $file->storeAs('flexibuild/fonts', $name.'-'.Str::lower(Str::random(6)).'.'.$ext, 'public');
        $url = \Illuminate\Support\Facades\Storage::disk('public')->url($path);
        Compat::trigger('flexibuild:fonts:uploaded', $path, $url);

        return ['ok' => true, 'file' => ['url' => $url, 'name' => $file->getClientOriginalName()]];
    }

    /** Delete an uploaded font file (only files inside storage/app/public/flexibuild/fonts). */
    private static function fontDelete(Request $r): array
    {
        $base = basename((string) parse_url((string) $r->input('url', ''), PHP_URL_PATH));
        if (! preg_match('/^[a-z0-9-]+\.(woff2|woff|ttf|otf)$/', $base)) {
            throw new \InvalidArgumentException('Unknown font file.');
        }
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        if ($disk->exists('flexibuild/fonts/'.$base)) {
            $disk->delete('flexibuild/fonts/'.$base);
        }

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ pickers

    private static function entries(Request $r): array
    {
        $search = trim((string) $r->input('search', ''));
        $types = $r->input('type') ? [(string) $r->input('type')] : array_keys(Compat::entryTypes());
        $out = [];
        foreach ($types as $type) {
            $args = ['type' => $type, 'number' => 20, 'orderby' => 'date', 'order' => 'desc'];
            if ($search !== '') {
                $args['search'] = $args['s'] = $search;
            }
            foreach (Compat::entries($args) as $e) {
                if ($search !== '' && stripos($e['title'], $search) === false && (string) $e['id'] !== $search) {
                    continue;
                }
                $out[] = ['id' => $e['id'], 'title' => $e['title'] ?: '(no title)', 'type' => $e['type'], 'url' => $e['url']];
            }
        }

        return ['ok' => true, 'items' => array_slice($out, 0, 60)];
    }

    // ------------------------------------------------------------------ library

    private static function library(Request $r): array
    {
        $kinds = (array) $r->input('kinds', ['section', 'block']);
        $items = [];
        foreach ($kinds as $k) {
            foreach (Storage::templateList((string) $k) as $t) {
                $items[] = ['id' => $t['id'], 'kind' => $t['kind'], 'title' => $t['title'], 'updated_at' => $t['updated_at']];
            }
        }

        return ['ok' => true, 'items' => $items];
    }

    private static function libraryGet(Request $r): array
    {
        $doc = Storage::load('template', (int) $r->input('template'));
        if (! $doc) {
            throw new \InvalidArgumentException('Not found.');
        }

        return ['ok' => true, 'item' => ['id' => $doc['id'], 'kind' => $doc['type'], 'title' => $doc['title'], 'data' => $doc['data']]];
    }

    private static function librarySave(Request $r): array
    {
        $kind = in_array($r->input('template_kind'), ['section', 'block'], true) ? $r->input('template_kind') : 'section';
        $id = Storage::createTemplate($kind, (string) $r->input('title', 'Saved section'), [
            'data' => self::json($r, 'data'),
            'html' => (string) $r->input('html', ''),
            'css' => (string) $r->input('css', ''),
            'fonts' => self::json($r, 'fonts'),
        ]);

        return ['ok' => true, 'id' => $id, 'kind' => $kind];
    }

    private static function globalSave(Request $r): array
    {
        Globals::save(self::json($r, 'globals'), (string) $r->input('globals_css', ''), self::json($r, 'globals_fonts'));

        return ['ok' => true];
    }

    // used by Admin tools
    /** Free mode: the reason an API call needs Pro, or '' when it doesn't. */
    private static function needsPro(Request $request, string $action, string $kind, int $id): string
    {
        if ($action === 'font_upload') {
            return 'Uploading custom fonts is a Pro feature.';
        }
        if ($action === 'library_save' && Pro::isProKind((string) $request->input('template_kind'))) {
            return 'Global blocks are a Pro feature.';
        }
        if ($action === 'save' && $kind === 'template' && ($doc = Storage::load('template', $id)) && Pro::isProKind((string) $doc['type'])) {
            return Storage::kinds()[$doc['type']]['label'] ?? 'This template';
        }

        return '';
    }

    public static function exportAll(): array
    {
        Storage::ensureTables();

        return [
            'generator' => 'FlexiBuild '.FLEXIBUILD_VERSION,
            'exported_at' => date('c'),
            'globals' => Globals::get(),
            'globals_css' => Globals::css(),
            'templates' => array_map(fn ($d) => array_intersect_key($d, array_flip(['type', 'title', 'status', 'data', 'html', 'css', 'fonts', 'settings', 'conditions', 'priority'])), Storage::templates()),
        ];
    }

    public static function importAll(array $data): int
    {
        $n = 0;
        if (! empty($data['globals']) && is_array($data['globals'])) {
            Globals::save($data['globals'], (string) ($data['globals_css'] ?? ''), []);
        }
        foreach ((array) ($data['templates'] ?? []) as $t) {
            if (! is_array($t) || empty($t['type']) || ! isset(Storage::kinds()[$t['type']])) {
                continue;
            }
            Storage::createTemplate($t['type'], (string) ($t['title'] ?? 'Imported'), [
                'status' => 'draft', 'data' => (array) ($t['data'] ?? []), 'html' => (string) ($t['html'] ?? ''),
                'css' => (string) ($t['css'] ?? ''), 'fonts' => (array) ($t['fonts'] ?? []), 'settings' => (array) ($t['settings'] ?? []),
                'conditions' => (array) ($t['conditions'] ?? []), 'priority' => (int) ($t['priority'] ?? 10),
            ]);
            $n++;
        }

        return $n;
    }
}
