<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Install;

use App\Cms\Extensions\ExtensionManager;
use App\Cms\Support\Permissions;
use App\Cms\Support\Options;
use App\Models\Comment;
use App\Models\Entry;
use App\Models\Option;
use App\Models\Role;
use App\Models\Term;
use App\Models\User;
use App\Sdk\Hook;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Installs BoholwebCMS. Used by the web installer (/install) and by
 * `php artisan cms:install` so both produce exactly the same result.
 */
class Installer
{
    /**
     * Extensions switched on in every new site (2.23.0): the FlexiBuild page builder ships with the core.
     * Change the list with the modifier `install:default_extensions` (array $extensions, array $site).
     */
    public const DEFAULT_EXTENSIONS = ['flexibuild/flexibuild.php'];

    /** Bundled, off by default: lets Claude connect to the site after the owner signs in and approves (2.24.0). */
    public const MCP_EXTENSION = 'boholweb-mcp/boholweb-mcp.php';

    /** @var array<int, array{step:string, ok:bool, detail:?string}> */
    protected array $log = [];

    /** @var callable|null */
    protected $listener = null;

    public function onStep(callable $listener): static
    {
        $this->listener = $listener;

        return $this;
    }

    public function log(): array
    {
        return $this->log;
    }

    /* ---------------------------------------------------------------------
     | Database & environment (web installer)
     * ------------------------------------------------------------------- */

    /**
     * Normalise the database form input.
     */
    public static function normalizeDatabase(array $input): array
    {
        $driver = $input['driver'] ?? 'mysql';
        $db = [
            'driver' => $driver,
            'host' => trim((string) ($input['host'] ?? '')) ?: '127.0.0.1',
            'port' => (string) ((int) ($input['port'] ?? 0) ?: (DatabaseProbe::DRIVERS[$driver]['port'] ?? '')),
            'database' => trim((string) ($input['database'] ?? '')),
            'username' => (string) ($input['username'] ?? ''),
            'password' => (string) ($input['password'] ?? ''),
            'prefix' => trim((string) ($input['prefix'] ?? '')),
        ];

        if ($driver === 'sqlite') {
            $path = $db['database'] ?: 'database/database.sqlite';
            $db['database'] = str_starts_with($path, '/') || preg_match('/^[A-Za-z]:\\\\/', $path) ? $path : base_path($path);
            $db['host'] = $db['port'] = $db['username'] = $db['password'] = '';
        }

        return $db;
    }

    /**
     * Point Laravel's connection at the submitted credentials for this request.
     */
    public function useDatabase(array $db): void
    {
        $driver = $db['driver'];
        $config = array_merge((array) config("database.connections.{$driver}"), array_filter([
            'host' => $db['host'] ?: null,
            'port' => $db['port'] ?: null,
            'database' => $db['database'],
            'username' => $driver === 'sqlite' ? null : $db['username'],
            'password' => $driver === 'sqlite' ? null : $db['password'],
        ], fn ($v) => $v !== null));
        $config['prefix'] = $db['prefix'];
        $config['url'] = null;

        config(["database.connections.{$driver}" => $config, 'database.default' => $driver]);
        DB::purge($driver);
        DB::setDefaultConnection($driver);
    }

    /**
     * Save database + site settings to .env .
     */
    public function writeEnvironment(array $db, array $site): void
    {
        $values = [
            'APP_URL' => rtrim($site['url'], '/'),
            'APP_ENV' => ! empty($site['production']) ? 'production' : 'local',
            'APP_DEBUG' => empty($site['production']),
            'DB_CONNECTION' => $db['driver'],
            'DB_HOST' => $db['driver'] === 'sqlite' ? null : $db['host'],
            'DB_PORT' => $db['driver'] === 'sqlite' ? null : $db['port'],
            'DB_DATABASE' => $db['database'],
            'DB_USERNAME' => $db['driver'] === 'sqlite' ? null : $db['username'],
            'DB_PASSWORD' => $db['driver'] === 'sqlite' ? null : $db['password'],
            'DB_PREFIX' => $db['prefix'],
            'SESSION_SECURE_COOKIE' => str_starts_with(strtolower($site['url']), 'https://'),
            // Second proof that the site is installed, next to the marker file (2.21.1).
            'CMS_INSTALLED_AT' => date('Y-m-d'),
        ];

        $this->step('Saving configuration to .env', function () use ($values) {
            (new EnvEditor(base_path('.env')))->set($values);
        });
    }

