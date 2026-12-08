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
use App\Cms\Scheduler\ActionScheduler;
use App\Cms\Updates\PackageUpdater;
use App\Cms\Updates\UpdateManager;
use App\Models\Entry;
use App\Models\Media;
use App\Models\User;
use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tools → System Status: a Status tab (tests that are
 * "good", "recommended" or "critical") and an Info tab (everything about the
 * site and server, copyable for support).
 *
 * A test result:
 *   ['id' => 'php_version', 'label' => 'Your site is running a current version of PHP',
 *    'status' => 'good|recommended|critical', 'badge' => ['label' => 'Performance', 'color' => 'blue'],
 *    'description' => 'HTML', 'actions' => [['label' => 'Learn more', 'url' => '…']]]
 *
 * Add tests:
 *   Hook::modify('system_status:tests', function ($tests) {
 *       $tests['direct']['my_check'] = ['label' => 'My check', 'test' => fn () => [...result...]];
 *       $tests['async']['my_remote'] = ['label' => 'Remote API', 'test' => fn () => [...]];  // run by the browser after the page loads
 *       return $tests;
 *   });
 * Add Info sections: Hook::modify('system_status:info', fn ($info) => $info + ['My extension' => ['fields' => [...]]]).
 */
class SystemStatus
{
    public const BADGES = [
        'security' => ['label' => 'Security', 'color' => 'blue'],
        'performance' => ['label' => 'Performance', 'color' => 'blue'],
        'general' => ['label' => 'General', 'color' => 'blue'],
    ];

    /** @return array{direct: array<string,array>, async: array<string,array>} */
    public function tests(): array
    {
        $tests = [
            'direct' => [
                'php_version' => ['label' => 'PHP version', 'test' => [$this, 'testPhpVersion']],
                'php_security' => ['label' => 'PHP security fixes', 'test' => [$this, 'testPhpSecurity']],
                'framework_security' => ['label' => 'Laravel security fixes', 'test' => [$this, 'testFrameworkSecurity']],
                'php_extensions' => ['label' => 'PHP extensions', 'test' => [$this, 'testPhpExtensions']],
                'cms_version' => ['label' => 'BoholwebCMS version', 'test' => [$this, 'testCmsVersion']],
                'package_updates' => ['label' => 'Extension and template updates', 'test' => [$this, 'testPackageUpdates']],
                'inactive_extensions' => ['label' => 'Inactive extensions', 'test' => [$this, 'testInactiveExtensions']],
                'inactive_templates' => ['label' => 'Inactive templates', 'test' => [$this, 'testInactiveTemplates']],
                'default_template' => ['label' => 'Default template', 'test' => [$this, 'testDefaultTemplate']],
                'graphql' => ['label' => 'GraphQL API', 'test' => [$this, 'testGraphQL']],
                'debug_mode' => ['label' => 'Debug mode', 'test' => [$this, 'testDebugMode']],
                'app_key' => ['label' => 'Application key', 'test' => [$this, 'testAppKey']],
                'https' => ['label' => 'HTTPS', 'test' => [$this, 'testHttps']],
                'file_editing' => ['label' => 'File editors', 'test' => [$this, 'testFileEditing']],
                'writable' => ['label' => 'Writable folders', 'test' => [$this, 'testWritable']],
                'storage_link' => ['label' => 'Public storage link', 'test' => [$this, 'testStorageLink']],
                'media_address' => ['label' => 'Site address', 'test' => [$this, 'testMediaAddress']],
                'scheduled_events' => ['label' => 'Scheduled events', 'test' => [$this, 'testScheduledEvents']],
                'past_due_actions' => ['label' => 'Past-due scheduled tasks', 'test' => [$this, 'testPastDueActions']],
                'object_cache' => ['label' => 'Persistent object cache', 'test' => [$this, 'testObjectCache']],
                'config_cache' => ['label' => 'Configuration cache', 'test' => [$this, 'testConfigCache']],
                'mail' => ['label' => 'Email sending', 'test' => [$this, 'testMail']],
                'upload_limits' => ['label' => 'Upload size', 'test' => [$this, 'testUploadLimits']],
                'search_engines' => ['label' => 'Search engine visibility', 'test' => [$this, 'testSearchEngines']],
                'timezone' => ['label' => 'Timezone', 'test' => [$this, 'testTimezone']],
                'disk_space' => ['label' => 'Disk space', 'test' => [$this, 'testDiskSpace']],
            ],
            'async' => [
                'update_server' => ['label' => 'Communication with boholwebcms.com', 'test' => [$this, 'testUpdateServer']],
            ],
        ];

        return (array) Hook::process('system_status:tests', $tests);
    }

