<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Admin;

use App\Cms\Extensions\ExtensionManager;
use App\Cms\Extensions\TemplateManager;
use App\Cms\Updates\PackageUpdater;
use App\Cms\Updates\UpdateManager;
use App\Models\Entry;
use App\Models\Media;
use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Site;
use DOMDocument;
use DOMXPath;
use Throwable;

/**
 * A full site audit (Tools → Site Audit, and BoholwebAI's run_site_audit tool):
 * updates, security, SEO, speed, template, extensions — plus the server details from System Status.
 *
 * Live checks (titles, descriptions, headings, image alt text, page weight, compression, caching) analyse pages as a
 * visitor gets them. The admin's browser fetches them (no cookies) and sends them here, which also works on hosts that
 * block a server from requesting its own pages; without them the server tries itself.
 *
 * An item: ['status' => critical|recommended|good|info, 'title' => …, 'detail' => …, 'fix' => …?, 'url' => …?]
 * Extend with Hook::modify('site_audit:sections', fn ($sections, $audit) => …) or 'site_audit:report'.
 */
class SiteAudit
{
    public const OPTION = 'site_audit_last';

    public const SECTIONS = [
        'updates' => 'Updates',
        'security' => 'Security',
        'seo' => 'SEO',
        'speed' => 'Speed',
        'template' => 'Template',
        'extensions' => 'Extensions',
    ];

    /** Pages the browser should fetch for the live checks: home, a few published pages and entries, robots.txt, sitemap. */
    public function targets(int $max = 6): array
    {
        $urls = [url('/')];
        try {
            $entries = Entry::query()->where('status', 'publish')->whereIn('type', ['page', 'entry'])
                ->where(fn ($w) => $w->whereNull('password')->orWhere('password', ''))
                ->orderByDesc('updated_at')->limit($max * 2)->get();
            foreach ($entries as $e) {
                if (count($urls) >= $max) {
                    break;
                }
                if (method_exists($e, 'getMeta') && (string) $e->getMeta(\App\Cms\Seo\Seo::NOINDEX, '') === '1') {
                    continue; // hidden from search engines on purpose
                }
                $link = (string) (\App\Sdk\Content::url($e) ?? '');
                if ($link !== '' && ! in_array($link, $urls, true)) {
                    $urls[] = $link;
                }
            }
        } catch (Throwable) {
        }

        return ['pages' => array_values(array_unique($urls)), 'files' => [url('/robots.txt'), url('/sitemap.xml')]];
    }

    /**
     * @param list<array{url:string, html?:string, status?:int, ms?:int, bytes?:int, headers?:array}> $pages fetched by the browser
     * @param array<string, int> $files url => HTTP status (robots.txt, sitemap.xml)
     */
    public function run(array $pages = [], array $files = [], bool $save = true): array
    {
        $started = microtime(true);
        if (! $pages) {
            [$pages, $files] = $this->fetchFromServer();
        }
        $analysed = array_values(array_filter(array_map(fn ($p) => $this->analysePage($p), array_slice($pages, 0, 10))));

        $sections = [];
        foreach (self::SECTIONS as $id => $title) {
            try {
                $items = $this->{'check'.ucfirst($id)}($analysed, $files);
            } catch (Throwable $e) {
                $items = [$this->item('info', "The {$title} checks could not run", $e->getMessage())];
            }
            $sections[$id] = ['id' => $id, 'title' => $title, 'items' => $items];
        }
        $sections = self::normaliseSections((array) Hook::process('site_audit:sections', $sections, $this));
        foreach ($sections as $id => $s) {
            usort($s['items'], fn ($a, $b) => self::rank($a['status']) <=> self::rank($b['status']));
            $sections[$id] = $s + self::score($s['items']);
        }

        $scored = array_filter($sections, fn ($s) => $s['score'] !== null);
        $report = [
            'generated_at' => now()->toIso8601String(),
            'took_ms' => (int) ((microtime(true) - $started) * 1000),
            'site' => ['name' => (string) Setting::get('site_title', ''), 'url' => url('/'), 'cms' => Site::version(), 'php' => PHP_VERSION],
            'score' => $scored ? (int) round(array_sum(array_column($scored, 'score')) / count($scored)) : null,
            'counts' => [
                'critical' => array_sum(array_column($sections, 'critical')),
                'recommended' => array_sum(array_column($sections, 'recommended')),
                'good' => array_sum(array_column($sections, 'good')),
            ],
            'sections' => array_values($sections),
            'pages' => array_map(fn ($p) => array_intersect_key($p, array_flip(['url', 'status', 'ms', 'kb', 'title', 'description', 'h1', 'images', 'images_no_alt', 'scripts', 'styles', 'asset_kb', 'encoding'])), $analysed),
            'extensions' => $this->extensionTable(),
            'server' => $this->serverInfo(),
            'ai_summary' => null,
        ];
        $report = (array) Hook::process('site_audit:report', $report, $this);
        if ($save) {
            Setting::set(self::OPTION, $report);
        }

        return $report;
    }

