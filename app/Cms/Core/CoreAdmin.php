<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Core;

use App\Cms\Admin\AdminMenu;
use App\Cms\Admin\SettingsRegistry;
use App\Cms\Admin\ToolsRegistry;
use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Content\TaxonomyRegistry;
use App\Cms\Support\Permissions;
use App\Cms\Support\Permalinks;
use App\Models\Comment;
use App\Models\Entry;
use App\Models\Term;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\I18n;
use App\Sdk\Panel;
use App\Sdk\Respond;
use App\Sdk\Setting;
use App\Sdk\Site;
use DateTimeZone;

/**
 * The default admin: navigation, Settings screens, Tools and Dashboard
 * widgets — all registered through the same public API extensions use.
 */
class CoreAdmin
{
    public function register(): void
    {
        $this->seoEditorPanel();
        Hook::on('core:admin_menu', [$this, 'menu']);

        Hook::on('admin:form:send_test_email', function (\Illuminate\Http\Request $request) {
            abort_unless(Account::can('settings.email'), 403);
            $to = (string) $request->input('to');
            if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
                Respond::with(back()->with('error', 'Enter a valid email address.'));
            }
            try {
                \Illuminate\Support\Facades\Mail::raw(
                    'This is a test email from '.Site::info('title').' ('.Site::url().'). If you can read this, email sending works.',
                    fn ($m) => $m->to($to)->subject('Test email from '.Site::info('title'))
                );
            } catch (\Throwable $e) {
                Respond::with(back()->with('error', 'Sending failed: '.$e->getMessage()));
            }
            Respond::with(back()->with('success', 'Test email sent to '.$to.'. Check the inbox (and spam folder).'));
        });

        // Quick buttons in the admin top bar (2.18.2): Clear Cache and Site Audit. Extensions add their own
        // items to admin:toolbar, or remove these by key: unset($items['clear-cache']).
        Hook::modify('admin:toolbar', function ($items) {
            $items = is_array($items) ? $items : [];
            if (Account::can('tools.clear_cache')) {
                $items['clear-cache'] = [
                    'title' => 'Clear Cache', 'icon' => 'eraser', 'href' => '/admin/tools/clear-cache', 'method' => 'post',
                    'description' => 'Clear the application, view, route and config caches.', 'order' => 10,
                ];
            }
            if (Account::can('tools.site_audit')) {
                $items['site-audit'] = [
                    'title' => 'Site Audit', 'icon' => 'clipboard-check', 'href' => '/admin/tools/site-audit',
                    'description' => 'One report on updates, security, SEO and speed.', 'order' => 20,
                ];
            }
            if (Account::can('tools.system_status')) {
                // System Status issues, from the last check (the dashboard card and Tools → System Status refresh it).
                $status = \Illuminate\Support\Facades\Cache::get('cms_system_status');
                $critical = (int) ($status['critical'] ?? 0);
                $issues = $critical + (int) ($status['recommended'] ?? 0);
                if ($issues > 0) {
                    $items['system-status'] = [
                        'title' => 'System Status', 'icon' => 'heart-pulse', 'href' => '/admin/tools/system-status',
                        'badge' => $issues, 'badge_color' => $critical ? 'red' : 'amber', 'order' => 30,
                        'description' => $critical
                            ? trans_choice('{1} 1 critical issue|[2,*] :count critical issues', $critical, ['count' => $critical]).($issues > $critical ? ', '.($issues - $critical).' recommended' : '')
                            : trans_choice('{1} 1 recommended improvement|[2,*] :count recommended improvements', $issues, ['count' => $issues]),
                    ];
                }
            }

            return $items;
        }, 5);

        // Personal data exports are kept for 7 days (2.18.0).
        Hook::on('cron:daily', fn () => app(\App\Cms\Privacy\PersonalData::class)->cleanup());
        // Joined stylesheets nobody has loaded for 30 days (2.20.0).
        Hook::on('cron:daily', fn () => \App\Cms\Support\FrontOptimizer::clear(30));