    /** Run every direct test. */
    public function runDirect(): array
    {
        $results = [];
        foreach ($this->tests()['direct'] as $id => $test) {
            $results[] = $this->runTest($id, $test);
        }

        return $results;
    }

    public function runAsync(string $id): ?array
    {
        $test = $this->tests()['async'][$id] ?? null;

        return $test ? $this->runTest($id, $test) : null;
    }

    /** Counts for the dashboard card (cached for an hour). */
    public function summary(bool $fresh = false): array
    {
        $compute = function () {
            $counts = ['good' => 0, 'recommended' => 0, 'critical' => 0];
            foreach ($this->runDirect() as $r) {
                $counts[$r['status']]++;
            }

            return $counts + ['checked_at' => time()];
        };
        if ($fresh) {
            Cache::put('cms_system_status', $value = $compute(), 3600);

            return $value;
        }

        return Cache::remember('cms_system_status', 3600, $compute);
    }

    protected function runTest(string $id, array $test): array
    {
        try {
            $result = is_callable($test['test'] ?? null) ? (array) call_user_func($test['test']) : [];
        } catch (Throwable $e) {
            report($e);
            $result = ['status' => 'recommended', 'label' => ($test['label'] ?? $id).' could not be checked', 'description' => e($e->getMessage())];
        }

        return $this->normalize($id, $result + ['label' => $test['label'] ?? $id]);
    }

    protected function normalize(string $id, array $r): array
    {
        if (array_key_exists('ok', $r) && ! isset($r['status'])) {
            $r['status'] = $r['ok'] ? 'good' : (($r['severity'] ?? '') === 'critical' ? 'critical' : 'recommended');
            $r['description'] = e((string) ($r['detail'] ?? ''));
        }
        $status = in_array($r['status'] ?? '', ['good', 'recommended', 'critical'], true) ? $r['status'] : 'recommended';
        $badge = $r['badge'] ?? 'general';

        return [
            'id' => $r['id'] ?? $id,
            'label' => (string) ($r['label'] ?? $id),
            'status' => $status,
            'badge' => is_array($badge) ? $badge : (self::BADGES[$badge] ?? ['label' => ucfirst((string) $badge), 'color' => 'blue']),
            'description' => (string) ($r['description'] ?? ''),
            'actions' => array_values(array_filter((array) ($r['actions'] ?? []), fn ($a) => is_array($a) && isset($a['label'], $a['url']))),
        ];
    }

    protected function result(string $status, string $label, string $description, string $badge = 'general', array $actions = []): array
    {
        return compact('status', 'label', 'description', 'badge', 'actions');
    }

    /* -------------------------------------------------------------- tests */

    public function testPhpVersion(): array
    {
        $v = PHP_VERSION;
        if (version_compare($v, '8.2', '<')) {
            return $this->result('critical', 'Your site is running an outdated version of PHP', "PHP {$v} is not supported. BoholwebCMS needs PHP 8.2 or newer.", 'performance');
        }
        if (version_compare($v, '8.3', '<')) {
            return $this->result('recommended', 'Your site is running an older version of PHP', "PHP {$v} works, but newer versions are faster and get security fixes for longer. Ask your host about PHP 8.3 or 8.4.", 'performance');
        }

        return $this->result('good', 'Your site is running a current version of PHP ('.$v.')', 'PHP is the programming language BoholwebCMS is built on. Newer versions are faster and more secure.', 'performance');
    }

    /** Known PHP security problems for this version (App\Cms\Security\Advisories), and the server settings that reduce the risk. */
    public function testPhpSecurity(): array
    {
        $v = PHP_VERSION;
        $advisories = \App\Cms\Security\Advisories::affecting('php', $v);
        $tips = \App\Cms\Security\Advisories::phpHardening();
        $tipList = $tips ? '<p>Until PHP is updated, these server settings make an attack harder:</p><ul>'.implode('', array_map(fn ($t) => '<li>'.$t.'</li>', $tips)).'</ul>' : '';
        if ($advisories) {
            $items = implode('', array_map(fn ($a) => '<li><strong>'.e($a['title']).'</strong> ('.e(implode(', ', $a['cves'])).') — fixed in PHP '.e(\App\Cms\Security\Advisories::fixFor($a, $v)).'. '.e($a['summary']).' <a href="'.e($a['url']).'" target="_blank" rel="noopener">Details</a></li>', $advisories));

            return $this->result('critical', 'PHP '.$v.' has known security holes — update PHP now',
                '<p>Your server runs PHP '.e($v).' ('.e(PHP_SAPI).'), which has these known problems:</p><ul>'.$items.'</ul>'
                .'<p>Update PHP to the fixed version (or newer) — in CloudPanel: <em>Sites → your site → Settings → PHP version</em> after the server’s PHP packages are updated; on shared hosting, ask your host. Restart PHP afterwards.</p>'.$tipList, 'security');
        }
        if ($tips) {
            return $this->result('recommended', 'PHP '.$v.' has the October 2026 security fixes; some settings can be tighter',
                '<p>No known security holes in PHP '.e($v).'. These settings still lower the risk from future bugs of the same kind:</p><ul>'.implode('', array_map(fn ($t) => '<li>'.$t.'</li>', $tips)).'</ul>', 'security');
        }

        return $this->result('good', 'PHP '.$v.' has all known security fixes', 'No known security holes in this PHP version, and its settings are hardened.', 'security');
    }

