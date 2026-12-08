<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Api;

use App\Cms\Admin\EditorPanelRegistry;
use App\Cms\Api\RestError;
use App\Cms\Api\RestServer;
use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Content\TaxonomyRegistry;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\Term;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Safe;
use App\Sdk\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * /api/v1/{api_path} for every entry type (entries, pages, products …)
 * and taxonomy (categories, tags, product-categories …).
 *
 * Lists: ?page, per_page, search, status, author, parent, ids, exclude, slug,
 * after, before, sort, direction, terms[categories]=3,4, fields, expand=author,image,terms.
 * One item: ?view=edit adds the raw source, password and every editable meta field.
 */
class ContentController extends Controller
{
    public function __construct(
        protected EntryTypeRegistry $types,
        protected TaxonomyRegistry $taxonomies,
        protected RestServer $server,
    ) {}

    /* ------------------------------------------------------------ routing */

    public function index(Request $request, string $base)
    {
        if ($type = $this->typeFor($base)) {
            return $this->listEntries($request, $type);
        }
        if ($tax = $this->taxonomyFor($base)) {
            return $this->listTerms($request, $tax);
        }

        return RestServer::error('route_not_found', __('There is no API route for this address and method.'), 404);
    }

    public function show(Request $request, string $base, int $id)
    {
        if ($type = $this->typeFor($base)) {
            $entry = Entry::where('type', $type['name'])->find($id);
            if (! $entry || ! $this->canRead($entry)) {
                return RestError::notFound('entry')->toResponse();
            }

            return response()->json(RestServer::fields($this->presentEntry($entry, $request), $request));
        }
        if ($tax = $this->taxonomyFor($base)) {
            $term = Term::where('taxonomy', $tax['name'])->find($id);

            return $term ? response()->json(RestServer::fields($this->presentTerm($term), $request)) : RestError::notFound('term')->toResponse();
        }

        return RestServer::error('route_not_found', __('There is no API route for this address and method.'), 404);
    }

    public function store(Request $request, string $base)
    {
        if ($type = $this->typeFor($base)) {
            if (! Account::can($type['permissions']['edit'])) {
                return RestError::forbidden(__('Sorry, you are not allowed to create items of this type.'))->toResponse();
            }

            return $this->saveEntry($request, $type, new Entry(['type' => $type['name'], 'author_id' => Account::id()]), 201);
        }
        if ($tax = $this->taxonomyFor($base)) {
            return $this->saveTerm($request, $tax, new Term(['taxonomy' => $tax['name']]), 201);
        }

        return RestServer::error('route_not_found', __('There is no API route for this address and method.'), 404);
    }

    public function update(Request $request, string $base, int $id)
    {
        if ($type = $this->typeFor($base)) {
            $entry = Entry::where('type', $type['name'])->find($id);
            if (! $entry) {
                return RestError::notFound('entry')->toResponse();
            }
            if (! Account::can('entry.edit', $entry)) {
                return RestError::forbidden(__('You don’t have permission to edit this.'))->toResponse();
            }

            return $this->saveEntry($request, $type, $entry, 200);
        }
        if ($tax = $this->taxonomyFor($base)) {
            $term = Term::where('taxonomy', $tax['name'])->find($id);

            return $term ? $this->saveTerm($request, $tax, $term, 200) : RestError::notFound('term')->toResponse();
        }

        return RestServer::error('route_not_found', __('There is no API route for this address and method.'), 404);
    }