    public function last(): ?array
    {
        $r = Setting::get(self::OPTION);

        return is_array($r) ? $r : null;
    }

    /** BoholwebAI (or anyone) adds a written summary to the last report. */
    public function saveSummary(string $markdown, string $by = 'BoholwebAI'): ?array
    {
        $r = $this->last();
        if (! $r) {
            return null;
        }
        $r['ai_summary'] = ['text' => mb_substr(trim($markdown), 0, 30000), 'by' => $by, 'at' => now()->toIso8601String()];
        Setting::set(self::OPTION, $r);

        return $r;
    }

    /** A compact plain-text version (for the AI and e-mails). */
    public static function toText(array $r, int $max = 14000): string
    {
        $out = "Site audit of {$r['site']['url']} — {$r['generated_at']}\nBoholwebCMS {$r['site']['cms']}, PHP {$r['site']['php']}. Score {$r['score']}/100 · "
            ."{$r['counts']['critical']} critical, {$r['counts']['recommended']} recommended, {$r['counts']['good']} passed.\n";
        foreach ($r['sections'] as $s) {
            $out .= "\n## {$s['title']} — ".($s['score'] ?? '–')."/100\n";
            foreach ($s['items'] as $i) {
                if ($i['status'] === 'good') {
                    continue;
                }
                $out .= '- ['.strtoupper($i['status']).'] '.$i['title'].($i['detail'] ? ': '.$i['detail'] : '').(! empty($i['fix']) ? ' Fix: '.$i['fix'] : '')."\n";
            }
            $good = count(array_filter($s['items'], fn ($i) => $i['status'] === 'good'));
            if ($good) {
                $out .= "- {$good} check(s) passed\n";
            }
        }
        $out .= "\n## Pages checked\n";
        foreach ($r['pages'] as $p) {
            $out .= "- {$p['url']}: HTTP {$p['status']}, {$p['ms']} ms, {$p['kb']} KB HTML + {$p['asset_kb']} KB CSS/JS, title “{$p['title']}”\n";
        }
        $out .= "\n## Extensions\n";
        foreach ($r['extensions'] as $e) {
            $out .= "- {$e['name']} {$e['version']}".($e['active'] ? '' : ' (inactive)').($e['update'] ? " → {$e['update']} available" : '').($e['problems'] ? ' — '.implode(' ', $e['problems']) : '')."\n";
        }
        $out .= "\n## Server\n";
        foreach ($r['server'] as $section) {
            $out .= "- {$section['label']}: ".implode('; ', array_map(fn ($f) => "{$f['label']}: {$f['value']}", array_slice($section['fields'], 0, 8)))."\n";
        }

        return mb_strlen($out) > $max ? mb_substr($out, 0, $max).'…' : $out;
    }

    /* ------------------------------------------------------------- sections */

    protected function checkUpdates(array $pages, array $files): array
    {
        $items = [];
        $core = app(UpdateManager::class);
        if ($available = $core->available()) {
            $items[] = $this->item('critical', 'BoholwebCMS '.$available['version'].' is available', 'This site runs '.Site::version().'. Updates bring security fixes.', 'Install it from Dashboard → System Updates.', url('/admin/updates'));
        } else {
            $items[] = $this->item('good', 'BoholwebCMS is up to date ('.Site::version().')', '');
        }
        foreach (app(PackageUpdater::class)->available() as $u) {
            $blocked = $u['problems'] ?? [];
            $items[] = $this->item($blocked ? 'recommended' : 'critical', ucfirst($u['type'])." {$u['name']}: {$u['current']} → {$u['version']}",
                $blocked ? 'Can’t update automatically yet: '.implode(' ', $blocked) : 'A newer version is available.',
                $blocked ? null : 'Update it from the '.($u['type'] === 'extension' ? 'Extensions' : 'Templates').' screen.', url($u['type'] === 'extension' ? '/admin/extensions?status=updates' : '/admin/templates'));
        }
        if (! array_filter($items, fn ($i) => $i['status'] !== 'good' && str_contains($i['title'], ':'))) {
            $items[] = $this->item('good', 'Extensions and templates are up to date', '');
        }
        if (version_compare(PHP_VERSION, '8.3', '<')) {
            $items[] = $this->item('recommended', 'PHP '.PHP_VERSION.' is getting old', 'Newer PHP versions are faster and get security fixes for longer.', 'Ask your host to switch to PHP 8.3 or 8.4.');
        }
        $checked = (int) (app(PackageUpdater::class)->state()['checked_at'] ?? 0);
        if ($checked && $checked < time() - 3 * 86400) {
            $items[] = $this->item('recommended', 'Updates haven’t been checked for '.(int) ((time() - $checked) / 86400).' days', 'The scheduler (cron) may not be running.', 'Add the cron job (Tools → System Status shows how).', url('/admin/tools/system-status'));
        }

        return $items;
    }

