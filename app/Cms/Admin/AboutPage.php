<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Admin;

use App\Cms\Updates\Changelog;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\I18n;
use App\Sdk\Setting;
use App\Sdk\Site;

/**
 * The About screen (/admin/about) — "what's new in this version", shown
 * once after BoholwebCMS has been updated to a new 2.x / 3.x line.
 *
 * Hooks:
 *   modifier `admin:about:tabs`     (array $tabs)  add or remove tabs. A tab
 *            is ['label' => …, 'order' => 60, 'render' => callable|string],
 *            where render returns (or is) HTML.
 *   modifier `admin:about:releases` (array $sections) change the release
 *            notes read from CHANGELOG.md.
 *   modifier `admin:about:credits`  (array $credits) add people or software.
 *   modifier `admin:about:links`    (array $links) Community tab links.
 *   modifier `admin:about:announce` (bool $show, array $update) whether to
 *            show the "see what's new" notice after an update.
 *   event    `admin:about:viewed`   (string $tab) someone opened the screen.
 */
class AboutPage
{
    /** Site setting: the last update the About screen announces. */
    public const ANNOUNCE = 'about_announce';

    /** Site setting: the version the running code last saw (detects manual updates). */
    public const SEEN_VERSION = 'cms_seen_version';

    /** User meta: the version line (e.g. "2.1") whose About screen the user has seen. */
    public const USER_SEEN = 'about_seen';

    /** Days the "see what's new" notice stays up after an update. */
    public const NOTICE_DAYS = 30;

    protected ?Changelog $changelog = null;

    public function changelog(): Changelog
    {
        return $this->changelog ??= Changelog::fromFile(base_path('CHANGELOG.md'));
    }

    /** @return array<int, array> Release sections, newest first. */
    public function releases(): array
    {
        return array_values((array) Hook::process('admin:about:releases', $this->changelog()->sections()));
    }

    public function version(): string
    {
        return Site::version();
    }

    public function line(): string
    {
        return Changelog::line($this->version());
    }

    /* ------------------------------------------------------- update hand-off */

    /** `core:updated` listener: remember the update so the About screen and notice can mention it. */
    public function recordUpdate(string $from, string $to): void
    {
        Setting::set(self::ANNOUNCE, ['from' => $from, 'to' => $to, 'at' => time()], false);
        Setting::set(self::SEEN_VERSION, $to, false);
    }

    /**
     * Notice sites updated by copying files (no one-click update): if the
     * running version differs from the one seen last, record it as an update.
     * A brand-new site just stores its version.
     */
    public function syncVersion(): void
    {
        $current = $this->version();
        $seen = Setting::get(self::SEEN_VERSION);
        if ($seen === $current) {
            return;
        }
        // New code is running: bring the official extensions and templates along.
        try {
            app(\App\Cms\Extensions\BundledPackages::class)->refresh();
        } catch (\Throwable $e) {
            report($e);
        }
        if (is_string($seen) && $seen !== '' && version_compare($current, $seen, '>')) {
            $announce = Setting::get(self::ANNOUNCE);
            if (! is_array($announce) || ($announce['to'] ?? null) !== $current) {
                Setting::set(self::ANNOUNCE, ['from' => $seen, 'to' => $current, 'at' => time()], false);
            }
        }
        Setting::set(self::SEEN_VERSION, $current, false);
    }

    /** The update that brought this site to the running version, if recent. */
    public function lastUpdate(): ?array
    {
        $update = Setting::get(self::ANNOUNCE);
        if (! is_array($update) || ($update['to'] ?? null) !== $this->version() || empty($update['from'])) {
            return null;
        }

        return ['from' => (string) $update['from'], 'to' => (string) $update['to'], 'at' => (int) ($update['at'] ?? 0)];
    }

    /**
     * Admin notice for users who have not seen the About screen of a new
     * version line yet. Patch releases (2.1.0 → 2.1.1) don't announce.
     */
    public function notice(): ?array
    {
        if (! Account::loggedIn()) {
            return null;
        }
        $this->syncVersion();
        $update = $this->lastUpdate();
        if (! $update || $update['at'] < time() - self::NOTICE_DAYS * 86400) {
            return null;
        }
        $show = Changelog::line($update['from']) !== $this->line()
            && Account::meta(Account::id(), self::USER_SEEN) !== $this->line();
        if (! Hook::process('admin:about:announce', $show, $update)) {
            return null;
        }

        $name = e(config('cms.name'));

        return [
            'type' => 'success',
            'html' => true,
            'message' => sprintf(
                e(__('%1$s was updated to version %2$s.')).' <a href="%3$s" class="font-semibold underline">%4$s</a>',
                $name,
                e($this->version()),
                e(url('/admin/about')),
                e(__('See what’s new')),
            ),
            'dismiss' => url('/admin/about/dismiss'),
        ];
    }

