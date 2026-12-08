<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Install;

use App\Cms\Updates\CoreUpdater;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 1.3 upgrade: "plugins" became "Extensions", "themes" became "Templates".
 *
 * Run by the 2026_10_05 migration (so it happens automatically at the end of
 * a one-click update or `php artisan migrate`). It is idempotent and safe on
 * fresh installs:
 *   - content/plugins → content/extensions, content/themes → content/templates
 *   - options: active_plugins → active_extensions, theme_mods_* → template_mods_*, …
 *   - role capabilities: activate_plugins → activate_extensions, …
 *
 * A step that can't run
 * (e.g. a folder that isn't writable) is reported, never fatal.
 */
class RenameUpgrade
{
    /** @var array<int,string> */
    public array $log = [];

    public function __construct(protected string $basePath) {}

    public function run(): array
    {
        $this->moveFolder('content/plugins', 'content/extensions');
        $this->moveFolder('content/themes', 'content/templates');
        $this->renameOptions();
        $this->renameCapabilities();

        // Asset copies are rebuilt under the new URL prefixes.
        foreach (['themes', 'plugins'] as $old) {
            CoreUpdater::deleteDirectory($this->basePath.'/public/content/'.$old);
        }

        return $this->log;
    }

    /**
     * Move a content folder. A plain rename when the new folder doesn't exist
     * (or is empty); otherwise each package is moved unless one with the same
     * name already exists in the new folder.
     */
    public function moveFolder(string $from, string $to): void
    {
        $old = $this->basePath.'/'.$from;
        $new = $this->basePath.'/'.$to;
        if (! is_dir($old) || is_link($old)) {
            return;
        }

        try {
            if (is_dir($new) && ! array_diff(scandir($new) ?: [], ['.', '..', '.gitkeep', '.gitignore'])) {
                CoreUpdater::deleteDirectory($new);
            }
            if (! file_exists($new)) {
                CoreUpdater::move($old, $new);
                $this->log[] = "Moved {$from} to {$to}.";

                return;
            }

            foreach (array_diff(scandir($old) ?: [], ['.', '..']) as $entry) {
                if (file_exists($new.'/'.$entry)) {
                    $this->log[] = "Kept {$from}/{$entry}: {$to}/{$entry} already exists.";

                    continue;
                }
                CoreUpdater::move($old.'/'.$entry, $new.'/'.$entry);
            }
            if (! array_diff(scandir($old) ?: [], ['.', '..'])) {
                @rmdir($old);
            }
            $this->log[] = "Merged {$from} into {$to}.";
        } catch (Throwable $e) {
            $this->log[] = "Could not move {$from} to {$to}: {$e->getMessage()}";
        }
    }

    public function renameOptions(): void
    {
        foreach (OldNames::OPTIONS as $old => $new) {
            $this->renameOption($old, $new);
        }
        foreach (OldNames::OPTION_PREFIXES as $oldPrefix => $newPrefix) {
            foreach (DB::table('options')->where('name', 'like', $oldPrefix.'%')->pluck('name') as $name) {
                if (str_starts_with($name, $oldPrefix)) {
                    $this->renameOption($name, $newPrefix.substr($name, strlen($oldPrefix)));
                }
            }
        }
    }

    protected function renameOption(string $old, string $new): void
    {
        $exists = DB::table('options')->where('name', $old)->exists();
        if (! $exists) {
            return;
        }
        if (DB::table('options')->where('name', $new)->exists()) {
            DB::table('options')->where('name', $old)->delete(); // new value wins

            return;
        }
        DB::table('options')->where('name', $old)->update(['name' => $new]);
        $this->log[] = "Option {$old} → {$new}.";
    }

    public function renameCapabilities(): void
    {
        foreach (DB::table('roles')->get(['id', 'capabilities']) as $role) {
            $caps = json_decode((string) $role->capabilities, true);
            if (! is_array($caps)) {
                continue;
            }
            $renamed = array_values(array_unique(array_map([OldNames::class, 'capability'], $caps)));
            if ($renamed !== $caps) {
                DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode($renamed)]);
            }
        }
    }
}