    protected function checkSecurity(array $pages, array $files): array
    {
        $items = [];
        foreach ($this->healthResults() as $r) {
            if (self::badge($r) === 'security' && ! in_array($r['id'] ?? '', ['cms_version', 'package_updates', 'search_engines'], true)) {
                $items[] = $this->item($r['status'], $r['label'], self::plain($r['description']), null, $r['actions'][0]['url'] ?? null);
            }
        }
        if (Setting::get('allow_registration') && in_array((string) Setting::get('new_user_role', 'subscriber'), ['administrator', 'admin', 'editor'], true)) {
            $items[] = $this->item('critical', 'Anyone can register as '.Setting::get('new_user_role'), 'Membership is open and new accounts get a powerful role.', 'Configuration → General: set Role for new accounts to Subscriber, or turn Membership off.', url('/admin/settings/general'));
        }
        try {
            $admins = \App\Models\User::query()->where('role', 'administrator')->pluck('username')->all();
            if (in_array('admin', array_map('strtolower', $admins), true)) {
                $items[] = $this->item('recommended', 'An administrator is called “admin”', 'It is the first name attackers try.', 'Create a new administrator with another username and delete “admin”.', url('/admin/users'));
            }
            if (! in_array('administrator', \App\Cms\Auth\TwoFactor::requiredRoles(), true)) {
                $without = \App\Models\User::query()->where('role', 'administrator')->whereNull('two_factor_confirmed_at')->count();
                if ($without) {
                    $items[] = $this->item('recommended', $without.' administrator'.($without === 1 ? '' : 's').' without two-factor authentication', 'A stolen or guessed password is enough to take over the site.', 'Configuration → General → Security: require two-factor authentication for Administrators (each sets it up in their profile).', url('/admin/settings/general'));
                }
            }
            if (count($admins) > 5) {
                $items[] = $this->item('recommended', count($admins).' users are administrators', 'Every administrator account is a way in.', 'Give people the lowest role they need.', url('/admin/users'));
            }
        } catch (Throwable) {
        }
        foreach ($pages as $p) {
            if (str_starts_with($p['url'], 'http://') && str_starts_with((string) url('/'), 'https://')) {
                $items[] = $this->item('recommended', 'A page links over http://', $p['url']);
                break;
            }
            if (! empty($p['generator'])) {
                $items[] = $this->item('info', 'The pages say which software runs the site', '“'.$p['generator'].'” in a generator tag. Harmless, but some prefer to hide it.');
                break;
            }
        }

        return $items;
    }

