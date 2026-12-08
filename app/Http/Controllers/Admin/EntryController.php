<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Admin\EditorPanelRegistry;
use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Content\TaxonomyRegistry;
use App\Cms\Extensions\TemplateManager;
use App\Cms\Support\Permalinks;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\Term;
use App\Models\User;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Safe;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * One controller for every entry type: entries, pages and custom types
 * registered by extensions with Content::registerType().
 */
class EntryController extends Controller
{
    public function __construct(
        protected EntryTypeRegistry $types,
        protected TaxonomyRegistry $taxonomies,
    ) {}

    public function index(Request $request, string $type)
    {
        $pt = $this->type($type);
        $this->authorizePermission($pt['permissions']['edit']);

        $status = $request->query('status', 'all');
        $query = Entry::query()->with(['author:id,name,username', 'terms', 'featuredMedia'])->where('type', $type);

        if ($status === 'all') {
            $query->where('status', '!=', 'trash');
        } elseif ($status === 'sticky') {
            $query->whereIn('id', Entry::stickyIds() ?: [0])->where('status', '!=', 'trash');
        } elseif ($status === 'mine') {
            $query->where('author_id', Account::id())->where('status', '!=', 'trash');
        } else {
            $query->where('status', $status);
        }

        // Without edit_others, users only see their own drafts/pending.
        if (! Account::can($pt['permissions']['edit_others'])) {
            $query->where(fn ($q) => $q->where('author_id', Account::id())->orWhere('status', 'publish'));
        }

        if ($s = trim((string) $request->query('s'))) {
            $query->whereSearch(['title', 'content'], $s);
        }
        if ($term = $request->query('term')) {
            $query->whereHas('terms', fn ($q) => $q->where('terms.id', $term));
        }
        if ($month = $request->query('m')) {
            [$y, $mo] = array_pad(explode('-', $month), 2, null);
            if ($y && $mo) {
                $query->whereYear('created_at', (int) $y)->whereMonth('created_at', (int) $mo);
            }
        }
        if ($author = $request->query('author')) {
            $query->where('author_id', $author);
        }

        $sortable = ['title', 'published_at', 'created_at', 'updated_at', 'menu_order', 'comment_count'];
        $orderby = in_array($request->query('orderby'), $sortable, true) ? $request->query('orderby') : ($pt['hierarchical'] ? 'menu_order' : 'created_at');
        $order = $request->query('order') === 'asc' ? 'asc' : ($pt['hierarchical'] && ! $request->query('orderby') ? 'asc' : 'desc');
        $query->orderBy($orderby, $order)->orderBy('id', 'desc');

        $query = Hook::process('admin:entries:query', $query, $type, $request);

        $screen = app(\App\Cms\Admin\ViewOptions::class);
        $screenId = "edit-{$type}";
        $perPage = max(1, (int) Hook::process('admin:entries:per_page', $screen->perPage($screenId, 20), $type));
        $entries = $query->paginate($perPage)->withQueryString();

        $columns = Hook::process("admin:entries:columns:{$type}", $this->defaultColumns($pt));

        $entries->through(function (Entry $entry) use ($type, $pt, $columns) {
            $row = [
                'id' => $entry->id,
                'title' => $entry->title,
                'status' => $entry->status,
                'slug' => $entry->slug,
                'author' => $entry->author?->name,
                'author_id' => $entry->author_id,
                'date' => Site::date($entry->published_at ?? $entry->created_at, 'Y/m/d \a\t g:i a'),
                'modified' => Site::date($entry->updated_at, 'Y/m/d \a\t g:i a'),
                'comment_count' => $entry->comment_count,
                'parent_id' => $entry->parent_id,
                'menu_order' => $entry->menu_order,
                'sticky' => $entry->isSticky(),
                'permalink' => $entry->permalink,
                'preview_url' => app(Permalinks::class)->previewUrl($entry),
                'thumbnail' => $entry->featuredMedia?->sizeUrl('thumbnail'),
                'terms' => $entry->terms->groupBy('taxonomy')->map(fn ($t) => $t->map(fn ($x) => ['id' => $x->id, 'name' => $x->name]))->all(),
                'can_edit' => Account::can('entry.edit', $entry),
                'can_delete' => Account::can('entry.delete', $entry),
                'is_front_page' => $type === 'page' && (int) Setting::get('home_page') === $entry->id && Setting::get('home_shows') === 'page',
                'is_entries_page' => $type === 'page' && (int) Setting::get('entries_page') === $entry->id && Setting::get('home_shows') === 'page',
                'is_privacy_page' => $type === 'page' && (int) Setting::get('privacy_page') === $entry->id,
                'custom' => [],
            ];

            // Custom column values (HTML) from extensions.
            foreach (array_keys($columns) as $column) {
                if (! in_array($column, ['cb', 'title', 'author', 'date', 'comments', 'thumbnail'], true) && ! str_starts_with($column, 'taxonomy-')) {
                    $row['custom'][$column] = (string) Hook::process("admin:entries:cell:{$type}", '', $column, $entry);
                }
            }

            $row['actions'] = Hook::process('admin:entries:row_actions', [], $entry);
            $row['quick'] = $row['can_edit'] && $entry->status !== 'trash' ? $this->quickRow($entry) : null;
            $row['locked_by'] = $row['can_edit'] ? app(\App\Cms\Content\EditorState::class)->lockedByOther($entry)?->name : null;

            return $row;
        });

        $counts = Entry::where('type', $type)
            ->when(! Account::can($pt['permissions']['edit_others']), fn ($q) => $q->where(fn ($w) => $w->where('author_id', Account::id())->orWhere('status', 'publish')))
            ->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');

        $statusTabs = [['key' => 'all', 'label' => 'All', 'count' => $counts->except('trash')->sum()]];
        $statusTabs[] = ['key' => 'mine', 'label' => 'Mine', 'count' => Entry::where('type', $type)->where('author_id', Account::id())->where('status', '!=', 'trash')->count()];
        foreach (Entry::STATUSES as $key => $label) {
            if (($counts[$key] ?? 0) > 0) {
                $statusTabs[] = ['key' => $key, 'label' => $label, 'count' => $counts[$key]];
            }
            if ($key === 'publish' && in_array($type, Entry::stickyTypes(), true) && Entry::stickyIds()) {
                $stickyCount = Entry::where('type', $type)->whereIn('id', Entry::stickyIds())->where('status', '!=', 'trash')->count();
                if ($stickyCount) {
                    $statusTabs[] = ['key' => 'sticky', 'label' => 'Sticky', 'count' => $stickyCount];
                }
            }
        }

        $months = Entry::where('type', $type)->where('status', '!=', 'trash')
            ->orderByDesc('created_at')->pluck('created_at')
            ->map(fn ($d) => $d?->format('Y-m'))->filter()->unique()->values()
            ->map(fn ($m) => ['value' => $m, 'label' => \Illuminate\Support\Carbon::createFromFormat('Y-m', $m)->format('F Y')]);

        $filterTaxonomy = collect($this->taxonomies->forType($type))->first(fn ($t) => $t['hierarchical']);

        return Inertia::render('Entries/Index', [
            'entryType' => $this->types->forClient($type),
            'entries' => $entries,
            'columns' => $columns,
            'screen' => ['id' => $screenId, 'per_page' => $perPage] + $screen->get($screenId),
            'statusTabs' => $statusTabs,
            'filters' => $request->only(['status', 's', 'term', 'm', 'author', 'orderby', 'order']) + ['status' => $status],
            'months' => $months,
            'filterTerms' => $filterTaxonomy ? Term::where('taxonomy', $filterTaxonomy['name'])->orderBy('name')->get(['id', 'name']) : [],
            'filterTaxonomy' => $filterTaxonomy ? $this->taxonomies->forClient($filterTaxonomy['name']) : null,
            'bulkActions' => Hook::process("admin:entries:bulk_actions:{$type}", $status === 'trash'
                ? ['restore' => 'Restore', 'delete' => 'Delete permanently']
                : ['edit' => 'Edit', 'publish' => 'Publish', 'draft' => 'Move to Draft', 'trash' => 'Move to Trash']),
            'quickEdit' => $status === 'trash' ? null : $this->quickEditProps($pt),
            'can' => [
                'create' => Account::can($pt['permissions']['edit']),
                'delete_others' => Account::can($pt['permissions']['delete_others']),
            ],
        ]);
    }