    public function prepareDatabase(array $db, bool $create): void
    {
        if ($db['driver'] === 'sqlite') {
            $this->step('Preparing SQLite database file', function () use ($db) {
                File::ensureDirectoryExists(dirname($db['database']));
                if (! is_file($db['database']) && ! touch($db['database'])) {
                    throw new RuntimeException('Could not create '.$db['database']);
                }
            });

            return;
        }

        if ($create) {
            $this->step("Creating database “{$db['database']}”", fn () => app(DatabaseProbe::class)->createDatabase($db));
        }
    }

    /* ---------------------------------------------------------------------
     | Installation (web + CLI)
     * ------------------------------------------------------------------- */

    /**
     * @param  array{title:string, description?:string, url?:string, admin_username:string, owner_email:string, admin_password:string,
     *               timezone?:string, template?:string, discourage_search_engines?:bool, sample_content?:bool, flexibuild?:bool, mcp?:bool, fresh?:bool}  $site
     */
    public function install(array $site): User
    {
        $this->step('Checking the database connection', function () {
            DB::connection()->getPdo();
        });

        $this->step('Creating database tables', function () use ($site) {
            Artisan::call(! empty($site['fresh']) ? 'migrate:fresh' : 'migrate', ['--force' => true]);
        });

        // Anything read before the tables existed must be forgotten.
        app(Options::class)->flush();
        app(Permissions::class)->flush();

        $this->step('Creating user roles', function () {
            foreach (Permissions::DEFAULT_ROLES as $slug => $role) {
                Role::updateOrCreate(['slug' => $slug], ['name' => $role['name'], 'capabilities' => $role['permissions']]);
            }
        });

        $admin = null;
        $this->step('Creating the administrator account', function () use (&$admin, $site) {
            $existing = User::where('email', $site['owner_email'])->where('username', '!=', $site['admin_username'])->exists();
            if ($existing) {
                throw new RuntimeException('Another user already uses '.$site['owner_email'].'.');
            }
            $admin = User::updateOrCreate(['username' => $site['admin_username']], [
                'name' => ucfirst($site['admin_username']),
                'email' => $site['owner_email'],
                'password' => $site['admin_password'],
                'role' => 'administrator',
            ]);
        });

        $this->step('Saving site settings', function () use ($site) {
            $forced = [
                'site_title' => $site['title'],
                'site_tagline' => $site['description'] ?? '',
                'owner_email' => $site['owner_email'],
                'timezone' => $site['timezone'] ?? config('app.timezone', 'UTC'),
                'discourage_search_engines' => (bool) ($site['discourage_search_engines'] ?? false),
                'active_template' => $site['template'] ?? config('cms.default_template'),
            ];
            foreach ($forced as $name => $value) {
                Option::updateOrCreate(['name' => $name], ['value' => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'autoload' => true]);
            }
            foreach (static::defaultOptions() as $name => $value) {
                if (! Option::where('name', $name)->exists()) {
                    Option::create(['name' => $name, 'value' => json_encode($value, JSON_UNESCAPED_SLASHES), 'autoload' => true]);
                }
            }
            app(Options::class)->flush();
        });

        if ($site['sample_content'] ?? true) {
            $this->step('Creating sample content', fn () => $this->sampleContent($admin));
        } else {
            Term::firstOrCreate(['taxonomy' => 'category', 'slug' => 'general'], ['name' => 'General']);
        }

        $this->step('Linking public storage for uploads', function () {
            File::ensureDirectoryExists(storage_path('app/public'));
            // A link copied or unzipped from another machine leads nowhere: replace it (2.20.4).
            if (is_link(public_path('storage')) && ! \App\Cms\Support\MediaAddress::linkWorks()) {
                @unlink(public_path('storage')) || @rmdir(public_path('storage'));
            }
            if (! file_exists(public_path('storage'))) {
                try {
                    Artisan::call('storage:link');
                } catch (\Throwable) {
                }
                if (! file_exists(public_path('storage'))) {
                    // Media still shows: BoholwebCMS serves /storage itself when the link is missing (2.20.4).
                    throw new RuntimeException('Could not create public/storage, so uploads will be sent by PHP (slower). Run `php artisan storage:link` later to fix it.');
                }
            }
        }, critical: false);

        $this->step('Finishing installation', function () {
            File::ensureDirectoryExists(dirname(config('cms.installed_marker')));
            File::put(config('cms.installed_marker'), now()->toIso8601String());
        });

        $defaults = ($site['flexibuild'] ?? true) ? self::DEFAULT_EXTENSIONS : array_values(array_diff(self::DEFAULT_EXTENSIONS, ['flexibuild/flexibuild.php']));
        // Boholweb MCP ships with the core but stays off unless the installer asks for it (2.24.0).
        if (! empty($site['mcp'])) {
            $defaults[] = self::MCP_EXTENSION;
        }
        foreach ((array) Hook::process('install:default_extensions', $defaults, $site) as $key) {
            $this->step('Activating '.$this->extensionName((string) $key), function () use ($key) {
                $extensions = app(ExtensionManager::class);
                if (! $extensions->get((string) $key)) {
                    throw new RuntimeException('The extension folder is missing ('.$key.').');
                }
                $extensions->activate((string) $key);
            }, critical: false);
        }

        Hook::trigger('install:done', $admin, $site);

        return $admin;
    }