    public function destroy(Request $request, string $base, int $id)
    {
        $force = filter_var($request->query('force', $request->input('force', false)), FILTER_VALIDATE_BOOLEAN);

        if ($type = $this->typeFor($base)) {
            $entry = Entry::where('type', $type['name'])->find($id);
            if (! $entry) {
                return RestError::notFound('entry')->toResponse();
            }
            if (! Account::can('entry.delete', $entry)) {
                return RestError::forbidden(__('You don’t have permission to delete this.'))->toResponse();
            }
            $previous = $this->presentEntry($entry, $request);
            if ($force) {
                Hook::trigger('entry:deleting', $entry);
                $entry->delete();
                Hook::trigger('entry:deleted', $entry);
                Hook::trigger('api:entry:deleted', $entry, $request);

                return response()->json(['deleted' => true, 'previous' => $previous]);
            }
            $entry->update(['status' => 'trash']);
            Hook::trigger('entry:trashed', $entry);

            return response()->json($this->presentEntry($entry->fresh(), $request));
        }
        if ($tax = $this->taxonomyFor($base)) {
            if (! Account::can($tax['permission'])) {
                return RestError::forbidden()->toResponse();
            }
            $term = Term::where('taxonomy', $tax['name'])->find($id);
            if (! $term) {
                return RestError::notFound('term')->toResponse();
            }
            $previous = $this->presentTerm($term);
            Term::where('parent_id', $term->id)->update(['parent_id' => $term->parent_id]);
            $term->entries()->detach();
            $term->delete();

            return response()->json(['deleted' => true, 'previous' => $previous]);
        }

        return RestServer::error('route_not_found', __('There is no API route for this address and method.'), 404);
    }

    /* ------------------------------------------------------------ entries */

    protected function listEntries(Request $request, array $type)
    {
        $q = Entry::query()->with(['author', 'featuredMedia', 'terms'])->where('type', $type['name']);

        // Status: the public sees published content; editors can ask for more.
        $status = array_filter(explode(',', (string) $request->query('status', 'publish')));
        if ($status !== ['publish']) {
            if (! Account::can($type['permissions']['edit'])) {
                return RestError::forbidden(__('Status is forbidden.'))->toResponse();
            }
            if (in_array('any', $status, true)) {
                $q->where('status', '!=', 'trash');
            } else {
                $q->whereIn('status', array_intersect($status, array_keys(Entry::STATUSES)));
            }
            if (! Account::can($type['permissions']['edit_others'])) {
                $q->where(fn ($w) => $w->where('author_id', Account::id())->orWhere('status', 'publish'));
            }
        } else {
            $q->visible();
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $q->whereSearch(['title', 'content', 'excerpt'], $search);
        }
        foreach (['author' => 'author_id', 'parent' => 'parent_id'] as $param => $column) {
            if ($request->filled($param)) {
                $q->whereIn($column, array_map('intval', explode(',', (string) $request->query($param))));
            }
        }
        if ($request->filled('ids')) {
            $q->whereIn('id', array_map('intval', explode(',', (string) $request->query('ids'))));
        }
        if ($request->filled('exclude')) {
            $q->whereNotIn('id', array_map('intval', explode(',', (string) $request->query('exclude'))));
        }
        if ($request->filled('slug')) {
            $q->whereIn('slug', explode(',', (string) $request->query('slug')));
        }
        foreach (['after' => '>', 'before' => '<'] as $param => $op) {
            if ($request->filled($param) && strtotime((string) $request->query($param))) {
                $q->where('published_at', $op, date('Y-m-d H:i:s', strtotime((string) $request->query($param))));
            }
        }
        // ?terms[categories]=3,4  ?terms[tags]=7  (term ids, keyed by the taxonomy's api_path or name)
        $termFilter = (array) $request->query('terms', []);
        foreach ($this->taxonomies->forType($type['name']) as $name => $tax) {
            $value = $termFilter[$tax['api_path']] ?? $termFilter[$name] ?? null;
            if ($value !== null && $value !== '') {
                $ids = array_map('intval', is_array($value) ? $value : explode(',', (string) $value));
                $q->whereHas('terms', fn ($t) => $t->where('taxonomy', $name)->whereIn('terms.id', $ids));
            }
        }

        $sort = match ((string) $request->query('sort', $type['hierarchical'] ? 'order' : 'published_at')) {
            'title' => 'title', 'id' => 'id', 'updated_at' => 'updated_at', 'slug' => 'slug', 'order' => 'menu_order', 'comment_count' => 'comment_count',
            default => 'published_at',
        };
        $direction = strtolower((string) $request->query('direction', $sort === 'menu_order' || $sort === 'title' ? 'asc' : 'desc')) === 'asc' ? 'asc' : 'desc';
        $q->orderBy($sort, $direction)->orderBy('id', $direction);

        $q = Hook::process('api:entries:query', $q, $request, $type['name']);
        $page = $q->paginate(RestServer::perPage($request), ['*'], 'page', max(1, (int) $request->query('page', 1)));

        return RestServer::paginated($page, array_map(fn ($e) => $this->presentEntry($e, $request), $page->items()), $request);
    }

