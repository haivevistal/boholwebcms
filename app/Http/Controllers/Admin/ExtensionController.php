<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Extensions\ExtensionManager;
use App\Cms\Extensions\Manifest;
use App\Cms\Extensions\RequirementsException;
use App\Cms\Support\FileHeader;
use App\Cms\Support\VersionConstraint;
use Illuminate\Support\Facades\File;
use App\Cms\Updates\PackageDirectory;
use App\Http\Controllers\Admin\Concerns\ManagesPackages;
use App\Http\Controllers\Controller;
use App\Sdk\Account;
use App\Sdk\Hook;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Throwable;

class ExtensionController extends Controller
{
    use ManagesPackages;

    public function __construct(protected ExtensionManager $extensions) {}

    public function index(Request $request)
    {
        $status = $request->query('status', 'all');
        $all = collect($this->extensions->all(true));
        $active = $this->extensions->activeKeys();

        $list = $all->map(fn ($p) => [
            'key' => $p['key'],
            'slug' => $p['slug'],
            'name' => $p['name'],
            'description' => $p['description'],
            'version' => $p['version'],
            'author' => $p['author'],
            'author_uri' => $p['author_uri'],
            'uri' => $p['uri'],
            'requires_extensions' => $p['requires_extensions'],
            'dependencies' => (object) $p['dependencies'],
            'cms_range' => $p['cms_range'],
            'has_manifest' => $p['has_manifest'],
            'problems' => array_map(fn ($x) => ['code' => $x['code'], 'message' => $x['message'], 'slug' => $x['slug'] ?? null],
                $this->extensions->requirementProblems($p['key'], in_array($p['key'], $active, true) ? 'update' : 'activate')),
            'required_by' => array_column($this->extensions->requiredBy($p['key']), 'name'),
            'active' => in_array($p['key'], $active, true),
            'action_links' => in_array($p['key'], $active, true) ? $this->safeLinks($p) : [],
        ]);

        if ($s = trim((string) $request->query('s'))) {
            $list = $list->filter(fn ($p) => stripos($p['name'].' '.$p['description'], $s) !== false);
        }

        $updates = $this->packageUpdates('extension');
        $counts = [
            'all' => $all->count(),
            'updates' => count($updates),
            'active' => $all->filter(fn ($p) => in_array($p['key'], $active, true))->count(),
            'inactive' => $all->reject(fn ($p) => in_array($p['key'], $active, true))->count(),
        ];

        if ($status === 'active') {
            $list = $list->where('active', true);
        } elseif ($status === 'inactive') {
            $list = $list->where('active', false);
        } elseif ($status === 'updates') {
            $list = $list->filter(fn ($p) => isset($updates[$p['slug']]));
        }

        $catalog = app(PackageDirectory::class)->cached('extension');

        return Inertia::render('Extensions/Index', [
            'extensions' => $list->values(),
            'directorySlugs' => array_values(array_keys($catalog)),
            'counts' => $counts,
            'updates' => (object) $updates,
            'licenses' => (object) $this->packageLicenses('extension', $all->pluck('slug')->all()),
            'updateMeta' => $this->packageMeta(),
            'filters' => ['status' => $status, 's' => $request->query('s')],
            'can' => [
                'install' => Account::can('extensions.install') && ! config('cms.disallow_file_mods'),
                'delete' => Account::can('extensions.delete') && ! config('cms.disallow_file_mods'),
                'edit' => Account::can('extensions.edit_files') && ! config('cms.disallow_file_edit'),
                'update' => Account::can('extensions.update') && ! config('cms.disallow_file_mods'),
                'history' => Account::can('extensions.update'),
            ],
        ]);
    }

    public function add(Request $request, PackageDirectory $directory)
    {
        abort_if(config('cms.disallow_file_mods'), 403, 'Extension installation is disabled.');

        return Inertia::render('Extensions/Add', [
            'maxUploadMb' => 50,
            'directory' => $directory->enabled() ? $directory->forScreen('extension', $request->boolean('refresh')) : null,
            'canActivate' => Account::can('extensions.activate'),
        ]);
    }

