<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Persistence: builder data on entries (entry meta) and the builder's own tables for
 * headers, footers, site layouts, global blocks, popups, saved sections, revisions and form submissions.
 */

namespace FlexiBuild;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class Storage
{
    public const TEMPLATES = 'flx_templates';
    public const REVISIONS = 'flx_revisions';
    public const SUBMISSIONS = 'flx_form_submissions';

    /** Template kinds and their labels. Extendable with the `flexibuild:template_kinds` modifier. */
    public static function kinds(): array
    {
        return Compat::process('flexibuild:template_kinds', [
            'header' => ['label' => 'Headers', 'singular' => 'Header', 'conditions' => true],
            'footer' => ['label' => 'Footers', 'singular' => 'Footer', 'conditions' => true],
            'layout' => ['label' => 'Site Layouts', 'singular' => 'Site Layout', 'conditions' => true],
            'block' => ['label' => 'Global Blocks', 'singular' => 'Global Block', 'conditions' => false],
            'popup' => ['label' => 'Popups', 'singular' => 'Popup', 'conditions' => true],
            'section' => ['label' => 'Saved Sections', 'singular' => 'Saved Section', 'conditions' => false],
        ]);
    }

    private static bool $checked = false;

    /** Create the tables if the extension's migration has not run (e.g. files copied by hand). */
    public static function ensureTables(): void
    {
        if (self::$checked) {
            return;
        }
        self::$checked = true;
        try {
            if (! Schema::hasTable(self::TEMPLATES)) {
                Schema::create(self::TEMPLATES, function (Blueprint $t) {
                    self::templatesSchema($t);
                });
            }
            if (! Schema::hasTable(self::REVISIONS)) {
                Schema::create(self::REVISIONS, function (Blueprint $t) {
                    self::revisionsSchema($t);
                });
            }
            if (! Schema::hasTable(self::SUBMISSIONS)) {
                Schema::create(self::SUBMISSIONS, function (Blueprint $t) {
                    self::submissionsSchema($t);
                });
            }
        } catch (\Throwable $e) {
            if (function_exists('logger')) {
                logger()->warning('FlexiBuild could not create its tables: '.$e->getMessage());
            }
        }
    }

    public static function templatesSchema(Blueprint $t): void
    {
        $t->id();
        $t->string('kind', 40)->index();
        $t->string('title');
        $t->string('status', 20)->default('publish');
        $t->longText('data')->nullable();
        $t->longText('html')->nullable();
        $t->longText('css')->nullable();
        $t->text('fonts')->nullable();
        $t->longText('settings')->nullable();
        $t->longText('conditions')->nullable();
        $t->integer('priority')->default(10);
        $t->unsignedBigInteger('author_id')->nullable();
        $t->timestamps();
    }

    public static function revisionsSchema(Blueprint $t): void
    {
        $t->id();
        $t->string('owner_kind', 20);
        $t->unsignedBigInteger('owner_id');
        $t->longText('data');
        $t->longText('settings')->nullable();
        $t->unsignedBigInteger('author_id')->nullable();
        $t->timestamp('created_at')->nullable();
        $t->index(['owner_kind', 'owner_id']);
    }

    public static function submissionsSchema(Blueprint $t): void
    {
        $t->id();
        $t->string('form_name')->nullable();
        $t->string('node_id', 40);
        $t->string('source_kind', 20);
        $t->unsignedBigInteger('source_id');
        $t->string('page_url', 500)->nullable();
        $t->longText('data');
        $t->string('ip', 64)->nullable();
        $t->string('user_agent', 500)->nullable();
        $t->timestamp('read_at')->nullable();
        $t->timestamp('created_at')->nullable();
        $t->index(['source_kind', 'source_id']);
    }

    // ------------------------------------------------------------------ documents