    protected function checkSeo(array $pages, array $files): array
    {
        $items = [];
        $title = trim((string) Setting::get('site_title', ''));
        if ($title === '' || in_array(strtolower($title), ['boholwebcms', 'my site', 'laravel', 'my blog'], true)) {
            $items[] = $this->item('critical', 'The site title is “'.$title.'”', 'Search results and browser tabs show it.', 'Configuration → General → Site Title.', url('/admin/settings/general'));
        }
        if (trim((string) Setting::get('site_tagline', '')) === '') {
            $items[] = $this->item('recommended', 'The site has no tagline', 'The tagline is the description search engines see for the home page when it lists your latest entries.', 'Configuration → General → Tagline.', url('/admin/settings/general'));
        }
        if (Setting::get('discourage_search_engines')) {
            $items[] = $this->item('critical', 'Search engines are asked not to index the site', 'Configuration → Reading → Search engine visibility is ticked.', 'Untick it when the site is ready.', url('/admin/settings/reading'));
        }
        $structure = (string) Setting::get('url_structure', '/{slug}');
        if (str_contains($structure, '?') || str_contains($structure, '{id}')) {
            $items[] = $this->item('recommended', 'Addresses use numbers instead of words', 'Readable addresses (/{slug}) rank and share better.', 'Configuration → Permalinks.', url('/admin/settings/permalinks'));
        }

        // Live pages
        $descriptions = [];
        $titles = [];
        foreach ($pages as $p) {
            if (($p['status'] ?? 200) >= 400) {
                $items[] = $this->item('critical', "{$p['path']} returns HTTP {$p['status']}", 'Visitors and search engines get an error.');
                continue;
            }
            if ($p['title'] === '') {
                $items[] = $this->item('critical', "{$p['path']} has no <title>", '');
            } elseif (mb_strlen($p['title']) > 65) {
                $items[] = $this->item('recommended', "{$p['path']}: title is ".mb_strlen($p['title']).' characters', '“'.mb_substr($p['title'], 0, 90).'” — search results cut titles after about 60.');
            }
            if ($p['description'] === '') {
                $items[] = $this->item('recommended', "{$p['path']} has no meta description", 'Search engines then pick text from the page themselves.', 'Edit the page and write one in its Search engines box (below the editor).');
            } elseif (mb_strlen($p['description']) < 50 || mb_strlen($p['description']) > 170) {
                $items[] = $this->item('recommended', "{$p['path']}: meta description is ".mb_strlen($p['description']).' characters', 'Aim for 50–160.', 'Edit the page: Search engines → Meta description shows the count as you type.');
            }
            if ($p['h1'] !== 1) {
                $items[] = $this->item('recommended', "{$p['path']} has {$p['h1']} <h1> headings", 'Each page should have exactly one main heading.');
            }
            if ($p['images_no_alt'] > 0) {
                $items[] = $this->item('recommended', "{$p['path']}: {$p['images_no_alt']} of {$p['images']} images have no alt text", 'Alt text helps search engines and people using screen readers.', 'Add alternative text in Media.');
            }
            foreach (['lang' => 'The <html> tag has no lang attribute', 'viewport' => 'There is no viewport meta tag (mobile)', 'canonical' => 'There is no canonical link'] as $k => $msg) {
                if (empty($p[$k])) {
                    $items[] = $this->item('recommended', "{$p['path']}: {$msg}", '', 'This comes from the template.');
                }
            }
            if (! empty($p['noindex']) && ! Setting::get('discourage_search_engines')) {
                $items[] = $this->item('critical', "{$p['path']} tells search engines not to index it", 'A robots “noindex” meta tag is on the page.');
            }
            if ($p['description'] !== '') {
                $descriptions[$p['description']][] = $p['path'];
            }
            $titles[$p['title']][] = $p['path'];
        }
        foreach ($descriptions as $d => $paths) {
            if (count($paths) > 1) {
                $items[] = $this->item('recommended', count($paths).' pages share the same meta description', implode(', ', $paths).' — “'.mb_substr($d, 0, 80).'”', 'Write a meta description for each page in its Search engines box.');
            }
        }
        foreach ($titles as $t => $paths) {
            if (count($paths) > 1 && $t !== '') {
                $items[] = $this->item('recommended', count($paths).' pages have the same title', implode(', ', $paths).' — “'.mb_substr($t, 0, 80).'”');
            }
        }
        if ($pages && ! array_filter($items, fn ($i) => str_contains($i['title'], '/') || str_contains($i['title'], 'pages'))) {
            $items[] = $this->item('good', count($pages).' pages checked: titles, descriptions, headings and alt text look right', '');
        }
        if (! $pages) {
            $items[] = $this->item('info', 'The live pages could not be checked', 'Run the audit from Tools → Site Audit so your browser can load them.');
        }

        // robots.txt / sitemap
        $robots = $files[url('/robots.txt')] ?? null;
        $sitemap = $files[url('/sitemap.xml')] ?? null;
        if ($robots !== null && $robots >= 400) {
            $items[] = $this->item('recommended', 'There is no robots.txt', 'Search engines look for /robots.txt first.');
        }
        if ($sitemap !== null && $sitemap >= 400 && ! Setting::get('discourage_search_engines')) {
            $items[] = $this->item('recommended', 'There is no XML sitemap', '/sitemap.xml helps search engines find every page.', 'Tick Configuration → Reading → XML sitemap.', url('/admin/settings/reading'));
        }
        $robotsFile = function_exists('public_path') ? public_path('robots.txt') : '';
        if ($robotsFile !== '' && is_file($robotsFile) && class_exists(\App\Cms\Seo\Sitemap::class) && \App\Cms\Seo\Sitemap::enabled()
            && stripos((string) @file_get_contents($robotsFile), 'sitemap:') === false) {
            $items[] = $this->item('recommended', 'robots.txt doesn’t list your sitemap', 'A robots.txt file in the public folder replaces the generated one, which points search engines to /sitemap.xml.', 'Delete public/robots.txt (add your own rules in Configuration → Reading instead), or add the line “Sitemap: '.url('/sitemap.xml').'”.', url('/admin/settings/reading'));
        }

        // Content
        try {
            $published = Entry::query()->where('status', 'publish')->whereIn('type', ['page', 'entry']);
            $dupes = (clone $published)->selectRaw('title, COUNT(*) as n')->groupBy('title')->havingRaw('COUNT(*) > 1')->limit(10)->pluck('n', 'title')->all();
            foreach ($dupes as $t => $n) {
                $items[] = $this->item('recommended', "{$n} published entries are titled “".mb_substr((string) $t, 0, 60).'”', 'Duplicate titles compete with each other in search.', null, url('/admin/entries?s='.urlencode((string) $t)));
            }
            $thin = 0;
            $noExcerpt = 0;
            foreach ((clone $published)->select(['id', 'type', 'content', 'excerpt'])->limit(500)->get() as $e) {
                if (str_word_count(strip_tags((string) $e->content)) < 120) {
                    $thin++;
                }
                if (trim((string) $e->excerpt) === '') {
                    $noExcerpt++;
                }
            }
            if ($thin) {
                $items[] = $this->item('recommended', "{$thin} published pages or entries have fewer than 120 words", 'Very short pages rarely rank. (Pages built with a page builder may store their text elsewhere.)');
            }
            if ($noExcerpt) {
                $items[] = $this->item('info', "{$noExcerpt} published pages or entries have no excerpt", 'Without a description in their Search engines box or an excerpt, the start of the content is used. Write one for your most important pages.');
            }
            $noAlt = Media::query()->where('mime_type', 'like', 'image/%')->where(fn ($w) => $w->whereNull('alt')->orWhere('alt', ''))->count();
            if ($noAlt) {
                $items[] = $this->item('recommended', "{$noAlt} images in the Media Library have no alt text", '', 'Media → edit each image → Alternative Text.', url('/admin/media'));
            }
        } catch (Throwable) {
        }

        return $items;
    }