    /** Install an extension from the directory (Add New Extension → Browse). */
    public function installFromDirectory(Request $request)
    {
        $data = $request->validate(['slug' => 'required|string|max:64|regex:/^[a-z0-9][a-z0-9_-]*$/', 'activate' => 'nullable|boolean', 'license_key' => 'nullable|string|max:120']);
        [$key, $error] = $this->installDirectoryPackage('extension', $data['slug'], $data['license_key'] ?? null);
        if ($error) {
            return back()->with('error', 'Installation failed: '.$error);
        }
        if ($request->boolean('activate') && Account::can('extensions.activate')) {
            try {
                $this->extensions->activateWithDependencies($key);
            } catch (Throwable $e) {
                return redirect()->route('admin.extensions.index')->with('error', 'Installed, but it could not be activated: '.$e->getMessage());
            }

            return Inertia::location(route('admin.extensions.index', ['activated' => 1]));
        }

        return back()->with('success', 'Extension installed. Activate it to start using it.');
    }

    /** Update one or more extensions (row link or bulk action). */
    public function update(Request $request)
    {
        $data = $request->validate(['extensions' => 'required|array|min:1|max:100', 'extensions.*' => 'string|max:200']);
        // Accept "folder/main.php" keys from the bulk action as well as plain folder names.
        $slugs = array_map(fn ($k) => explode('/', (string) $k)[0], $data['extensions']);
        [$done, $failed] = $this->runPackageUpdates('extension', $slugs);

        // Full reload: updated code (menus, scripts) is loaded on the next request.
        foreach ([['success', $done ? 'Updated: '.implode(', ', $done).'.' : null], ['error', $failed ? 'Not updated — '.implode(' ', $failed) : null]] as [$k, $msg]) {
            if ($msg) {
                session()->flash($k, $msg);
            }
        }

        return Inertia::location(route('admin.extensions.index'));
    }

    public function checkUpdates()
    {
        return $this->checkPackages('extension');
    }

    public function license(Request $request)
    {
        return $this->licenseAction('extension', $request);
    }

    public function upload(Request $request)
    {
        \App\Cms\Support\Uploads::check($request, 'package');
        $request->validate(['package' => 'bail|required|file|mimes:zip|max:51200', 'overwrite' => 'nullable|boolean', 'activate' => 'nullable|boolean']);

        try {
            $key = $this->extensions->installZip(\App\Cms\Support\Uploads::path($request->file('package')), $request->boolean('overwrite'));
            if ($request->boolean('activate')) {
                $this->extensions->activate($key);
            }
        } catch (RequirementsException $e) {
            // Missing or too-old dependencies: keep the upload for a while so the owner can install them and continue.
            if ($e->missing() && ! array_filter($e->problems, fn ($p) => in_array($p['code'], ['cms', 'php', 'manifest'], true))) {
                return back()->with('requirements', $this->holdUpload($request, $e));
            }

            return back()->with('error', 'Installation failed: '.$e->getMessage());
        } catch (Throwable $e) {
            return back()->with('error', 'Installation failed: '.$e->getMessage());
        }

        return redirect()->route('admin.extensions.index')->with('success', 'Extension installed'.($request->boolean('activate') ? ' and activated.' : '. Activate it to start using it.'));
    }