    public function testFrameworkSecurity(): array
    {
        $v = class_exists(\Illuminate\Foundation\Application::class) ? \Illuminate\Foundation\Application::VERSION : '';
        $advisories = $v !== '' ? \App\Cms\Security\Advisories::affecting('laravel', $v) : [];
        if (! $advisories) {
            return $this->result('good', 'Laravel '.($v ?: '').' has all known security fixes', 'BoholwebCMS runs on the Laravel framework (in the vendor folder). This version has no known security holes.', 'security');
        }
        $tokenGuard = collect((array) config('auth.guards', []))->contains(fn ($g) => ($g['driver'] ?? '') === 'token');
        $items = implode('', array_map(fn ($a) => '<li><strong>'.e($a['title']).'</strong> ('.e(implode(', ', $a['cves'])).') — fixed in Laravel '.e(\App\Cms\Security\Advisories::fixFor($a, $v)).'. '.e($a['summary']).'</li>', $advisories));

        return $this->result($tokenGuard ? 'critical' : 'recommended', 'Update the Laravel framework (vendor folder) — '.$v.' has known security holes',
            '<ul>'.$items.'</ul>'.($tokenGuard ? '<p><strong>A guard on this site uses the “token” driver, which is the part that can be bypassed.</strong></p>' : '<p>BoholwebCMS itself doesn’t use the affected features, so this is lower risk — but extensions might.</p>')
            .'<p>On the server, in the site folder: <code>composer update laravel/framework --with-dependencies</code>, then <code>php artisan optimize:clear</code>.</p>', 'security');
    }

    public function testPhpExtensions(): array
    {
        $required = ['pdo', 'mbstring', 'openssl', 'json', 'fileinfo', 'ctype', 'tokenizer', 'xml'];
        $recommended = ['zip' => 'installing extensions, templates and updates', 'gd' => 'image sizes', 'sodium' => 'verifying signed updates', 'intl' => 'translations and number formats', 'curl' => 'downloads', 'xmlreader' => 'the WordPress importer'];
        $missing = array_values(array_filter($required, fn ($ext) => ! extension_loaded($ext)));
        if ($missing) {
            return $this->result('critical', 'One or more required PHP modules are missing', 'Missing: <code>'.e(implode(', ', $missing)).'</code>. Ask your host to enable them.', 'performance');
        }
        $missingOptional = array_filter($recommended, fn ($why, $ext) => ! extension_loaded($ext), ARRAY_FILTER_USE_BOTH);
        if ($missingOptional) {
            $list = implode('', array_map(fn ($ext, $why) => '<li><code>'.e($ext).'</code> — '.e($why).'</li>', array_keys($missingOptional), $missingOptional));

            return $this->result('recommended', 'One or more recommended modules are missing', "<p>These PHP modules aren't required, but some features need them:</p><ul>{$list}</ul>", 'performance');
        }

        return $this->result('good', 'All required and recommended PHP extensions are present', 'BoholwebCMS has every PHP module it uses.', 'performance');
    }

    public function testCmsVersion(): array
    {
        $updates = app(UpdateManager::class);
        $available = $updates->available();
        if ($available) {
            return $this->result('critical', 'BoholwebCMS has an update waiting', 'Version '.e($available['version']).' is ready to install. Updates bring security fixes — keep your site up to date.', 'security', [['label' => 'Update now', 'url' => url('/admin/updates')]]);
        }

        return $this->result('good', 'BoholwebCMS is on the latest version', 'You are running '.e(Site::version()).'.', 'security');
    }

