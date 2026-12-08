<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Updates\PackageUpdater;
use App\Cms\Updates\UpdateManager;
use App\Http\Controllers\Controller;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Throwable;

/**
 * Dashboard → System Updates.
 */
class UpdateController extends Controller
{
    public function index(UpdateManager $updates, PackageUpdater $packages)
    {
        // Refresh the feeds when the cached result is old (quick requests).
        if ($updates->enabled() && $updates->isStale()) {
            $updates->check(true);
        }
        if ($packages->enabled() && $packages->isStale()) {
            $packages->check(true);
        }
        $packageState = $packages->state();
        $installed = $packages->installed();
        $available = $packages->available();
        $packageRows = fn (string $type) => array_values(array_map(fn ($u) => [
            'id' => $u['id'], 'name' => $u['name'], 'current' => $u['current'], 'version' => $u['version'], 'active' => $u['active'],
            'requires' => $u['requires'], 'requires_php' => $u['requires_php'], 'tested' => $u['tested'], 'changelog' => $u['changelog'],
            'info_url' => $u['info_url'], 'official' => $u['official'], 'problems' => $u['problems'],
            'can' => Account::can($type === 'extension' ? 'extensions.update' : 'templates.update'),
        ], array_filter($available, fn ($u) => $u['type'] === $type)));

        $state = $updates->state();
        $coreAvailable = $updates->available();
        $pending = $updates->pending();

        return Inertia::render('Updates/Index', [
            'current' => $updates->currentVersion(),
            'available' => $coreAvailable,
            'latest' => $state['manifest']['version'] ?? null,
            'checkedAt' => $state['checked_at'] ? date(DATE_ATOM, (int) $state['checked_at']) : null,
            'error' => $state['error'],
            'problems' => $coreAvailable ? $updates->problems($coreAvailable) : [],
            'extensions' => $packageRows('extension'),
            'templates' => $packageRows('template'),
            'packagesChecked' => $packageState['checked_at'] ? date(DATE_ATOM, (int) $packageState['checked_at']) : null,
            'packageErrors' => $packageState['errors'],
            'packageCounts' => [
                'extensions' => count(array_filter($installed, fn ($p) => $p['type'] === 'extension')),
                'templates' => count(array_filter($installed, fn ($p) => $p['type'] === 'template')),
            ],
            'packageLast' => Setting::get('package_update_last'),
            'enabled' => $updates->enabled(),
            'feedUrl' => $updates->feedUrl(),
            'pending' => $pending ? ['from' => $pending['from'], 'to' => $pending['to']] : null,
            'last' => Setting::get('core_update_last'),
            'php' => PHP_VERSION,
        ]);
    }

    public function check(UpdateManager $updates, PackageUpdater $packages)
    {
        $state = $updates->check(true);
        $packages->check(true);

        if ($state['error']) {
            return back()->with('error', $state['error']);
        }

        return back()->with('success', $updates->available()
            ? 'A new version is available: '.$updates->available()['version'].'.'
            : 'You have the latest version of '.config('cms.name').'.');
    }

    public function install(UpdateManager $updates)
    {
        // Build everything needed for the response BEFORE the files are
        // swapped, so this request doesn't load classes from the new version.
        $location = fn (string $token) => Inertia::location(route('admin.updates.finish', ['token' => $token]));
        class_exists(\Illuminate\Http\RedirectResponse::class);
        class_exists(\Symfony\Component\HttpFoundation\Response::class);

        try {
            $token = $updates->install();
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'The update was not installed: '.$e->getMessage());
        }

        return $location($token);
    }

    /** Update the selected extensions and templates ("extension:slug", "template:slug"). */
    public function packages(Request $request, PackageUpdater $packages)
    {
        $data = $request->validate(['ids' => 'required|array|min:1|max:100', 'ids.*' => 'string|max:200']);

        $done = [];
        $failed = [];
        foreach (array_unique($data['ids']) as $id) {
            $type = explode(':', $id)[0];
            if (! in_array($type, PackageUpdater::TYPES, true) || ! Account::can($type === 'extension' ? 'extensions.update' : 'templates.update')) {
                $failed[] = "{$id}: you are not allowed to update this.";

                continue;
            }
            try {
                $r = $packages->install($id);
                $done[] = "{$r['name']} {$r['from']} → {$r['to']}";
            } catch (Throwable $e) {
                report($e);
                $failed[] = (explode(':', $id, 2)[1] ?? $id).': '.$e->getMessage();
            }
        }

        $redirect = back();
        if ($done) {
            $redirect = $redirect->with('success', 'Updated: '.implode(', ', $done).'.');
        }
        if ($failed) {
            $redirect = $redirect->with('error', 'Not updated — '.implode(' ', $failed));
        }

        return $redirect;
    }

    /** Runs with the new code: migrations, caches, hooks. */
    public function finish(Request $request, UpdateManager $updates)
    {
        try {
            $result = $updates->finish((string) $request->query('token', ''));
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('admin.updates')->with('error', 'Finishing the update failed: '.$e->getMessage());
        }

        return $this->welcome($result);
    }

    /** "Finish update" button, for an update whose finish step never ran. */
    public function finishPending(UpdateManager $updates)
    {
        try {
            $result = $updates->finish(null);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Finishing the update failed: '.$e->getMessage());
        }

        return $this->welcome($result);
    }

    /** After an update, show what's new (About screen); a downgrade or reinstall goes back to Updates. */
    protected function welcome(array $result)
    {
        $message = config('cms.name').' was updated from '.$result['from'].' to '.$result['to'].'.';
        $done = array_filter($result['packages'] ?? [], fn ($p) => $p['ok']);
        $failed = array_filter($result['packages'] ?? [], fn ($p) => ! $p['ok']);
        if ($done) {
            $message .= ' Also updated: '.implode(', ', array_map(fn ($p) => "{$p['name']} {$p['from']} → {$p['to']}", $done)).'.';
        }
        if ($failed) {
            $message .= ' Not updated: '.implode(', ', array_map(fn ($p) => "{$p['name']} ({$p['error']})", $failed)).'.';
        }
        if (version_compare($result['to'], $result['from'], '>') && Hook::process('admin:about:redirect', true, $result)) {
            return redirect()->route('admin.about', ['updated' => 1])->with('success', $message);
        }

        return redirect()->route('admin.updates')->with('success', $message);
    }
}