    protected function checkSpeed(array $pages, array $files): array
    {
        $items = [];
        foreach ($this->healthResults() as $r) {
            if (self::badge($r) === 'performance' && $r['status'] !== 'good' && ($r['id'] ?? '') !== 'php_version') {
                $items[] = $this->item($r['status'], $r['label'], self::plain($r['description']), null, $r['actions'][0]['url'] ?? null);
            }
        }
        if (function_exists('opcache_get_status')) {
            $op = @opcache_get_status(false);
            if (! $op || empty($op['opcache_enabled'])) {
                $items[] = $this->item('recommended', 'PHP OPcache is off', 'OPcache makes PHP several times faster.', 'Ask your host to enable it.');
            }
        } else {
            $items[] = $this->item('recommended', 'PHP OPcache is not installed', 'OPcache makes PHP several times faster.', 'Ask your host to enable it.');
        }
        if (! is_file(base_path('bootstrap/cache/routes-v7.php')) && ! glob(base_path('bootstrap/cache/routes*.php'))) {
            $items[] = $this->item('info', 'Routes are not cached', 'php artisan route:cache speeds up every request a little (run it again after updates).');
        }

        foreach ($pages as $p) {
            if (($p['status'] ?? 200) >= 400) {
                continue;
            }
            if ($p['ms'] > 1500) {
                $items[] = $this->item('critical', "{$p['path']} took {$p['ms']} ms to load", 'Aim for under 800 ms for the HTML.', 'Turn on caching (System Status → object cache, OPcache), and check slow extensions.');
            } elseif ($p['ms'] > 800) {
                $items[] = $this->item('recommended', "{$p['path']} took {$p['ms']} ms to load", 'Aim for under 800 ms for the HTML.');
            }
            if ($p['kb'] > 250) {
                $items[] = $this->item('recommended', "{$p['path']}: the HTML is {$p['kb']} KB", 'Large pages load slowly on phones.');
            }
            if ($p['asset_kb'] > 1200) {
                $items[] = $this->item('recommended', "{$p['path']} loads {$p['asset_kb']} KB of CSS and JavaScript", "{$p['scripts']} scripts and {$p['styles']} stylesheets. Check which extensions add them.");
            }
            if ($p['images'] > 3 && $p['lazy'] === 0) {
                $items[] = $this->item('recommended', "{$p['path']}: none of {$p['images']} images load lazily", 'loading="lazy" on images below the fold saves bandwidth. (This comes from the template.)');
            }
            if ($p['encoding'] === '' && $p['kb'] > 20) {
                $items[] = $this->item('recommended', "{$p['path']} is sent without compression", 'Gzip or Brotli makes pages 70–80% smaller.', 'Turn on compression in the web server (or ask your host).');
                break;
            }
        }
        if ($pages && ! array_filter($items, fn ($i) => str_contains($i['title'], '/'))) {
            $avg = (int) round(array_sum(array_column($pages, 'ms')) / max(1, count($pages)));
            $items[] = $this->item('good', count($pages).' pages load quickly (average '.$avg.' ms)', '');
        }

        try {
            $big = Media::query()->where('mime_type', 'like', 'image/%')->where('size', '>', 500 * 1024)->count();
            if ($big) {
                $items[] = $this->item('recommended', "{$big} images in the Media Library are larger than 500 KB", 'Big images slow pages down.', 'Resize them before uploading, or use an image-optimising extension.', url('/admin/media'));
            }
        } catch (Throwable) {
        }

        return $items;
    }