    public function create(string $type)
    {
        $pt = $this->type($type);
        $this->authorizePermission($pt['permissions']['edit']);

        $entry = new Entry([
            'type' => $type,
            'status' => 'draft',
            'comment_status' => ($type === 'entry' ? Setting::get('comments_enabled', true) : false) ? 'open' : 'closed',
            'author_id' => Account::id(),
        ]);

        Hook::trigger('admin:load:entry-new', $type);

        return Inertia::render('Entries/Edit', $this->editorProps($pt, $entry));
    }

    public function store(Request $request, string $type)
    {
        $pt = $this->type($type);
        $this->authorizePermission($pt['permissions']['edit']);

        $entry = new Entry(['type' => $type, 'author_id' => Account::id()]);
        $entry = $this->save($request, $pt, $entry);

        return redirect()->route('admin.content.edit', [$type, $entry->id])
            ->with('success', $this->savedMessage($pt, $entry, true));
    }

    public function edit(string $type, Entry $entry)
    {
        $pt = $this->type($type);
        abort_unless($entry->type === $type, 404);
        $this->authorizePermission('entry.edit', $entry);

        Hook::trigger('admin:load:entry', $entry);

        // Sites that had entries before revisions existed: keep today's state, so the next change can be undone.
        app(\App\Cms\Content\Revisions::class)->record($entry);

        // Editing lock and autosave (2.18.0). Someone else editing: the editor asks before taking over.
        $state = app(\App\Cms\Content\EditorState::class);
        $other = $state->lockedByOther($entry);
        if (! $other) {
            $state->setLock($entry);
        }

        return Inertia::render('Entries/Edit', $this->editorProps($pt, $entry) + [
            'lockedBy' => $state->presentUser($other),
            'autosave' => $state->pending($entry),
        ]);
    }

    public function update(Request $request, string $type, Entry $entry)
    {
        $pt = $this->type($type);
        abort_unless($entry->type === $type, 404);
        $this->authorizePermission('entry.edit', $entry);

        $state = app(\App\Cms\Content\EditorState::class);
        if ($other = $state->lockedByOther($entry)) {
            // Keep the work as an autosave, so nothing is lost (2.18.0).
            $state->autosave($entry, $request->only(['title', 'content', 'excerpt']));

            return back()->with('error', "{$other->name} has taken over editing this item, so your changes were kept as an autosave instead of saved.");
        }

        $entry = $this->save($request, $pt, $entry);
        $state->forget($entry);
        $state->setLock($entry);

        return redirect()->route('admin.content.edit', [$type, $entry->id])
            ->with('success', $this->savedMessage($pt, $entry, false));
    }