    public function presentEntry(Entry $entry, Request $request): array
    {
        $edit = $request->query('view') === 'edit' && Account::can('entry.edit', $entry);
        $locked = $entry->password && ! $edit;
        $type = $this->types->get($entry->type);

        $terms = [];
        foreach ($this->taxonomies->forType($entry->type) as $name => $tax) {
            if ($tax['in_api']) {
                $terms[$tax['api_path']] = $entry->terms->where('taxonomy', $name)->pluck('id')->values()->all();
            }
        }

        $meta = (array) Hook::process('entry:public_meta', [], $entry);
        foreach ($this->server->meta($entry->type) as $key => $options) {
            $meta[$key] = $entry->getMeta($key, $options['default'] ?? null);
        }
        if ($edit) {
            foreach (app(EditorPanelRegistry::class)->forType($entry->type) as $box) {
                foreach ($box['fields'] ?? [] as $field) {
                    if (! empty($field['name'])) {
                        $meta[$field['name']] = $entry->getMeta($field['name'], $field['default'] ?? null);
                    }
                }
            }
        }

        $data = [
            'id' => $entry->id,
            'type' => $entry->type,
            'slug' => $entry->slug,
            'status' => $entry->status,
            'url' => $entry->permalink,
            'published_at' => $entry->published_at?->toIso8601String(),
            'updated_at' => $entry->updated_at?->toIso8601String(),
            'title' => (string) Hook::process('entry:title', $entry->title, $entry),
            'content' => array_filter([
                'html' => $locked ? '' : (string) Hook::process('entry:content', (string) $entry->content, $entry),
                'source' => $edit ? (string) $entry->content : null,
                'locked' => (bool) $entry->password,
            ], fn ($v) => $v !== null),
            'excerpt' => array_filter(['text' => $locked ? '' : $entry->excerptText(), 'source' => $edit ? (string) $entry->excerpt : null], fn ($v) => $v !== null),
            'author_id' => $entry->author_id,
            'image_id' => $entry->featured_media_id,
            'parent_id' => $entry->parent_id,
            'order' => $entry->menu_order,
            'layout' => (string) $entry->template,
            'comments' => ['status' => $entry->comment_status, 'count' => (int) $entry->comment_count],
            'seo' => array_filter([
                'description' => \App\Cms\Seo\Seo::entryDescription($entry),  // what search engines get (written, excerpt or content)
                'written' => $edit ? \App\Cms\Seo\Seo::written($entry) : null,   // the Search engines box, as typed
                'noindex' => \App\Cms\Seo\Seo::noindex($entry),
                'title' => \App\Cms\Seo\Seo::writtenTitle($entry),          // the SEO title typed in the box ('' = "Title – Site")
                'canonical' => \App\Cms\Seo\Seo::writtenCanonical($entry),  // '' = the entry's own address
                'image_id' => (int) $entry->getMeta(\App\Cms\Seo\Seo::IMAGE, 0) ?: null,
            ], fn ($v) => $v !== null),
            'terms' => (object) $terms,
            'meta' => (object) $meta,
            'links' => [
                'self' => url('/api/v1/'.($type['api_path'] ?? $entry->type).'/'.$entry->id),
                'author' => url('/api/v1/users/'.$entry->author_id),
            ],
        ];
        $expand = array_filter(array_map('trim', explode(',', (string) $request->query('expand', ''))));
        if ($expand) {
            $data['expanded'] = array_filter([
                'author' => in_array('author', $expand, true) ? $entry->author?->toPublicArray() : null,
                'image' => in_array('image', $expand, true) && $entry->featuredMedia ? MediaController::present($entry->featuredMedia) : null,
                'terms' => in_array('terms', $expand, true) ? $entry->terms->map(fn ($t) => $this->presentTerm($t))->values()->all() : null,
            ], fn ($v) => $v !== null);
        }
        if ($edit) {
            $data['password'] = (string) $entry->password;
        }

        return (array) Hook::process('api:entry:response', $data, $entry, $request);
    }