    protected function checkTemplate(array $pages, array $files): array
    {
        $items = [];
        $templates = app(TemplateManager::class);
        $active = $templates->active();
        if (! $active) {
            return [$this->item('critical', 'The active template is missing', 'The site uses the built-in fallback.', 'Activate a template in Design and Branding → Templates.', url('/admin/templates'))];
        }
        $items[] = $this->item('info', "Active template: {$active['name']} {$active['version']}", $active['parent'] ? "A child of {$active['parent']}." : '');
        if ($err = Setting::get('template_error')) {
            $items[] = $this->item('critical', 'The template reported an error', self::plain((string) $err), null, url('/admin/templates'));
        }
        $bundle = $active['dir'].'/'.($active['script'] ?? 'dist/template.js');
        if (is_dir($active['dir'].'/src') && ! is_file($bundle)) {
            $items[] = $this->item('critical', 'The template is not built', 'dist/template.js is missing, so the site uses a basic fallback.', 'Run npm run build:templates -- '.$active['slug'].', or ask BoholwebAI to build it.');
        } elseif (is_file($bundle) && filesize($bundle) > 400 * 1024) {
            $items[] = $this->item('recommended', 'The template’s JavaScript is '.(int) (filesize($bundle) / 1024).' KB', 'Large bundles slow the first page load.');
        }
        foreach ($templates->requirementProblems($active['slug']) as $p) {
            $items[] = $this->item('critical', $p['message'], '');
        }
        $locations = [];
        foreach ($templates->stack() as $t) {
            $locations += (array) ($t['menus'] ?? []);
        }
        $assigned = (array) Setting::get('nav_menu_locations', []);
        foreach ($locations as $loc => $label) {
            if (empty($assigned[$loc])) {
                $items[] = $this->item('recommended', "No menu in “{$label}”", 'The template has a menu location with nothing in it.', 'Design and Branding → Navigation.', url('/admin/menus'));
            }
        }
        $regions = [];
        foreach ($templates->stack() as $t) {
            $regions += (array) ($t['regions'] ?? []);
        }
        $widgets = (array) (((array) Setting::get('widgets', []))['areas'] ?? []);
        $empty = array_filter(array_keys($regions), fn ($r) => empty($widgets[$r]));
        if ($empty) {
            $items[] = $this->item('info', count($empty).' widget area'.(count($empty) > 1 ? 's are' : ' is').' empty', implode(', ', array_map(fn ($r) => (string) (is_array($regions[$r]) ? ($regions[$r]['label'] ?? $r) : $regions[$r]), $empty)).'.', 'Design and Branding → Content Blocks.', url('/admin/widgets'));
        }
        foreach (app(PackageUpdater::class)->available() as $u) {
            if ($u['type'] === 'template' && $u['slug'] === $active['slug']) {
                $items[] = $this->item('recommended', "{$active['name']} {$u['version']} is available", '', 'Design and Branding → Templates.', url('/admin/templates'));
            }
        }
        if (count($items) === 1) {
            $items[] = $this->item('good', 'The template is built, its menus are assigned and it has no errors', '');
        }

        return $items;
    }

    protected function checkExtensions(array $pages, array $files): array
    {
        $items = [];
        $em = app(ExtensionManager::class);
        foreach ($em->errors() as $key => $error) {
            $items[] = $this->item('critical', ($em->get($key)['name'] ?? $key).' was switched off because of an error', self::plain(is_array($error) ? (string) ($error['message'] ?? '') : (string) $error), 'Update or remove it.', url('/admin/extensions'));
        }
        $noManifest = [];
        foreach ($em->all() as $key => $e) {
            $active = $em->isActive($key);
            foreach ($em->requirementProblems($key, $active ? 'update' : 'activate') as $p) {
                $items[] = $this->item($active ? 'critical' : 'info', $p['message'], $active ? 'It is active but its requirements are not met.' : 'It can’t be activated until this is fixed.', null, url('/admin/extensions'));
            }
            if (! $e['has_manifest'] && $e['is_folder']) {
                $noManifest[] = $e['name'];
            }
        }
        if ($noManifest) {
            $items[] = $this->item('info', count($noManifest).' extension'.(count($noManifest) > 1 ? 's have' : ' has').' no extension.json', implode(', ', $noManifest).' — compatibility and dependencies can only be checked from the file header.');
        }
        $count = count($em->all());
        $activeCount = count($em->activeKeys());
        if ($activeCount > 25) {
            $items[] = $this->item('recommended', "{$activeCount} extensions are active", 'Each one adds work to every page. Remove the ones you don’t need.');
        }
        if (! array_filter($items, fn ($i) => $i['status'] !== 'info')) {
            $items[] = $this->item('good', "{$activeCount} of {$count} extensions active, none with errors or unmet requirements", '');
        }

        return $items;
    }