    public function testPackageUpdates(): array
    {
        $available = app(PackageUpdater::class)->available();
        if ($available) {
            $ext = count(array_filter($available, fn ($u) => $u['type'] === 'extension'));
            $tpl = count($available) - $ext;
            $what = implode(' and ', array_filter([$ext ? "{$ext} extension".($ext > 1 ? 's' : '') : null, $tpl ? "{$tpl} template".($tpl > 1 ? 's' : '') : null]));

            return $this->result('critical', 'You have '.($ext ? 'extensions' : 'templates').' waiting to be updated', "Your site has {$what} waiting to be updated. Updates often fix security problems.", 'security', [['label' => 'Update now', 'url' => url('/admin/updates')]]);
        }

        return $this->result('good', 'Your extensions and templates are all up to date', 'Extensions and templates are updated from Dashboard → System Updates when their authors publish new versions.', 'security');
    }

    public function testInactiveExtensions(): array
    {
        $extensions = app(ExtensionManager::class);
        $inactive = array_filter(array_keys($extensions->all()), fn ($k) => ! $extensions->isActive($k));
        if ($inactive) {
            return $this->result('recommended', 'Delete extensions you don’t use', 'Your site has '.count($inactive).' inactive extension'.(count($inactive) > 1 ? 's' : '').'. Inactive code can still be a target for attackers; delete what you don’t use.', 'security', [['label' => 'Manage extensions', 'url' => url('/admin/extensions?status=inactive')]]);
        }

        return $this->result('good', 'Your site has no inactive extensions', 'Every installed extension is in use.', 'security');
    }

    public function testInactiveTemplates(): array
    {
        $templates = app(TemplateManager::class);
        $keep = array_merge(array_column($templates->stack(), 'slug'), [(string) config('cms.default_template', 'aurora')]);
        $inactive = array_diff(array_keys($templates->all()), $keep);
        if (count($inactive) > 1) {
            return $this->result('recommended', 'Delete templates you don’t use', 'Your site has '.count($inactive).' inactive templates. Keep the default template as a fallback and delete the rest you don’t use.', 'security', [['label' => 'Manage templates', 'url' => url('/admin/templates')]]);
        }

        return $this->result('good', 'Your site has no unused templates', 'Only the templates you use (and the default fallback) are installed.', 'security');
    }

    public function testDefaultTemplate(): array
    {
        $default = (string) config('cms.default_template', 'aurora');
        if (! app(TemplateManager::class)->get($default)) {
            return $this->result('recommended', 'Have a default template available', 'The default template (<code>'.e($default).'</code>) is not installed. If your active template breaks, the site uses it as a fallback.', 'security');
        }

        return $this->result('good', 'Your site has a default template', 'If your template ever breaks, <code>'.e($default).'</code> is used instead.', 'security');
    }

    public function testGraphQL(): array
    {
        $settings = [['label' => 'Configuration → API', 'url' => url('/admin/settings/api')]];
        if (! \App\Cms\GraphQL\GraphQLServer::switchedOn()) {
            return $this->result('good', 'The GraphQL API is off', 'GraphQL is optional; the REST API at <code>/api/v1</code> is always available. Turn GraphQL on in Configuration → API if an app or headless front end needs it.', 'general', $settings);
        }
        if (! \App\Cms\GraphQL\GraphQLServer::available()) {
            return $this->result('critical', 'GraphQL is enabled but its library is missing', 'Requests to <code>/graphql</code> fail. Run <code>composer install</code> (or <code>composer require webonyx/graphql-php</code>) in the site folder.', 'general', $settings);
        }
        if (config('app.debug') && ! app()->environment('local')) {
            return $this->result('recommended', 'GraphQL shows error details', 'APP_DEBUG is on, so GraphQL errors include internal messages. Turn debug mode off on a live site.', 'security', $settings);
        }

        return $this->result('good', 'The GraphQL API is on', 'Apps can send queries to <code>'.e(url('/graphql')).'</code> with the same accounts, API keys and permissions as the REST API.', 'general', $settings);
    }

    public function testDebugMode(): array
    {
        if (config('app.debug') && ! app()->environment('local')) {
            return $this->result('critical', 'Your site is set to show error details to visitors', 'APP_DEBUG is on. Error pages can reveal passwords and file paths — set <code>APP_DEBUG=false</code> in .env on a live site.', 'security');
        }

        return $this->result('good', 'Your site is not set to show error details', 'Error details are hidden from visitors.', 'security');
    }

    public function testAppKey(): array
    {
        if (! config('app.key')) {
            return $this->result('critical', 'The application key is missing', 'Sessions and encryption need APP_KEY. Run <code>php artisan key:generate</code>.', 'security');
        }

        return $this->result('good', 'The application key is set', 'Cookies and encrypted values are protected.', 'security');
    }