    /**
     * Load a builder document.
     * @param 'entry'|'template' $kind
     */
    public static function load(string $kind, int $id): ?array
    {
        if ($kind === 'entry') {
            $entry = Compat::entry($id);
            if (! $entry) {
                return null;
            }

            return [
                'kind' => 'entry',
                'id' => $id,
                'type' => (string) ($entry['type'] ?? 'page'),
                'title' => (string) ($entry['title'] ?? ''),
                'status' => (string) ($entry['status'] ?? 'draft'),
                'url' => (string) ($entry['url'] ?? ''),
                'enabled' => (bool) Compat::getMeta($id, '_flx_enabled', false),
                'data' => self::decode(Compat::getMeta($id, '_flx_data', '')) ?: [],
                'html' => (string) Compat::getMeta($id, '_flx_html', ''),
                'css' => (string) Compat::getMeta($id, '_flx_css', ''),
                'fonts' => self::decode(Compat::getMeta($id, '_flx_fonts', '')) ?: [],
                'settings' => (self::decode(Compat::getMeta($id, '_flx_settings', '')) ?: []) + ['mode' => 'template'],
                'conditions' => [],
                'priority' => 10,
                'entry' => $entry,
            ];
        }
        self::ensureTables();
        $row = DB::table(self::TEMPLATES)->where('id', $id)->first();

        return $row ? self::rowToDoc($row) : null;
    }

    public static function rowToDoc($row): array
    {
        return [
            'kind' => 'template',
            'id' => (int) $row->id,
            'type' => $row->kind,
            'title' => $row->title,
            'status' => $row->status,
            'enabled' => $row->status === 'publish',
            'data' => self::decode($row->data) ?: [],
            'html' => (string) $row->html,
            'css' => (string) $row->css,
            'fonts' => self::decode($row->fonts) ?: [],
            'settings' => self::decode($row->settings) ?: [],
            'conditions' => self::decode($row->conditions) ?: [],
            'priority' => (int) $row->priority,
            'updated_at' => (string) $row->updated_at,
        ];
    }

    /** Save the editor payload. Returns the saved document. */
    public static function save(string $kind, int $id, array $payload): array
    {
        $data = self::objectify((array) ($payload['data'] ?? []));
        $html = (string) ($payload['html'] ?? '');
        $css = (string) ($payload['css'] ?? '');
        $fonts = array_values(array_filter(array_map('strval', (array) ($payload['fonts'] ?? []))));
        $settings = (array) ($payload['settings'] ?? []);

        $payload = Compat::process('flexibuild:before_save', compact('data', 'html', 'css', 'fonts', 'settings') + [
            'conditions' => (array) ($payload['conditions'] ?? []),
            'priority' => (int) ($payload['priority'] ?? 10),
            'title' => $payload['title'] ?? null,
            'status' => $payload['status'] ?? null,
        ], $kind, $id);
        extract($payload);

        $old = self::load($kind, $id);
        if ($old && ! empty($old['data'])) {
            self::addRevision($kind, $id, $old['data'], $old['settings']);
        }

        if ($kind === 'entry') {
            Compat::setMeta($id, '_flx_enabled', 1);
            Compat::setMeta($id, '_flx_data', self::encodeMeta($data));
            Compat::setMeta($id, '_flx_html', $html);
            Compat::setMeta($id, '_flx_css', $css);
            Compat::setMeta($id, '_flx_fonts', self::encodeMeta($fonts));
            Compat::setMeta($id, '_flx_settings', self::encodeMeta($settings));
            Compat::setMeta($id, '_flx_version', FLEXIBUILD_VERSION);
            // Keep a static copy (and the marker) in the entry content: search, excerpts and
            // feeds work, and the page still shows something if the builder is deactivated.
            $static = Renderer::stripPlaceholders($html);
            Compat::setEntryContent($id, self::marker($id)."\n".$static);
        } else {
            self::ensureTables();
            $row = [
                'data' => self::encode($data),
                'html' => $html,
                'css' => $css,
                'fonts' => self::encode($fonts),
                'settings' => self::encode($settings),
                'conditions' => self::encode($conditions),
                'priority' => $priority,
                'updated_at' => now(),
            ];
            if (is_string($title) && trim($title) !== '') {
                $row['title'] = mb_substr(trim($title), 0, 190);
            }
            if (in_array($status, ['publish', 'draft'], true)) {
                $row['status'] = $status;
            }
            DB::table(self::TEMPLATES)->where('id', $id)->update($row);
        }
        Cache::flush();
        $doc = self::load($kind, $id);
        Compat::trigger('flexibuild:saved', $doc, $kind, $id);

        return $doc;
    }

