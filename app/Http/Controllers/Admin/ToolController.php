<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Admin\ToolsRegistry;
use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Extensions\ExtensionManager;
use App\Cms\Extensions\TemplateManager;
use App\Cms\Hooks\HookManager;
use App\Cms\Shortcodes\ShortcodeManager;
use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Entry;
use App\Models\Option;
use App\Models\Term;
use App\Models\User;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Throwable;

class ToolController extends Controller
{
    public function index(ToolsRegistry $tools)
    {
        return Inertia::render('Tools/Index', ['tools' => $tools->resolve()]);
    }

    /* ---------------------------------------------------------------- Export */

    public function export(EntryTypeRegistry $types)
    {
        return Inertia::render('Tools/Export', [
            'types' => collect($types->all())->map(fn ($t) => ['name' => $t['name'], 'label' => $t['label'], 'count' => Entry::where('type', $t['name'])->count()])->values(),
        ]);
    }

    public function download(Request $request)
    {
        $data = $request->validate([
            'types' => 'array',
            'types.*' => 'string',
            'include_settings' => 'boolean',
            'include_comments' => 'boolean',
        ]);

        $types = $data['types'] ?? [];
        $entries = Entry::with(['meta', 'terms:id,taxonomy,slug'])->whereIn('type', $types)->where('status', '!=', 'trash')->orderBy('id')->get();

        $export = [
            'generator' => config('cms.name').' '.Site::version(),
            'site' => url('/'),
            'exported_at' => now()->toIso8601String(),
            'terms' => Term::orderBy('id')->get(['id', 'taxonomy', 'name', 'slug', 'description', 'parent_id']),
            'entries' => $entries->map(fn (Entry $p) => [
                'id' => $p->id,
                'type' => $p->type,
                'status' => $p->status,
                'title' => $p->title,
                'slug' => $p->slug,
                'content' => $p->content,
                'excerpt' => $p->excerpt,
                'parent_id' => $p->parent_id,
                'menu_order' => $p->menu_order,
                'template' => $p->template,
                'comment_status' => $p->comment_status,
                'published_at' => $p->published_at?->toIso8601String(),
                'author' => $p->author?->username,
                'terms' => $p->terms->map(fn ($t) => ['taxonomy' => $t->taxonomy, 'slug' => $t->slug])->values(),
                'meta' => $p->meta->pluck('meta_value', 'meta_key'),
            ]),
        ];

        if (! empty($data['include_comments'])) {
            $export['comments'] = Comment::whereIn('entry_id', $entries->pluck('id'))->orderBy('id')->get(['id', 'entry_id', 'parent_id', 'author_name', 'author_email', 'author_url', 'content', 'status', 'created_at']);
        }
        if (! empty($data['include_settings'])) {
            $skip = ['active_extensions', 'extension_errors', 'template_error'];
            $export['options'] = Option::whereNotIn('name', $skip)->get(['name', 'value'])->mapWithKeys(fn ($o) => [$o->name => json_decode($o->value, true)]);
        }

        $export = Hook::process('tools:export_data', $export, $data);

        $filename = str(Setting::get('site_title', 'site'))->slug().'-export-'.now()->format('Y-m-d').'.json';

        return response()->streamDownload(fn () => print(json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), $filename, [
            'Content-Type' => 'application/json',
        ]);
    }

    /* ---------------------------------------------------------------- Import */

    public function import()
    {
        return Inertia::render('Tools/Import', [
            'importers' => Hook::process('tools:importers', []),
        ]);
    }

    /** Export files made before 1.4 use posts / post_id / 'post' / 'post_tag'. */
    protected static function upgradeExport(array $json): array
    {
        if (! isset($json['entries']) && isset($json['posts'])) {
            $json['entries'] = $json['posts'];
        }
        unset($json['posts']);
        foreach ($json['entries'] ?? [] as $i => $p) {
            $json['entries'][$i]['type'] = \App\Cms\Install\OldNames::type((string) ($p['type'] ?? 'entry'));
            foreach ((array) ($p['terms'] ?? []) as $k => $t) {
                if (is_array($t) && isset($t['taxonomy'])) {
                    $json['entries'][$i]['terms'][$k]['taxonomy'] = \App\Cms\Install\OldNames::taxonomy($t['taxonomy']);
                }
            }
        }
        foreach ($json['terms'] ?? [] as $i => $t) {
            $json['terms'][$i]['taxonomy'] = \App\Cms\Install\OldNames::taxonomy((string) ($t['taxonomy'] ?? ''));
        }
        foreach ($json['comments'] ?? [] as $i => $c) {
            if (! isset($c['entry_id']) && isset($c['post_id'])) {
                $json['comments'][$i]['entry_id'] = $c['post_id'];
            }
        }

        return $json;
    }