    public function markSeen(): void
    {
        if (Account::loggedIn()) {
            Account::setMeta(Account::id(), self::USER_SEEN, $this->line());
        }
    }

    /* ---------------------------------------------------------------- tabs */

    /** @return array<string, array{label:string,order:int,render?:mixed}> */
    public function tabs(): array
    {
        $tabs = [
            'whats-new' => ['label' => __('What’s New'), 'order' => 10],
            'history' => ['label' => __('Release History'), 'order' => 20],
            'credits' => ['label' => __('Credits'), 'order' => 30],
            'license' => ['label' => __('Your Rights'), 'order' => 40],
            'privacy' => ['label' => __('Privacy'), 'order' => 50],
            'community' => ['label' => __('Community'), 'order' => 60],
        ];
        $tabs = (array) Hook::process('admin:about:tabs', $tabs);
        uasort($tabs, fn ($a, $b) => ((int) ($a['order'] ?? 100)) <=> ((int) ($b['order'] ?? 100)));

        return $tabs;
    }

    /** Tab list for the screen (no callables). */
    public function tabList(): array
    {
        $list = [];
        foreach ($this->tabs() as $key => $tab) {
            $list[] = ['key' => (string) $key, 'label' => (string) ($tab['label'] ?? $key), 'custom' => array_key_exists('render', $tab)];
        }

        return $list;
    }

    /** HTML of an extension tab. */
    public function renderTab(string $key): ?string
    {
        $tab = $this->tabs()[$key] ?? null;
        if (! $tab || ! array_key_exists('render', $tab)) {
            return null;
        }
        $render = $tab['render'];
        if (is_callable($render)) {
            ob_start();
            $returned = $render($this);
            $printed = (string) ob_get_clean();

            return is_string($returned) ? $printed.$returned : $printed;
        }

        return (string) $render;
    }

    /* ----------------------------------------------------------- What's New */

    public function whatsNew(): array
    {
        $releases = $this->releases();
        $changelog = Changelog::fromSections($releases);

        $version = $this->version();
        $line = $this->line();
        $lineRelease = $changelog->lineRelease($line);
        $features = [];
        $more = [];
        foreach ($lineRelease['items'] ?? [] as $item) {
            if ($item['kind'] === 'new' && $item['title'] !== null && count($features) < 6) {
                $features[] = $item;
            } else {
                $more[] = $item;
            }
        }

        $update = $this->lastUpdate();
        $skipped = [];
        if ($update && version_compare($update['from'], $update['to'], '<')) {
            foreach ($changelog->between($update['from'], $update['to']) as $section) {
                if ($section['line'] !== $line) {
                    $skipped[] = ['version' => $section['version'], 'date' => $section['date'], 'summary' => $this->summary($section), 'items' => $section['items']];
                }
            }
        }

        return [
            'release' => $lineRelease ? ['version' => $lineRelease['version'], 'date' => $lineRelease['date'], 'intro' => $lineRelease['intro']] : null,
            'features' => $features,
            'more' => $more,
            'patches' => array_map(fn ($s) => [
                'version' => $s['version'],
                'date' => $s['date'],
                'summary' => $this->summary($s),
            ], $changelog->patchReleases($line, $version)),
            'update' => $update,
            'packages' => $this->refreshedPackages(),
            'skipped' => $skipped,
        ];
    }

    /** Official extensions/templates updated together with the core in the last 30 days. */
    public function refreshedPackages(): array
    {
        $last = Setting::get('bundled_refresh_last');
        if (! is_array($last) || (int) ($last['at'] ?? 0) < time() - self::NOTICE_DAYS * 86400) {
            return [];
        }

        return array_values(array_map(
            fn ($r) => ['name' => (string) $r['name'], 'from' => (string) $r['from'], 'to' => (string) $r['to']],
            array_filter((array) ($last['results'] ?? []), fn ($r) => ! empty($r['ok'])),
        ));
    }

    /**
     * One sentence about a release: "Version 2.1.1 fixed 1 security issue and
     * 3 bugs." Counted from the Security: / Fixed: lines of its notes.
     */
    public function summary(array $section): string
    {
        $counts = Changelog::counts($section);
        $security = $counts['security'] ?? 0;
        $fixed = $counts['fixed'] ?? 0;
        $other = array_sum($counts) - $security - $fixed;
        $v = $section['version'];

        $parts = [];
        if ($security) {
            $parts[] = sprintf(I18n::plural('%d security issue', '%d security issues', $security), $security);
        }
        if ($fixed) {
            $parts[] = sprintf(I18n::plural('%d bug', '%d bugs', $fixed), $fixed);
        }

        if ($parts && $other) {
            return sprintf(__('Version %1$s fixed %2$s, and has %3$s.'), $v, implode(__(' and '), $parts), sprintf(I18n::plural('%d other change', '%d other changes', $other), $other));
        }
        if ($parts) {
            return sprintf(__('Version %1$s fixed %2$s.'), $v, implode(__(' and '), $parts));
        }
        if ($other) {
            return sprintf(__('Version %1$s has %2$s.'), $v, sprintf(I18n::plural('%d change', '%d changes', $other), $other));
        }

        return sprintf(__('Version %s is a maintenance release.'), $v);
    }