    public static function marker(int $id): string
    {
        return '<!--flexibuild:'.$id.'-->';
    }

    /** Turn the builder off for an entry and restore plain content. */
    public static function disable(int $id): void
    {
        Compat::setMeta($id, '_flx_enabled', 0);
        $entry = Compat::entry($id);
        if ($entry) {
            $content = preg_replace('/<!--flexibuild:\d+-->\s*/', '', $entry['content']);
            Compat::setEntryContent($id, (string) $content);
        }
        Cache::flush();
    }

    // ------------------------------------------------------------------ templates table

    public static function templates(?string $kind = null, bool $publishedOnly = false): array
    {
        self::ensureTables();
        try {
            $q = DB::table(self::TEMPLATES)->orderBy('priority')->orderByDesc('id');
            if ($kind) {
                $q->where('kind', $kind);
            }
            if ($publishedOnly) {
                $q->where('status', 'publish');
            }

            return array_map([self::class, 'rowToDoc'], $q->get()->all());
        } catch (\Throwable) {
            return [];
        }
    }

    public static function templateList(?string $kind = null): array
    {
        self::ensureTables();
        try {
            $q = DB::table(self::TEMPLATES)->select('id', 'kind', 'title', 'status', 'priority', 'conditions', 'updated_at')->orderByDesc('id');
            if ($kind) {
                $q->where('kind', $kind);
            }

            return array_map(fn ($r) => [
                'id' => (int) $r->id, 'kind' => $r->kind, 'title' => $r->title, 'status' => $r->status,
                'priority' => (int) $r->priority, 'conditions' => self::decode($r->conditions) ?: [],
                'updated_at' => (string) $r->updated_at,
            ], $q->get()->all());
        } catch (\Throwable) {
            return [];
        }
    }