    protected function extensionName(string $key): string
    {
        try {
            return (string) (app(ExtensionManager::class)->get($key)['name'] ?? '') ?: $key;
        } catch (\Throwable) {
            return $key;
        }
    }

    public static function defaultOptions(): array
    {
        return [
            'widgets' => \App\Cms\ContentBlocks\ContentBlockManager::defaultState(),
            'site_title' => 'My BoholwebCMS Site',
            'site_tagline' => '',
            'allow_registration' => false,
            'new_user_role' => 'subscriber',
            'site_language' => 'en',
            'timezone' => 'UTC',
            'date_format' => 'F j, Y',
            'time_format' => 'g:i a',
            'week_starts_on' => '1',
            'default_entry_category' => 1,
            'default_entry_status' => 'draft',
            'default_editor_mode' => 'visual',
            'home_shows' => 'entries',
            'home_page' => 0,
            'entries_page' => 0,
            'entries_per_page' => 10,
            'excerpt_on_archives' => 'excerpt',
            'discourage_search_engines' => false,
            'comments_enabled' => true,
            'comments_require_name_email' => true,
            'comments_require_login' => false,
            'comments_threaded' => true,
            'comments_thread_depth' => 5,
            'comments_hold_all' => false,
            'comments_trust_returning' => true,
            'comments_max_links' => 2,
            'avatars_enabled' => true,
            'thumbnail_width' => 150,
            'thumbnail_height' => 150,
            'thumbnail_crop' => true,
            'medium_width' => 300,
            'medium_height' => 300,
            'large_width' => 1024,
            'large_height' => 1024,
            'uploads_by_month' => true,
            'url_structure' => '/{slug}',
            'category_prefix' => '',
            'tag_prefix' => '',
            'active_template' => config('cms.default_template'),
            'active_extensions' => [],
            'privacy_page' => 0,
        ];
    }

    /* ------------------------------------------------------------------ */