    public function testHttps(): array
    {
        $url = url('/');
        if (! str_starts_with($url, 'https://') && ! app()->environment('local')) {
            return $this->result('recommended', 'The site isn’t served over HTTPS', 'Visitors (and you, when logging in) send data unencrypted. Get a free certificate from your host (Let’s Encrypt) and set APP_URL to https://.', 'security');
        }

        return $this->result('good', 'The site is served over HTTPS', 'Data between your site and its visitors is encrypted.', 'security');
    }

    public function testFileEditing(): array
    {
        if (! config('cms.disallow_file_edit') && ! app()->environment('local')) {
            return $this->result('recommended', 'The file editors are enabled', 'Anyone who gets into an administrator account can change code from the admin. Add <code>CMS_DISALLOW_FILE_EDIT=true</code> to .env when you don’t need them.', 'security');
        }

        return $this->result('good', 'The file editors are disabled or this is a local site', 'Code can’t be changed from the admin.', 'security');
    }

    public function testWritable(): array
    {
        $paths = ['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache'), 'extensions' => (string) config('cms.extensions_path'), 'templates' => (string) config('cms.templates_path')];
        $bad = array_keys(array_filter($paths, fn ($p) => $p === '' || ! is_writable($p)));
        if (array_intersect($bad, ['storage', 'bootstrap/cache'])) {
            return $this->result('critical', 'Some required folders are not writable', 'The web server must be able to write to: <code>'.e(implode(', ', $bad)).'</code>.', 'general');
        }
        if ($bad) {
            return $this->result('recommended', 'Some content folders are not writable', 'Installing and updating needs write access to: <code>'.e(implode(', ', $bad)).'</code>.', 'general');
        }