    protected function saveEntry(Request $request, array $pt, Entry $entry, int $status)
    {
        $input = $request->all();
        // {"content": {"source": "…"}} (the shape of a response) is accepted too.
        foreach (['title', 'content', 'excerpt'] as $field) {
            if (isset($input[$field]) && is_array($input[$field])) {
                $input[$field] = $input[$field]['source'] ?? $input[$field]['html'] ?? $input[$field]['text'] ?? '';
            }
        }
        // {"seo": {"title": "…", "description": "…", "canonical": "https://…", "image_id": 12, "noindex": true}} is the Search engines box.
        if (isset($input['seo']) && is_array($input['seo'])) {
            $input['meta'] = (is_array($input['meta'] ?? null) ? $input['meta'] : []) + array_filter([
                \App\Cms\Seo\Seo::DESCRIPTION => $input['seo']['description'] ?? null,
                \App\Cms\Seo\Seo::NOINDEX => array_key_exists('noindex', $input['seo']) ? ($input['seo']['noindex'] ? '1' : '0') : null,
                \App\Cms\Seo\Seo::TITLE => $input['seo']['title'] ?? null,
                \App\Cms\Seo\Seo::CANONICAL => $input['seo']['canonical'] ?? null,
                \App\Cms\Seo\Seo::IMAGE => array_key_exists('image_id', $input['seo']) ? (int) $input['seo']['image_id'] : null,
            ], fn ($v) => $v !== null);
            unset($input['seo']);
        }
        if (isset($input['comments']) && is_array($input['comments'])) {
            $input['comments'] = $input['comments']['status'] ?? null;
        }

        $validator = Validator::make($input, [
            'title' => 'sometimes|nullable|string|max:255',
            'slug' => 'sometimes|nullable|string|max:191',
            'content' => 'sometimes|nullable|string',
            'excerpt' => 'sometimes|nullable|string',
            'status' => ['sometimes', Rule::in(array_keys(Entry::STATUSES))],
            'published_at' => 'sometimes|nullable|date',
            'parent_id' => 'sometimes|nullable|integer',
            'order' => 'sometimes|integer',
            'layout' => 'sometimes|nullable|string|max:191',
            'comments' => 'sometimes|in:open,closed',
            'image_id' => 'sometimes|nullable|integer',
            'password' => 'sometimes|nullable|string|max:191',
            'author_id' => 'sometimes|integer|exists:users,id',
            'meta' => 'sometimes|array',
            'terms' => 'sometimes|array',
        ]);
        if ($validator->fails()) {
            return RestServer::error('invalid_params', $validator->errors()->first(), 400, ['params' => $validator->errors()->toArray()]);
        }
        $data = $validator->validated();
        $isNew = ! $entry->exists;
        $oldStatus = $entry->status ?? 'new';

        $newStatus = $data['status'] ?? ($isNew ? 'draft' : $entry->status);
        if (in_array($newStatus, ['publish', 'future', 'private'], true) && $newStatus !== $oldStatus && ! Account::can($pt['permissions']['publish'])) {
            return RestError::forbidden(__('Sorry, you are not allowed to publish items of this type.'))->toResponse();
        }
        if (isset($data['content']) && ! Account::can('html.unfiltered')) {
            $data['content'] = Safe::richText($data['content']);
        }
        if (isset($data['author_id']) && (int) $data['author_id'] !== (int) Account::id() && ! Account::can($pt['permissions']['edit_others'])) {
            return RestError::forbidden(__('Sorry, you are not allowed to set another author.'))->toResponse();
        }
        if (! empty($data['parent_id']) && (! $pt['hierarchical'] || ! Entry::where('type', $pt['name'])->whereKey($data['parent_id'])->exists() || (int) $data['parent_id'] === $entry->id)) {
            return RestServer::error('invalid_params', __('Invalid parent.'), 400);
        }
        if (! empty($data['image_id']) && ! \App\Models\Media::whereKey($data['image_id'])->exists()) {
            return RestServer::error('invalid_params', __('Invalid image id.'), 400);
        }

        $data = Hook::process('entry:before_save', $data, $entry, $request);
        $map = ['title' => 'title', 'slug' => 'slug', 'content' => 'content', 'excerpt' => 'excerpt', 'published_at' => 'published_at', 'parent_id' => 'parent_id',
            'order' => 'menu_order', 'layout' => 'template', 'comments' => 'comment_status', 'image_id' => 'featured_media_id', 'password' => 'password', 'author_id' => 'author_id'];
        foreach ($map as $in => $column) {
            if (array_key_exists($in, $data)) {
                $entry->{$column} = in_array($in, ['parent_id', 'image_id'], true) ? ($data[$in] ?: null) : $data[$in];
            }
        }
        $entry->status = $newStatus;
        $entry->type = $pt['name'];
        $entry->title ??= '';
        if ($isNew && ! array_key_exists('comments', $data)) {
            $entry->comment_status = $pt['name'] === 'entry' && Setting::get('comments_enabled', true) ? 'open' : 'closed';
        }
        if (! $entry->slug && ! $entry->title) {
            $entry->slug = 'draft-'.now()->format('YmdHis');
        }

        DB::transaction(function () use ($entry, $request, $pt, $data) {
            $entry->save();

            $termInput = (array) ($data['terms'] ?? []);
            foreach ($this->taxonomies->forType($pt['name']) as $name => $tax) {
                $key = array_key_exists($tax['api_path'], $termInput) ? $tax['api_path'] : (array_key_exists($name, $termInput) ? $name : null);
                if ($key === null) {
                    continue;
                }
                $values = (array) $termInput[$key];
                $ids = array_filter($values, 'is_numeric');
                $valid = Term::where('taxonomy', $name)->whereIn('id', $ids)->pluck('id')->all();
                $names = array_values(array_filter($values, fn ($v) => is_string($v) && ! is_numeric($v) && trim($v) !== ''));
                if ($names && ! $tax['hierarchical'] && Account::can($tax['permission'] === 'terms.manage' ? 'entries.edit' : $tax['permission'])) {
                    foreach ($names as $n) {
                        $valid[] = Term::firstOrCreate(['taxonomy' => $name, 'slug' => Str::slug($n)], ['name' => trim($n)])->id;
                    }
                }
                $entry->setTerms($name, array_values(array_unique($valid)));
            }

            if (isset($data['meta']) && is_array($data['meta'])) {
                $allowed = $this->server->meta($pt['name']);
                $boxInput = [];
                foreach ($data['meta'] as $key => $value) {
                    if (isset($allowed[$key])) {
                        $options = $allowed[$key];
                        $can = $options['can'];
                        if ($can !== null && ! (is_callable($can) ? call_user_func($can, $entry, $key) : Account::can((string) $can, $entry))) {
                            continue;
                        }
                        $entry->setMeta($key, is_callable($options['clean']) ? call_user_func($options['clean'], $value) : $value);
                    } else {
                        $boxInput[$key] = $value; // editor panel fields (they sanitize themselves)
                    }
                }
                app(EditorPanelRegistry::class)->save($entry, $boxInput);
            }
        });

        $entry->refresh();
        if ($oldStatus !== $entry->status) {
            Hook::trigger('entry:status_changed', $entry->status, $oldStatus, $entry);
            Hook::trigger("entry:status:{$entry->status}:{$pt['name']}", $entry);
        }
        Hook::trigger("entry:saved:{$pt['name']}", $entry, ! $isNew, $request);
        Hook::trigger('entry:saved', $entry, ! $isNew, $request);
        Hook::trigger('api:entry:saved', $entry, $request, $isNew);

        $request->query->set('view', 'edit');

        return response()->json($this->presentEntry($entry, $request), $status);
    }

