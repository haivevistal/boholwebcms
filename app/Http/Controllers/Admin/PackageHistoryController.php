<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Content\RevisionDiff;
use App\Cms\Content\Revisions;
use App\Cms\Extensions\FileEditor;
use App\Cms\Extensions\PackageHistory;
use App\Http\Controllers\Controller;
use App\Models\PackageRevision;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Extensions / Templates → History: saved versions of the whole package, and the edited files.
 * File revisions are also shown (and restored) in the file editors.
 */
class PackageHistoryController extends Controller
{
    public function __construct(private PackageHistory $history)
    {
    }

    public function show(string $type, string $slug): Response
    {
        $pkg = $this->package($type, $slug, 'update');
        $files = PackageRevision::where(['type' => $type, 'slug' => $slug, 'kind' => 'file'])
            ->selectRaw('path, COUNT(*) as n, MAX(id) as latest')->groupBy('path')->orderByDesc('latest')->get();
        $latest = PackageRevision::with('author:id,name,email')->whereIn('id', $files->pluck('latest'))->get()->keyBy('id');
        $editor = $type === 'template' ? '/admin/template-editor?template='.urlencode($slug) : '/admin/extension-editor?extension='.urlencode($pkg['key']);

        return Inertia::render('Extensions/History', [
            'package' => ['type' => $type, 'slug' => $slug, 'name' => $pkg['name'], 'version' => $pkg['version'], 'back' => $type === 'template' ? '/admin/templates' : '/admin/extensions'],
            'snapshots' => $this->history->snapshots($type, $slug)->load('author:id,name,email')->map(fn ($r) => $this->row($r))->values(),
            'files' => $files->map(fn ($f) => ['path' => $f->path, 'count' => (int) $f->n] + $this->row($latest[$f->latest]) + ['edit_url' => $editor.'&file='.urlencode($f->path)])->values(),
            'keep' => ['snapshots' => PackageHistory::snapshotsToKeep(), 'files' => Revisions::keep()],
            'can' => [
                'restore' => ! config('cms.disallow_file_mods') && Account::can($type.'s.update'),
                'edit' => ! config('cms.disallow_file_edit') && Account::can($type.'s.edit_files'),
            ],
            'settingsUrl' => url('/admin/settings/writing'),
        ]);
    }

