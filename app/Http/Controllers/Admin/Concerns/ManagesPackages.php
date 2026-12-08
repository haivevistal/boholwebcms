<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin\Concerns;

use App\Cms\Updates\Licenses;
use App\Cms\Updates\PackageDirectory;
use App\Cms\Updates\PackageUpdater;
use App\Sdk\Account;
use Throwable;

/**
 * Updates and directory installs from the Extensions and Templates screens
 * (the same work Dashboard → System Updates does, one type at a time).
 */
trait ManagesPackages
{
    /** Available updates of one type, keyed by slug, with what the screens show. */
    protected function packageUpdates(string $type): array
    {
        // Uses the last check (refreshed in the background every 12 hours, or with "Check for updates").
        $packages = app(PackageUpdater::class);
        $out = [];
        foreach ($packages->available() as $u) {
            if ($u['type'] !== $type) {
                continue;
            }
            $out[$u['slug']] = [
                'version' => $u['version'],
                'current' => $u['current'],
                'changelog' => $u['changelog'],
                'released' => $u['released'],
                'requires' => $u['requires'],
                'requires_php' => $u['requires_php'],
                'size' => $u['size'],
                'info_url' => $u['info_url'],
                'official' => (bool) $u['official'],
                'paid' => (bool) ($u['paid'] ?? false),
                'problems' => $u['problems'],
            ];
        }

        return $out;
    }

    protected function packageMeta(): array
    {
        $state = app(PackageUpdater::class)->state();

        return [
            'checked_at' => $state['checked_at'] ? date(DATE_ATOM, (int) $state['checked_at']) : null,
            'errors' => array_values($state['errors'] ?? []),
            'enabled' => app(PackageUpdater::class)->enabled(),
        ];
    }

    /** Update the given slugs of one type. Returns [done, failed] messages. */
    protected function runPackageUpdates(string $type, array $slugs): array
    {
        abort_unless(Account::can($type === 'extension' ? 'extensions.update' : 'templates.update'), 403);
        @set_time_limit(0);

        $done = [];
        $failed = [];
        $packages = app(PackageUpdater::class);
        foreach (array_unique(array_filter(array_map('strval', $slugs))) as $slug) {
            try {
                $r = $packages->install($type.':'.$slug);
                $done[] = "{$r['name']} {$r['from']} → {$r['to']}";
            } catch (Throwable $e) {
                report($e);
                $failed[] = $slug.': '.$e->getMessage();
            }
        }

        return [$done, $failed];
    }

    protected function packageResult(array $done, array $failed)
    {
        $redirect = back();
        if ($done) {
            $redirect = $redirect->with('success', 'Updated: '.implode(', ', $done).'.');
        }
        if ($failed) {
            $redirect = $redirect->with('error', 'Not updated — '.implode(' ', $failed));
        }
        if (! $done && ! $failed) {
            $redirect = $redirect->with('error', 'Nothing was selected to update.');
        }

        return $redirect;
    }

    protected function checkPackages(string $type)
    {
        abort_unless(Account::can($type === 'extension' ? 'extensions.update' : 'templates.update') || Account::can('core.update'), 403);
        try {
            $state = app(PackageUpdater::class)->check(true);
            app(PackageDirectory::class)->catalog($type, true);
        } catch (Throwable $e) {
            return back()->with('error', 'Could not check for updates: '.$e->getMessage());
        }
        $count = count(array_filter(array_keys($state['updates']), fn ($id) => str_starts_with($id, $type.':')));

        return back()->with($state['errors'] ? 'error' : 'success', $state['errors']
            ? implode(' ', $state['errors'])
            : ($count ? "{$count} update".($count > 1 ? 's' : '').' available.' : 'Everything is up to date.'));
    }

    /** @return array{0: ?string, 1: ?string} [installed key, error] */
    protected function installDirectoryPackage(string $type, string $slug, ?string $licenseKey = null): array
    {
        abort_if(config('cms.disallow_file_mods'), 403, 'Installing is disabled on this site.');
        @set_time_limit(0);
        try {
            $directory = app(PackageDirectory::class);
            $key = $directory->install($type, $slug, $licenseKey);
            if ($directory->installedDependencies) {
                session()->flash('info', 'Also installed what it needs: '.implode(', ', array_map(fn ($s, $v) => "{$s} {$v}", array_keys($directory->installedDependencies), $directory->installedDependencies)).'.');
            }

            return [$key, null];
        } catch (Throwable $e) {
            report($e);

            return [null, $e->getMessage()];
        }
    }

    /**
     * License state of installed packages that are paid (per the cached directory) or have a key saved,
     * keyed by slug — for the Extensions / Templates screens.
     */
    protected function packageLicenses(string $type, array $slugs): array
    {
        $paid = array_filter(app(PackageDirectory::class)->cached($type), fn ($e) => ! empty($e['paid']));
        $licenses = app(Licenses::class);
        $out = [];
        foreach ($slugs as $slug) {
            $saved = $licenses->forScreen($type, $slug);
            if ($saved || isset($paid[$slug])) {
                $out[$slug] = [
                    'paid' => isset($paid[$slug]),
                    'price' => $paid[$slug]['price'] ?? '',
                    'buy_url' => $paid[$slug]['buy_url'] ?? '',
                    'license' => $saved,
                ];
            }
        }

        return $out;
    }

    /** Activate, re-check or remove a license key (the License window on the Extensions / Templates screens). */
    protected function licenseAction(string $type, \Illuminate\Http\Request $request)
    {
        $data = $request->validate([
            'slug' => 'required|string|max:64|regex:/^[a-z0-9][a-z0-9_-]*$/',
            'action' => 'required|in:activate,deactivate,check',
            'key' => 'nullable|string|max:120',
        ]);
        $licenses = app(Licenses::class);
        try {
            match ($data['action']) {
                'activate' => $licenses->activate($type, $data['slug'], (string) ($data['key'] ?? '')),
                'deactivate' => $licenses->deactivate($type, $data['slug']),
                'check' => $licenses->checkAll(),
            };
            app(\App\Cms\Updates\PackageUpdater::class)->check(true); // updates that needed the key show up now
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', match ($data['action']) {
            'activate' => 'License activated on this site.',
            'deactivate' => 'License removed from this site. You can use the key on another site now.',
            default => 'License checked.',
        });
    }
}
