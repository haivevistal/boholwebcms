<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Install;

use App\Cms\Content\NavMenus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 1.4 upgrade: "posts" became "entries".
 *
 *   tables   posts → entries, post_meta → entry_meta
 *   columns  post_id → entry_id (entry_meta, term_relationships, comments)
 *   values   entries.type 'post' → 'entry', terms.taxonomy 'post_tag' → 'entry_tag'
 *   options  page_for_posts → page_for_entries, …, show_on_front 'posts' → 'entries',
 *            %postname% → %entryname% in permalink_structure, menu items
 *   roles    edit_posts → edit_entries, …
 *
 * The new code needs the new table names, so this runs as early as possible:
 * at boot (ensure(), once per site, remembered with a flag file) — before the
 * update's own "finish" step or anything else queries content — and again,
 * harmlessly, as the 2026_10_06 migration. Every step checks first, so it is
 * idempotent and safe on fresh installs.
 */
class EntriesUpgrade
{
    /** @var array<int,string> */
    public array $log = [];

    public static function flagFile(): string
    {
        return storage_path('app/.cms-schema-entries');
    }

    /** Run the upgrade if this site still has the pre-1.4 schema. */
    public static function ensure(): void
    {
        if (is_file(static::flagFile())) {
            return;
        }

        try {
            if (! Schema::hasTable('posts') && ! Schema::hasTable('post_meta')) {
                @touch(static::flagFile()); // fresh install or already done

                return;
            }

            $lock = fopen(storage_path('app/.cms-schema.lock'), 'c');
            if ($lock && flock($lock, LOCK_EX)) {
                try {
                    if (! is_file(static::flagFile())) {
                        $log = (new static)->run();
                        Log::info('BoholwebCMS 1.4 upgrade: posts → entries', $log);
                    }
                } finally {
                    flock($lock, LOCK_UN);
                    fclose($lock);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function run(): array
    {
        $this->renameTables();
        $this->renameColumns();
        $this->renameValues();
        $this->renameSettings();

        foreach ([\App\Cms\Support\Options::class, \App\Cms\Support\Permissions::class] as $cache) {
            if (app()->resolved($cache)) {
                app($cache)->flush();
            }
        }
        @touch(static::flagFile());

        return $this->log;
    }

    protected function renameTables(): void
    {
        foreach (['posts' => 'entries', 'post_meta' => 'entry_meta'] as $old => $new) {
            if (Schema::hasTable($old) && ! Schema::hasTable($new)) {
                Schema::rename($old, $new);
                $this->log[] = "Table {$old} → {$new}";
            }
        }
    }

    protected function renameColumns(): void
    {
        foreach (['entry_meta', 'term_relationships', 'comments'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'post_id') && ! Schema::hasColumn($table, 'entry_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->renameColumn('post_id', 'entry_id'));
                $this->log[] = "Column {$table}.post_id → entry_id";
            }
        }
    }

    protected function renameValues(): void
    {
        if (Schema::hasTable('entries')) {
            foreach (OldNames::TYPES as $old => $new) {
                if ($n = DB::table('entries')->where('type', $old)->update(['type' => $new])) {
                    $this->log[] = "{$n} entries: type {$old} → {$new}";
                }
            }
        }
        if (Schema::hasTable('terms')) {
            foreach (OldNames::TAXONOMIES as $old => $new) {
                if ($n = DB::table('terms')->where('taxonomy', $old)->update(['taxonomy' => $new])) {
                    $this->log[] = "{$n} terms: taxonomy {$old} → {$new}";
                }
            }
        }
    }

    protected function renameSettings(): void
    {
        if (! Schema::hasTable('options')) {
            return;
        }

        // Option names (shared with the 1.3 Extensions/Templates rename).
        $rename = new RenameUpgrade(base_path());
        $rename->renameOptions();
        if (Schema::hasTable('roles')) {
            $rename->renameCapabilities();
        }
        array_push($this->log, ...$rename->log);

        // Option values whose meaning moved with the rename.
        foreach (['show_on_front', 'permalink_structure'] as $name) {
            $raw = DB::table('options')->where('name', $name)->value('value');
            if ($raw === null) {
                continue;
            }
            $decoded = json_decode((string) $raw, true);
            $value = json_last_error() === JSON_ERROR_NONE ? $decoded : $raw;
            $new = OldNames::optionValue($name, $value);
            if ($new !== $value) {
                DB::table('options')->where('name', $name)->update(['value' => json_encode($new, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
                $this->log[] = "Option {$name} updated";
            }
        }

        // Navigation menu items point at 'post' entries and 'post_tag' terms.
        $raw = DB::table('options')->where('name', NavMenus::OPTION)->value('value');
        $menus = $raw ? json_decode((string) $raw, true) : null;
        if (is_array($menus)) {
            foreach ($menus as &$menu) {
                if (is_array($menu)) {
                    $menu['items'] = NavMenus::upgradeItems((array) ($menu['items'] ?? []));
                }
            }
            unset($menu);
            DB::table('options')->where('name', NavMenus::OPTION)->update(['value' => json_encode($menus, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
        }
    }
}