    /**
     * Quick Edit from the list (2.17.4): title, slug, date, author, status, password, comments,
     * terms, and parent and order for hierarchical types. The content and editor panels are untouched.
     *
     * Hooks: modifier entry:quick_edit_data ($data, $entry, $request) before saving; event
     * entry:quick_edited ($entry, $request) after. entry:saved also fires (with the request
     * attribute "quick_edit" set), so listeners should only act on inputs the request has.
     */
    public function quickEdit(Request $request, string $type, Entry $entry)
    {
        $pt = $this->type($type);
        abort_unless($entry->type === $type, 404);
        $this->authorizePermission('entry.edit', $entry);
        abort_if($entry->status === 'trash', 422, 'Restore this item before editing it.');

        $data = $request->validate([
            'title' => 'nullable|string|max:255',
            'slug' => 'nullable|string|max:191',
            'status' => ['required', Rule::in(array_values(array_diff(array_keys(Entry::STATUSES), ['trash'])))],
            'published_at' => 'nullable|date',
            'author_id' => 'nullable|integer|exists:users,id',
            'comment_status' => 'nullable|in:open,closed',
            'password' => 'nullable|string|max:191',
            'parent_id' => 'nullable|integer|exists:entries,id',
            'menu_order' => 'nullable|integer',
            'terms' => 'nullable|array',
            'fields' => 'nullable|array',
            'sticky' => 'nullable|boolean',
        ]);
        $request->attributes->set('quick_edit', true);

        $oldStatus = $entry->status;

        // "Scheduled" is a published entry with a future date; the model decides which one it is.
        if ($data['status'] === 'future') {
            $data['status'] = 'publish';
        }
        if (in_array($data['status'], ['publish', 'private'], true) && ! Account::can($pt['permissions']['publish'])) {
            $data['status'] = in_array($oldStatus, ['publish', 'future', 'private'], true) ? $oldStatus : 'pending';
        }
        if (isset($data['author_id']) && (int) $data['author_id'] !== (int) $entry->author_id && ! Account::can($pt['permissions']['edit_others'])) {
            unset($data['author_id']);
        }
        if (! empty($data['parent_id']) && (int) $data['parent_id'] === $entry->id) {
            $data['parent_id'] = null;
        }

        $data = Hook::process('entry:quick_edit_data', $data, $entry, $request);

        $entry->title = $data['title'] ?? '';
        $entry->slug = trim((string) ($data['slug'] ?? '')) !== '' ? $data['slug'] : '';
        $entry->status = $data['status'];
        if (array_key_exists('published_at', $data)) {
            $entry->published_at = $data['published_at'] ?: ($data['status'] === 'publish' ? null : $entry->published_at);
        }
        if (! empty($data['author_id'])) {
            $entry->author_id = $data['author_id'];
        }
        if (array_key_exists('comment_status', $data) && in_array('comments', $pt['features'], true)) {
            $entry->comment_status = $data['comment_status'] ?? 'closed';
        }
        if (array_key_exists('password', $data)) {
            $entry->password = $data['status'] === 'private' ? null : ($data['password'] ?: null);
        }
        if ($pt['hierarchical']) {
            if (array_key_exists('parent_id', $data)) {
                $entry->parent_id = $data['parent_id'] ?: null;
            }
            if (array_key_exists('menu_order', $data)) {
                $entry->menu_order = (int) ($data['menu_order'] ?? 0);
            }
        }

        DB::transaction(function () use ($entry, $data, $type) {
            $entry->save();
            foreach ($this->taxonomies->forType($type) as $taxName => $tax) {
                if (! array_key_exists($taxName, $data['terms'] ?? [])) {
                    continue;
                }
                $terms = $data['terms'][$taxName];
                if (! $tax['hierarchical'] && is_string($terms)) {
                    $terms = array_map('trim', explode(',', $terms));
                }
                $terms = array_values(array_filter((array) $terms, fn ($t) => $t !== null && $t !== ''));
                // New tags are created only by people who may manage them.
                if (! $tax['hierarchical'] && ! Account::can($tax['permission'])) {
                    $terms = array_values(array_filter($terms, fn ($t) => Term::where('taxonomy', $taxName)->where(fn ($q) => $q->where('name', $t)->orWhere('slug', \Illuminate\Support\Str::slug($t)))->exists()));
                }
                $entry->setTerms($taxName, $terms, ! $tax['hierarchical']);
            }
            if ($type === 'entry' && $entry->terms()->where('taxonomy', 'category')->doesntExist()) {
                $default = (int) Setting::get('default_entry_category', 0);
                if ($default && Term::whereKey($default)->exists()) {
                    $entry->setTerms('category', [$default]);
                }
            }
        });

        $entry->refresh();
        if (array_key_exists('sticky', $data) && Account::can($pt['permissions']['publish'])) {
            $entry->setSticky((bool) $data['sticky']);
        }

        if ($oldStatus !== $entry->status) {
            Hook::trigger('entry:status_changed', $entry->status, $oldStatus, $entry);
            Hook::trigger("entry:status:{$entry->status}:{$type}", $entry);
        }
        Hook::trigger('entry:quick_edited', $entry, $request);
        Hook::trigger("entry:saved:{$type}", $entry, true, $request);
        Hook::trigger('entry:saved', $entry, true, $request);

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['ok' => true, 'row' => $this->quickRow($entry)]);
        }

        return back()->with('success', $this->savedMessage($pt, $entry, false));
    }

    /** The values Quick Edit starts from, for one row. */
    protected function quickRow(Entry $entry): array
    {
        $entry->loadMissing('terms');
        $quick = [
            'title' => $entry->title,
            'slug' => $entry->slug,
            'status' => $entry->status,
            'published_at' => $entry->published_at?->format('Y-m-d\TH:i'),
            'author_id' => $entry->author_id,
            'comment_status' => $entry->comment_status ?: 'closed',
            'password' => $entry->password,
            'parent_id' => $entry->parent_id,
            'menu_order' => (int) $entry->menu_order,
            'sticky' => $entry->isSticky(),
            'terms' => [],
            'fields' => [],
        ];
        foreach ($this->taxonomies->forType($entry->type) as $name => $tax) {
            $terms = $entry->terms->where('taxonomy', $name);
            $quick['terms'][$name] = $tax['hierarchical'] ? $terms->pluck('id')->values()->all() : $terms->pluck('name')->implode(', ');
        }

        return Hook::process('entry:quick_edit_values', $quick, $entry);
    }

    /** What the Quick Edit form needs once per list: taxonomies with terms, authors, parents. */
    protected function quickEditProps(array $pt): array
    {
        $type = $pt['name'];
        $taxonomies = [];
        foreach ($this->taxonomies->forType($type) as $name => $tax) {
            if (! $tax['admin_ui']) {
                continue;
            }
            $taxonomies[] = [
                ...$this->taxonomies->forClient($name),
                'terms' => $tax['hierarchical'] ? Term::where('taxonomy', $name)->orderBy('name')->get(['id', 'name', 'parent_id']) : [],
                'can_manage' => Account::can($tax['permission']),
            ];
        }

        $props = [
            'taxonomies' => $taxonomies,
            'authors' => in_array('author', $pt['features'], true) && Account::can($pt['permissions']['edit_others'])
                ? User::whereIn('role', $this->authorRoles())->orderBy('name')->get(['id', 'name'])
                : [],
            'parents' => $pt['hierarchical']
                ? Entry::where('type', $type)->whereNotIn('status', ['trash'])->orderBy('menu_order')->orderBy('title')->limit(500)->get(['id', 'title', 'parent_id'])
                : [],
            'statuses' => collect(Entry::STATUSES)->except('trash')->all(),
            'layouts' => in_array('page-attributes', $pt['features'], true) ? app(TemplateManager::class)->pageLayouts($type) : [],
            'comments' => in_array('comments', $pt['features'], true),
            'hierarchical' => (bool) $pt['hierarchical'],
            'can_publish' => Account::can($pt['permissions']['publish']),
            'sticky' => in_array($type, Entry::stickyTypes(), true) && Account::can($pt['permissions']['publish']),
            // Extra simple fields: [['name' => 'x', 'label' => 'X', 'type' => 'text|number|select|checkbox', 'options' => [...]]].
            'fields' => [],
        ];

        return Hook::process("admin:entries:quick_edit:{$type}", Hook::process('admin:entries:quick_edit', $props, $type), $type);
    }

    /**
     * The editor's heartbeat (2.18.0), every 30 seconds while an entry is open: renews the lock,
     * stores an autosave when one is sent, and takes over the lock when asked.
     */
    public function heartbeat(Request $request, string $type, Entry $entry)
    {
        abort_unless($entry->type === $type, 404);
        $this->authorizePermission('entry.edit', $entry);
        $request->validate([
            'autosave' => 'nullable|array',
            'autosave.title' => 'nullable|string|max:255',
            'autosave.content' => 'nullable|string',
            'autosave.excerpt' => 'nullable|string',
            'take_over' => 'nullable|boolean',
        ]);

        $state = app(\App\Cms\Content\EditorState::class);
        $other = $state->lockedByOther($entry);
        if ($request->boolean('take_over') || ! $other) {
            $state->setLock($entry);
            $other = null;
        }

        $autosaved = null;
        if (is_array($request->input('autosave'))) {
            $data = $request->input('autosave');
            if (! Account::can('html.unfiltered') && isset($data['content'])) {
                $data['content'] = Safe::richText((string) $data['content']);
            }
            $state->autosave($entry, $data);
            $autosaved = Site::date(now(), 'g:i a');
        }

        return response()->json(Hook::process('editor:heartbeat', [
            'locked_by' => $state->presentUser($other),
            'autosaved' => $autosaved,
            'interval' => 30,
        ], $entry, $request));
    }

    /** Leaving the editor releases your lock. */
    public function unlock(string $type, Entry $entry)
    {
        abort_unless($entry->type === $type, 404);
        $this->authorizePermission('entry.edit', $entry);
        app(\App\Cms\Content\EditorState::class)->release($entry);

        return response()->noContent();
    }

    public function trash(string $type, Entry $entry)
    {
        $this->authorizePermission('entry.delete', $entry);
        $this->moveToTrash($entry);

        return back()->with('success', '1 item moved to the Trash.');
    }

    public function restore(string $type, Entry $entry)
    {
        $this->authorizePermission('entry.delete', $entry);
        $this->restoreFromTrash($entry);

        return back()->with('success', '1 item restored from the Trash.');
    }

    public function destroy(string $type, Entry $entry)
    {
        $this->authorizePermission('entry.delete', $entry);
        $this->deletePermanently($entry);

        return redirect()->route('admin.content.index', [$type, 'status' => 'trash'])->with('success', '1 item permanently deleted.');
    }

    public function duplicate(string $type, Entry $entry)
    {
        $pt = $this->type($type);
        $this->authorizePermission($pt['permissions']['edit']);
        // Only entries of this type that you may edit (a copy keeps the content, password and fields).
        abort_unless($entry->type === $type, 404);
        $this->authorizePermission('entry.edit', $entry);

        $copy = $entry->replicate(['comment_count', 'published_at']);
        $copy->title = trim($entry->title.' (Copy)');
        $copy->slug = $entry->slug.'-copy';
        $copy->status = 'draft';
        $copy->author_id = Account::id();
        $copy->save();
        $copy->terms()->sync($entry->terms->pluck('id'));
        foreach ($entry->allMeta() as $key => $value) {
            if ($key !== \App\Cms\Content\EditorState::META) {
                $copy->setMeta($key, $value);
            }
        }

        Hook::trigger('entry:duplicated', $copy, $entry);

        return redirect()->route('admin.content.edit', [$type, $copy->id])->with('success', 'Duplicated as a new draft.');
    }

    public function emptyTrash(string $type)
    {
        $pt = $this->type($type);
        $this->authorizePermission($pt['permissions']['delete_others']);

        $count = 0;
        Entry::where('type', $type)->where('status', 'trash')->get()->each(function ($entry) use (&$count) {
            $this->deletePermanently($entry);
            $count++;
        });

        return back()->with('success', "{$count} item(s) permanently deleted.");
    }

    /**
     * Bulk Edit (2.18.0): one set of changes for many entries. Empty values mean "no change".
     * terms[tax] = ['mode' => add|remove|replace, 'value' => ids (hierarchical) or "a, b" (tags)].
     *
     * Hooks: modifier entry:bulk_edit_data ($changes, $entries, $request); event entry:bulk_edited
     * ($entry, $changes, $request) per entry; entry:saved also fires with the request attribute "bulk_edit".
     */
    public function bulkEdit(Request $request, string $type)
    {
        $pt = $this->type($type);
        $this->authorizePermission($pt['permissions']['edit']);
        $statuses = array_values(array_diff(array_keys(Entry::STATUSES), ['trash', 'future']));
        $changes = $request->validate([
            'ids' => 'required|array|max:500',
            'ids.*' => 'integer',
            'status' => ['nullable', Rule::in($statuses)],
            'author_id' => 'nullable|integer|exists:users,id',
            'comment_status' => 'nullable|in:open,closed',
            'sticky' => 'nullable|in:sticky,unsticky',
            'parent_id' => 'nullable|integer|min:0',
            'template' => 'nullable|string|max:191',
            'terms' => 'nullable|array',
            'terms.*.mode' => 'nullable|in:add,remove,replace',
            'terms.*.value' => 'nullable',
            'fields' => 'nullable|array',
        ]);
        $request->attributes->set('bulk_edit', true);

        $entries = Entry::where('type', $type)->whereIn('id', $changes['ids'])->where('status', '!=', 'trash')->get()
            ->filter(fn ($e) => Account::can('entry.edit', $e));
        $changes = Hook::process('entry:bulk_edit_data', $changes, $entries, $request);

        $canPublish = Account::can($pt['permissions']['publish']);
        $canOthers = Account::can($pt['permissions']['edit_others']);
        $taxonomies = $this->taxonomies->forType($type);
        $done = 0;

        foreach ($entries as $entry) {
            $oldStatus = $entry->status;
            DB::transaction(function () use ($entry, $changes, $pt, $canPublish, $canOthers, $taxonomies, $type) {
                if (! empty($changes['status']) && ($canPublish || in_array($changes['status'], ['draft', 'pending'], true))) {
                    // A published entry with a future date stays scheduled.
                    $entry->status = $changes['status'];
                }
                if (! empty($changes['author_id']) && $canOthers && in_array('author', $pt['features'], true)) {
                    $entry->author_id = (int) $changes['author_id'];
                }
                if (! empty($changes['comment_status']) && in_array('comments', $pt['features'], true)) {
                    $entry->comment_status = $changes['comment_status'];
                }
                if ($pt['hierarchical'] && isset($changes['parent_id']) && $changes['parent_id'] !== '' && (int) $changes['parent_id'] !== $entry->id) {
                    $parent = (int) $changes['parent_id'];
                    // Never make an entry a child of its own child.
                    if ($parent === 0 || ! $this->isDescendant($parent, $entry->id)) {
                        $entry->parent_id = $parent ?: null;
                    }
                }
                if (! empty($changes['template']) && in_array('page-attributes', $pt['features'], true)) {
                    $entry->template = $changes['template'] === 'default' ? null : $changes['template'];
                }
                $entry->save();

                foreach ($changes['terms'] ?? [] as $taxName => $change) {
                    $tax = $taxonomies[$taxName] ?? null;
                    $mode = $change['mode'] ?? null;
                    if (! $tax || ! $mode) {
                        continue;
                    }
                    $value = $change['value'] ?? [];
                    if (! $tax['hierarchical']) {
                        $names = array_values(array_filter(array_map('trim', is_array($value) ? $value : explode(',', (string) $value))));
                        if (! Account::can($tax['permission']) || $mode === 'remove') {
                            $names = array_values(array_filter($names, fn ($t) => Term::where('taxonomy', $taxName)->where(fn ($q) => $q->where('name', $t)->orWhere('slug', \Illuminate\Support\Str::slug($t)))->exists()));
                        }
                        $ids = collect($names)->map(fn ($n) => Term::firstOrCreate(['taxonomy' => $taxName, 'slug' => \Illuminate\Support\Str::slug($n)], ['name' => $n])->id)->all();
                    } else {
                        $ids = array_map('intval', array_filter((array) $value, 'is_numeric'));
                    }
                    $current = $entry->terms()->where('taxonomy', $taxName)->pluck('terms.id')->map(fn ($i) => (int) $i)->all();
                    $next = match ($mode) {
                        'add' => array_unique(array_merge($current, $ids)),
                        'remove' => array_diff($current, $ids),
                        default => $ids,
                    };
                    $entry->setTerms($taxName, array_values($next));
                }
                if ($type === 'entry' && $entry->terms()->where('taxonomy', 'category')->doesntExist()) {
                    $default = (int) Setting::get('default_entry_category', 0);
                    if ($default && Term::whereKey($default)->exists()) {
                        $entry->setTerms('category', [$default]);
                    }
                }
            });
            $entry->refresh();

            if (! empty($changes['sticky']) && $canPublish) {
                $entry->setSticky($changes['sticky'] === 'sticky');
            }
            if ($oldStatus !== $entry->status) {
                Hook::trigger('entry:status_changed', $entry->status, $oldStatus, $entry);
                Hook::trigger("entry:status:{$entry->status}:{$type}", $entry);
            }
            Hook::trigger('entry:bulk_edited', $entry, $changes, $request);
            Hook::trigger("entry:saved:{$type}", $entry, true, $request);
            Hook::trigger('entry:saved', $entry, true, $request);
            $done++;
        }

        return back()->with('success', $done ? "{$done} item(s) updated." : 'Nothing was changed.');
    }

    protected function isDescendant(int $candidate, int $ancestor): bool
    {
        $seen = [];
        while ($candidate && ! isset($seen[$candidate])) {
            if ($candidate === $ancestor) {
                return true;
            }
            $seen[$candidate] = true;
            $candidate = (int) Entry::whereKey($candidate)->value('parent_id');
        }

        return false;
    }

    public function bulk(Request $request, string $type)
    {
        $pt = $this->type($type);
        $data = $request->validate(['action' => 'required|string', 'ids' => 'required|array', 'ids.*' => 'integer']);
        $entries = Entry::where('type', $type)->whereIn('id', $data['ids'])->get();
        $done = 0;

        foreach ($entries as $entry) {
            switch ($data['action']) {
                case 'trash':
                    if (Account::can('entry.delete', $entry)) {
                        $this->moveToTrash($entry);
                        $done++;
                    }
                    break;
                case 'restore':
                    if (Account::can('entry.delete', $entry)) {
                        $this->restoreFromTrash($entry);
                        $done++;
                    }
                    break;
                case 'delete':
                    if (Account::can('entry.delete', $entry)) {
                        $this->deletePermanently($entry);
                        $done++;
                    }
                    break;
                case 'publish':
                case 'draft':
                    if (Account::can('entry.edit', $entry) && ($data['action'] === 'draft' || Account::can($pt['permissions']['publish']))) {
                        $old = $entry->status;
                        $entry->status = $data['action'];
                        $entry->save();
                        Hook::trigger('entry:status_changed', $entry->status, $old, $entry);
                        $done++;
                    }
                    break;
            }
        }

        // Custom bulk actions registered with the "bulk_actions-{type}" filter.
        $redirect = Hook::process("admin:entries:bulk_run:{$type}", null, $data['action'], $data['ids']);
        if (is_string($redirect)) {
            return redirect($redirect);
        }

        return back()->with('success', $done ? "{$done} item(s) updated." : 'Nothing was changed.');
    }

    /* ------------------------------------------------------------------ */

    protected function save(Request $request, array $pt, Entry $entry): Entry
    {
        $type = $pt['name'];
        $statuses = array_keys(Entry::STATUSES);

        $data = $request->validate([
            'title' => 'nullable|string|max:255',
            'slug' => 'nullable|string|max:191',
            'content' => 'nullable|string',
            'excerpt' => 'nullable|string',
            'status' => ['required', Rule::in($statuses)],
            'published_at' => 'nullable|date',
            'parent_id' => 'nullable|integer|exists:entries,id',
            'menu_order' => 'nullable|integer',
            'template' => 'nullable|string|max:191',
            'comment_status' => 'nullable|in:open,closed',
            'featured_media_id' => 'nullable|integer|exists:media,id',
            'password' => 'nullable|string|max:191',
            'author_id' => 'nullable|integer|exists:users,id',
            'terms' => 'nullable|array',
            'meta' => 'nullable|array',
            'custom_fields' => 'nullable|array',
            'custom_fields.*.key' => 'required_with:custom_fields|string|max:191',
            'custom_fields.*.value' => 'nullable',
            'editor_panel' => 'nullable|array',
            'sticky' => 'nullable|boolean',
        ]);

        $isNew = ! $entry->exists;
        $oldStatus = $entry->status ?? 'new';

        // Users without the publish permission submit for review instead.
        if (in_array($data['status'], ['publish', 'future', 'private'], true) && ! Account::can($pt['permissions']['publish'])) {
            $data['status'] = 'pending';
        }

        if (! Account::can('html.unfiltered') && isset($data['content'])) {
            $data['content'] = Safe::richText($data['content']);
        }

        if (isset($data['author_id']) && (int) $data['author_id'] !== (int) $entry->author_id && ! Account::can($pt['permissions']['edit_others'])) {
            unset($data['author_id']);
        }

        if (! empty($data['parent_id']) && $entry->exists && (int) $data['parent_id'] === $entry->id) {
            $data['parent_id'] = null;
        }

        $data = Hook::process('entry:before_save', $data, $entry, $request);

        $entry->fill([
            'title' => $data['title'] ?? '',
            'slug' => $data['slug'] ?? $entry->slug ?? '',
            'content' => $data['content'] ?? '',
            'excerpt' => $data['excerpt'] ?? null,
            'status' => $data['status'],
            'published_at' => $data['published_at'] ?? $entry->published_at,
            'parent_id' => $pt['hierarchical'] ? ($data['parent_id'] ?? null) : null,
            'menu_order' => $data['menu_order'] ?? 0,
            'template' => $data['template'] ?? null,
            'comment_status' => $data['comment_status'] ?? 'closed',
            'featured_media_id' => $data['featured_media_id'] ?? null,
            'password' => $data['password'] ?? null,
        ]);
        if (! empty($data['author_id'])) {
            $entry->author_id = $data['author_id'];
        }
        if (! $entry->slug && ! $entry->title) {
            $entry->slug = 'draft-'.now()->format('YmdHis');
        }

        if ($entry->status === 'publish' && $request->has('published_at') && empty($data['published_at']) && $oldStatus !== 'publish') {
            $entry->published_at = now();
        }

        DB::transaction(function () use ($entry, $data, $pt, $type) {
            $entry->save();

            foreach ($this->taxonomies->forType($type) as $taxName => $tax) {
                if (array_key_exists($taxName, $data['terms'] ?? [])) {
                    $entry->setTerms($taxName, array_values((array) $data['terms'][$taxName]), ! $tax['hierarchical']);
                }
            }

            // Default category for entries.
            if ($type === 'entry' && $entry->terms()->where('taxonomy', 'category')->doesntExist()) {
                $default = (int) Setting::get('default_entry_category', 0);
                if ($default && Term::whereKey($default)->exists()) {
                    $entry->setTerms('category', [$default]);
                }
            }

            app(EditorPanelRegistry::class)->save($entry, $data['meta'] ?? []);

            if (in_array('custom-fields', $pt['features'], true) && isset($data['custom_fields'])) {
                $keep = [];
                foreach ($data['custom_fields'] as $field) {
                    $key = trim($field['key']);
                    if ($key === '' || str_starts_with($key, '_')) {
                        continue;
                    }
                    $entry->setMeta($key, $field['value']);
                    $keep[] = $key;
                }
                $entry->meta()->where('meta_key', 'not like', '\_%')->whereNotIn('meta_key', $this->editorPanelKeys($type))->whereNotIn('meta_key', $keep)->delete();
                $entry->flushMetaCache();
            }
        });

        $entry->refresh();

        // A featured image that isn't uploaded to anything yet now belongs to this entry (2.18.0).
        if ($entry->featured_media_id) {
            \App\Models\Media::whereKey($entry->featured_media_id)->whereNull('entry_id')->update(['entry_id' => $entry->id]);
        }

        if ($request->has('sticky') && Account::can($pt['permissions']['publish'])) {
            $entry->setSticky((bool) $request->boolean('sticky'));
        }

        if ($oldStatus !== $entry->status) {
            Hook::trigger('entry:status_changed', $entry->status, $oldStatus, $entry);
            Hook::trigger("entry:status:{$entry->status}:{$type}", $entry);
        }

        // HTML editor panels entry their inputs as editor_panel[...]; extensions read them here.
        Hook::trigger("entry:saved:{$type}", $entry, ! $isNew, $request);
        Hook::trigger('entry:saved', $entry, ! $isNew, $request);

        return $entry;
    }

    protected function editorProps(array $pt, Entry $entry): array
    {
        $type = $pt['name'];
        $entry->loadMissing(['terms', 'featuredMedia']);

        $taxonomies = [];
        foreach ($this->taxonomies->forType($type) as $name => $tax) {
            if (! $tax['admin_ui']) {
                continue;
            }
            $taxonomies[] = [
                ...$this->taxonomies->forClient($name),
                'terms' => $tax['hierarchical'] ? Term::where('taxonomy', $name)->orderBy('name')->get(['id', 'name', 'parent_id']) : [],
                'selected' => $entry->terms->where('taxonomy', $name)->map(fn ($t) => $tax['hierarchical'] ? $t->id : $t->name)->values(),
                'can_manage' => Account::can($tax['permission']),
            ];
        }

        $customFields = [];
        if (in_array('custom-fields', $pt['features'], true) && $entry->exists) {
            $boxKeys = $this->editorPanelKeys($type);
            foreach ($entry->allMeta() as $k => $v) {
                if (! str_starts_with($k, '_') && ! in_array($k, $boxKeys, true)) {
                    $customFields[] = ['key' => $k, 'value' => is_scalar($v) ? (string) $v : json_encode($v)];
                }
            }
        }

        $props = [
            'entryType' => $this->types->forClient($type),
            'entry' => [
                'id' => $entry->id,
                'title' => $entry->title,
                'slug' => $entry->slug,
                'content' => $entry->content,
                'excerpt' => $entry->excerpt,
                'status' => $entry->status ?: 'draft',
                'published_at' => $entry->published_at?->format('Y-m-d\TH:i'),
                'author_id' => $entry->author_id,
                'parent_id' => $entry->parent_id,
                'menu_order' => $entry->menu_order ?? 0,
                'template' => $entry->template,
                'comment_status' => $entry->comment_status,
                'password' => $entry->password,
                'sticky' => $entry->exists && $entry->isSticky(),
                'featured_media' => $entry->featuredMedia ? ['id' => $entry->featuredMedia->id, 'url' => $entry->featuredMedia->sizeUrl('medium'), 'alt' => $entry->featuredMedia->alt] : null,
                'permalink' => $entry->exists ? $entry->permalink : null,
                'preview_url' => $entry->exists ? app(Permalinks::class)->previewUrl($entry) : null,
                'updated_at' => $entry->updated_at?->toIso8601String(),
            ],
            'permalinkBase' => $this->permalinkBase($pt, $entry),
            'taxonomies' => $taxonomies,
            'editorPanels' => app(EditorPanelRegistry::class)->resolveFor($type, $entry->exists ? $entry : null),
            'customFields' => $customFields,
            'pageLayouts' => in_array('page-attributes', $pt['features'], true) ? app(TemplateManager::class)->pageLayouts($type) : [],
            'parents' => $pt['hierarchical']
                ? Entry::where('type', $type)->where('status', '!=', 'trash')->when($entry->exists, fn ($q) => $q->where('id', '!=', $entry->id))
                    ->orderBy('menu_order')->orderBy('title')->get(['id', 'title', 'parent_id'])
                : [],
            'authors' => Account::can($pt['permissions']['edit_others'])
                ? User::whereIn('role', $this->authorRoles())->orderBy('name')->get(['id', 'name'])
                : [],
            'statuses' => Entry::STATUSES,
            'editorMode' => Setting::get('default_editor_mode', 'visual'),
            'shortcodes' => app(\App\Cms\Shortcodes\ShortcodeManager::class)->tags(),
            'revisions' => $entry->exists && app(\App\Cms\Content\Revisions::class)->enabledFor($type) ? [
                'count' => $entry->revisions()->count(),
                'latest' => $entry->revisions()->with('author:id,name,email')->limit(5)->get()
                    ->map(fn ($r, $i) => app(\App\Cms\Content\RevisionPresenter::class)->row($r, $i === 0))->values(),
                'url' => route('admin.content.revisions', [$type, $entry->id]),
            ] : null,
            'can' => [
                'publish' => Account::can($pt['permissions']['publish']),
                'delete' => $entry->exists && Account::can('entry.delete', $entry),
                'html.unfiltered' => Account::can('html.unfiltered'),
                'media.upload' => Account::can('media.upload'),
                'sticky' => in_array($type, Entry::stickyTypes(), true) && Account::can($pt['permissions']['publish']),
            ],
        ];

        return Hook::process('admin:editor:props', $props, $entry, $type);
    }

    protected function permalinkBase(array $pt, Entry $entry): ?string
    {
        if (! $pt['public']) {
            return null;
        }
        $permalinks = app(Permalinks::class);
        if ($permalinks->isPlain()) {
            return null;
        }
        if ($pt['name'] === 'entry') {
            $sample = $entry->exists ? $entry : new Entry(['slug' => '{slug}', 'type' => 'entry', 'published_at' => now()]);
            $structure = $permalinks->home(ltrim(str_replace($sample->slug, '{slug}', $permalinks->fillStructure($sample)), '/'));

            return $structure;
        }
        if ($pt['name'] === 'page') {
            $parent = $entry->parent_id ? Entry::find($entry->parent_id) : null;

            return $permalinks->home(($parent ? $permalinks->hierarchicalPath($parent).'/' : '').'{slug}');
        }

        return $permalinks->home(($pt['url']['slug'] ?? $pt['name']).'/{slug}');
    }

    protected function editorPanelKeys(string $type): array
    {
        $keys = [];
        foreach (app(EditorPanelRegistry::class)->forType($type) as $box) {
            foreach ($box['fields'] as $f) {
                if (! empty($f['name'])) {
                    $keys[] = $f['name'];
                }
            }
        }

        return $keys;
    }

    protected function authorRoles(): array
    {
        $roles = [];
        foreach (app(\App\Cms\Support\Permissions::class)->roles() as $slug => $caps) {
            if (in_array('*', $caps, true) || in_array('entries.edit', $caps, true)) {
                $roles[] = $slug;
            }
        }

        return $roles;
    }

    protected function defaultColumns(array $pt): array
    {
        $columns = ['cb' => '', 'title' => 'Title'];
        if (in_array('thumbnail', $pt['features'], true) && ! in_array($pt['name'], ['entry', 'page'], true)) {
            $columns = ['cb' => '', 'thumbnail' => 'Image', 'title' => 'Title'];
        }
        if (in_array('author', $pt['features'], true)) {
            $columns['author'] = 'Author';
        }
        foreach ($this->taxonomies->forType($pt['name']) as $name => $tax) {
            if ($tax['list_column']) {
                $columns['taxonomy-'.$name] = $tax['label'];
            }
        }
        if (in_array('comments', $pt['features'], true)) {
            $columns['comments'] = 'Comments';
        }
        $columns['date'] = 'Date';

        return $columns;
    }

    protected function moveToTrash(Entry $entry): void
    {
        Hook::trigger('entry:trashing', $entry);
        $entry->setMeta('_trash_meta_status', $entry->status);
        $old = $entry->status;
        $entry->status = 'trash';
        $entry->save();
        Hook::trigger('entry:trashed', $entry);
        Hook::trigger('entry:status_changed', 'trash', $old, $entry);
    }

    protected function restoreFromTrash(Entry $entry): void
    {
        $status = $entry->getMeta('_trash_meta_status', 'draft');
        $entry->status = $status === 'trash' ? 'draft' : $status;
        $entry->save();
        $entry->deleteMeta('_trash_meta_status');
        Hook::trigger('entry:restored', $entry);
    }

    protected function deletePermanently(Entry $entry): void
    {
        Hook::trigger('entry:deleting', $entry);
        $termIds = $entry->terms()->pluck('terms.id')->all();
        Entry::where('parent_id', $entry->id)->update(['parent_id' => $entry->parent_id]);
        $entry->setSticky(false);
        \App\Models\Media::where('entry_id', $entry->id)->update(['entry_id' => null]);
        $entry->delete();
        Term::recount($termIds);
        Hook::trigger('entry:deleted', $entry->id, $entry);
    }

    protected function savedMessage(array $pt, Entry $entry, bool $created): string
    {
        $singular = $pt['labels']['singular'];

        return match ($entry->status) {
            'publish' => $created ? "{$singular} published." : "{$singular} updated.",
            'future' => "{$singular} scheduled for ".Site::date($entry->published_at, 'M j, Y g:i a').'.',
            'pending' => "{$singular} submitted for review.",
            'private' => "{$singular} saved privately.",
            default => "{$singular} draft saved.",
        };
    }

    protected function type(string $type): array
    {
        $pt = $this->types->get($type);
        abort_unless($pt && $pt['admin_ui'], 404, 'Unknown content type.');

        return $pt;
    }
}