    protected function canRead(Entry $entry): bool
    {
        return $entry->isPubliclyViewable() || Account::can('entry.edit', $entry);
    }

    /* -------------------------------------------------------------- terms */

    protected function listTerms(Request $request, array $tax)
    {
        $q = Term::where('taxonomy', $tax['name']);
        if ($search = trim((string) $request->query('search', ''))) {
            $q->whereSearch('name', $search);
        }
        if ($request->has('parent')) {
            $q->where('parent_id', (int) $request->query('parent') ?: null);
        }
        if ($request->boolean('non_empty')) {
            $q->where('count', '>', 0);
        }
        if ($request->filled('slug')) {
            $q->whereIn('slug', explode(',', (string) $request->query('slug')));
        }
        if ($request->filled('ids')) {
            $q->whereIn('id', array_map('intval', explode(',', (string) $request->query('ids'))));
        }
        $sort = in_array($request->query('sort'), ['id', 'name', 'slug', 'count'], true) ? $request->query('sort') : 'name';
        $q->orderBy($sort, strtolower((string) $request->query('direction', 'asc')) === 'desc' ? 'desc' : 'asc');
        $page = $q->paginate(RestServer::perPage($request), ['*'], 'page', max(1, (int) $request->query('page', 1)));

        return RestServer::paginated($page, array_map(fn ($t) => $this->presentTerm($t), $page->items()), $request);
    }

