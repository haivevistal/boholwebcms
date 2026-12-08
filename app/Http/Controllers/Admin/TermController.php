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
use App\Cms\Content\TaxonomyRegistry;
use App\Cms\Content\TermFields;
use App\Http\Controllers\Controller;
use App\Models\Term;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class TermController extends Controller
{
    public function __construct(protected TaxonomyRegistry $taxonomies) {}

    public function index(Request $request, string $taxonomy)
    {
        $tax = $this->tax($taxonomy);
        $this->authorizePermission($tax['permission']);

        $query = Term::where('taxonomy', $taxonomy);
        if ($s = trim((string) $request->query('s'))) {
            $query->whereSearch(['name', 'slug'], $s);
        }

        $terms = $query->orderBy('name')->get();

        // Hierarchical taxonomies are shown as an indented tree.
        if ($tax['hierarchical'] && ! $request->query('s')) {
            $terms = $this->tree($terms);
        } else {
            $terms = $terms->map(fn ($t) => $t->toFrontArray() + ['depth' => 0]);
        }

        $entryType = $request->query('entry_type', $tax['entry_types'][0] ?? 'entry');

        // Extra fields (admin:term_fields): their values come with each term for the Edit popup.
        $fields = TermFields::definitions($taxonomy);
        $previews = [];
        if ($fields) {
            $models = Term::where('taxonomy', $taxonomy)->whereIn('id', $terms->pluck('id'))->with('meta')->get()->keyBy('id');
            $terms = $terms->map(function ($t) use ($models, $fields, &$previews) {
                $values = isset($models[$t['id']]) ? TermFields::values($models[$t['id']], $fields) : [];
                $previews += TermFields::previews($values, $fields);

                return $t + ['field_values' => (object) $values];
            });
        }

        return Inertia::render('Terms/Index', [
            'taxonomy' => $this->taxonomies->forClient($taxonomy),
            'terms' => $terms->values(),
            'parents' => $tax['hierarchical'] ? Term::where('taxonomy', $taxonomy)->orderBy('name')->get(['id', 'name', 'parent_id']) : [],
            'entryType' => app(EntryTypeRegistry::class)->forClient($entryType),
            'defaultTermId' => $taxonomy === 'category' ? (int) Setting::get('default_entry_category') : null,
            'filters' => $request->only('s'),
            'extraFields' => TermFields::forClient($fields),
            'mediaPreviews' => (object) $previews,
        ]);
    }

    public function json(Request $request, string $taxonomy)
    {
        $this->tax($taxonomy);
        $q = trim((string) $request->query('q'));

        return Term::where('taxonomy', $taxonomy)
            ->when($q !== '', fn ($query) => $query->whereSearch('name', $q))
            ->orderByDesc('count')->limit(20)->get(['id', 'name', 'slug', 'parent_id']);
    }

    public function store(Request $request, string $taxonomy)
    {
        $tax = $this->tax($taxonomy);
        $this->authorizePermission($tax['permission']);

        $data = $this->validated($request, $taxonomy);
        $term = Term::create(['taxonomy' => $taxonomy] + $data);
        TermFields::save($term, (array) $request->input('meta', []), $taxonomy);
        Hook::trigger('term:created', $term, $taxonomy);
        Hook::trigger("term:created:{$taxonomy}", $term);

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json($term->toFrontArray());
        }

        return back()->with('success', $tax['labels']['singular'].' added.');
    }

    public function update(Request $request, string $taxonomy, Term $term)
    {
        $tax = $this->tax($taxonomy);
        $this->authorizePermission($tax['permission']);
        abort_unless($term->taxonomy === $taxonomy, 404);

        $data = $this->validated($request, $taxonomy, $term);
        if (($data['parent_id'] ?? null) == $term->id) {
            $data['parent_id'] = null;
        }
        $term->update($data);
        TermFields::save($term, (array) $request->input('meta', []), $taxonomy);
        Hook::trigger('term:updated', $term, $taxonomy);
        Hook::trigger("term:updated:{$taxonomy}", $term);

        return back()->with('success', $tax['labels']['singular'].' updated.');
    }

    public function destroy(string $taxonomy, Term $term)
    {
        $tax = $this->tax($taxonomy);
        $this->authorizePermission($tax['permission']);
        abort_unless($term->taxonomy === $taxonomy, 404);

        $this->deleteTerm($term);

        return back()->with('success', $tax['labels']['singular'].' deleted.');
    }

    public function bulk(Request $request, string $taxonomy)
    {
        $tax = $this->tax($taxonomy);
        $this->authorizePermission($tax['permission']);
        $data = $request->validate(['action' => 'required|in:delete', 'ids' => 'required|array', 'ids.*' => 'integer']);

        $count = 0;
        foreach (Term::where('taxonomy', $taxonomy)->whereIn('id', $data['ids'])->get() as $term) {
            if ($this->deleteTerm($term)) {
                $count++;
            }
        }

        return back()->with('success', "{$count} item(s) deleted.");
    }

    /* ------------------------------------------------------------------ */

    protected function deleteTerm(Term $term): bool
    {
        // The default category can't be deleted.
        if ($term->taxonomy === 'category' && (int) Setting::get('default_entry_category') === $term->id) {
            return false;
        }

        Hook::trigger('term:deleting', $term);

        DB::transaction(function () use ($term) {
            Term::where('parent_id', $term->id)->update(['parent_id' => $term->parent_id]);

            // Entries left without a category fall back to the default one.
            if ($term->taxonomy === 'category' && ($default = (int) Setting::get('default_entry_category'))) {
                $entryIds = $term->entries()->pluck('entries.id');
                $term->entries()->detach();
                foreach ($entryIds as $entryId) {
                    $hasOther = DB::table('term_relationships')->join('terms', 'terms.id', '=', 'term_relationships.term_id')
                        ->where('entry_id', $entryId)->where('terms.taxonomy', 'category')->exists();
                    if (! $hasOther) {
                        DB::table('term_relationships')->insertOrIgnore(['entry_id' => $entryId, 'term_id' => $default]);
                    }
                }
                Term::recount([$default]);
            }

            $term->delete();
        });

        Hook::trigger('term:deleted', $term->id, $term);

        return true;
    }

    protected function validated(Request $request, string $taxonomy, ?Term $term = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:191',
            'slug' => 'nullable|string|max:191',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|integer|exists:terms,id',
            'meta' => 'nullable|array',
        ]);
        unset($data['meta']);
        $data['slug'] = $data['slug'] ?? '';

        return Hook::process('term:before_save', $data, $taxonomy, $term);
    }

    protected function tree($terms, $parent = null, int $depth = 0)
    {
        $out = collect();
        foreach ($terms->where('parent_id', $parent) as $term) {
            $out->push($term->toFrontArray() + ['depth' => $depth]);
            $out = $out->merge($this->tree($terms, $term->id, $depth + 1));
        }

        // Orphans (parent deleted) at root level.
        if ($parent === null && $depth === 0) {
            $ids = $out->pluck('id')->all();
            foreach ($terms as $term) {
                if (! in_array($term->id, $ids, true)) {
                    $out->push($term->toFrontArray() + ['depth' => 0]);
                }
            }
        }

        return $out;
    }

    protected function tax(string $taxonomy): array
    {
        $tax = $this->taxonomies->get($taxonomy);
        abort_unless($tax && $tax['admin_ui'], 404);

        return $tax;
    }
}
