<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Providers;

use App\Cms\Admin\AdminMenu;
use App\Cms\Admin\DashboardCards;
use App\Cms\Admin\EditorPanelRegistry;
use App\Cms\Admin\SettingsRegistry;
use App\Cms\Admin\ToolsRegistry;
use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Content\TaxonomyRegistry;
use App\Cms\Core\CoreAdmin;
use App\Cms\Core\CoreContent;
use App\Cms\Extensions\ExtensionManager;
use App\Cms\Extensions\FileEditor;
use App\Cms\Extensions\TemplateManager;
use App\Cms\Extensions\ZipInstaller;
use App\Cms\Hooks\HookManager;
use App\Cms\Shortcodes\ShortcodeManager;
use App\Cms\Support\Assets;
use App\Cms\Support\Permissions;
use App\Cms\Support\HtmlSanitizer;
use App\Cms\Support\Options;
use App\Cms\Support\Permalinks;
use App\Models\User;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\I18n;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Boots the CMS:
 *
 *   core types & admin  →  active extensions  →  extensions_loaded
 *   →  template functions.php  →  after_setup_template  →  widgets_init  →  init  →  cms_loaded
 *
 * (The older hook names plugins_loaded / after_setup_theme still work.)
 */
class CmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Laravel 12 serves the private "local" disk (signed links only) at /storage/{path}, the same address as
        // uploaded media: a missing image answered 403 and media couldn't be sent when public/storage isn't linked.
        // Its signed links move to /storage-private (2.20.4).
        if ((config('filesystems.disks.local.serve') ?? false) && ! config('filesystems.disks.local.url')) {
            config(['filesystems.disks.local.url' => rtrim((string) config('app.url'), '/').'/storage-private']);
        }

        foreach ([
            HookManager::class, Options::class, Permissions::class, Assets::class, Permalinks::class,
            AdminMenu::class, SettingsRegistry::class, EditorPanelRegistry::class, DashboardCards::class, ToolsRegistry::class,
            EntryTypeRegistry::class, TaxonomyRegistry::class, ZipInstaller::class, FileEditor::class, HtmlSanitizer::class,
            \App\Cms\Support\ImageProcessor::class, \App\Cms\Frontend\TemplateData::class, \App\Cms\Frontend\RequestResolver::class,
            \App\Cms\Content\NavMenus::class, \App\Cms\Admin\ViewOptions::class, \App\Cms\Updates\PackageUpdater::class, \App\Cms\Updates\PackageDirectory::class, \App\Cms\Updates\Licenses::class,
            \App\Cms\Scheduler\ActionScheduler::class, \App\Cms\Admin\SystemStatus::class,
            \App\Cms\Api\RestServer::class, \App\Cms\Api\ApiKeys::class, \App\Cms\Content\Revisions::class, \App\Cms\Content\RevisionPresenter::class, \App\Cms\Extensions\PackageHistory::class,
        ] as $service) {
            $this->app->singleton($service);
        }

        // Server-side rendering of the public site (INERTIA_SSR_ENABLED=true + `php artisan inertia:start-ssr`).
        $this->app->bind(\Inertia\Ssr\Gateway::class, \App\Cms\Frontend\SsrGateway::class);

        // Interface translations: __('Text', 'domain'), I18n::context(), I18n::plural() … (see App\Cms\I18n\Translations).
        $this->app->singleton(\App\Cms\I18n\Translations::class, function ($app) {
            $t = new \App\Cms\I18n\Translations($app->langPath(), [storage_path('app/languages')]);
            $t->setLocale((string) $app['config']->get('app.locale', 'en'));
            $t->setFilter(fn (string $hook, mixed $value, mixed ...$args) => function_exists('app') ? Hook::process($hook, $value, ...$args) : $value);

            return $t;
        });
        $this->app->extend('translator', function ($translator, $app) {
            $cms = new \App\Cms\I18n\Translator($translator->getLoader(), $translator->getLocale());
            $cms->setFallback($translator->getFallback());

            return $cms;
        });

        $this->app->singleton(ShortcodeManager::class, fn () => new ShortcodeManager(
            fn (string $hook, mixed $value, mixed ...$args) => Hook::process($hook, $value, ...$args)
        ));

        $this->app->singleton(ExtensionManager::class, fn ($app) => new ExtensionManager($app['config']->get('cms.extensions_path')));
        $this->app->singleton(TemplateManager::class, fn ($app) => new TemplateManager($app['config']->get('cms.templates_path')));
        $this->app->singleton(\App\Cms\Extensions\BundledPackages::class);

        // Widgets: the core types are there from the start, so extensions can
        // replace or unregister them in widgets_init.
        $this->app->singleton(\App\Cms\ContentBlocks\ContentBlockManager::class, function () {
            $widgets = new \App\Cms\ContentBlocks\ContentBlockManager;
            \App\Cms\ContentBlocks\CoreContentBlocks::register($widgets);

            return $widgets;
        });

        // Old class names resolve to the same singletons.
        $this->app->alias(ExtensionManager::class, \App\Cms\Extensions\PluginManager::class);
        $this->app->alias(TemplateManager::class, \App\Cms\Extensions\ThemeManager::class);
        $this->app->alias(\App\Cms\Frontend\TemplateData::class, \App\Cms\Frontend\ThemeData::class);
        $this->app->alias(EntryTypeRegistry::class, \App\Cms\Content\PostTypeRegistry::class);
    }

    /**
     * Configuration → Email overrides the MAIL_* .env values, and the password
     * reset email carries the site name (filter: password_reset_email).
     */
    /** Tools → Scheduled Tasks: run due actions from the cron job, or after requests when there is none. */
    protected function scheduledActions(): void
    {
        $scheduler = app(\App\Cms\Scheduler\ActionScheduler::class);

        Hook::on('cron:tick', function () use ($scheduler) {
            Setting::set(\App\Cms\Scheduler\ActionScheduler::HEARTBEAT_OPTION, time(), false);
            $scheduler->run('cron');
        }, 20);
        Hook::on('cron:daily', function () use ($scheduler) {
            $scheduler->cleanup();
            try {
                app(\App\Cms\Updates\Licenses::class)->checkAll(); // paid extensions & templates
            } catch (\Throwable $e) {
                report($e);
            }
            app(\App\Cms\Import\WordPressImporter::class)->cleanup();
        });

        if (! $this->app->runningInConsole()) {
            $this->app->terminating(function () use ($scheduler) {
                try {
                    if (! \App\Cms\Updates\UpdateManager::inMaintenance()) {
                        $scheduler->maybeRunOnTraffic();
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }
    }

    protected function configureMail(): void
    {
        $mailer = (string) Setting::get('mail_mailer', '');
        if ($mailer === 'smtp') {
            $ssl = Setting::get('smtp_encryption', 'tls') === 'ssl';
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => (string) Setting::get('smtp_host', ''),
                'mail.mailers.smtp.port' => (int) Setting::get('smtp_port', $ssl ? 465 : 587),
                'mail.mailers.smtp.username' => (string) Setting::get('smtp_username', '') ?: null,
                'mail.mailers.smtp.password' => (string) Setting::get('smtp_password', '') ?: null,
                'mail.mailers.smtp.scheme' => $ssl ? 'smtps' : 'smtp',
                'mail.mailers.smtp.encryption' => $ssl ? 'ssl' : (Setting::get('smtp_encryption') === 'tls' ? 'tls' : null),
            ]);
        } elseif (in_array($mailer, ['sendmail', 'log'], true)) {
            config(['mail.default' => $mailer]);
        }

        $siteName = (string) Setting::get('site_title', config('app.name'));
        $from = (string) Setting::get('mail_from_address', '');
        if ($from === '' && in_array(config('mail.from.address'), [null, '', 'hello@example.com'], true)) {
            $from = 'no-reply@'.preg_replace('/^www\./', '', (string) parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
        }
        config(array_filter([
            'mail.from.address' => $from ?: null,
            'mail.from.name' => (string) Setting::get('mail_from_name', '') ?: $siteName,
        ]));

        \Illuminate\Auth\Notifications\ResetPassword::toMailUsing(function ($user, string $token) use ($siteName) {
            $url = route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]);
            $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

            $mail = (new \Illuminate\Notifications\Messages\MailMessage)
                ->subject("[{$siteName}] Password Reset")
                ->greeting('Hi '.($user->name ?: $user->username).',')
                ->line("We received a request to reset the password for your {$siteName} account.")
                ->line('Username: '.$user->username)
                ->action('Reset your password', $url)
                ->line("This link will expire in {$minutes} minutes.")
                ->line('Didn’t ask for this? You can safely ignore this email — your password stays the same.');

            return Hook::process('auth:reset_email', $mail, $user, $url);
        });
    }

    public function boot(): void
    {
        // Case-insensitive, wildcard-safe text search on every database: $query->whereSearch([...], $term) (2.20.0).
        \App\Cms\Support\DbSearch::register();

        // 2.24.2: @cmsInertia — Inertia's root element without the &quot; overhead (see InertiaRoot).
        \Illuminate\Support\Facades\Blade::directive('cmsInertia', [\App\Cms\Support\InertiaRoot::class, 'compile']);

        if (! defined('CMS_LOADED')) {
            define('CMS_LOADED', true);
        }

        // Laravel Gate checks (@can, $this->authorize, can: middleware)
        // fall through to CMS capabilities.
        Gate::before(function ($user, string $ability, array $arguments = []) {
            if ($user instanceof User && Account::allows($user, $ability, ...$arguments)) {
                return true;
            }

            return null;
        });

        // REST API rate limit: per user (API key or login) or per IP.
        \Illuminate\Support\Facades\RateLimiter::for('cms-api', function (\Illuminate\Http\Request $request) {
            $limit = max(10, (int) config('cms.api.rate_limit', 300));

            return \Illuminate\Cache\RateLimiting\Limit::perMinute($limit)->by(($request->user()?->id ? 'u'.$request->user()->id : 'ip'.$request->ip()));
        });

        if (! Site::installed()) {
            return;
        }

        // Media links follow the address the site is visited at on local installs and after a move to https (2.20.4).
        \App\Cms\Support\MediaAddress::apply();

        // Sites from before 1.4 still have `posts` tables: rename them before
        // anything queries content (runs once, then remembered).
        \App\Cms\Install\EntriesUpgrade::ensure();

        // Core files replaced by hand (no one-click update): run the new migrations.
        \App\Cms\Install\DatabaseUpgrade::ensure();
        app(\App\Cms\Extensions\PackageHistory::class)->register(); // before anything can replace a package

        $this->configureMail();

        app(CoreContent::class)->register();
        app(CoreAdmin::class)->register();
        app(\App\Cms\Content\Revisions::class)->register();
        \App\Cms\Ai\Ai::boot(); // BoholwebAI: settings, floating chat, MCP, previews
        $this->scheduledActions();

        Hook::trigger('extensions:must_use_loaded');

        $extensions = app(ExtensionManager::class);

        // Extension migrations are picked up by `php artisan migrate` while active.
        $this->loadMigrationsFrom($extensions->activeMigrationPaths());

        // Site language until SetLocale picks the user's language for the admin.
        try {
            $this->app->setLocale(I18n::locale());
        } catch (\Throwable $e) {
            report($e);
        }
        $translations = app(\App\Cms\I18n\Translations::class);
        foreach ($extensions->activeKeys() as $key) {
            if (($ext = $extensions->get($key)) && $ext['is_folder']) {
                $translations->addPath($ext['text_domain'], $ext['dir'].'/'.trim($ext['domain_path'], '/'));
            }
        }

        \App\Cms\Extensions\Recovery::registerShutdown();
        $extensions->loadActive();
        $this->bootHook('extensions:ready');

        $templates = app(TemplateManager::class);
        foreach ($templates->stack() as $template) {
            $translations->addPath($template['text_domain'], $template['dir'].'/'.trim($template['domain_path'], '/'));
        }
        Hook::on('front:assets', [app(\App\Cms\Frontend\TemplateData::class), 'enqueueTemplateAssets'], 1);

        // Remember core updates for the About screen ("See what's new").
        Hook::on('core:updated', [app(\App\Cms\Admin\AboutPage::class), 'recordUpdate'], 5);

        // Published asset copies (public/content) are rebuilt after any package change.
        foreach (['extension:activated', 'extension:deactivated', 'extension:deleted', 'template:switched', 'template:deleted', 'cache:cleared', 'core:updated', 'package:installed'] as $hook) {
            Hook::on($hook, [\App\Cms\Support\AssetPublisher::class, 'flush'], 99);
        }
        $templates->loadFunctions();
        $this->bootHook('template:booted');
        $this->bootHook('content_blocks:register', app(\App\Cms\ContentBlocks\ContentBlockManager::class));

        $this->bootHook('cms:init');
        $this->bootHook('cms:ready');
    }

    /**
     * A start-up hook. An extension or template whose callback has a code error would break every request:
     * it is switched off (and the error shown in the admin) and the site carries on.
     */
    protected function bootHook(string $name, ...$args): void
    {
        try {
            Hook::trigger($name, ...$args);
        } catch (\Throwable $e) {
            if (\App\Cms\Extensions\Recovery::handle($e, 'boot') === null) {
                throw $e;
            }
        }
    }
}