    public function presentTerm(Term $term): array
    {
        $tax = $this->taxonomies->get($term->taxonomy);

        return (array) Hook::process('api:term:response', [
            'id' => $term->id,
            'name' => $term->name,
            'slug' => $term->slug,
            'taxonomy' => $term->taxonomy,
            'description' => (string) $term->description,
            'parent_id' => $term->parent_id,
            'count' => (int) $term->count,
            'url' => $term->link,
            'links' => ['self' => url('/api/v1/'.($tax['api_path'] ?? $term->taxonomy).'/'.$term->id)],
        ], $term);
    }

    protected function saveTerm(Request $request, array $tax, Term $term, int $status)
    {
        if (! Account::can($tax['permission'])) {
            return RestError::forbidden()->toResponse();
        }
        $validator = Validator::make($request->all(), [
            'name' => ($term->exists ? 'sometimes' : 'required').'|string|max:191',
            'slug' => 'sometimes|nullable|string|max:191',
            'description' => 'sometimes|nullable|string',
            'parent_id' => 'sometimes|nullable|integer',
        ]);
        if ($validator->fails()) {
            return RestServer::error('invalid_params', $validator->errors()->first(), 400, ['params' => $validator->errors()->toArray()]);
        }
        $data = $validator->validated();
        if (isset($data['name'])) {
            $term->name = Safe::text($data['name']);
        }
        if (array_key_exists('slug', $data) || ! $term->exists) {
            $slug = Str::slug($data['slug'] ?? '' ?: $term->name);
            if (Term::where('taxonomy', $tax['name'])->where('slug', $slug)->where('id', '!=', $term->id ?? 0)->exists()) {
                return RestServer::error('term_exists', __('A term with this slug already exists.'), 400);
            }
            $term->slug = $slug;
        }
        if (array_key_exists('description', $data)) {
            $term->description = Safe::richText((string) $data['description']);
        }
        if (array_key_exists('parent_id', $data)) {
            $parent = (int) $data['parent_id'];
            if ($parent && (! $tax['hierarchical'] || $parent === $term->id || ! Term::where('taxonomy', $tax['name'])->whereKey($parent)->exists())) {
                return RestServer::error('invalid_params', __('Invalid parent.'), 400);
            }
            $term->parent_id = $parent ?: null;
        }
        $term->taxonomy = $tax['name'];
        $term->save();
        Hook::trigger('api:term:saved', $term, $request, $status === 201);

        return response()->json($this->presentTerm($term), $status);
    }

    /* ------------------------------------------------------------ helpers */

    public function typeFor(string $base): ?array
    {
        foreach ($this->types->all() as $type) {
            if ($type['in_api'] && ($type['api_path'] === $base)) {
                return $type;
            }
        }

        return null;
    }

    public function taxonomyFor(string $base): ?array
    {
        foreach ($this->taxonomies->all() as $tax) {
            if ($tax['in_api'] && $tax['api_path'] === $base) {
                return $tax;
            }
        }

        return null;
    }
}
