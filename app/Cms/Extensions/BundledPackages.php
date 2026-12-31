<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Extensions;

use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Keeps the official extensions and templates (Aurora, Minimal Journal,
 * FlexiBuild …) in step with the core.
 *
 * A core update replaces resources/ but never content/, so an updated site
 * could keep e.g. Aurora 1.3 — written for the 1.x API — next to a 2.x core.
 * Every release therefore carries pristine copies in resources/bundled/
 * (made by `php tools/bundle-packages.php`), and this class installs them
 * over an older copy of the same official package:
 *
 *  - after a core update (UpdateManager::finish and manual file updates),
 *  - and right before an outdated bundled package would be loaded.
 *
 * Only packages by BoholwebWP that are already installed are touched; the
 * previous folder is kept in storage/app/updates/package-backups/.
 *
 * It also recognises packages made for an older major version (a "Requires
 * CMS: 1.7" header on a 2.x site): those are not loaded, and the admin gets a
 * clear message instead of a fatal "Call to undefined function" error.
 *
 * Hooks: modifier `bundled:refresh` (bool $refresh, array $package, ?array
 * $installed) — return false to keep an installed copy; event
 * `bundled:refreshed` ($type, $slug, $from, $to).
 */
class BundledPackages
{
    public const AUTHOR = 'BoholwebWP';

    /** @var array<int, array>|null */
    protected ?array $index = null;

    /** "type:slug" => true for packages already refreshed or checked in this request. */
    protected array $checked = [];

    public function __construct(protected ?string $dir = null)
    {
        $this->dir ??= resource_path('bundled');
    }

    /** @return array<int, array{type:string,slug:string,name:string,version:string,requires:string,file:string,sha256:string}> */
    public function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }
        $data = is_file($this->dir.'/bundled.json') ? json_decode((string) file_get_contents($this->dir.'/bundled.json'), true) : null;

        return $this->index = array_values(array_filter(is_array($data) ? $data : [], fn ($p) => is_array($p)
            && in_array($p['type'] ?? null, ['extension', 'template'], true)
            && preg_match('/^[a-z0-9][a-z0-9_-]*$/', (string) ($p['slug'] ?? ''))
            && is_file($this->dir.'/'.basename((string) ($p['file'] ?? '-')))));
    }

    public function find(string $type, string $slug): ?array
    {
        foreach ($this->index() as $p) {
            if ($p['type'] === $type && $p['slug'] === $slug) {
                return $p;
            }
        }

        return null;
    }

    /**
     * Whether a package was written for an older major version of the core
     * ("Requires CMS: 1.7" on BoholwebCMS 2.x) and would call removed functions.
     */
    public static function isLegacy(array $package): bool
    {
        $requires = trim((string) ($package['requires'] ?? ''));
        if ($requires === '' || ! preg_match('/^(\d+)/', $requires, $m)) {
            return false;
        }

        return (int) $m[1] < (int) explode('.', (string) config('cms.version', '0'))[0];
    }

    /** The installed copy of a bundled package, or null. */
    public function installed(string $type, string $slug): ?array
    {
        if ($type === 'template') {
            return app(TemplateManager::class)->get($slug);
        }
        foreach (app(ExtensionManager::class)->all() as $extension) {
            if ($extension['slug'] === $slug && $extension['is_folder']) {
                return $extension;
            }
        }

        return null;
    }

    /** Installed official packages that are older than their bundled copy. @return array<int, array> */
    public function outdated(): array
    {
        $out = [];
        foreach ($this->index() as $p) {
            $installed = $this->installed($p['type'], $p['slug']);
            if ($installed && $this->shouldReplace($p, $installed)) {
                $out[] = $p + ['installed_version' => (string) $installed['version']];
            }
        }

        return $out;
    }

    protected function shouldReplace(array $bundled, array $installed): bool
    {
        $official = \App\Cms\Updates\PackageDirectory::publisher((string) ($installed['author'] ?? '')) === self::AUTHOR;
        $older = version_compare((string) ($installed['version'] ?: '0'), (string) $bundled['version'], '<');

        return (bool) Hook::process('bundled:refresh', $official && $older, $bundled, $installed);
    }

    /**
     * Replace every outdated official package with its bundled copy.
     *
     * @return array<int, array{type:string,slug:string,name:string,from:string,to:string,ok:bool,error:?string}>
     */
    public function refresh(): array
    {
        $results = [];
        foreach ($this->outdated() as $p) {
            $results[] = $this->refreshOne($p['type'], $p['slug']);
        }
        if ($results) {
            Setting::set('bundled_refresh_last', ['at' => time(), 'results' => $results], false);
        }

        return $results;
    }

    /**
     * Make sure a package is current before it is loaded. Returns false when it
     * must not be loaded (made for an older major version and not replaceable).
     */
    public function ensureCurrent(string $type, string $slug): bool
    {
        $key = $type.':'.$slug;
        $installed = $this->installed($type, $slug);
        if (! $installed) {
            return true;
        }
        if (! isset($this->checked[$key])) {
            $this->checked[$key] = true;
            $bundled = $this->find($type, $slug);
            if ($bundled && $this->shouldReplace($bundled, $installed)) {
                $result = $this->refreshOne($type, $slug);
                if ($result['ok']) {
                    Setting::set('bundled_refresh_last', ['at' => time(), 'results' => [$result]], false);

                    return true;
                }
            }
        }

        return ! static::isLegacy($installed);
    }

    /** A clear explanation for a package that can't run on this version. */
    public static function legacyMessage(array $package, string $type): string
    {
        return sprintf(
            '%1$s %2$s was made for %3$s %4$s and can’t run on version %5$s, so it was not loaded. Install its %6$s version (Dashboard → System Updates, or upload it in %7$s).',
            $package['name'],
            $package['version'],
            config('cms.name'),
            $package['requires'],
            config('cms.version'),
            explode('.', (string) config('cms.version'))[0].'.x',
            $type === 'template' ? 'Design and Branding → Templates → Add Template' : 'Extensions → Add Extension',
        );
    }

    /** @return array{type:string,slug:string,name:string,from:string,to:string,ok:bool,error:?string} */
    public function refreshOne(string $type, string $slug): array
    {
        $bundled = $this->find($type, $slug) ?? throw new RuntimeException("No bundled copy of {$type} {$slug}.");
        $installed = $this->installed($type, $slug);
        $result = ['type' => $type, 'slug' => $slug, 'name' => $bundled['name'], 'from' => (string) ($installed['version'] ?? ''), 'to' => $bundled['version'], 'ok' => false, 'error' => null];
        if (! $installed) {
            $result['error'] = 'Not installed.';

            return $result;
        }

        $root = storage_path('app/updates');
        File::ensureDirectoryExists($root);
        $lock = @fopen($root.'/.bundled.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $result['error'] = 'Another update is running.';

            return $result;
        }

        $dir = $installed['dir'];
        $backup = $root.'/package-backups/'.$type.'-'.$slug.'-'.preg_replace('/[^0-9A-Za-z.-]/', '', $result['from'] ?: 'old').'-'.date('YmdHis');

        try {
            $zip = $this->dir.'/'.basename($bundled['file']);
            if (! hash_equals((string) $bundled['sha256'], (string) hash_file('sha256', $zip))) {
                throw new RuntimeException('The bundled copy is damaged (checksum mismatch).');
            }
            File::ensureDirectoryExists(dirname($backup));
            if (! File::copyDirectory($dir, $backup)) {
                throw new RuntimeException('Could not back up '.$dir.'.');
            }

            try {
                $manager = $type === 'template' ? app(TemplateManager::class) : app(ExtensionManager::class);
                app(PackageHistory::class)->noteNext(__('Before the bundled update to :version', ['version' => $bundled['version']]));
                $folder = explode('/', $manager->installZip($zip, true))[0];
                if ($folder !== $slug) {
                    throw new RuntimeException("The bundled copy unpacks into “{$folder}”.");
                }
                $type === 'template' ? app(TemplateManager::class)->all(true) : app(ExtensionManager::class)->all(true);
                $now = $this->installed($type, $slug);
                if (! $now || version_compare((string) $now['version'], (string) $bundled['version'], '<')) {
                    throw new RuntimeException('The new files don’t report version '.$bundled['version'].'.');
                }
            } catch (Throwable $e) {
                File::deleteDirectory($dir);
                File::copyDirectory($backup, $dir);
                throw $e;
            }

            $this->afterRefresh($type, $slug, $installed);
            $result['ok'] = true;
            Log::info("Bundled {$type} {$slug} updated {$result['from']} → {$result['to']}.");
            Hook::trigger('bundled:refreshed', $type, $slug, $result['from'], $result['to']);
            Hook::trigger('package:updated', $type, $slug, $result['from'], $result['to']);
        } catch (Throwable $e) {
            report($e);
            $result['error'] = $e->getMessage();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $this->checked[$type.':'.$slug] = true;

        return $result;
    }

    /** Clear the errors the old version caused and bring back an extension it got deactivated. */
    protected function afterRefresh(string $type, string $slug, array $old): void
    {
        if ($type === 'template') {
            $error = (string) Setting::get('template_error', '');
            if ($error !== '' && (str_starts_with($error, $old['name'].':') || str_contains($error, '/templates/'.$slug.'/'))) {
                Setting::set('template_error', null);
            }

            return;
        }

        $extensions = app(ExtensionManager::class);
        $key = $old['key'];
        $errors = $extensions->errors();
        $wasBroken = isset($errors[$key]);
        $extensions->clearError($key);

        if ($extensions->isActive($key)) {
            $extension = $extensions->get($key);
            if ($extension && is_dir($extension['dir'].'/migrations')) {
                Artisan::call('migrate', ['--path' => $extension['dir'].'/migrations', '--realpath' => true, '--force' => true]);
            }
        } elseif ($wasBroken) {
            // It was switched off only because the old version failed: switch it back on.
            try {
                $extensions->activate($key);
            } catch (Throwable $e) {
                $extensions->recordError($key, 'Updated to '.($extensions->get($key)['version'] ?? '?').' but could not be re-activated: '.$e->getMessage());
            }
        }
    }
}