    /** "Save a copy now". */
    public function store(string $type, string $slug): RedirectResponse
    {
        $this->package($type, $slug, 'update');
        try {
            $rev = $this->history->snapshot($type, $slug, __('Saved by hand'));
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with($rev ? 'success' : 'info', $rev ? __('A copy of the current files was saved.') : (PackageHistory::snapshotsToKeep() > 0 ? __('Nothing changed since the last saved copy.') : __('Saved versions are turned off (Configuration → Writing).')));
    }

    public function restore(PackageRevision $revision): RedirectResponse
    {
        abort_unless($revision->kind === 'snapshot', 404);
        $this->package($revision->type, $revision->slug, 'update');
        try {
            $r = $this->history->restoreSnapshot($revision);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __(':name is back to version :version.', ['name' => $r['name'], 'version' => $r['to'] ?: $revision->version]));
    }

    public function download(PackageRevision $revision): BinaryFileResponse
    {
        abort_unless($revision->kind === 'snapshot' && $revision->archive && ! str_contains($revision->archive, '..'), 404);
        $this->package($revision->type, $revision->slug, 'update');
        $path = storage_path('app/'.$revision->archive);
        abort_unless(is_file($path), 404);

        return response()->download($path, $revision->slug.'-'.($revision->version ?: 'copy').'-'.$revision->created_at?->format('Ymd-His').'.zip');
    }

    public function destroy(PackageRevision $revision): RedirectResponse
    {
        abort_unless($revision->kind === 'snapshot', 404);
        $this->package($revision->type, $revision->slug, 'update');
        $this->history->deleteSnapshot($revision);

        return back()->with('success', __('The saved copy was deleted.'));
    }

    /* ------------------------------------------------------------ files */

    /** JSON: the revisions of one file. */
    public function fileRevisions(string $type, string $slug): JsonResponse
    {
        $this->package($type, $slug, 'edit_files');
        $path = (string) request()->query('file', '');

        return response()->json($this->fileRows($type, $slug, $path));
    }

    /** JSON comparison: against=previous (what changed in that save) or current (from it to the file on disk now). */
    public function compareFile(PackageRevision $revision): JsonResponse
    {
        abort_unless($revision->kind === 'file', 404);
        $pkg = $this->package($revision->type, $revision->slug, 'edit_files');
        if (request()->query('against') === 'current') {
            $old = (string) $revision->content;
            try {
                $new = app(FileEditor::class)->read($pkg['root'], (string) $revision->path);
            } catch (Throwable) {
                $new = '';
            }
            $label = __('From this revision to the file now');
        } else {
            $prev = PackageRevision::where(['type' => $revision->type, 'slug' => $revision->slug, 'kind' => 'file', 'path' => $revision->path])
                ->where('id', '<', $revision->id)->orderByDesc('id')->first();
            $old = (string) ($prev?->content ?? '');
            $new = (string) $revision->content;
            $label = $prev ? __('What changed in this save') : __('The first revision');
        }
        $diff = RevisionDiff::compare($old, $new, true);
        $field = ['key' => 'file', 'label' => (string) $revision->path, 'rows' => RevisionDiff::collapse($diff['rows'], 3), 'added' => $diff['added'], 'removed' => $diff['removed'], 'truncated' => $diff['truncated']];

        return response()->json(['heading' => $label, 'fields' => $old === $new ? [] : [$field], 'unchanged' => []]);
    }

    public function restoreFile(PackageRevision $revision): RedirectResponse|JsonResponse
    {
        abort_unless($revision->kind === 'file', 404);
        $pkg = $this->package($revision->type, $revision->slug, 'edit_files');
        $editor = app(FileEditor::class);
        try {
            $this->history->beforeEdit($revision->type, $revision->slug, (string) $revision->path, $editor->read($pkg['root'], (string) $revision->path));
            $editor->write($pkg['root'], (string) $revision->path, (string) $revision->content);
            $this->history->recordFile($revision->type, $revision->slug, (string) $revision->path, (string) $revision->content, __('Restored from the revision of :date', ['date' => $this->date($revision)]));
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        Hook::trigger("file_editor:saved:{$revision->type}", $pkg['key'], $revision->path);

        return back()->with('success', __(':file was restored.', ['file' => basename((string) $revision->path)]));
    }

    /* ------------------------------------------------------------ helpers */

    public function fileRows(string $type, string $slug, string $path): array
    {
        if ($path === '') {
            return [];
        }
        $list = PackageRevision::with('author:id,name,email')->where(['type' => $type, 'slug' => $slug, 'kind' => 'file', 'path' => $path])->orderByDesc('id')->limit(100)->get();

        return $list->values()->map(fn ($r, $i) => $this->row($r) + ['current' => $i === 0])->all();
    }

    private function row(PackageRevision $r): array
    {
        return [
            'id' => $r->id,
            'date' => $this->date($r),
            'ago' => $r->created_at?->diffForHumans(),
            'author' => $r->author ? ['name' => $r->author->name, 'avatar' => $r->author->avatarUrl(48)] : null,
            'note' => $r->note,
            'version' => $r->version,
            'size' => $r->size,
            'download' => $r->kind === 'snapshot' ? url('/admin/package-history/snapshots/'.$r->id.'/download') : null,
        ];
    }

    private function date(PackageRevision $r): string
    {
        return $r->created_at ? $r->created_at->copy()->timezone((string) Setting::get('timezone', 'UTC'))->format(Setting::get('date_format', 'F j, Y').' '.Setting::get('time_format', 'g:i a')) : '';
    }

    private function package(string $type, string $slug, string $ability): array
    {
        abort_unless(in_array($type, ['extension', 'template'], true), 404);
        $this->authorizePermission($type.'s.'.$ability);
        if ($ability === 'edit_files') {
            abort_if(config('cms.disallow_file_edit'), 403, __('File editing is disabled.'));
        }

        return $this->history->locate($type, $slug) ?? abort(404);
    }
}