        return $this->result('good', 'All folders are writable', 'Uploads, caches, updates and installs can write their files.', 'general');
    }

    public function testStorageLink(): array
    {
        if (\App\Cms\Support\MediaAddress::repairLink(true)) {
            return $this->result('good', 'Uploaded media is publicly reachable', 'public/storage links to the media folder.', 'general');
        }
        $why = file_exists(public_path('storage')) || is_link(public_path('storage'))
            ? 'public/storage exists but doesn’t lead to storage/app/public (often a link copied from another computer, or a plain folder). Delete it and run <code>php artisan storage:link</code>.'
            : 'public/storage is missing. Run <code>php artisan storage:link</code> (on Windows, in a terminal opened as Administrator).';

        return $this->result('recommended', 'Media is served by PHP instead of the web server', 'Uploads still show — BoholwebCMS sends them itself — but more slowly. '.$why, 'performance');
    }

    public function testMediaAddress(): array
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $current = rtrim(request()->getSchemeAndHttpHost().request()->getBaseUrl(), '/');
        if ($appUrl === '' || strcasecmp($appUrl, $current) === 0) {
            return $this->result('good', 'The site address matches APP_URL', 'Links in emails, feeds, sitemaps and media use this address.', 'general');
        }

        return $this->result('recommended', 'APP_URL doesn’t match the address you are using', 'You are on <code>'.e($current).'</code> but APP_URL in .env is <code>'.e($appUrl).'</code>. Emails, feeds, sitemaps and (on a live site) media links use APP_URL. Set <code>APP_URL='.e($current).'</code> in .env, then clear the cache.', 'general');
    }

    public function testScheduledEvents(): array
    {
        $scheduler = app(ActionScheduler::class);
        if ($scheduler->cronActive()) {
            return $this->result('good', 'Scheduled tasks run on time', 'The server cron job runs every minute (scheduled entries, update checks and scheduled tasks).', 'performance');
        }
        $last = (int) Setting::get(ActionScheduler::HEARTBEAT_OPTION, 0);

        return $this->result('recommended', 'Some scheduled tasks are overdue', ($last ? 'The cron job last ran '.e(\Illuminate\Support\Carbon::createFromTimestamp($last)->diffForHumans()).'. ' : 'No cron job has run yet. ')
            .'Scheduled entries and actions currently run only when someone visits the site. Add this to your server’s crontab (in CloudPanel: Site → Cron Jobs):<br><code>* * * * * cd '.e(base_path()).' &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code>', 'performance');
    }

    public function testPastDueActions(): array
    {
        $count = app(ActionScheduler::class)->pastDueCount();
        if ($count > 0) {
            return $this->result('recommended', 'Some scheduled tasks are past due', "{$count} scheduled action".($count > 1 ? 's are' : ' is').' more than 10 minutes late. Check that the cron job is running.', 'performance', [['label' => 'View past-due actions', 'url' => url('/admin/tools/scheduled-tasks?status=past-due')]]);
        }

        return $this->result('good', 'Scheduled actions are on time', 'No scheduled tasks are waiting past their time.', 'performance');
    }

    public function testObjectCache(): array
    {
        $store = (string) config('cache.default');
        if (in_array($store, ['redis', 'memcached', 'dynamodb', 'octane'], true)) {
            return $this->result('good', 'A persistent object cache is being used', 'Cache store: <code>'.e($store).'</code>.', 'performance');
        }

        return $this->result('recommended', 'You should use a persistent object cache', 'Your site uses the <code>'.e($store).'</code> cache. Redis or Memcached keep options and queries in memory and make the site faster. If your host offers Redis, set <code>CACHE_STORE=redis</code> in .env.', 'performance');
    }

    public function testConfigCache(): array
    {
        if (app()->environment('production') && ! app()->configurationIsCached()) {
            return $this->result('recommended', 'The configuration is not cached', 'On a live site, run <code>php artisan config:cache</code> (and <code>route:cache</code>) after changing .env for faster page loads.', 'performance');
        }

        return $this->result('good', 'The configuration is cached or this is not a production site', 'Nothing to do.', 'performance');
    }

    public function testMail(): array
    {
        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['log', 'array'], true)) {
            return $this->result('recommended', 'Your site can’t send email', 'The mailer is <code>'.e($mailer).'</code>, so password resets and notifications are not delivered. Set up SMTP in Configuration → Email.', 'general', [['label' => 'Email settings', 'url' => url('/admin/settings/email')]]);
        }

        return $this->result('good', 'Your site can send email', 'Mailer: <code>'.e($mailer).'</code>. Use Configuration → Email → “Send test email” to check delivery.', 'general');
    }

    public function testUploadLimits(): array
    {
        $bytes = fn ($v) => (int) $v * match (strtolower(substr(trim((string) $v), -1))) { 'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1 };
        $max = min($bytes(ini_get('upload_max_filesize')), $bytes(ini_get('post_max_size')));
        if ($max > 0 && $max < 8 * 1048576) {
            return $this->result('recommended', 'The upload size limit is small', 'Files up to '.round($max / 1048576, 1).' MB can be uploaded. Raise <code>upload_max_filesize</code> and <code>post_max_size</code> for larger images, videos and imports.', 'performance');
        }

        return $this->result('good', 'Uploads up to '.round($max / 1048576).' MB are allowed', 'upload_max_filesize and post_max_size are large enough for most files.', 'performance');
    }

    public function testSearchEngines(): array
    {
        if (Setting::get('discourage_search_engines')) {
            return $this->result('recommended', 'Your site is hidden from search engines', 'Search engines are asked not to index this site (Configuration → Reading). Turn this off when the site goes live.', 'general', [['label' => 'Reading settings', 'url' => url('/admin/settings/reading')]]);
        }

        return $this->result('good', 'Your site can be found by search engines', 'Search engines may index your site.', 'general');
    }

    public function testTimezone(): array
    {
        $tz = (string) Setting::get('timezone', '');
        if ($tz === '' || ! in_array($tz, timezone_identifiers_list(), true)) {
            return $this->result('recommended', 'Your site’s timezone is not set', 'Set a city in Configuration → General so scheduled entries publish at the right time.', 'general', [['label' => 'General settings', 'url' => url('/admin/settings/general')]]);
        }

        return $this->result('good', 'Your site’s timezone is set ('.$tz.')', 'Dates and scheduled entries use this timezone.', 'general');
    }

    public function testDiskSpace(): array
    {
        $free = @disk_free_space(storage_path());
        if ($free !== false && $free < 500 * 1048576) {
            return $this->result('critical', 'Disk space is running out', 'Only '.round($free / 1048576).' MB are free. Uploads, updates and backups can fail.', 'performance');
        }
        if ($free !== false && $free < 2 * 1073741824) {
            return $this->result('recommended', 'Disk space is getting low', round($free / 1073741824, 1).' GB free. Updates need room for a backup copy.', 'performance');
        }

        return $this->result('good', 'There is enough disk space', $free !== false ? round($free / 1073741824, 1).' GB free.' : 'The free space could not be measured.', 'performance');
    }

    public function testUpdateServer(): array
    {
        $url = (string) config('cms.updates.feed_url');
        try {
            $response = Http::timeout(8)->connectTimeout(5)->head($url);
            if ($response->successful() || $response->status() === 405) {
                return $this->result('good', 'Can communicate with boholwebcms.com', 'Updates can be checked and downloaded.', 'security');
            }

            return $this->result('recommended', 'The update server answered with an error', 'HTTP '.$response->status().' from <code>'.e($url).'</code>.', 'security');
        } catch (Throwable $e) {
            return $this->result('critical', 'Could not reach boholwebcms.com', 'Your server could not connect to the update server: '.e($e->getMessage()).'. Updates won’t work until this is fixed (firewall or DNS).', 'security');
        }
    }

    /* --------------------------------------------------------------- info */

    /**
     * Info tab: section => ['label' => …, 'description' => …, 'fields' => [label => value], 'private' => bool].
     */
    public function info(): array
    {
        $extensions = app(ExtensionManager::class);
        $templates = app(TemplateManager::class);
        $active = $templates->active();
        $db = DB::connection();
        $dbVersion = '—';
        try {
            $dbVersion = (string) $db->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);
        } catch (Throwable) {
        }
        $yes = fn ($v) => $v ? 'Yes' : 'No';
        $list = fn (array $items) => $items ?: ['—' => 'None'];

        $info = [
            'boholwebcms' => [
                'label' => 'BoholwebCMS',
                'fields' => [
                    'Version' => Site::version(),
                    'Site language' => (string) Setting::get('site_language', config('app.locale')),
                    'Home URL' => Site::url(),
                    'Site URL' => url('/'),
                    'Permalink structure' => (string) (Setting::get('url_structure') ?: 'Plain'),
                    'Served over HTTPS' => $yes(str_starts_with(url('/'), 'https://')),
                    'Can anyone register?' => $yes((bool) Setting::get('allow_registration')),
                    'Default role' => (string) Setting::get('new_user_role', 'subscriber'),
                    'Discourage search engines' => $yes((bool) Setting::get('discourage_search_engines')),
                    'User count' => User::count(),
                    'Entries (all types)' => Entry::count(),
                    'Media files' => Media::count(),
                    'Timezone' => (string) Setting::get('timezone', 'UTC'),
                    'Update feed' => (string) config('cms.updates.feed_url'),
                    'Cron job running' => $yes(app(ActionScheduler::class)->cronActive()),
                    'Pending scheduled tasks' => app(ActionScheduler::class)->ready() ? \App\Models\ScheduledAction::where('status', 'pending')->count() : '—',
                ],
            ],
            'directories' => [
                'label' => 'Directories and sizes',
                'description' => 'Sizes are measured when you open this tab.',
                'fields' => [
                    'Installation folder' => base_path(),
                    'Extensions folder' => (string) config('cms.extensions_path'),
                    'Templates folder' => (string) config('cms.templates_path'),
                    'Uploads folder' => \Illuminate\Support\Facades\Storage::disk(config('cms.media.disk', 'public'))->path(''),
                    'Uploads size' => static::folderSize(\Illuminate\Support\Facades\Storage::disk(config('cms.media.disk', 'public'))->path('')),
                    'Extensions size' => static::folderSize((string) config('cms.extensions_path')),
                    'Templates size' => static::folderSize((string) config('cms.templates_path')),
                    'Free disk space' => ($free = @disk_free_space(base_path())) !== false ? static::bytes((int) $free) : '—',
                ],
            ],
            'active_template' => [
                'label' => 'Active template',
                'fields' => $active ? [
                    'Name' => $active['name'].' ('.$active['slug'].')',
                    'Version' => $active['version'] ?: '—',
                    'Author' => $active['author'] ?: '—',
                    'Parent template' => $active['parent'] ?: 'None',
                    'Built' => $yes(is_file($active['dir'].'/'.$active['script'])),
                    'Template folder' => $active['dir'],
                ] : ['Template' => 'None'],
            ],
            'templates_inactive' => [
                'label' => 'Inactive templates',
                'fields' => $list(collect($templates->all())->reject(fn ($t) => $t['slug'] === ($active['slug'] ?? null))->mapWithKeys(fn ($t) => [$t['name'] => 'Version '.($t['version'] ?: '—').($t['author'] ? ' by '.$t['author'] : '')])->all()),
            ],
            'extensions_active' => [
                'label' => 'Active extensions',
                'fields' => $list(collect($extensions->all())->filter(fn ($e, $k) => $extensions->isActive($k))->mapWithKeys(fn ($e) => [$e['name'] => 'Version '.($e['version'] ?: '—').($e['author'] ? ' by '.$e['author'] : '')])->all()),
            ],
            'extensions_inactive' => [
                'label' => 'Inactive extensions',
                'fields' => $list(collect($extensions->all())->reject(fn ($e, $k) => $extensions->isActive($k))->mapWithKeys(fn ($e) => [$e['name'] => 'Version '.($e['version'] ?: '—').($e['author'] ? ' by '.$e['author'] : '')])->all()),
            ],
            'media' => [
                'label' => 'Media handling',
                'fields' => [
                    'Image library' => function_exists('gd_info') ? 'GD '.(gd_info()['GD Version'] ?? '') : (extension_loaded('imagick') ? 'Imagick' : 'None'),
                    'WebP support' => $yes(function_exists('imagewebp')),
                    'AVIF support' => $yes(function_exists('imageavif')),
                    'Max upload size (PHP)' => (string) ini_get('upload_max_filesize'),
                    'Max request size (PHP)' => (string) ini_get('post_max_size'),
                    'Max upload size (BoholwebCMS)' => static::bytes((int) config('cms.media.max_upload_kb', 20480) * 1024),
                    'Allowed file types' => (string) config('cms.media.allowed_mimes'),
                ],
            ],
            'server' => [
                'label' => 'Server',
                'fields' => [
                    'Server architecture' => php_uname('s').' '.php_uname('r').' '.php_uname('m'),
                    'Web server' => (string) ($_SERVER['SERVER_SOFTWARE'] ?? php_sapi_name()),
                    'PHP version' => PHP_VERSION.' ('.(PHP_INT_SIZE * 8).'bit)',
                    'PHP SAPI' => php_sapi_name(),
                    'PHP max input variables' => (string) ini_get('max_input_vars'),
                    'PHP time limit' => (string) ini_get('max_execution_time'),
                    'PHP memory limit' => (string) ini_get('memory_limit'),
                    'Laravel' => app()->version(),
                    'PHP extensions' => implode(', ', array_map('strtolower', get_loaded_extensions())),
                    'cURL version' => function_exists('curl_version') ? (curl_version()['version'] ?? '—').' '.(curl_version()['ssl_version'] ?? '') : 'Not available',
                    'Is the zip extension available?' => $yes(class_exists(\ZipArchive::class)),
                    'Is sodium available (signed updates)?' => $yes(function_exists('sodium_crypto_sign_verify_detached')),
                ],
            ],
            'database' => [
                'label' => 'Database',
                'fields' => [
                    'Driver' => $db->getDriverName(),
                    'Server version' => $dbVersion,
                    'Database name' => (string) $db->getDatabaseName(),
                    'Table prefix' => (string) $db->getTablePrefix() ?: 'none',
                ],
                'private' => true,
            ],
            'constants' => [
                'label' => 'Environment settings',
                'fields' => [
                    'APP_ENV' => app()->environment(),
                    'APP_DEBUG' => config('app.debug') ? 'true' : 'false',
                    'APP_URL' => (string) config('app.url'),
                    'Cache store' => (string) config('cache.default'),
                    'Session driver' => (string) config('session.driver'),
                    'Queue connection' => (string) config('queue.default'),
                    'Mailer' => (string) config('mail.default'),
                    'Configuration cached' => $yes(app()->configurationIsCached()),
                    'Routes cached' => $yes(app()->routesAreCached()),
                    'CMS_DISALLOW_FILE_EDIT' => config('cms.disallow_file_edit') ? 'true' : 'false',
                    'CMS_DISALLOW_FILE_MODS' => config('cms.disallow_file_mods') ? 'true' : 'false',
                    'Updates enabled' => $yes(app(UpdateManager::class)->enabled()),
                ],
            ],
            'permissions' => [
                'label' => 'Filesystem permissions',
                'description' => 'Folders the web server must be able to write to.',
                'fields' => collect([
                    'Installation folder' => base_path(),
                    'storage' => storage_path(),
                    'bootstrap/cache' => base_path('bootstrap/cache'),
                    'Extensions folder' => (string) config('cms.extensions_path'),
                    'Templates folder' => (string) config('cms.templates_path'),
                    'public/content' => public_path('content'),
                ])->map(fn ($p) => $p !== '' && is_writable($p) ? 'Writable' : 'Not writable')->all(),
            ],
        ];

        return (array) Hook::process('system_status:info', $info);
    }

    public static function folderSize(string $path, int $maxFiles = 50000): string
    {
        if ($path === '' || ! is_dir($path)) {
            return '—';
        }
        $size = 0;
        $n = 0;
        try {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (++$n > $maxFiles) {
                    return 'more than '.static::bytes($size);
                }
                if ($file->isFile() && ! $file->isLink()) {
                    $size += $file->getSize();
                }
            }
        } catch (Throwable) {
            return 'Could not be measured';
        }

        return static::bytes($size);
    }

    public static function bytes(int $bytes): string
    {
        foreach (['GB' => 1073741824, 'MB' => 1048576, 'KB' => 1024] as $unit => $size) {
            if ($bytes >= $size) {
                return round($bytes / $size, 2).' '.$unit;
            }
        }

        return $bytes.' B';
    }
}