    /** Keep an upload whose dependencies are missing (30 minutes) and describe what it needs. */
    protected function holdUpload(Request $request, RequirementsException $e): array
    {
        $token = bin2hex(random_bytes(12));
        $dir = storage_path('app/tmp/pending-extensions');
        File::ensureDirectoryExists($dir);
        foreach (glob($dir.'/*.zip') ?: [] as $old) {
            if (filemtime($old) < time() - 1800) {
                @unlink($old);
            }
        }
        copy(\App\Cms\Support\Uploads::path($request->file('package')), $dir.'/'.$token.'.zip');
        $request->session()->put('extension_pending.'.$token, ['overwrite' => $request->boolean('overwrite'), 'activate' => $request->boolean('activate'), 'user' => Account::id(), 'at' => time()]);

        $catalog = app(PackageDirectory::class)->cached('extension');
        $missing = [];
        foreach ($e->missing() as $slug => $constraint) {
            $entry = $catalog[$slug] ?? null;
            $missing[] = [
                'slug' => $slug,
                'constraint' => $constraint,
                'wants' => VersionConstraint::describe($constraint),
                'name' => $entry['name'] ?? ($this->extensions->bySlug()[$slug]['name'] ?? $slug),
                'installed' => $this->extensions->bySlug()[$slug]['version'] ?? null,
                'directory_version' => $entry['version'] ?? null,
                'in_directory' => $entry && VersionConstraint::satisfies($entry['version'], $constraint) && empty($entry['paid']),
            ];
        }

        return [
            'token' => $token,
            'name' => $e->manifest['name'] ?? 'This extension',
            'version' => $e->manifest['version'] ?? '',
            'messages' => $e->messages,
            'missing' => $missing,
            'can_resolve' => (bool) array_filter($missing, fn ($m) => $m['in_directory'] && ! $m['installed']) && ! array_filter($missing, fn ($m) => ! $m['in_directory'] || $m['installed']),
        ];
    }

    /** Continue a held upload: install its dependencies from the directory first, or install it anyway. */
    public function installPending(Request $request)
    {
        $data = $request->validate(['token' => 'required|string|regex:/^[a-f0-9]{24}$/', 'mode' => 'required|in:dependencies,anyway,cancel']);
        $pending = $request->session()->get('extension_pending.'.$data['token']);
        $zip = storage_path('app/tmp/pending-extensions/'.$data['token'].'.zip');
        if (! $pending || (int) $pending['user'] !== (int) Account::id() || ! is_file($zip)) {
            return back()->with('error', 'That upload has expired. Upload the extension again.');
        }
        if ($data['mode'] === 'cancel') {
            @unlink($zip);
            $request->session()->forget('extension_pending.'.$data['token']);

            return back();
        }

        @set_time_limit(0);
        $also = [];
        try {
            if ($data['mode'] === 'dependencies') {
                $m = $this->manifestOfZip($zip);
                $directory = app(PackageDirectory::class);
                foreach ($m['dependencies'] ?? [] as $slug => $constraint) {
                    if (! isset($this->extensions->bySlug()[$slug])) {
                        $directory->install('extension', $slug);
                        $also[] = ($this->extensions->bySlug()[$slug]['name'] ?? $slug);
                        foreach ($directory->installedDependencies as $dep => $v) {
                            $also[] = $this->extensions->bySlug()[$dep]['name'] ?? $dep;
                        }
                    }
                }
            }
            $key = $this->extensions->installZip($zip, (bool) $pending['overwrite'], $data['mode'] === 'anyway');
            if ($pending['activate'] && $data['mode'] === 'dependencies') {
                $this->extensions->activateWithDependencies($key);
            }
        } catch (Throwable $e) {
            return back()->with('error', 'Installation failed: '.$e->getMessage());
        } finally {
            if (isset($key)) {
                @unlink($zip);
                $request->session()->forget('extension_pending.'.$data['token']);
            }
        }

        $name = $this->extensions->get($key)['name'] ?? 'Extension';

        return redirect()->route('admin.extensions.index')->with('success', $data['mode'] === 'anyway'
            ? "{$name} was installed. It can be activated once the extensions it needs are installed and active."
            : "{$name} was installed".($also ? ', with '.implode(', ', array_unique($also)) : '').'.'.($pending['activate'] ? ' Everything is active.' : ' Activate it to start using it.'));
    }