    public function runImport(Request $request)
    {
        \App\Cms\Support\Uploads::check($request, 'file');
        $request->validate(['file' => 'bail|required|file|max:51200', 'import_settings' => 'boolean']);
        $json = json_decode((string) file_get_contents(\App\Cms\Support\Uploads::path($request->file('file'))), true);
        if (is_array($json)) {
            $json = static::upgradeExport($json);
        }

        if (! is_array($json) || ! isset($json['entries'])) {
            return back()->with('error', 'This does not look like a BoholwebCMS export file.');
        }

        $stats = ['entries' => 0, 'terms' => 0, 'comments' => 0, 'skipped' => 0];

        try {
            DB::transaction(function () use ($json, $request, &$stats) {
                $termMap = [];
                foreach ($json['terms'] ?? [] as $t) {
                    $term = Term::firstOrCreate(['taxonomy' => $t['taxonomy'], 'slug' => $t['slug']], ['name' => $t['name'], 'description' => $t['description'] ?? null]);
                    $termMap[$t['id']] = $term->id;
                    $stats['terms'] += $term->wasRecentlyCreated ? 1 : 0;
                }
                foreach ($json['terms'] ?? [] as $t) {
                    if (! empty($t['parent_id']) && isset($termMap[$t['parent_id']])) {
                        Term::whereKey($termMap[$t['id']])->update(['parent_id' => $termMap[$t['parent_id']]]);
                    }
                }

                $entryMap = [];
                foreach ($json['entries'] as $p) {
                    if (Entry::where('type', $p['type'])->where('slug', $p['slug'])->exists()) {
                        $stats['skipped']++;

                        continue;
                    }
                    $author = User::where('username', $p['author'] ?? '')->value('id') ?? Account::id();
                    $entry = Entry::create([
                        'type' => $p['type'], 'status' => $p['status'], 'title' => $p['title'], 'slug' => $p['slug'],
                        'content' => $p['content'], 'excerpt' => $p['excerpt'] ?? null, 'menu_order' => $p['menu_order'] ?? 0,
                        'template' => $p['template'] ?? null, 'comment_status' => $p['comment_status'] ?? 'closed',
                        'published_at' => $p['published_at'] ?? null, 'author_id' => $author,
                    ]);
                    $entryMap[$p['id']] = $entry->id;
                    foreach ($p['meta'] ?? [] as $k => $v) {
                        $entry->meta()->create(['meta_key' => $k, 'meta_value' => $v]);
                    }
                    $ids = collect($p['terms'] ?? [])->map(fn ($t) => Term::where('taxonomy', $t['taxonomy'])->where('slug', $t['slug'])->value('id'))->filter();
                    $entry->terms()->sync($ids);
                    $stats['entries']++;
                }
                foreach ($json['entries'] as $p) {
                    if (! empty($p['parent_id']) && isset($entryMap[$p['id']], $entryMap[$p['parent_id']])) {
                        Entry::whereKey($entryMap[$p['id']])->update(['parent_id' => $entryMap[$p['parent_id']]]);
                    }
                }

                $commentMap = [];
                foreach ($json['comments'] ?? [] as $c) {
                    if (! isset($entryMap[$c['entry_id']])) {
                        continue;
                    }
                    $comment = Comment::create([
                        'entry_id' => $entryMap[$c['entry_id']], 'author_name' => $c['author_name'], 'author_email' => $c['author_email'],
                        'author_url' => $c['author_url'], 'content' => $c['content'], 'status' => $c['status'],
                    ]);
                    $commentMap[$c['id']] = $comment->id;
                    $stats['comments']++;
                }
                foreach ($json['comments'] ?? [] as $c) {
                    if (! empty($c['parent_id']) && isset($commentMap[$c['id']], $commentMap[$c['parent_id']])) {
                        Comment::whereKey($commentMap[$c['id']])->update(['parent_id' => $commentMap[$c['parent_id']]]);
                    }
                }

                if ($request->boolean('import_settings')) {
                    foreach ($json['options'] ?? [] as $name => $value) {
                        Setting::set($name, $value);
                    }
                }

                Term::recount(Term::pluck('id')->all());
            });
        } catch (Throwable $e) {
            return back()->with('error', 'Import failed: '.$e->getMessage());
        }

        Hook::trigger('tools:import_done', $stats);

        return back()->with('success', "Imported {$stats['entries']} entries, {$stats['terms']} terms and {$stats['comments']} comments. Skipped {$stats['skipped']} existing items.");
    }

    /* ----------------------------------------------------------- System Status */

    public function systemStatus(Request $request, \App\Cms\Admin\SystemStatus $health)
    {
        $tab = $request->query('tab') === 'info' ? 'info' : 'status';
        $tests = $health->tests();

        if ($tab === 'status') {
            $results = $health->runDirect();
            // Keep the dashboard card in step with what this page shows.
            $counts = ['good' => 0, 'recommended' => 0, 'critical' => 0];
            foreach ($results as $r) {
                $counts[$r['status']]++;
            }
            \Illuminate\Support\Facades\Cache::put('cms_system_status', $counts + ['checked_at' => time()], 3600);
        }

        return Inertia::render('Tools/SystemStatus', [
            'tab' => $tab,
            'results' => $tab === 'status' ? $results : [],
            'asyncTests' => collect($tests['async'])->map(fn ($t, $id) => ['id' => $id, 'label' => $t['label'] ?? $id])->values(),
            'info' => $tab === 'info' ? $health->info() : null,
        ]);
    }

