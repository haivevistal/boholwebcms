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
use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Content\RevisionPresenter;
use App\Cms\Content\Revisions;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\EntryRevision;
use App\Sdk\Account;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET  /v1/{api_path}/{id}/revisions                     newest first (?page, ?per_page; ?with=content for the fields)
 * GET  /v1/{api_path}/{id}/revisions/{rid}               one revision with its title, content, excerpt and meta
 * GET  /v1/{api_path}/{id}/revisions/{rid}/compare       what changed (?from= another revision; default the one before)
 * POST /v1/{api_path}/{id}/revisions/{rid}/restore       restore it; answers with the entry
 *
 * Everything needs permission to edit the entry.
 */
class RevisionsController extends Controller
{
    public function __construct(private EntryTypeRegistry $types, private Revisions $revisions, private RevisionPresenter $presenter)
    {
    }

    public function index(Request $request, string $base, int $id): JsonResponse
    {
        [$entry, $error] = $this->entry($base, $id);
        if ($error) {
            return $error;
        }
        $per = max(1, min(100, (int) $request->query('per_page', 20)));
        $page = $entry->revisions()->with('author:id,name,email')->paginate($per, ['*'], 'page', max(1, (int) $request->query('page', 1)));
        $latest = (int) EntryRevision::where('entry_id', $entry->id)->max('id');
        $with = $request->query('with') === 'content';

        return RestServer::paginated($page, $page->getCollection()->map(fn (EntryRevision $r) => $this->present($r, $r->id === $latest, $with, $base))->values()->all(), $request);
    }

    public function show(string $base, int $id, int $rid): JsonResponse
    {
        [$entry, $error] = $this->entry($base, $id);
        if ($error) {
            return $error;
        }
        $r = EntryRevision::where('entry_id', $entry->id)->find($rid);

        return $r ? response()->json($this->present($r, $r->id === (int) EntryRevision::where('entry_id', $entry->id)->max('id'), true, $base)) : RestError::notFound('revision')->toResponse();
    }

    public function compare(Request $request, string $base, int $id, int $rid): JsonResponse
    {
        [$entry, $error] = $this->entry($base, $id);
        if ($error) {
            return $error;
        }
        $to = EntryRevision::where('entry_id', $entry->id)->find($rid);
        if (! $to) {
            return RestError::notFound('revision')->toResponse();
        }
        $fromId = (int) $request->query('from', 0);
        $from = $fromId ? EntryRevision::where('entry_id', $entry->id)->find($fromId) : EntryRevision::where('entry_id', $entry->id)->where('id', '<', $to->id)->orderByDesc('id')->first();

        return response()->json($this->presenter->compare($entry, $from, $to));
    }

    public function restore(Request $request, string $base, int $id, int $rid): JsonResponse
    {
        [$entry, $error] = $this->entry($base, $id);
        if ($error) {
            return $error;
        }
        $r = EntryRevision::where('entry_id', $entry->id)->find($rid);
        if (! $r) {
            return RestError::notFound('revision')->toResponse();
        }
        $this->revisions->restore($entry, $r);
        $request->query->set('view', 'edit');

        return app(ContentController::class)->show($request, $base, $entry->id);
    }

    /** @return array{0: ?Entry, 1: ?JsonResponse} */
    private function entry(string $base, int $id): array
    {
        $type = collect($this->types->all())->first(fn ($t) => ! empty($t['in_api']) && ($t['api_path'] ?? null) === $base);
        $entry = $type ? Entry::where('type', $type['name'])->find($id) : null;
        if (! $entry) {
            return [null, RestError::notFound('entry')->toResponse()];
        }
        if (! Account::can('entry.edit', $entry)) {
            return [null, RestError::forbidden(__('Sorry, you are not allowed to see the revisions of this item.'))->toResponse()];
        }

        return [$entry, null];
    }

    private function present(EntryRevision $r, bool $current, bool $withContent, string $base): array
    {
        return array_filter([
            'id' => $r->id,
            'entry_id' => $r->entry_id,
            'created_at' => $r->created_at?->toIso8601String(),
            'author_id' => $r->author_id,
            'author' => $r->author?->name,
            'note' => $r->note,
            'current' => $current,
            'title' => (string) $r->title,
            'content' => $withContent ? (string) $r->content : null,
            'excerpt' => $withContent ? (string) $r->excerpt : null,
            'meta' => $withContent ? (object) ($r->meta ?? []) : null,
            'links' => ['self' => url("/api/v1/{$base}/{$r->entry_id}/revisions/{$r->id}"), 'restore' => url("/api/v1/{$base}/{$r->entry_id}/revisions/{$r->id}/restore")],
        ], fn ($v) => $v !== null);
    }
}