    /** The manifest inside a zip (extension.json or the main file's header), without extracting it. */
    protected function manifestOfZip(string $zip): array
    {
        $z = new \ZipArchive();
        if ($z->open($zip) !== true) {
            return [];
        }
        $found = null;
        for ($i = 0; $i < min($z->numFiles, 2000); $i++) {
            $name = (string) $z->getNameIndex($i);
            if (preg_match('#^(?:[^/]+/)?extension\.json$#', $name)) {
                $found = Manifest::normalize((array) json_decode((string) $z->getFromIndex($i), true), basename(dirname($name)) ?: 'x');
                break;
            }
        }
        if (! $found) {
            for ($i = 0; $i < min($z->numFiles, 2000); $i++) {
                $name = (string) $z->getNameIndex($i);
                if (preg_match('#^(?:[^/]+/)?[^/]+\.php$#', $name)) {
                    $h = FileHeader::parse((string) $z->getFromIndex($i), FileHeader::EXTENSION_HEADERS);
                    if ($h['name'] !== '') {
                        $found = Manifest::fromHeader($h, basename(dirname($name)) ?: basename($name, '.php'));
                        break;
                    }
                }
            }
        }
        $z->close();

        return $found ?? [];
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'author' => 'nullable|string|max:100',
        ]);

        try {
            $key = $this->extensions->scaffold($data['name'], $data['description'] ?? '', $data['author'] ?? (Account::user()?->name ?? ''));
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.extension-editor', ['extension' => $key])->with('success', 'Extension created. It is inactive until you activate it.');
    }

    public function activate(Request $request)
    {
        $data = $request->validate(['extension' => 'required|string', 'with_dependencies' => 'nullable|boolean']);
        $key = $data['extension'];

        try {
            $request->boolean('with_dependencies') ? $this->extensions->activateWithDependencies($key) : $this->extensions->activate($key);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        // Full reload so newly registered menus, scripts & routes are picked up.
        return Inertia::location(route('admin.extensions.index', ['activated' => 1]));
    }

    public function deactivate(Request $request)
    {
        $key = $request->validate(['extension' => 'required|string'])['extension'];
        try {
            $this->extensions->deactivate($key);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return Inertia::location(route('admin.extensions.index', ['deactivated' => 1]));
    }

    public function bulk(Request $request)
    {
        $data = $request->validate(['action' => 'required|in:activate,deactivate,delete,update', 'extensions' => 'required|array', 'extensions.*' => 'string']);
        if ($data['action'] === 'update') {
            return $this->update($request->merge(['extensions' => $data['extensions']]));
        }
        $errors = [];
        // Dependencies are activated before the extensions that need them, and deactivated after them.
        $keys = $this->extensions->dependencyOrder($data['extensions']);
        if (in_array($data['action'], ['deactivate', 'delete'], true)) {
            $keys = array_reverse($keys);
        }

        foreach ($keys as $key) {
            try {
                match ($data['action']) {
                    'activate' => $this->extensions->activate($key),
                    'deactivate' => $this->extensions->deactivate($key),
                    'delete' => Account::can('extensions.delete') ? $this->extensions->delete($key) : null,
                };
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        if ($errors) {
            session()->flash('error', implode(' ', $errors));
        }

        return Inertia::location(route('admin.extensions.index'));
    }

    public function destroy(Request $request)
    {
        $key = $request->validate(['extension' => 'required|string'])['extension'];

        try {
            $this->extensions->delete($key);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Extension deleted.');
    }

    public function dismissErrors()
    {
        $this->extensions->clearErrors();

        return back();
    }

    /** An extension's own links under its name; a broken one is logged instead of breaking the Extensions screen. */
    protected function safeLinks(array $p): array
    {
        try {
            $links = [];
            foreach ((array) Hook::process("admin:extension_links:{$p['key']}", [], $p) as $k => $link) {
                // 2.24.2: a link may also be given as ['label' => …, 'url' => …] (it used to show as "[object Object]").
                if (is_array($link) && isset($link['label'], $link['url'])) {
                    $link = '<a href="'.e((string) $link['url']).'">'.e((string) $link['label']).'</a>';
                }
                if (is_string($link) && $link !== '') {
                    $links[$k] = $link;
                }
            }

            return $links;
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }
}