    /* -------------------------------------------------------------- pieces */

    /** Read title, description, headings, images, assets … from a page's HTML. */
    public function analysePage(array $p): ?array
    {
        $url = (string) ($p['url'] ?? '');
        $html = (string) ($p['html'] ?? '');
        if ($url === '') {
            return null;
        }
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '/');
        $out = ['url' => $url, 'path' => $path, 'status' => (int) ($p['status'] ?? 200), 'ms' => (int) ($p['ms'] ?? 0), 'kb' => (int) round(($p['bytes'] ?? strlen($html)) / 1024),
            'title' => '', 'description' => '', 'h1' => 0, 'images' => 0, 'images_no_alt' => 0, 'lazy' => 0, 'scripts' => 0, 'styles' => 0, 'asset_kb' => 0,
            'lang' => false, 'viewport' => false, 'canonical' => false, 'noindex' => false, 'generator' => '',
            'encoding' => strtolower((string) (($p['headers'] ?? [])['content-encoding'] ?? ''))];
        if ($html === '') {
            return $out;
        }
        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.mb_substr($html, 0, 2_000_000), LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $x = new DOMXPath($dom);
        $meta = function (string $q) use ($x): string {
            $n = $x->query($q)->item(0);

            return $n ? trim((string) $n->getAttribute('content')) : '';
        };
        $out['title'] = trim((string) ($x->query('//title')->item(0)?->textContent ?? ''));
        $out['description'] = $meta('//meta[translate(@name,"DESCRIPTION","description")="description"]');
        $out['generator'] = $meta('//meta[@name="generator"]');
        $out['noindex'] = str_contains(strtolower($meta('//meta[@name="robots"]')), 'noindex');
        $out['viewport'] = $meta('//meta[@name="viewport"]') !== '';
        $out['canonical'] = (bool) $x->query('//link[@rel="canonical"]')->length;
        $out['lang'] = trim((string) ($x->query('//html')->item(0)?->getAttribute('lang') ?? '')) !== '';
        $out['h1'] = $x->query('//h1')->length;
        foreach ($x->query('//img') as $img) {
            $out['images']++;
            if (! $img->hasAttribute('alt')) {
                $out['images_no_alt']++;
            }
            if (strtolower($img->getAttribute('loading')) === 'lazy') {
                $out['lazy']++;
            }
        }
        $assets = [];
        foreach ($x->query('//script[@src]') as $s) {
            $out['scripts']++;
            $assets[] = $s->getAttribute('src');
        }
        foreach ($x->query('//link[@rel="stylesheet"]') as $l) {
            $out['styles']++;
            $assets[] = $l->getAttribute('href');
        }
        $bytes = 0;
        foreach ($assets as $src) {
            $bytes += $this->localAssetBytes($src);
        }
        $out['asset_kb'] = (int) round($bytes / 1024);