    public static function createTemplate(string $kind, string $title, array $extra = []): int
    {
        self::ensureTables();
        $id = (int) DB::table(self::TEMPLATES)->insertGetId([
            'kind' => $kind,
            'title' => mb_substr(trim($title) ?: 'Untitled', 0, 190),
            'status' => $extra['status'] ?? 'publish',
            'data' => self::encode($extra['data'] ?? []),
            'html' => $extra['html'] ?? '',
            'css' => $extra['css'] ?? '',
            'fonts' => self::encode($extra['fonts'] ?? []),
            'settings' => self::encode($extra['settings'] ?? []),
            'conditions' => self::encode($extra['conditions'] ?? []),
            'priority' => (int) ($extra['priority'] ?? 10),
            'author_id' => Compat::userId() ?: null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Cache::flush();
        Compat::trigger('flexibuild:template:created', $id, $kind);

        return $id;
    }

    public static function duplicateTemplate(int $id): ?int
    {
        $doc = self::load('template', $id);
        if (! $doc) {
            return null;
        }

        return self::createTemplate($doc['type'], $doc['title'].' (copy)', [
            'status' => 'draft', 'data' => $doc['data'], 'html' => $doc['html'], 'css' => $doc['css'],
            'fonts' => $doc['fonts'], 'settings' => $doc['settings'], 'conditions' => $doc['conditions'],
            'priority' => $doc['priority'],
        ]);
    }

    public static function deleteTemplate(int $id): void
    {
        self::ensureTables();
        DB::table(self::TEMPLATES)->where('id', $id)->delete();
        DB::table(self::REVISIONS)->where('owner_kind', 'template')->where('owner_id', $id)->delete();
        Cache::flush();
        Compat::trigger('flexibuild:template:deleted', $id);
    }

    public static function setTemplateStatus(int $id, string $status): void
    {
        self::ensureTables();
        DB::table(self::TEMPLATES)->where('id', $id)->update(['status' => $status === 'publish' ? 'publish' : 'draft', 'updated_at' => now()]);
        Cache::flush();
    }

    // ------------------------------------------------------------------ revisions

    public static function addRevision(string $kind, int $id, array $data, array $settings = []): void
    {
        self::ensureTables();
        try {
            DB::table(self::REVISIONS)->insert([
                'owner_kind' => $kind, 'owner_id' => $id, 'data' => self::encode($data),
                'settings' => self::encode($settings), 'author_id' => Compat::userId() ?: null, 'created_at' => now(),
            ]);
            $keep = (int) Compat::process('flexibuild:revisions_to_keep', 30, $kind, $id);
            $ids = DB::table(self::REVISIONS)->where('owner_kind', $kind)->where('owner_id', $id)
                ->orderByDesc('id')->skip($keep)->take(1000)->pluck('id')->all();
            if ($ids) {
                DB::table(self::REVISIONS)->whereIn('id', $ids)->delete();
            }
        } catch (\Throwable) {
        }
    }

    public static function revisions(string $kind, int $id): array
    {
        self::ensureTables();

        return array_map(fn ($r) => ['id' => (int) $r->id, 'created_at' => (string) $r->created_at, 'author_id' => (int) $r->author_id],
            DB::table(self::REVISIONS)->select('id', 'created_at', 'author_id')->where('owner_kind', $kind)->where('owner_id', $id)->orderByDesc('id')->get()->all());
    }

    public static function revision(int $revId, string $kind, int $id): ?array
    {
        self::ensureTables();
        $r = DB::table(self::REVISIONS)->where('id', $revId)->where('owner_kind', $kind)->where('owner_id', $id)->first();

        return $r ? ['data' => self::decode($r->data) ?: [], 'settings' => self::decode($r->settings) ?: []] : null;
    }

    // ------------------------------------------------------------------ helpers

    public static function encode($v): string
    {
        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '';
    }

    /**
     * JSON for entry meta, wrapped in base64 ("flx64:…") so the CMS or other extensions that filter meta
     * values can't alter it (e.g. by stripping "%" from "radial-gradient(circle at 30% 20%, …)").
     */
    public static function encodeMeta($v): string
    {
        $json = self::encode($v);

        return $json === '' ? '' : 'flx64:'.base64_encode($json);
    }

    /**
     * Keep a node's content / style / advanced maps as JSON objects. PHP decodes an empty {} as [], and a
     * design saved with "style": [] can't take styles in older editors (the values were dropped on save).
     */
    public static function objectify(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $n) {
            if (! is_array($n)) {
                continue;
            }
            foreach (['content', 'advanced'] as $k) {
                if (array_key_exists($k, $n) && (! is_array($n[$k]) || $n[$k] === [])) {
                    $n[$k] = new \stdClass();
                }
            }
            if (array_key_exists('style', $n)) {
                $st = is_array($n['style']) ? $n['style'] : [];
                foreach ($st as $t => $byBp) {
                    $byBp = is_array($byBp) ? $byBp : [];
                    foreach ($byBp as $bp => $v) {
                        $byBp[$bp] = is_array($v) && $v !== [] ? $v : new \stdClass();
                    }
                    $st[$t] = $byBp === [] ? new \stdClass() : $byBp;
                }
                $n['style'] = $st === [] ? new \stdClass() : $st;
            }
            if (isset($n['children']) && is_array($n['children'])) {
                $n['children'] = self::objectify($n['children']);
            }
            $out[] = $n;
        }

        return $out;
    }

    /** Whether the stored design equals what the editor sent (compared as JSON, key order ignored). */
    public static function sameData($a, $b): bool
    {
        $norm = function ($v) use (&$norm) {
            if (! is_array($v)) {
                return is_int($v) || is_float($v) ? (string) $v : $v;
            }
            if (! array_is_list($v)) {
                ksort($v);
            }

            return array_map($norm, $v);
        };

        return self::encode($norm((array) $a)) === self::encode($norm((array) $b));
    }

    public static function decode($v)
    {
        if (is_array($v)) {
            return $v;
        }
        if (! is_string($v) || $v === '') {
            return null;
        }
        if (str_starts_with($v, 'flx64:')) {
            $raw = base64_decode(substr($v, 6), true);
            $v = $raw === false ? '' : $raw;
        }
        $d = json_decode($v, true);

        return is_array($d) ? $d : null;
    }

    /** Builder-enabled entry types (Settings → FlexiBuild). */
    public static function enabledTypes(): array
    {
        $types = Compat::option('flexibuild_entry_types', ['page', 'entry']);

        return (array) Compat::process('flexibuild:entry_types', is_array($types) ? $types : ['page', 'entry']);
    }

    public static function isBuilderEntry(int $id): bool
    {
        $v = Compat::getMeta($id, '_flx_enabled', false);
        if (is_string($v)) {
            $v = strtolower(trim($v, " \t\n\"'"));

            return ! in_array($v, ['', '0', 'false', 'no', 'off', 'null', 'b:0;', 'i:0;'], true);
        }

        return (bool) $v;
    }

    /** Is this entry really shown with a FlexiBuild design (switched on and has a saved design)? */
    public static function usesBuilder(int $id): bool
    {
        if ($id <= 0 || ! self::isBuilderEntry($id)) {
            return false;
        }
        $html = trim(strip_tags((string) Compat::getMeta($id, '_flx_html', ''), '<img><video><iframe><svg>'));
        $data = self::decode(Compat::getMeta($id, '_flx_data', ''));
        $uses = $html !== '' || ! empty($data);
        if ($uses) {
            // "Inside the template" pages show the design only while the entry content still holds the FlexiBuild
            // marker (Frontend::markContent). If the page was edited in the normal editor and the marker is gone,
            // visitors see the normal content, so the page doesn't count as built with FlexiBuild.
            $mode = (self::decode(Compat::getMeta($id, '_flx_settings', '')) ?: [])['mode'] ?? 'template';
            if (! in_array($mode, ['canvas', 'blank'], true)) {
                $entry = Compat::entry($id);
                $content = $entry ? (string) $entry['content'] : '';
                if ($entry && is_object($entry['raw'] ?? null)) {
                    try {
                        $raw = $entry['raw']->getAttributes()['content'] ?? null;
                        if (is_string($raw)) {
                            $content .= $raw;
                        }
                    } catch (\Throwable) {
                    }
                }
                $uses = str_contains($content, 'flexibuild:'.$id.'--'); // the marker, however the content is stored (plain, escaped or JSON)
            }
        }

        return (bool) Compat::process('flexibuild:uses_builder', $uses, $id);
    }

    /** IDs of every entry built with FlexiBuild (for the "FlexiBuild" badge in the admin lists). */
    public static function builderIds(int $limit = 5000): array
    {
        $ids = null;
        foreach ([['entry_meta', 'key', 'entry_id'], ['entry_meta', 'meta_key', 'entry_id'], ['entries_meta', 'key', 'entry_id'], ['entrymeta', 'meta_key', 'entry_id']] as [$table, $keyCol, $idCol]) {
            try {
                if (! \Illuminate\Support\Facades\Schema::hasTable($table) || ! \Illuminate\Support\Facades\Schema::hasColumn($table, $keyCol) || ! \Illuminate\Support\Facades\Schema::hasColumn($table, $idCol)) {
                    continue;
                }
                $valCol = \Illuminate\Support\Facades\Schema::hasColumn($table, 'value') ? 'value' : 'meta_value';
                $ids = DB::table($table)->where($keyCol, '_flx_enabled')
                    ->whereNotIn($valCol, ['', '0', 'false', 'null', 'b:0;', 'i:0;', 's:1:"0";'])
                    ->whereNotNull($valCol)
                    ->limit($limit)->pluck($idCol)->map(fn ($v) => (int) $v)->all();
                break;
            } catch (\Throwable) {
                $ids = null;
            }
        }
        if ($ids === null) { // no meta table we know: ask the content API
            $ids = [];
            foreach (self::enabledTypes() as $type) {
                foreach (Compat::entries(['type' => $type, 'number' => 500, 'status' => 'any']) as $e) {
                    if (self::isBuilderEntry((int) $e['id'])) {
                        $ids[] = (int) $e['id'];
                    }
                }
            }
        }

        return array_values(array_unique(array_filter((array) Compat::process('flexibuild:builder_ids', $ids))));
    }
}