    protected function step(string $label, callable $fn, bool $critical = true): void
    {
        try {
            $fn();
            $entry = ['step' => $label, 'ok' => true, 'detail' => null];
        } catch (Throwable $e) {
            $entry = ['step' => $label, 'ok' => false, 'detail' => $e->getMessage()];
            $this->log[] = $entry;
            $this->listener && ($this->listener)($entry);
            if ($critical) {
                throw new InstallationFailed($label.': '.$e->getMessage(), $this->log, $e);
            }

            return;
        }

        $this->log[] = $entry;
        $this->listener && ($this->listener)($entry);
    }

    protected function sampleContent(User $admin): void
    {
        $general = Term::firstOrCreate(['taxonomy' => 'category', 'slug' => 'general'], ['name' => 'General']);

        if (! Entry::where('type', 'entry')->exists()) {
            $hello = Entry::create([
                'type' => 'entry', 'status' => 'publish', 'title' => 'Welcome to your new site', 'slug' => 'welcome',
                'author_id' => $admin->id, 'comment_status' => 'open',
                'content' => '<p>Your BoholwebCMS site is up and running. This sample entry shows how entries look in your template — change it or remove it whenever you like from <strong>Entries</strong> in the dashboard.</p>'
                    .'<h2>Make it yours</h2><ul><li>Pick a design under <strong>Design and Branding → Templates</strong>, then fine-tune colours and text in <strong>Site Designer</strong>.</li>'
                    .'<li>Add features with extensions — for example an online store.</li><li>Write pages for things that rarely change, like “About” or “Contact”.</li></ul>'
                    .'<p>Shortcodes add dynamic blocks to any entry or page. This button comes from the built-in <code>[button]</code> shortcode:</p>'
                    .'<p>[button url="/about"]Open the About page[/button]</p>',
            ]);
            $hello->terms()->sync([$general->id]);
            Term::recount([$general->id]);

            Comment::create([
                'entry_id' => $hello->id, 'author_name' => 'BoholwebCMS', 'author_email' => 'hello@boholwebcms.com', 'author_url' => 'https://boholwebcms.com',
                'content' => "This is a sample comment. Visitor comments appear under your entries, and you can approve, reply to, edit or remove them from the Comments screen.",
                'status' => 'approved',
            ]);
        }

        if (! Entry::where('type', 'page')->exists()) {
            Entry::create([
                'type' => 'page', 'status' => 'publish', 'title' => 'About', 'slug' => 'about', 'author_id' => $admin->id,
                'comment_status' => 'closed',
                'content' => '<p>Pages hold content that stays put — an introduction to your business, your services, or how to reach you. Unlike entries they aren’t listed by date, and most templates add them to the main menu.</p>'
                    .'<p>Try replacing this text with a short introduction, for example:</p>'
                    .'<blockquote>We’re a small team from Bohol building websites and online stores for local businesses.</blockquote>'
                    .'<h2>Latest from the blog</h2><p>[recent_entries count="3" excerpt="true"]</p>',
            ]);

            $privacy = Entry::create([
                'type' => 'page', 'status' => 'draft', 'title' => 'Privacy Policy', 'slug' => 'privacy-policy', 'author_id' => $admin->id,
                'comment_status' => 'closed',
                'content' => '<p><em>This is a starting outline, not legal advice. Review it with someone familiar with the privacy laws that apply to you before publishing.</em></p>'
                    .'<h2>About this site</h2><p>This website is '.e(url('/')).'.</p>'
                    .'<h2>Information we collect</h2><p>Describe what you collect — for example the name and email entered with a comment, account details for registered users, and details customers provide at checkout.</p>'
                    .'<h2>Cookies</h2><p>Explain which cookies the site uses, such as the session cookie that keeps users logged in.</p>'
                    .'<h2>How long we keep it</h2><p>State how long each kind of data is kept.</p>'
                    .'<h2>Your rights and contact</h2><p>Explain how people can ask to see or delete their data, and how to contact you.</p>',
            ]);
            Option::updateOrCreate(['name' => 'privacy_page'], ['value' => json_encode($privacy->id), 'autoload' => true]);
        }
    }
}