        return $out;
    }

    protected function localAssetBytes(string $src): int
    {
        $home = (string) url('/');
        if (str_starts_with($src, $home)) {
            $src = substr($src, strlen(rtrim($home, '/')));
        }
        if (! str_starts_with($src, '/') || str_starts_with($src, '//')) {
            return 0;
        }
        $path = (string) parse_url($src, PHP_URL_PATH);
        if (str_contains($path, '..')) {
            return 0;
        }
        foreach ([public_path($path), base_path(ltrim($path, '/'))] as $file) {
            if (is_file($file)) {
                return (int) filesize($file);
            }
        }

        return 0;
    }

    /** When no browser is involved (MCP, scheduled runs): fetch the targets from the server. */
    protected function fetchFromServer(): array
    {
        $pages = [];
        $files = [];
        $t = $this->targets();
        foreach ($t['pages'] as $url) {
            try {
                $start = microtime(true);
                $r = \Illuminate\Support\Facades\Http::timeout(15)->withHeaders(['Accept-Encoding' => 'gzip, br', 'User-Agent' => 'BoholwebCMS Site Audit'])->get($url);
                $pages[] = ['url' => $url, 'html' => (string) $r->body(), 'status' => $r->status(), 'ms' => (int) ((microtime(true) - $start) * 1000),
                    'bytes' => strlen((string) $r->body()), 'headers' => ['content-encoding' => (string) $r->header('Content-Encoding')]];
            } catch (Throwable) {
                break; // loopback blocked: skip the live checks
            }
        }
        foreach ($t['files'] as $url) {
            try {
                $files[$url] = \Illuminate\Support\Facades\Http::timeout(8)->get($url)->status();
            } catch (Throwable) {
            }
        }

        return [$pages, $files];
    }

    protected function healthResults(): array
    {
        static $results = null;
        if ($results === null) {
            try {
                $results = app(SystemStatus::class)->runDirect();
            } catch (Throwable) {
                $results = [];
            }
        }

        return $results;
    }

    protected function serverInfo(): array
    {
        try {
            $out = [];
            foreach (app(SystemStatus::class)->info() as $id => $section) {
                $fields = [];
                foreach ((array) ($section['fields'] ?? []) as $k => $f) {
                    $value = is_array($f) ? ($f['value'] ?? '') : $f;
                    $fields[] = ['label' => (string) (is_array($f) ? ($f['label'] ?? $k) : $k), 'value' => is_scalar($value) ? (string) $value : json_encode($value)];
                }
                $out[] = ['id' => (string) $id, 'label' => (string) ($section['label'] ?? $id), 'fields' => $fields];
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    protected function extensionTable(): array
    {
        $em = app(ExtensionManager::class);
        $updates = [];
        foreach (app(PackageUpdater::class)->available() as $u) {
            if ($u['type'] === 'extension') {
                $updates[$u['slug']] = $u['version'];
            }
        }
        $out = [];
        foreach ($em->all() as $key => $e) {
            $out[] = ['name' => $e['name'], 'slug' => $e['slug'], 'version' => $e['version'], 'active' => $em->isActive($key), 'update' => $updates[$e['slug']] ?? null,
                'cms' => $e['cms_range'] ?? '', 'requires' => array_keys($e['dependencies'] ?? []),
                'problems' => array_column($em->requirementProblems($key, $em->isActive($key) ? 'update' : 'activate'), 'message')];
        }

        return $out;
    }

    protected function item(string $status, string $title, string $detail = '', ?string $fix = null, ?string $url = null): array
    {
        return array_filter(['status' => $status, 'title' => $title, 'detail' => $detail, 'fix' => $fix, 'url' => $url], fn ($v) => $v !== null);
    }

    /**
     * Sections and items can come from any extension: fill in what is missing, so one of them can't stop the audit.
     * A section's name may be given as `title` or `label`.
     */
    public static function normaliseSections(array $sections): array
    {
        $out = [];
        foreach ($sections as $id => $s) {
            if (! is_array($s)) {
                continue;
            }
            $title = trim((string) ($s['title'] ?? '')) ?: trim((string) ($s['label'] ?? '')) ?: ucfirst(str_replace(['-', '_'], ' ', (string) $id));
            $items = [];
            foreach (is_array($s['items'] ?? null) ? $s['items'] : [] as $i) {
                if (is_array($i)) {
                    $items[] = [
                        'status' => (string) ($i['status'] ?? 'info'),
                        'title' => (string) ($i['title'] ?? $i['label'] ?? ''),
                        'detail' => (string) ($i['detail'] ?? ''),
                    ] + $i;
                }
            }
            $out[$id] = ['id' => (string) ($s['id'] ?? $id), 'title' => $title, 'items' => $items] + $s;
        }

        return $out;
    }

    /** critical −20, recommended −6 (null when a section has nothing to score). */
    public static function score(array $items): array
    {
        $c = ['critical' => 0, 'recommended' => 0, 'good' => 0, 'info' => 0];
        foreach ($items as $i) {
            $c[$i['status']] = ($c[$i['status']] ?? 0) + 1;
        }
        $scored = $c['critical'] + $c['recommended'] + $c['good'];

        return $c + ['score' => $scored ? max(0, 100 - 20 * $c['critical'] - 6 * $c['recommended']) : null];
    }

    /** System Status normalises badges to ['label' => 'Security', …]. */
    protected static function badge(array $r): string
    {
        $b = $r['badge'] ?? 'general';

        return strtolower(is_array($b) ? (string) ($b['label'] ?? '') : (string) $b);
    }

    protected static function rank(string $status): int
    {
        return ['critical' => 0, 'recommended' => 1, 'info' => 2, 'good' => 3][$status] ?? 4;
    }

    protected static function plain(string $html): string
    {
        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace(['<li>', '</p>'], [' • ', ' '], $html)), ENT_QUOTES)));
    }
}