    /* -------------------------------------------------------- other tabs */

    public function history(): array
    {
        return array_map(fn ($s) => [
            'version' => $s['version'],
            'date' => $s['date'],
            'line' => $s['line'],
            'patch' => $s['patch'],
            'intro' => $s['intro'],
            'items' => $s['items'],
            'summary' => $this->summary($s),
        ], $this->releases());
    }

    public function credits(): array
    {
        $credits = Site::credits();
        $software = $this->software();

        return (array) Hook::process('admin:about:credits', [
            'makers' => [
                ['name' => $credits['company'], 'role' => sprintf(__('Creator and maintainer of %s'), $credits['name']), 'url' => $credits['company_url']],
            ],
            'software' => $software,
            'extensions' => [],
        ]);
    }

    /** Open-source software BoholwebCMS is built with (from composer.json and package.json). */
    public function software(): array
    {
        $known = [
            'laravel/framework' => ['Laravel', 'https://laravel.com', 'MIT', __('PHP framework')],
            'inertiajs/inertia-laravel' => ['Inertia (Laravel adapter)', 'https://inertiajs.com', 'MIT', __('Connects the server and the admin screens')],
            '@inertiajs/react' => ['Inertia (React adapter)', 'https://inertiajs.com', 'MIT', __('Connects the server and the admin screens')],
            'react' => ['React', 'https://react.dev', 'MIT', __('User interface library')],
            '@tiptap/react' => ['Tiptap', 'https://tiptap.dev', 'MIT', __('Content editor')],
            'lucide-react' => ['Lucide', 'https://lucide.dev', 'ISC', __('Icons')],
            'axios' => ['Axios', 'https://axios-http.com', 'MIT', __('HTTP requests from the browser')],
            'tailwindcss' => ['Tailwind CSS', 'https://tailwindcss.com', 'MIT', __('Styles')],
            'vite' => ['Vite', 'https://vite.dev', 'MIT', __('Builds the JavaScript and CSS')],
        ];

        $composer = json_decode((string) @file_get_contents(base_path('composer.json')), true) ?: [];
        $package = json_decode((string) @file_get_contents(base_path('package.json')), true) ?: [];
        $deps = array_merge(
            array_keys($composer['require'] ?? []),
            array_keys($package['dependencies'] ?? []),
            array_keys($package['devDependencies'] ?? []),
        );

        $list = [];
        foreach ($known as $id => [$name, $url, $license, $role]) {
            if (in_array($id, $deps, true) || $deps === []) {
                $list[] = compact('name', 'url', 'license', 'role');
            }
        }

        return $list;
    }

    public function license(): array
    {
        $file = base_path('LICENSE');

        return [
            'name' => (string) config('cms.license', 'MIT'),
            'text' => is_file($file) ? (string) file_get_contents($file) : '',
        ];
    }

    /** What the site sends to other servers, for the Privacy tab. */
    public function privacy(): array
    {
        $updates = app(\App\Cms\Updates\UpdateManager::class);
        $feed = $updates->feedUrl();
        $host = (string) parse_url($feed, PHP_URL_HOST);

        return [
            'updates_enabled' => $updates->enabled(),
            'update_host' => $host,
            'update_feed' => $feed,
            'check_hours' => max(1, (int) round(((int) config('cms.updates.check_interval', 43200)) / 3600)),
            'user_agent' => config('cms.name').'/'.$this->version().'; '.url('/'),
            'avatars' => (bool) Setting::get('avatars_enabled', true),
            'privacy_page' => (int) Setting::get('privacy_page', 0),
            'can_manage' => Account::can('settings.manage'),
        ];
    }

    public function links(): array
    {
        $site = rtrim((string) config('cms.website', 'https://boholwebcms.com'), '/');
        $company = (string) config('cms.company_url', 'https://boholwebwp.com');

        return array_values((array) Hook::process('admin:about:links', [
            ['key' => 'website', 'title' => sprintf(__('The %s website'), config('cms.name')), 'description' => __('News, downloads and every release.'), 'url' => $site],
            ['key' => 'releases', 'title' => __('All releases'), 'description' => __('Download any version and read its notes.'), 'url' => $site.'/versions/'],
            ['key' => 'company', 'title' => config('cms.company', 'BoholwebWP'), 'description' => sprintf(__('The team behind %s — support and custom work.'), config('cms.name')), 'url' => $company],
        ]));
    }
}
