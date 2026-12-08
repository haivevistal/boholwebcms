<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Content\Revisions;
use App\Cms\Content\RevisionPresenter;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\EntryRevision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Content → (entry) → Revisions: the list, a comparison of any two, and Restore.
 */
class RevisionController extends Controller
{
    public function __construct(private EntryTypeRegistry $types, private Revisions $revisions, private RevisionPresenter $presenter)
    {
    }

    public function index(string $type, Entry $entry): Response
    {
        $pt = $this->entry($type, $entry);
        $this->revisions->record($entry); // the current state, if it was never saved as a revision
        $list = $entry->revisions()->with('author:id,name,email')->get();

        return Inertia::render('Entries/Revisions', [
            'entryType' => ['name' => $pt['name'], 'singular' => $pt['labels']['singular'], 'plural' => $pt['labels']['plural']],
            'entry' => ['id' => $entry->id, 'title' => $entry->title, 'status' => $entry->status, 'edit_url' => route('admin.content.edit', [$type, $entry->id]), 'permalink' => $entry->permalink],
            'revisions' => $list->map(fn (EntryRevision $r, int $i) => $this->presenter->row($r, $i === 0))->values(),
            'keep' => Revisions::keep(),
            'enabled' => $this->revisions->enabledFor($type),
            'urls' => [
                'compare' => route('admin.content.revisions.compare', [$type, $entry->id]),
                'restore' => url('/admin/content/'.$type.'/'.$entry->id.'/revisions/__ID__/restore'),
                'settings' => url('/admin/settings/writing'),
            ],
            'selected' => (int) request()->query('revision', 0) ?: null,
        ]);
    }

    /** JSON: what changed from revision `from` (default: the one before) to revision `to` (default: the newest). */
    public function compare(string $type, Entry $entry): JsonResponse
    {
        $this->entry($type, $entry);
        $to = $this->find($entry, (int) request()->query('to', 0)) ?? $entry->revisions()->first();
        abort_unless($to, 404);
        $fromId = (int) request()->query('from', 0);
        $from = $fromId ? $this->find($entry, $fromId) : EntryRevision::where('entry_id', $entry->id)->where('id', '<', $to->id)->orderByDesc('id')->first();

        return response()->json($this->presenter->compare($entry, $from, $to));
    }

    public function restore(string $type, Entry $entry, int $revision): RedirectResponse
    {
        $pt = $this->entry($type, $entry);
        $rev = $this->find($entry, $revision);
        abort_unless($rev, 404);
        $this->revisions->restore($entry, $rev);

        return redirect()->route('admin.content.edit', [$type, $entry->id])
            ->with('success', __(':type restored to the revision of :date.', ['type' => $pt['labels']['singular'], 'date' => $this->presenter->date($rev)]));
    }

    private function entry(string $type, Entry $entry): array
    {
        $pt = $this->types->get($type);
        abort_unless($pt && $pt['admin_ui'] && $entry->type === $type, 404);
        $this->authorizePermission('entry.edit', $entry);

        return $pt;
    }

    private function find(Entry $entry, int $id): ?EntryRevision
    {
        return $id ? EntryRevision::where('entry_id', $entry->id)->whereKey($id)->first() : null;
    }
}