    /* ------------------------------------------------------------ Site Audit */

    /** Tools → GraphQL Explorer (only while GraphQL is switched on in Configuration → API). */
    public function graphql()
    {
        abort_unless(\App\Cms\GraphQL\GraphQLServer::switchedOn(), 404);
        $types = array_keys(array_filter(app(\App\Cms\Content\EntryTypeRegistry::class)->all(), fn ($t) => ! empty($t['in_api'])));

        return Inertia::render('Tools/GraphQL', [
            'endpoint' => url('/graphql'),
            'available' => \App\Cms\GraphQL\GraphQLServer::available(),
            'entryTypes' => array_values($types),
            'settingsUrl' => url('/admin/settings/api'),
        ]);
    }

    public function siteAudit(\App\Cms\Admin\SiteAudit $audit)
    {
        $ai = class_exists(\App\Cms\Ai\AiSettings::class) && \App\Cms\Ai\Ai::enabled() && \App\Cms\Ai\AiSettings::configured() && \App\Cms\Ai\AiSettings::chatEnabled();

        return Inertia::render('Tools/SiteAudit', [
            'report' => $audit->last(),
            'targets' => $audit->targets(),
            'ai' => $ai,
        ]);
    }

    /** The page loads the live pages in the browser, then posts them here. */
    public function runSiteAudit(Request $request, \App\Cms\Admin\SiteAudit $audit)
    {
        $data = $request->validate([
            'pages' => 'array|max:10',
            'pages.*.url' => 'required|string|max:2000',
            'pages.*.html' => 'nullable|string|max:3000000',
            'pages.*.status' => 'nullable|integer',
            'pages.*.ms' => 'nullable|integer',
            'pages.*.bytes' => 'nullable|integer',
            'pages.*.headers' => 'nullable|array',
            'files' => 'array|max:10',
        ]);
        @set_time_limit(120);
        $home = rtrim(url('/'), '/');
        // Only this site's own pages are analysed.
        $pages = array_values(array_filter($data['pages'] ?? [], fn ($p) => str_starts_with((string) $p['url'], $home)));
        $files = array_filter((array) ($data['files'] ?? []), fn ($v, $k) => is_string($k) && str_starts_with($k, $home) && is_numeric($v), ARRAY_FILTER_USE_BOTH);

        $report = $audit->run($pages, array_map('intval', $files));

        return response()->json($report + ['text' => \App\Cms\Admin\SiteAudit::toText($report)]);
    }

    public function downloadSiteAudit(\App\Cms\Admin\SiteAudit $audit)
    {
        $report = $audit->last() ?? abort(404, 'Run the audit first.');
        $name = 'site-audit-'.preg_replace('/[^a-z0-9.-]+/i', '-', (string) parse_url(url('/'), PHP_URL_HOST)).'-'.date('Y-m-d').'.txt';

        return response(\App\Cms\Admin\SiteAudit::toText($report, 200000).($report['ai_summary'] ? "\n\n## BoholwebAI summary\n\n".$report['ai_summary']['text']."\n" : ''), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    /** One "async" System Status test (run by the page after it loads). */
    public function systemStatusTest(\App\Cms\Admin\SystemStatus $health, string $test)
    {
        $result = $health->runAsync($test);

        return $result ? response()->json($result) : response()->json(['message' => 'Unknown test.'], 404);
    }

    /* -------------------------------------------------------- Hooks inspector */

    public function hooks(HookManager $hooks, ShortcodeManager $shortcodes)
    {
        return Inertia::render('Tools/Hooks', [
            'hooks' => collect($hooks->registered())->map(fn ($count, $name) => ['name' => $name, 'callbacks' => $count])->values(),
            'shortcodes' => $shortcodes->tags(),
            'entryTypes' => array_keys(app(EntryTypeRegistry::class)->all()),
            'taxonomies' => array_keys(app(\App\Cms\Content\TaxonomyRegistry::class)->all()),
        ]);
    }

    /* ----------------------------------------------------------- Clear cache */

    public function clearCachePage()
    {
        return Inertia::render('Tools/ClearCache');
    }

    public function clearCache()
    {
        foreach (['cache:clear', 'view:clear', 'route:clear', 'config:clear'] as $command) {
            try {
                Artisan::call($command);
            } catch (Throwable) {
            }
        }
        // Joined stylesheets and local Google Fonts are made again on the next visit (2.20.0).
        \App\Cms\Support\FrontOptimizer::clear();
        Hook::trigger('cache:cleared');

        return back()->with('success', 'Caches cleared.');
    }
}