        // Check for core, extension and template updates in the background.
        Hook::on('cron:daily', function () {
            foreach ([\App\Cms\Updates\UpdateManager::class, \App\Cms\Updates\PackageUpdater::class] as $class) {
                try {
                    if (app($class)->enabled()) {
                        app($class)->check();
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });

        // Profile → Language (each user's admin language).
        Hook::modify('admin:profile_fields', function (array $fields) {
            $fields[] = [
                'name' => 'locale', 'label' => 'Language', 'type' => 'select',
                'choices' => ['' => 'Site Default'] + static::languageChoices(),
                'description' => 'The language of the admin for you. The site itself uses the site language.',
            ];

            return $fields;
        }, 5);

        $this->settingsPages();
        $this->tools();
        $this->dashboardCards();
    }

    /* ---------------------------------------------------------------------
     | Navigation
     * ------------------------------------------------------------------- */

    public function menu(AdminMenu $menu): void
    {
        $menu->addMenu('dashboard', ['group' => 'general', 'title' => 'Dashboard', 'permission' => 'site.read', 'icon' => 'layout-dashboard', 'order' => 2] + [
            'url' => url('/admin'),
        ]);
        $menu->addSubmenu('dashboard', 'dashboard-home', ['title' => 'Home', 'permission' => 'site.read', 'order' => 10] + ['url' => url('/admin')]);
        $menu->addSubmenu('dashboard', 'updates', ['title' => 'System Updates', 'permission' => 'core.update', 'order' => 20] + [
            'url' => url('/admin/updates'),
            'badge' => $this->updateCount(),
        ]);

        // Entry types (Entries, Pages and every custom type an extension registers).
        $this->entryTypeMenus($menu);

        $menu->addMenu('comments', ['group' => 'general', 'title' => 'Comments', 'permission' => 'comments.moderate', 'icon' => 'message-square', 'order' => 8] + [
            'url' => url('/admin/comments'),
            'badge' => $this->pendingComments(),
        ]);

        $menu->addMenu('media', ['group' => 'general', 'title' => 'Media Library', 'permission' => 'media.upload', 'icon' => 'image', 'order' => 10] + [
            'url' => url('/admin/media'),
        ]);

        // Design and Branding (slug 'appearance', so extensions can still add submenus to it)
        $menu->addMenu('appearance', ['group' => 'administration', 'title' => 'Design and Branding', 'permission' => 'templates.customize', 'icon' => 'paintbrush', 'order' => 60] + ['separator_before' => false]);
        $menu->addSubmenu('appearance', 'templates', ['title' => 'Templates', 'permission' => 'templates.switch', 'order' => 10] + ['url' => url('/admin/templates'), 'badge' => $this->packageUpdates('template')]);
        $menu->addSubmenu('appearance', 'customize', ['title' => 'Site Designer', 'permission' => 'templates.customize', 'order' => 20] + ['url' => url('/admin/customize')]);
        $menu->addSubmenu('appearance', 'widgets', ['title' => 'Content Blocks', 'permission' => 'templates.customize', 'order' => 25] + ['url' => url('/admin/widgets')]);
        $menu->addSubmenu('appearance', 'nav-menus', ['title' => 'Navigation', 'permission' => 'templates.customize', 'order' => 30] + ['url' => url('/admin/menus')]);
        if (! config('cms.disallow_file_edit')) {
            $menu->addSubmenu('appearance', 'template-editor', ['title' => 'Template File Editor', 'permission' => 'templates.edit_files', 'order' => 90] + ['url' => url('/admin/template-editor')]);
        }

        // Extensions
        $menu->addMenu('extensions', ['group' => 'administration', 'title' => 'Extensions', 'permission' => 'extensions.activate', 'icon' => 'plug', 'order' => 65, 'badge' => $this->packageUpdates('extension')]);
        $menu->addSubmenu('extensions', 'installed-extensions', ['title' => 'Installed Extensions', 'permission' => 'extensions.activate', 'order' => 10] + ['url' => url('/admin/extensions'), 'badge' => $this->packageUpdates('extension')]);
        if (! config('cms.disallow_file_mods')) {
            $menu->addSubmenu('extensions', 'extension-install', ['title' => 'Add Extension', 'permission' => 'extensions.install', 'order' => 20] + ['url' => url('/admin/extensions/add')]);
        }
        if (! config('cms.disallow_file_edit')) {
            $menu->addSubmenu('extensions', 'extension-editor', ['title' => 'Extension File Editor', 'permission' => 'extensions.edit_files', 'order' => 90] + ['url' => url('/admin/extension-editor')]);
        }

        // Users (subscribers still see their Profile)
        $menu->addMenu('users', ['group' => 'administration', 'title' => 'Users', 'permission' => 'site.read', 'icon' => 'users', 'order' => 70]);
        $menu->addSubmenu('users', 'all-users', ['title' => 'All Users', 'permission' => 'users.list', 'order' => 10] + ['url' => url('/admin/users')]);
        $menu->addSubmenu('users', 'user-new', ['title' => 'Add User', 'permission' => 'users.create', 'order' => 20] + ['url' => url('/admin/users/create')]);
        $menu->addSubmenu('users', 'roles', ['title' => 'Roles', 'permission' => 'roles.manage', 'order' => 30] + ['url' => url('/admin/roles')]);
        $menu->addSubmenu('users', 'profile', ['title' => 'Profile', 'permission' => 'site.read', 'order' => 40] + ['url' => url('/admin/profile')]);

        // Tools
        $menu->addMenu('tools', ['group' => 'administration', 'title' => 'Tools', 'permission' => 'site.read', 'icon' => 'wrench', 'order' => 75]);
        $menu->addSubmenu('tools', 'available-tools', ['title' => 'Available Tools', 'permission' => 'entries.edit', 'order' => 10] + ['url' => url('/admin/tools')]);
        $menu->addSubmenu('tools', 'import', ['title' => 'Import', 'permission' => 'tools.import', 'order' => 20] + ['url' => url('/admin/tools/import')]);
        $menu->addSubmenu('tools', 'export', ['title' => 'Export', 'permission' => 'tools.export', 'order' => 30] + ['url' => url('/admin/tools/export')]);
        $menu->addSubmenu('tools', 'system-status', ['title' => 'System Status', 'permission' => 'tools.system_status', 'order' => 40] + [
            'url' => url('/admin/tools/system-status'),
            'badge' => $this->healthBadge(),
        ]);
        $menu->addSubmenu('tools', 'personal-data', ['title' => 'Personal Data', 'permission' => 'privacy.manage', 'order' => 35] + ['url' => url('/admin/tools/personal-data')]);
        $menu->addSubmenu('tools', 'site-audit', ['title' => 'Site Audit', 'permission' => 'tools.site_audit', 'order' => 45] + ['url' => url('/admin/tools/site-audit')]);
        $menu->addSubmenu('tools', 'scheduled-tasks', ['title' => 'Scheduled Tasks', 'permission' => 'settings.manage', 'order' => 50] + ['url' => url('/admin/tools/scheduled-tasks')]);

        foreach (app(ToolsRegistry::class)->all() as $slug => $tool) {
            if ($tool['render']) {
                $menu->addPage($slug, ['title' => $tool['title'], 'permission' => $tool['permission'], 'render' => $tool['render']], 'tools');
            }
        }

        // Configuration (slug 'settings') — every registered settings page (core and extensions).
        $menu->addMenu('settings', ['group' => 'administration', 'title' => 'Configuration', 'permission' => 'site.read', 'icon' => 'settings', 'order' => 80]);
        foreach (app(SettingsRegistry::class)->all() as $slug => $page) {
            if ($page['parent'] === null) {
                continue;
            }
            $menu->addSubmenu($page['parent'], 'settings-'.$slug, ['title' => $page['title'], 'menu_title' => $page['menu_title'], 'permission' => $page['permission'], 'order' => $page['order']] + [
                'url' => url('/admin/settings/'.$slug),
            ]);
        }
    }

    /** Installed interface languages for pickers: locale => native name. */
    public static function languageChoices(): array
    {
        $out = ['en' => \App\Cms\I18n\Translations::NAMES['en']];
        foreach (I18n::languages() as $locale) {
            $out[$locale] = \App\Cms\I18n\Translations::name($locale);
        }

        return $out;
    }

    /** Critical System Status issues (from the cached summary — never slows the admin down). */
    protected function healthBadge(): ?int
    {
        try {
            $summary = \Illuminate\Support\Facades\Cache::get('cms_system_status');

            return is_array($summary) && ($summary['critical'] ?? 0) > 0 ? (int) $summary['critical'] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Number of extensions or templates with a newer version (the count shown on the menu). */
    protected function packageUpdates(string $type): ?int
    {
        static $counts = null;
        try {
            $counts ??= array_count_values(array_column(app(\App\Cms\Updates\PackageUpdater::class)->available(), 'type'));
        } catch (\Throwable) {
            $counts = [];
        }

        return ($counts[$type] ?? 0) ?: null;
    }

    protected function updateCount(): ?int
    {
        try {
            $count = (app(\App\Cms\Updates\UpdateManager::class)->available() ? 1 : 0)
                + app(\App\Cms\Updates\PackageUpdater::class)->count();

            return $count ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function entryTypeMenus(AdminMenu $menu): void
    {
        $taxonomies = app(TaxonomyRegistry::class);
        $offset = 0;

        foreach (app(EntryTypeRegistry::class)->all() as $name => $type) {
            if (! $type['admin_ui'] || ! $type['in_menu']) {
                continue;
            }

            $slug = match ($name) {
                'entry' => 'entries',
                'page' => 'pages',
                default => 'edit-'.$name,
            };

            $all = ['url' => url('/admin/content/'.$name)];
            $new = ['url' => url('/admin/content/'.$name.'/create')];

            // 'in_menu' => 'parent-slug' nests the type under another menu.
            if (is_string($type['in_menu'])) {
                $menu->addSubmenu($type['in_menu'], $slug, ['title' => $type['labels']['all'], 'menu_title' => $type['labels']['menu'], 'permission' => $type['permissions']['edit']] + $all);

                continue;
            }

            $menu->addMenu($slug, ['group' => (string) ($type['menu_group'] ?? 'general'), 'title' => $type['label'], 'menu_title' => $type['labels']['menu'], 'permission' => $type['permissions']['edit'], 'icon' => $type['icon'], 'order' => $type['menu_order'] ?? (25 + ($offset++) / 10)] + $all);

            $menu->addSubmenu($slug, $slug.'-all', ['title' => $type['labels']['all'], 'permission' => $type['permissions']['edit'], 'order' => 10] + $all);
            $menu->addSubmenu($slug, $slug.'-new', ['title' => $type['labels']['add_title'], 'menu_title' => $type['labels']['add'], 'permission' => $type['permissions']['edit'], 'order' => 20] + $new);

            $pos = 30;
            foreach ($taxonomies->forType($name) as $taxName => $tax) {
                if (! $tax['admin_ui'] || ! $tax['in_menu']) {
                    continue;
                }
                $menu->addSubmenu($slug, $slug.'-tax-'.$taxName, ['title' => $tax['label'], 'menu_title' => $tax['labels']['menu'], 'permission' => $tax['permission'], 'order' => $pos++] + [
                    'url' => url('/admin/terms/'.$taxName.'?entry_type='.$name),
                ]);
            }
        }
    }

    protected function pendingComments(): ?int
    {
        try {
            $count = Comment::where('status', 'pending')->count();

            return $count ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** "Search engines" on the editor of every public entry type: SEO title, meta description, social image, canonical URL, noindex. */
    protected function seoEditorPanel(): void
    {
        Panel::editorPanel('search_engines', [
            'title' => 'Search engines',
            'types' => fn (string $type, array $args) => ! empty($args['public']) && ($args['url'] ?? null) !== false || in_array($type, ['entry', 'page'], true),
            'column' => 'main', 'order' => 90,
            'fields' => [
                ['name' => \App\Cms\Seo\Seo::TITLE, 'label' => 'SEO title', 'type' => 'text', 'default' => '',
                    'attributes' => ['counter' => \App\Cms\Seo\Seo::TITLE_LENGTH, 'maxlength' => 120], 'width' => 'large',
                    'description' => 'The title in search results and browser tabs, used exactly as typed. About 50–60 characters. Leave it empty for “Title – Site name”.',
                    'sanitize' => fn ($v) => \App\Cms\Seo\Seo::sanitizeTitle($v)],
                ['name' => \App\Cms\Seo\Seo::DESCRIPTION, 'label' => 'Meta description', 'type' => 'textarea', 'default' => '',
                    'attributes' => ['rows' => 3, 'counter' => \App\Cms\Seo\Seo::LENGTH, 'maxlength' => 320],
                    'description' => 'Shown under the title in search results and when the link is shared. About 150–160 characters. Leave it empty to use the excerpt or the start of the content.',
                    'sanitize' => fn ($v) => \App\Cms\Seo\Seo::sanitizeDescription($v)],
                ['name' => \App\Cms\Seo\Seo::IMAGE, 'label' => 'Social image', 'type' => 'media', 'default' => null,
                    'description' => 'Shown when the link is shared on Facebook, X, LinkedIn, Messenger … (1200 × 630 works everywhere). Leave it empty to use the featured image, then the default from Configuration → Reading.',
                    'sanitize' => fn ($v) => (int) $v > 0 ? (int) $v : null],
                ['name' => \App\Cms\Seo\Seo::CANONICAL, 'label' => 'Canonical URL', 'type' => 'url', 'default' => '', 'width' => 'large', 'placeholder' => 'https://',
                    'description' => 'Only when this content was first published at another address: search engines then credit that one. Leave it empty for this page’s own address.',
                    'sanitize' => fn ($v) => \App\Cms\Seo\Seo::sanitizeUrl($v)],
                ['name' => \App\Cms\Seo\Seo::NOINDEX, 'label' => 'Hide from search engines (adds “noindex” and leaves it out of the sitemap)', 'type' => 'checkbox', 'default' => false],
            ],
        ]);
    }

    /* ---------------------------------------------------------------------
     | Settings screens
     * ------------------------------------------------------------------- */

    protected function settingsPages(): void
    {
        $pages = fn () => ['0' => '— Select —'] + Entry::where('type', 'page')->whereIn('status', ['publish', 'private', 'draft'])->orderBy('title')->pluck('title', 'id')->all();

        Panel::settingsPage('general', [
            'title' => 'General Settings', 'menu_title' => 'General', 'order' => 10,
            'sections' => [[
                'id' => 'site',
                'fields' => [
                    ['name' => 'site_title', 'label' => 'Site Title', 'default' => config('app.name'), 'rules' => 'required|string|max:190'],
                    ['name' => 'site_tagline', 'label' => 'Tagline', 'description' => 'A short phrase that describes your site, shown by most templates under the title.'],
                    ['name' => 'site_favicon', 'label' => 'Site Icon', 'type' => 'media', 'description' => 'Shown in browser tabs. Should be square and at least 512 × 512 pixels.'],
                    ['name' => 'owner_email', 'label' => 'Administration Email Address', 'type' => 'email', 'rules' => 'required|email', 'description' => 'Site notifications and alerts are sent here.'],
                    ['name' => 'allow_registration', 'label' => 'Membership', 'type' => 'checkbox', 'description' => 'Let visitors create their own accounts'],
                    ['name' => 'new_user_role', 'label' => 'Role for new accounts', 'type' => 'role', 'default' => 'subscriber'],
                    ['name' => 'require_email_confirmation', 'label' => 'Confirm new accounts', 'type' => 'checkbox', 'default' => true,
                        'description' => 'New accounts must open a link sent to their email before they can log in. Accounts you add yourself are not affected. If this site can’t send email, accounts are let in without it.'],
                    ['name' => 'email_block_disposable', 'label' => 'Throwaway emails', 'type' => 'checkbox', 'default' => true,
                        'description' => 'Refuse throwaway inboxes (Mailinator, 10 Minute Mail, YOPmail …) when people sign up'],
                    ['name' => 'email_check_domain', 'label' => 'Check email domains', 'type' => 'checkbox', 'default' => true,
                        'description' => 'Refuse addresses whose domain has no mail server (like a typo in the domain)'],
                    ['name' => 'email_blocked_domains', 'label' => 'Blocked email domains', 'type' => 'textarea', 'default' => '',
                        'description' => 'One per line, e.g. example.com. Sign-ups with these addresses (and their subdomains) are refused.'],
                    ['name' => 'site_language', 'label' => 'Site Language', 'type' => 'select', 'default' => 'en',
                        'description' => 'The language of the admin (unless users choose their own in their profile) and of text from templates and extensions on the site. Add languages by putting translation files in the lang/ folder or storage/app/languages.',
                        'choices' => fn () => static::languageChoices()],
                    ['name' => 'timezone', 'label' => 'Timezone', 'type' => 'timezone', 'default' => 'UTC',
                        'choices' => fn () => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers())],
                    ['name' => 'date_format', 'label' => 'Date Format', 'type' => 'radio', 'default' => 'F j, Y', 'attributes' => ['allow_custom' => true],
                        'choices' => fn () => $this->formatChoices(['F j, Y', 'Y-m-d', 'm/d/Y', 'd/m/Y'])],
                    ['name' => 'time_format', 'label' => 'Time Format', 'type' => 'radio', 'default' => 'g:i a', 'attributes' => ['allow_custom' => true],
                        'choices' => fn () => $this->formatChoices(['g:i a', 'g:i A', 'H:i'])],
                    ['name' => 'week_starts_on', 'label' => 'Week Starts On', 'type' => 'select', 'default' => '1',
                        'choices' => ['0' => 'Sunday', '1' => 'Monday', '2' => 'Tuesday', '3' => 'Wednesday', '4' => 'Thursday', '5' => 'Friday', '6' => 'Saturday']],
                ],
            ], [
                'id' => 'security', 'title' => 'Security',
                'fields' => [
                    ['name' => 'two_factor_roles', 'label' => 'Require two-factor authentication', 'type' => 'checkboxes', 'default' => [],
                        'description' => 'Everyone can turn on two-factor authentication (an authenticator app) in their profile. Users with the roles ticked here must: until they set it up, the admin only shows their profile.',
                        'choices' => fn () => \App\Models\Role::orderBy('id')->pluck('name', 'slug')->all(),
                        'sanitize' => fn ($v) => array_values(array_intersect(array_map('strval', (array) $v), \App\Models\Role::pluck('slug')->all()))],
                ],
            ]],
        ]);

        Panel::settingsPage('writing', [
            'title' => 'Writing Settings', 'menu_title' => 'Writing', 'order' => 20,
            'sections' => [[
                'id' => 'writing',
                'fields' => [
                    ['name' => 'default_entry_category', 'label' => 'Default Entry Category', 'type' => 'category', 'default' => 1,
                        'choices' => fn () => Term::where('taxonomy', 'category')->orderBy('name')->pluck('name', 'id')->all()],
                    ['name' => 'default_entry_status', 'label' => 'Default Entry Status', 'type' => 'select', 'default' => 'draft',
                        'choices' => ['draft' => 'Draft', 'pending' => 'Pending Review', 'publish' => 'Published']],
                    ['name' => 'default_editor_mode', 'label' => 'Default Editor', 'type' => 'radio', 'default' => 'visual',
                        'choices' => ['visual' => 'Visual (rich text)', 'html' => 'Code (HTML)']],
                    ['name' => 'convert_line_breaks', 'label' => 'Formatting', 'type' => 'checkbox', 'default' => false,
                        'description' => 'Convert line breaks in Code-mode content to paragraphs automatically'],
                    ['name' => 'revisions_keep', 'label' => 'Revisions to keep', 'type' => 'number', 'default' => \App\Cms\Content\Revisions::DEFAULT_KEEP,
                        'rules' => 'required|integer|min:0|max:500', 'attributes' => ['min' => 0, 'max' => 500, 'suffix' => 'per entry'], 'width' => 'small',
                        'description' => 'Every save that changes an entry, page or custom entry — and every save in the template and extension file editors — keeps a copy you can compare and restore. The oldest are deleted beyond this number (per entry, per file); 0 stops keeping new ones (existing revisions stay).'],
                    ['name' => 'package_snapshots_keep', 'label' => 'Template and extension versions to keep', 'type' => 'number', 'default' => \App\Cms\Extensions\PackageHistory::DEFAULT_SNAPSHOTS,
                        'rules' => 'required|integer|min:0|max:50', 'attributes' => ['min' => 0, 'max' => 50, 'suffix' => 'each'], 'width' => 'small',
                        'description' => 'Before a template or extension is updated, replaced by an upload or restored, a copy of its files is saved in storage/app/package-history so you can go back (Extensions / Templates → History). 0 turns this off.'],
                ],
            ]],
        ]);

        Panel::settingsPage('reading', [
            'title' => 'Reading Settings', 'menu_title' => 'Reading', 'order' => 30,
            'sections' => [[
                'id' => 'reading',
                'fields' => [
                    ['name' => 'home_shows', 'label' => 'Your homepage displays', 'type' => 'radio', 'default' => 'entries',
                        'choices' => ['entries' => 'Your latest entries', 'page' => 'A page I choose']],
                    ['name' => 'home_page', 'label' => 'Homepage', 'type' => 'page', 'default' => 0, 'choices' => $pages,
                        'depends_on' => ['field' => 'home_shows', 'value' => 'page']],
                    ['name' => 'entries_page', 'label' => 'Entries page', 'type' => 'page', 'default' => 0, 'choices' => $pages,
                        'depends_on' => ['field' => 'home_shows', 'value' => 'page']],
                    ['name' => 'entries_per_page', 'label' => 'Entries per list page', 'type' => 'number', 'default' => 10,
                        'rules' => 'required|integer|min:1|max:100', 'attributes' => ['min' => 1, 'suffix' => 'entries'], 'width' => 'small'],
                    ['name' => 'excerpt_on_archives', 'label' => 'Feeds show for each entry', 'type' => 'radio', 'default' => 'excerpt',
                        'choices' => ['full' => 'Full text', 'excerpt' => 'Excerpt']],
                ],
            ], [
                'id' => 'search_engines', 'title' => 'Search engines',
                'fields' => [
                    ['name' => 'discourage_search_engines', 'label' => 'Search engine visibility', 'type' => 'checkbox', 'default' => false,
                        'description' => 'Ask search engines not to index this site'],
                    ['name' => 'sitemap_enabled', 'label' => 'XML sitemap', 'type' => 'checkbox', 'default' => true,
                        'description' => 'Publish a sitemap at /sitemap.xml and announce it in robots.txt (off while search engines are discouraged)'],
                    ['name' => 'robots_txt_extra', 'label' => 'robots.txt rules', 'type' => 'code', 'default' => '', 'attributes' => ['rows' => 4],
                        'placeholder' => "User-agent: GPTBot\nDisallow: /",
                        'description' => 'Added to the generated robots.txt, which already keeps search engines out of /admin/.',
                        'sanitize' => fn ($v) => mb_substr(trim((string) preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r", '', (string) $v))), 0, 5000)],
                    ['name' => 'seo_title_separator', 'label' => 'Title separator', 'type' => 'radio', 'default' => '–',
                        'description' => 'Between the page name and the site name in titles: “About us – Site name”.',
                        'choices' => fn () => array_combine(\App\Cms\Seo\Seo::SEPARATORS, array_map(fn ($s) => 'About us '.$s.' '.\App\Sdk\Site::info('title'), \App\Cms\Seo\Seo::SEPARATORS)),
                        'sanitize' => fn ($v) => \App\Cms\Seo\Seo::separator(is_string($v) ? $v : null)],
                    ['name' => 'seo_social_image', 'label' => 'Default social image', 'type' => 'media',
                        'description' => 'Shown when a page without its own image or featured image is shared. 1200 × 630 pixels works everywhere.'],
                    ['name' => 'seo_twitter_site', 'label' => 'X (Twitter) username', 'placeholder' => '@yoursite', 'width' => 'regular',
                        'description' => 'Credits shared links to this account (twitter:site).',
                        'sanitize' => fn ($v) => \App\Cms\Seo\Seo::twitterHandle($v)],
                    ['name' => 'seo_verify_google', 'label' => 'Google Search Console', 'placeholder' => 'Verification code or the whole <meta> tag', 'width' => 'large',
                        'description' => 'From Search Console → Add property → HTML tag. Adds the google-site-verification tag to every page.',
                        'sanitize' => fn ($v) => \App\Cms\Seo\Seo::verificationCode($v)],
                    ['name' => 'seo_verify_bing', 'label' => 'Bing Webmaster Tools', 'placeholder' => 'Verification code or the whole <meta> tag', 'width' => 'large',
                        'sanitize' => fn ($v) => \App\Cms\Seo\Seo::verificationCode($v)],
                    ['name' => 'search_engines_status', 'label' => 'Files', 'type' => 'html', 'html' => fn () => static::searchEngineFilesHtml()],
                ],
            ]],
        ]);

        Panel::settingsPage('discussion', [
            'title' => 'Discussion Settings', 'menu_title' => 'Discussion', 'order' => 40,
            'sections' => [
                ['id' => 'defaults', 'title' => 'Default entry settings', 'fields' => [
                    ['name' => 'comments_enabled', 'label' => 'Comments', 'type' => 'checkbox', 'default' => true,
                        'description' => 'Open comments on new entries by default'],
                ]],
                ['id' => 'other', 'title' => 'Other comment settings', 'fields' => [
                    ['name' => 'comments_require_name_email', 'label' => 'Name and email', 'type' => 'checkbox', 'default' => true, 'description' => 'Visitors must give a name and email to comment'],
                    ['name' => 'comments_require_login', 'label' => 'Registration', 'type' => 'checkbox', 'default' => false, 'description' => 'Only logged-in users can comment'],
                    ['name' => 'comments_auto_close', 'label' => 'Close old comments', 'type' => 'checkbox', 'default' => false, 'description' => 'Close comments automatically on older entries'],
                    ['name' => 'comments_close_after_days', 'label' => 'Days before closing', 'type' => 'number', 'default' => 14, 'width' => 'small',
                        'depends_on' => ['field' => 'comments_auto_close', 'value' => true]],
                    ['name' => 'comments_threaded', 'label' => 'Threaded comments', 'type' => 'checkbox', 'default' => true, 'description' => 'Let visitors reply to other comments'],
                    ['name' => 'comments_thread_depth', 'label' => 'Levels deep', 'type' => 'number', 'default' => 5, 'width' => 'small',
                        'depends_on' => ['field' => 'comments_threaded', 'value' => true]],
                ]],
                ['id' => 'moderation', 'title' => 'Moderation', 'fields' => [
                    ['name' => 'comments_hold_all', 'label' => 'Approving comments', 'type' => 'checkbox', 'default' => false, 'description' => 'Hold every comment for approval'],
                    ['name' => 'comments_trust_returning', 'label' => '', 'type' => 'checkbox', 'default' => true, 'description' => 'Auto-approve visitors who already have an approved comment; hold first-time commenters'],
                    ['name' => 'comments_max_links', 'label' => 'Hold if it contains at least', 'type' => 'number', 'default' => 2, 'width' => 'small', 'attributes' => ['suffix' => 'links']],
                    ['name' => 'comments_hold_words', 'label' => 'Comment Moderation', 'type' => 'textarea',
                        'description' => 'Comments containing any of these words or phrases (one per line) wait for approval.'],
                    ['name' => 'comments_block_words', 'label' => 'Disallowed Comment Keys', 'type' => 'textarea',
                        'description' => 'Comments containing any of these words or phrases (one per line) go straight to the Trash.'],
                ]],
                ['id' => 'avatars', 'title' => 'Avatars', 'fields' => [
                    ['name' => 'avatars_enabled', 'label' => 'Avatar Display', 'type' => 'checkbox', 'default' => true, 'description' => 'Show Avatars'],
                ]],
            ],
        ]);

        Panel::settingsPage('media', [
            'title' => 'Media Settings', 'menu_title' => 'Media', 'order' => 50,
            'sections' => [
                ['id' => 'sizes', 'title' => 'Image sizes', 'description' => 'Every uploaded image is also saved in these sizes (maximum width and height, in pixels).', 'fields' => [
                    ['name' => 'thumbnail_width', 'label' => 'Thumbnail width', 'type' => 'number', 'default' => 150, 'width' => 'small'],
                    ['name' => 'thumbnail_height', 'label' => 'Thumbnail height', 'type' => 'number', 'default' => 150, 'width' => 'small'],
                    ['name' => 'thumbnail_crop', 'label' => '', 'type' => 'checkbox', 'default' => true, 'description' => 'Crop thumbnails to exactly this size'],
                    ['name' => 'medium_width', 'label' => 'Medium max width', 'type' => 'number', 'default' => 300, 'width' => 'small'],
                    ['name' => 'medium_height', 'label' => 'Medium max height', 'type' => 'number', 'default' => 300, 'width' => 'small'],
                    ['name' => 'large_width', 'label' => 'Large max width', 'type' => 'number', 'default' => 1024, 'width' => 'small'],
                    ['name' => 'large_height', 'label' => 'Large max height', 'type' => 'number', 'default' => 1024, 'width' => 'small'],
                ]],
                ['id' => 'uploads', 'title' => 'Uploading Files', 'fields' => [
                    ['name' => 'uploads_by_month', 'label' => '', 'type' => 'checkbox', 'default' => true, 'description' => 'Store uploads in year/month folders'],
                ]],
            ],
        ]);

        Panel::settingsPage('performance', [
            'title' => 'Performance', 'menu_title' => 'Performance', 'order' => 65,
            'description' => 'Make pages load faster for visitors. These work with every template and extension; turn one off if something looks wrong, then use Tools → Clear Cache.',
            'sections' => [
                ['id' => 'css', 'title' => 'Stylesheets', 'fields' => [
                    ['name' => 'perf_combine_css', 'label' => '', 'type' => 'checkbox', 'default' => true,
                        'description' => 'Join the site’s stylesheets (core, template and extensions) into one small file, so the browser makes one request instead of many'],
                ]],
                ['id' => 'fonts', 'title' => 'Fonts', 'fields' => [
                    ['name' => 'perf_local_fonts', 'label' => '', 'type' => 'checkbox', 'default' => true,
                        'description' => 'Serve Google Fonts from this site: the fonts are downloaded once, text shows straight away (font-display: swap) and nothing is loaded from Google, which also helps with privacy laws'],
                ]],
            ],
        ]);

        Panel::settingsPage('permalinks', [
            'title' => 'Permalink Settings', 'menu_title' => 'Permalinks', 'order' => 60,
            'description' => 'Choose a custom URL structure for your entries. Pages always use their (hierarchical) slug.',
            'sections' => [
                ['id' => 'common', 'title' => 'Permalink structure', 'fields' => [
                    ['name' => 'url_structure', 'label' => 'Structure', 'type' => 'permalink', 'default' => '/{slug}',
                        'choices' => Permalinks::STRUCTURES,
                        // Keeps the { } of the tags (2.20.7 and older dropped them, turning "/{slug}" into "/slug/{slug}").
                        'sanitize' => function ($value) {
                            $value = Permalinks::sanitize($value);
                            $current = (string) Setting::get('url_structure', '/{slug}');
                            if (rtrim($current, '/') !== rtrim($value, '/')) {
                                Permalinks::rememberPrevious($current);
                            }

                            return $value;
                        }],
                ]],
                ['id' => 'optional', 'title' => 'Optional', 'description' => 'Custom structures for category and tag URLs. Leave blank for the defaults.', 'fields' => [
                    ['name' => 'category_prefix', 'label' => 'Category base', 'placeholder' => 'category', 'sanitize' => fn ($v) => trim(preg_replace('#[^a-z0-9\-/]#i', '', (string) $v), '/')],
                    ['name' => 'tag_prefix', 'label' => 'Tag base', 'placeholder' => 'tag', 'sanitize' => fn ($v) => trim(preg_replace('#[^a-z0-9\-/]#i', '', (string) $v), '/')],
                ]],
            ],
        ]);

        Panel::settingsPage('email', [
            'title' => 'Email Settings', 'menu_title' => 'Email', 'order' => 15,
            'description' => 'How the site sends email (password resets, notifications, extension emails). Leave “Mailer” on “Server default” to use the MAIL_* values in .env.',
            'sections' => [
                ['id' => 'sender', 'title' => 'Sender', 'fields' => [
                    ['name' => 'mail_from_name', 'label' => 'From name', 'placeholder' => 'Defaults to the site title'],
                    ['name' => 'mail_from_address', 'label' => 'From email', 'type' => 'email', 'rules' => 'nullable|email',
                        'description' => 'Use an address on your own domain (e.g. no-reply@yourdomain.com) so emails aren’t marked as spam.'],
                ]],
                ['id' => 'transport', 'title' => 'Mailer', 'fields' => [
                    ['name' => 'mail_mailer', 'label' => 'Mailer', 'type' => 'radio', 'default' => '',
                        'choices' => ['' => 'Server default (.env)', 'smtp' => 'SMTP server', 'sendmail' => 'Sendmail (PHP on this server)', 'log' => 'Don’t send — write emails to the log (testing)']],
                    ['name' => 'smtp_host', 'label' => 'SMTP host', 'placeholder' => 'smtp.gmail.com', 'depends_on' => ['field' => 'mail_mailer', 'value' => 'smtp']],
                    ['name' => 'smtp_port', 'label' => 'SMTP port', 'type' => 'number', 'default' => 587, 'width' => 'small', 'depends_on' => ['field' => 'mail_mailer', 'value' => 'smtp']],
                    ['name' => 'smtp_encryption', 'label' => 'Encryption', 'type' => 'radio', 'default' => 'tls',
                        'choices' => ['tls' => 'TLS / STARTTLS (port 587)', 'ssl' => 'SSL (port 465)', '' => 'None (port 25)'], 'depends_on' => ['field' => 'mail_mailer', 'value' => 'smtp']],
                    ['name' => 'smtp_username', 'label' => 'SMTP username', 'depends_on' => ['field' => 'mail_mailer', 'value' => 'smtp']],
                    ['name' => 'smtp_password', 'label' => 'SMTP password', 'type' => 'password',
                        'description' => 'Leave blank to keep the saved password.', 'depends_on' => ['field' => 'mail_mailer', 'value' => 'smtp']],
                ]],
                ['id' => 'test', 'title' => 'Send a test email', 'fields' => [
                    ['name' => null, 'type' => 'html', 'html' => fn () => '<form method="post" action="'.e(Panel::url('form')).'" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">'
                        .csrf_field().'<input type="hidden" name="handler" value="send_test_email">'
                        .'<input type="email" name="to" required value="'.e((string) (Account::user()?->email ?? Setting::get('owner_email'))).'">'
                        .'<button type="submit" class="pm-btn">Send test email</button></form>'
                        .'<p class="pm-help">Save your settings first, then send a test to confirm emails are delivered.</p>'],
                ]],
            ],
        ]);

        Panel::settingsPage('privacy', [
            'title' => 'Privacy', 'menu_title' => 'Privacy', 'order' => 70,
            'description' => 'Privacy laws in many countries require a page explaining what data your site collects. Write and publish one, then select it here so templates can link to it.',
            'sections' => [[
                'id' => 'policy', 'title' => 'Privacy Policy page', 'fields' => [
                    ['name' => 'privacy_page', 'label' => 'Privacy Policy page', 'type' => 'page', 'default' => 0, 'choices' => $pages],
                    ['name' => 'cookie_notice', 'label' => 'Cookie notice', 'type' => 'checkbox', 'default' => false, 'description' => 'Show a cookie consent notice on the front end (templates read this setting)'],
                    ['name' => 'cookie_notice_text', 'label' => 'Notice text', 'type' => 'textarea', 'default' => 'We use cookies to improve your experience on our site.',
                        'depends_on' => ['field' => 'cookie_notice', 'value' => true]],
                ],
            ]],
        ]);

        Panel::settingsPage('api', [
            'title' => 'API Settings', 'menu_title' => 'API', 'order' => 65,
            'description' => 'Let apps, headless front ends and other tools read and change your content. The REST API is always at /api/v1; GraphQL is optional.',
            'sections' => [
                [
                    'id' => 'graphql', 'title' => 'GraphQL', 'fields' => [
                        ['name' => 'graphql_enabled', 'label' => 'GraphQL API', 'type' => 'checkbox', 'default' => false,
                            'description' => 'Enable GraphQL API at /graphql (same accounts, API keys and permissions as the REST API)'],
                        ['name' => 'graphql_introspection', 'label' => 'Schema introspection', 'type' => 'checkbox', 'default' => true,
                            'description' => 'Let anyone read the schema (needed by tools like GraphiQL, Apollo and codegen). Administrators can always read it.',
                            'depends_on' => ['field' => 'graphql_enabled', 'value' => true]],
                        ['name' => 'graphql_status', 'label' => 'Status', 'type' => 'html', 'html' => fn () => static::graphqlStatusHtml()],
                    ],
                ],
                [
                    'id' => 'rest', 'title' => 'REST API', 'fields' => [
                        ['name' => 'rest_info', 'label' => 'Endpoint', 'type' => 'html', 'html' => fn () => '<p><code>'.e(url('/api/v1')).'</code></p><p>'
                            .e(__('Create API keys on each user\'s profile (Users → Profile → API keys). Read-only keys can query but not change anything.')).'</p>'],
                    ],
                ],
            ],
        ]);
    }

    /** Links to the sitemap and robots.txt on Configuration → Reading, and a note when a real robots.txt file hides the generated one. */
    public static function searchEngineFilesHtml(): string
    {
        $out = '<p>';
        $out .= \App\Cms\Seo\Sitemap::enabled()
            ? '<a href="'.e(url('/sitemap.xml')).'" target="_blank" rel="noopener">'.e(url('/sitemap.xml')).'</a><br>'
            : e(__('No sitemap is published.')).'<br>';
        $out .= '<a href="'.e(url('/robots.txt')).'" target="_blank" rel="noopener">'.e(url('/robots.txt')).'</a></p>';
        if (is_file(public_path('robots.txt'))) {
            $out .= '<p><strong>'.e(__('A robots.txt file in the public folder is used instead of these rules.')).'</strong> '
                .e(__('Delete public/robots.txt to use the generated one (it lists your sitemap).')).'</p>';
        }

        return $out;
    }

    /** Status line on Configuration → API. */
    public static function graphqlStatusHtml(): string
    {
        $endpoint = e(url('/graphql'));
        if (! \App\Cms\GraphQL\GraphQLServer::available()) {
            return '<p><strong style="color:#b32d2e">'.e(__('The GraphQL library is not installed.')).'</strong> '
                .e(__('Run "composer install" (or "composer require webonyx/graphql-php") in the site folder, then reload this page.')).'</p>';
        }
        if (! \App\Cms\GraphQL\GraphQLServer::switchedOn()) {
            return '<p>'.e(__('Off. Tick “GraphQL API” and save to turn it on.')).'</p>';
        }

        return '<p><strong style="color:#00a32a">'.e(__('On')).'</strong> — <code>POST '.$endpoint.'</code></p><p><a href="'.e(url('/admin/tools/graphql')).'">'
            .e(__('Open the GraphQL explorer')).' →</a></p>';
    }

    protected function formatChoices(array $formats): array
    {
        $out = [];
        foreach ($formats as $f) {
            $out[$f] = now()->format($f).'  ('.$f.')';
        }

        return $out;
    }

    /* ---------------------------------------------------------------------
     | Tools & dashboard
     * ------------------------------------------------------------------- */

    protected function tools(): void
    {
        Panel::tool('export', [
            'title' => 'Export', 'icon' => 'download', 'permission' => 'tools.export',
            'description' => 'Download your entries, pages, custom entry types, terms, comments and settings as a JSON file.',
            'url' => url('/admin/tools/export'), 'action_label' => 'Export content',
        ]);
        Panel::tool('import', [
            'title' => 'Import', 'icon' => 'upload', 'permission' => 'tools.import',
            'description' => 'Import content from a BoholwebCMS JSON export file.',
            'url' => url('/admin/tools/import'), 'action_label' => 'Import content',
        ]);
        Panel::tool('personal-data', [
            'title' => 'Export & Erase Personal Data', 'icon' => 'shield', 'permission' => 'privacy.manage',
            'description' => 'When someone asks for a copy of the personal data your site holds about them, or asks you to delete it (Data Privacy Act, GDPR), handle it here.',
            'url' => url('/admin/tools/personal-data'), 'action_label' => 'Open',
        ]);
        Panel::tool('system-status', [
            'title' => 'System Status', 'icon' => 'heart-pulse', 'permission' => 'tools.system_status',
            'description' => 'Checks your site for security and performance problems and lists everything about the server, database, extensions and template.',
            'url' => url('/admin/tools/system-status'), 'action_label' => 'View report',
        ]);
        Panel::tool('site-audit', [
            'title' => 'Site Audit', 'icon' => 'clipboard-check', 'permission' => 'tools.site_audit',
            'description' => 'One report on updates, security, SEO, speed, the template and extensions — with the server details. BoholwebAI can explain it and plan the fixes.',
            'url' => url('/admin/tools/site-audit'), 'action_label' => 'Run an audit',
        ]);
        if (\App\Cms\GraphQL\GraphQLServer::switchedOn()) {
            Panel::tool('graphql', [
                'title' => 'GraphQL Explorer', 'icon' => 'braces', 'permission' => 'settings.manage',
                'description' => 'Write and run GraphQL queries against this site, browse the schema and copy a ready curl command.',
                'url' => url('/admin/tools/graphql'), 'action_label' => 'Open explorer',
            ]);
        }
        Panel::tool('hooks-inspector', [
            'title' => 'Hooks Inspector', 'icon' => 'webhook', 'permission' => 'settings.manage',
            'description' => 'See every action, filter and shortcode registered on this request — handy when building extensions.',
            'url' => url('/admin/tools/hooks'), 'action_label' => 'Inspect hooks',
        ]);
        Panel::tool('scheduled-tasks', [
            'title' => 'Scheduled Tasks', 'icon' => 'clock', 'permission' => 'settings.manage',
            'description' => 'See, run and cancel the background tasks extensions have scheduled.',
            'url' => url('/admin/tools/scheduled-tasks'), 'action_label' => 'View actions',
        ]);
        Panel::tool('clear-cache', [
            'title' => 'Clear Cache', 'icon' => 'eraser', 'permission' => 'tools.clear_cache',
            'description' => 'Clear the application, view, route and config caches.',
            'url' => url('/admin/tools/clear-cache'), 'action_label' => 'Clear caches',
        ]);
    }

    protected function dashboardCards(): void
    {
        Panel::dashboardCard('welcome', ['title' => 'Welcome', 'component' => 'core/welcome', 'order' => 1, 'permission' => 'templates.customize']);
        Panel::dashboardCard('overview', ['title' => 'Site Overview', 'component' => 'core/overview', 'order' => 5, 'props' => fn () => $this->glance()]);
        Panel::dashboardCard('activity', ['title' => 'Activity', 'component' => 'core/activity', 'order' => 10, 'props' => fn () => $this->activity()]);
        Panel::dashboardCard('system_status', ['title' => 'System Status', 'component' => 'core/system-status', 'column' => 'side', 'order' => 1, 'permission' => 'tools.system_status',
            'props' => fn () => ['counts' => app(\App\Cms\Admin\SystemStatus::class)->summary()]]);
        Panel::dashboardCard('quick_entry', ['title' => 'Quick Entry', 'component' => 'core/quick-entry', 'column' => 'side', 'order' => 5, 'permission' => 'entries.edit',
            'props' => fn () => ['drafts' => Entry::where('type', 'entry')->where('status', 'draft')->where('author_id', Account::id())
                ->latest('updated_at')->limit(3)->get(['id', 'title', 'updated_at'])->map(fn ($p) => [
                    'id' => $p->id, 'title' => $p->title ?: '(no title)', 'date' => Site::date($p->updated_at), 'edit_url' => url('/admin/content/entry/'.$p->id.'/edit'),
                ])]]);
    }

    protected function glance(): array
    {
        $items = [];
        foreach (app(EntryTypeRegistry::class)->all() as $name => $type) {
            // Only what this person may work with: a role without pages.edit doesn't see the page count.
            if (! $type['admin_ui'] || ! \App\Sdk\Account::can($type['permissions']['edit'] ?? 'entries.edit')) {
                continue;
            }
            $items[] = [
                'label' => $type['label'],
                'count' => Entry::where('type', $name)->where('status', 'publish')->count(),
                'url' => url('/admin/content/'.$name),
                'icon' => $type['icon'],
            ];
        }
        $moderate = \App\Sdk\Account::can('comments.moderate');
        if ($moderate) {
            $items[] = ['label' => 'Comments', 'count' => Comment::where('status', 'approved')->count(), 'url' => url('/admin/comments'), 'icon' => 'message-square'];
        }
        $pending = $moderate ? Comment::where('status', 'pending')->count() : 0;

        $template = app(\App\Cms\Extensions\TemplateManager::class)->active();

        return [
            'items' => Hook::process('dashboard:overview', $items),
            'pending_comments' => $pending,
            'template' => $template['name'] ?? null,
            'version' => Site::version(),
            'search_discouraged' => (bool) Setting::get('discourage_search_engines'),
        ];
    }

    protected function activity(): array
    {
        $map = fn ($p) => [
            'id' => $p->id,
            'title' => $p->title ?: '(no title)',
            'date' => Site::date($p->published_at, 'M j, g:i a'),
            'edit_url' => url('/admin/content/'.$p->type.'/'.$p->id.'/edit'),
        ];

        // Only entry types this person may edit, and comments only for people who moderate them.
        $types = [];
        foreach (app(EntryTypeRegistry::class)->all() as $name => $type) {
            if (($type['admin_ui'] ?? true) && \App\Sdk\Account::can($type['permissions']['edit'] ?? 'entries.edit')) {
                $types[] = $name;
            }
        }
        $moderate = \App\Sdk\Account::can('comments.moderate');

        return [
            'scheduled' => Entry::where('status', 'future')->whereIn('type', $types ?: ['__none__'])->orderBy('published_at')->limit(5)->get()->map($map),
            'recent' => Entry::where('status', 'publish')->whereIn('type', array_values(array_intersect(['entry', 'page'], $types)) ?: ['__none__'])->latest('published_at')->limit(5)->get()->map($map),
            'show_comments' => $moderate,
            'comments' => ! $moderate ? [] : Comment::with('entry:id,title,type')->whereIn('status', ['approved', 'pending'])->latest()->limit(5)->get()->map(fn ($c) => [
                'id' => $c->id,
                'author' => $c->author_name ?? $c->user?->name,
                'excerpt' => \Illuminate\Support\Str::limit(strip_tags($c->content), 90),
                'status' => $c->status,
                'entry' => $c->entry?->title,
                'entry_url' => $c->entry ? url('/admin/content/'.$c->entry->type.'/'.$c->entry->id.'/edit') : null,
            ]),
        ];
    }
}
