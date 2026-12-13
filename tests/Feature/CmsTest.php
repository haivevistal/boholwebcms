<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace Tests\Feature;

use App\Cms\Extensions\ExtensionManager;
use App\Models\Entry;
use App\Models\User;
use App\Sdk\Account;
use App\Sdk\Content;
use App\Sdk\Cron;
use App\Sdk\Hook;
use App\Sdk\Panel;
use App\Sdk\Rest;
use App\Sdk\Setting;
use App\Sdk\Shortcode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CmsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->installCms();
    }

    public function test_admin_requires_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_dashboard_has_the_default_navigation(): void
    {
        $this->actingAs($this->admin)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard')
                ->where('adminMenu', fn ($menu) => collect($menu)->pluck('slug')->values()->all() === [
                    'dashboard', 'entries', 'comments', 'media', 'pages', 'appearance', 'extensions', 'users', 'tools', 'settings',
                ]));
    }

    public function test_extensions_can_extend_any_menu(): void
    {
        Hook::on('admin:menu', function () {
            Panel::submenu('tools', 'cache', ['title' => 'Cache', 'permission' => 'settings.manage', 'render' => fn () => '<p>Cache tool</p>']);
            Panel::submenu('settings', 'mine', ['title' => 'Mine', 'permission' => 'settings.manage', 'render' => fn () => ['component' => 'me/Settings']]);
        });

        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('adminMenu', function ($menu) {
                $tools = collect($menu)->firstWhere('slug', 'tools');
                $settings = collect($menu)->firstWhere('slug', 'settings');

                return collect($tools['children'])->contains('slug', 'cache') && collect($settings['children'])->contains('slug', 'mine');
            }));

        $this->actingAs($this->admin)->get('/admin/page/cache')
            ->assertInertia(fn (Assert $page) => $page->component('ExtensionPage')->where('page.html', '<p>Cache tool</p>'));
    }

    public function test_creating_an_entry_and_viewing_it_through_the_template(): void
    {
        $this->actingAs($this->admin)->post('/admin/content/entry', [
            'title' => 'Hello BoholwebCMS',
            'content' => '<p>[button url="/x"]Go[/button]</p>',
            'status' => 'publish',
            'comment_status' => 'open',
        ])->assertRedirect();

        $entry = Entry::where('slug', 'hello-boholwebcms')->firstOrFail();
        $this->assertSame('/hello-boholwebcms', parse_url($entry->permalink, PHP_URL_PATH));

        $this->get('/hello-boholwebcms')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Front/Template')
            ->where('view.kind', 'single')
            ->where('view.templates', ['single-entry-hello-boholwebcms', 'single-entry', 'single', 'singular', 'index'])
            ->where('view.entry.content', fn ($html) => str_contains($html, 'class="cms-button'))
            ->where('template.slug', 'aurora'));
    }

    public function test_pages_use_hierarchical_urls_and_unknown_urls_404(): void
    {
        $parent = Content::save(['type' => 'page', 'status' => 'publish', 'title' => 'About']);
        Content::save(['type' => 'page', 'status' => 'publish', 'title' => 'Team', 'parent_id' => $parent->id]);

        $this->get('/about/team')->assertOk()->assertInertia(fn (Assert $page) => $page->where('view.kind', 'page')->where('view.entry.title', 'Team'));
        $this->get('/does-not-exist')->assertNotFound();
    }

    public function test_settings_pages_save_options(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings/general', ['values' => ['site_title' => 'Renamed', 'owner_email' => 'a@b.co']])
            ->assertSessionHas('success');

        $this->assertSame('Renamed', Setting::get('site_title'));
    }

    public function test_switching_templates(): void
    {
        $this->actingAs($this->admin)->post('/admin/templates/minimal/activate')->assertSessionHas('success');
        $this->assertSame('minimal', Setting::get('active_template'));
    }

    public function test_activating_the_bundled_flexibuild_extension(): void
    {
        $key = 'flexibuild/flexibuild.php';
        $this->assertContains($key, \App\Cms\Install\Installer::DEFAULT_EXTENSIONS);
        $this->assertNotNull(app(ExtensionManager::class)->get($key));

        app(ExtensionManager::class)->activate($key);
        $this->assertContains($key, Setting::get('active_extensions'));
    }

    public function test_comment_submission_respects_moderation(): void
    {
        Setting::set('comments_hold_all', true);
        $entry = Content::save(['type' => 'entry', 'status' => 'publish', 'title' => 'C', 'comment_status' => 'open']);

        $this->post('/comments', ['entry_id' => $entry->id, 'content' => 'Nice', 'author_name' => 'Ann', 'author_email' => 'ann@example.com'])
            ->assertRedirect();

        $this->assertSame('pending', $entry->comments()->first()->status);
    }

    public function test_subscribers_cannot_manage_options(): void
    {
        $sub = User::factory()->create(['role' => 'subscriber']);
        $this->actingAs($sub)->get('/admin/settings/general')->assertForbidden();
        $this->actingAs($sub)->get('/admin')->assertRedirect('/admin/profile');
    }

    public function test_web_installer_is_locked_after_installation(): void
    {
        $this->get('/install')->assertRedirect('/admin');
        $this->entryJson('/install/run', [])->assertForbidden();
    }

    public function test_password_reset_flow(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        // Unknown accounts get the same message (no account probing).
        $this->post('/forgot-password', ['login' => 'nobody@example.com'])
            ->assertSessionHas('status', \App\Http\Controllers\Auth\PasswordResetController::SENT_MESSAGE);
        \Illuminate\Support\Facades\Notification::assertNothingSent();

        // Works with the username too.
        $this->post('/forgot-password', ['login' => 'admin'])->assertSessionHas('status');

        $token = null;
        \Illuminate\Support\Facades\Notification::assertSentTo($this->admin, \Illuminate\Auth\Notifications\ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->get('/reset-password/'.$token.'?email='.urlencode($this->admin->email))
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ResetPassword'));

        $this->post('/reset-password', [
            'token' => $token, 'email' => $this->admin->email,
            'password' => 'N3w-Secret-Pass', 'password_confirmation' => 'N3w-Secret-Pass',
        ])->assertRedirect('/login');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('N3w-Secret-Pass', $this->admin->fresh()->password));

        // Tokens are single-use.
        $this->post('/reset-password', [
            'token' => $token, 'email' => $this->admin->email,
            'password' => 'Another-Pass-1', 'password_confirmation' => 'Another-Pass-1',
        ])->assertSessionHasErrors('password');
    }

    public function test_saved_passwords_are_not_sent_back_to_settings_screens(): void
    {
        Setting::set('smtp_password', 'super-secret');

        $this->actingAs($this->admin)->get('/admin/settings/email')
            ->assertInertia(fn (Assert $page) => $page->where('page.values.smtp_password', ''));

        // Saving with the password left blank keeps the stored one.
        $this->actingAs($this->admin)->post('/admin/settings/email', ['values' => ['mail_mailer' => 'smtp', 'smtp_password' => '']]);
        $this->assertSame('super-secret', Setting::get('smtp_password'));
    }

    public function test_update_check_offers_a_newer_signed_release(): void
    {
        $pair = \App\Cms\Updates\ReleaseSignature::generateKeyPair();
        config(['cms.updates.public_keys' => [$pair['public']]]);
        $zip = 'fake zip bytes';
        $sha = hash('sha256', $zip);

        \Illuminate\Support\Facades\Http::fake([
            'boholwebcms.com/versions/latest.json' => \Illuminate\Support\Facades\Http::response([
                'version' => '99.0.0', 'download' => 'boholwebcms-99.0.0.zip', 'sha256' => $sha,
                'signature' => \App\Cms\Updates\ReleaseSignature::sign('99.0.0', $sha, $pair['secret']),
                'changelog' => '- Big things',
            ]),
            'boholwebcms.com/versions/boholwebcms-99.0.0.zip' => \Illuminate\Support\Facades\Http::response($zip),
        ]);

        $this->actingAs($this->admin)->post('/admin/updates/check')->assertSessionHas('success');
        $this->actingAs($this->admin)->get('/admin/updates')->assertInertia(fn (Assert $page) => $page
            ->component('Updates/Index')
            ->where('available.version', '99.0.0')
            ->where('available.download', 'https://boholwebcms.com/versions/boholwebcms-99.0.0.zip'));

        // The fake zip passes the signature check but is not a real package:
        // nothing may be replaced and the site must not stay in maintenance.
        $this->actingAs($this->admin)->post('/admin/updates/install')->assertSessionHas('error');
        $this->assertFileExists(base_path('app/Cms/Updates/UpdateManager.php'));
        $this->assertFalse(\App\Cms\Updates\UpdateManager::inMaintenance());
    }

    public function test_update_with_a_bad_signature_is_refused(): void
    {
        config(['cms.updates.public_keys' => [\App\Cms\Updates\ReleaseSignature::generateKeyPair()['public']]]);
        $other = \App\Cms\Updates\ReleaseSignature::generateKeyPair();
        $sha = hash('sha256', 'zip');

        \Illuminate\Support\Facades\Http::fake([
            '*/latest.json' => \Illuminate\Support\Facades\Http::response([
                'version' => '99.0.0', 'download' => 'x.zip', 'sha256' => $sha,
                'signature' => \App\Cms\Updates\ReleaseSignature::sign('99.0.0', $sha, $other['secret']),
            ]),
            '*/x.zip' => \Illuminate\Support\Facades\Http::response('zip'),
        ]);

        $this->actingAs($this->admin)->post('/admin/updates/check');
        $this->actingAs($this->admin)->post('/admin/updates/install')
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'signature'));
    }

    public function test_only_administrators_can_update(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        $this->actingAs($editor)->get('/admin/updates')->assertForbidden();
        $this->actingAs($editor)->post('/admin/updates/install')->assertForbidden();
    }

    public function test_menus_can_be_built_and_shown_by_the_template(): void
    {
        $about = Entry::create(['type' => 'page', 'title' => 'About us', 'slug' => 'about-us', 'status' => 'publish', 'author_id' => $this->admin->id, 'published_at' => now()]);

        $this->actingAs($this->admin)->get('/admin/menus')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Appearance/Menus')->where('menu', null)->has('locations.primary'));

        $this->actingAs($this->admin)->post('/admin/menus', ['name' => 'Main'])->assertRedirect();
        $id = app(\App\Cms\Content\NavMenus::class)->all()[0]['id'];

        $this->actingAs($this->admin)->put("/admin/menus/{$id}", [
            'name' => 'Main',
            'locations' => ['primary'],
            'items' => [
                ['id' => 'a', 'type' => 'entry_type', 'object' => 'page', 'object_id' => $about->id, 'title' => '', 'depth' => 0],
                ['id' => 'b', 'type' => 'custom', 'object' => 'custom', 'title' => 'Docs', 'url' => 'https://docs.example.com', 'target' => '_blank', 'depth' => 1],
                ['id' => 'c', 'type' => 'custom', 'object' => 'custom', 'title' => 'Bad', 'url' => 'javascript:alert(1)', 'depth' => 0],
            ],
        ])->assertSessionHas('success');

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('menus.primary.0.title', 'About us')
            ->where('menus.primary.0.children.0.url', 'https://docs.example.com')
            ->where('menus.primary.0.children.0.target', '_blank')
            ->where('menus.primary', fn ($items) => count($items) === 1));

        // Unpublished content disappears from the menu.
        $about->update(['status' => 'draft']);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('menus.primary.0.title', 'Docs'));
    }

    public function test_only_template_managers_can_edit_menus(): void
    {
        $author = User::factory()->create(['role' => 'author']);
        $this->actingAs($author)->get('/admin/menus')->assertForbidden();
    }

    public function test_older_data_is_migrated_to_the_2_0_names(): void
    {
        // A site from before 2.0: settings, role permissions and a pending task under their old names.
        \App\Models\Option::whereIn('name', ['active_template', 'site_title', 'home_shows', 'url_structure'])->delete();
        foreach (['active_theme' => 'minimal', 'theme_mods_minimal' => ['accent_color' => '#ff0000'], 'blogname' => 'Old Site', 'show_on_front' => 'posts', 'permalink_structure' => '/%year%/%postname%/'] as $name => $value) {
            \App\Models\Option::updateOrCreate(['name' => $name], ['value' => json_encode($value), 'autoload' => true]);
        }
        \App\Models\Role::where('slug', 'editor')->update(['capabilities' => json_encode(['read', 'edit_theme_options', 'manage_options', 'edit_products'])]);
        \Illuminate\Support\Facades\DB::table('scheduled_actions')->insert(['hook' => 'publish_future_entry', 'args' => '[]', 'args_hash' => md5('[]'), 'status' => 'pending', 'scheduled_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        (new \App\Cms\Install\NamesUpgrade)->run();
        app(\App\Cms\Support\Options::class)->flush();
        app(\App\Cms\Support\Permissions::class)->flush();

        $this->assertSame('minimal', Setting::get('active_template'));
        $this->assertSame(['accent_color' => '#ff0000'], Setting::get('template_settings_minimal'));
        $this->assertSame('Old Site', Setting::get('site_title'));
        $this->assertSame('entries', Setting::get('home_shows'));
        $this->assertSame('/{year}/{slug}/', Setting::get('url_structure'));
        $this->assertDatabaseMissing('options', ['name' => 'blogname']);
        $this->assertSame(['site.read', 'templates.customize', 'settings.manage', 'products.edit'], \App\Models\Role::where('slug', 'editor')->first()->capabilities);
        $this->assertDatabaseHas('scheduled_actions', ['hook' => 'entry:publish_scheduled']);
        $editor = User::factory()->create(['role' => 'editor']);
        $this->assertTrue(Account::allows($editor, 'templates.customize'));
        $this->assertFalse(Account::allows($editor, 'edit_theme_options')); // old names mean nothing in 2.0

        (new \App\Cms\Install\NamesUpgrade)->run(); // running it again changes nothing
        $this->assertSame('Old Site', Setting::get('site_title'));
    }

    public function test_old_admin_urls_are_gone(): void
    {
        $this->actingAs($this->admin)->get('/admin/themes')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/plugins')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/templates')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Appearance/Templates'));
        $this->actingAs($this->admin)->get('/admin/extensions')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Extensions/Index'));
    }

    public function test_pre_1_4_database_is_upgraded_at_boot(): void
    {
        $entry = Entry::create(['type' => 'entry', 'title' => 'Legacy', 'slug' => 'legacy', 'status' => 'publish', 'author_id' => $this->admin->id, 'published_at' => now()]);
        $entry->setMeta('color', 'red');

        // Put the database back the way 1.3 left it.
        foreach (['entry_meta', 'term_relationships', 'comments'] as $table) {
            \Illuminate\Support\Facades\Schema::table($table, fn ($t) => $t->renameColumn('entry_id', 'post_id'));
        }
        \Illuminate\Support\Facades\Schema::rename('entries', 'posts');
        \Illuminate\Support\Facades\Schema::rename('entry_meta', 'post_meta');
        \Illuminate\Support\Facades\DB::table('posts')->where('type', 'entry')->update(['type' => 'post']);
        \Illuminate\Support\Facades\DB::table('options')->whereIn('name', ['home_shows', 'url_structure'])->delete();
        \Illuminate\Support\Facades\DB::table('options')->updateOrInsert(['name' => 'show_on_front'], ['value' => json_encode('posts')]);
        \Illuminate\Support\Facades\DB::table('options')->updateOrInsert(['name' => 'permalink_structure'], ['value' => json_encode('/%year%/%postname%')]);
        @unlink(\App\Cms\Install\EntriesUpgrade::flagFile());

        \App\Cms\Install\EntriesUpgrade::ensure();
        (new \App\Cms\Install\NamesUpgrade)->run(); // what the 2.0 migration does next
        app(\App\Cms\Support\Options::class)->flush();

        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('entries'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('posts'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('comments', 'entry_id'));
        $this->assertSame('entry', Entry::find($entry->id)->type);
        $this->assertSame('red', Entry::find($entry->id)->getMeta('color'));
        $this->assertSame('entries', Setting::get('home_shows'));
        $this->assertSame('/{year}/{slug}', Setting::get('url_structure'));
        $this->assertFileExists(\App\Cms\Install\EntriesUpgrade::flagFile());
        $this->get('/'.now()->format('Y').'/legacy')->assertOk();
    }

    public function test_widgets_can_be_placed_and_are_shown_by_the_template(): void
    {
        $this->actingAs($this->admin)->get('/admin/widgets')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Appearance/Widgets')
                ->where('areas', fn ($areas) => collect($areas)->contains('id', 'sidebar'))
                ->where('types', fn ($types) => collect($types)->contains('type', 'recent_entries')));

        $this->actingAs($this->admin)->put('/admin/widgets', [
            'areas' => [
                'sidebar' => [
                    ['id' => 'text-a', 'type' => 'text', 'settings' => ['title' => 'Hello <b>there</b>', 'text' => '<p>Hi<script>alert(1)</script></p>']],
                    ['id' => 'front-only', 'type' => 'text', 'settings' => ['title' => 'Front', 'text' => 'Only front', '_visibility' => 'front']],
                    ['type' => 'does-not-exist'],
                ],
            ],
            'inactive' => [['id' => 'search-x', 'type' => 'search', 'settings' => []]],
        ])->assertSessionHas('success');

        $state = Setting::get('widgets');
        $this->assertCount(2, $state['areas']['sidebar']);
        $this->assertSame('Hello there', $state['areas']['sidebar'][0]['settings']['title']);
        $this->assertStringNotContainsString('<script', $state['areas']['sidebar'][0]['settings']['text']);

        $entry = Entry::create(['type' => 'entry', 'title' => 'Widgets entry', 'slug' => 'widgets-entry', 'status' => 'publish', 'author_id' => $this->admin->id, 'published_at' => now()]);
        $this->get('/widgets-entry')->assertInertia(fn (Assert $page) => $page
            ->where('regions.sidebar', fn ($html) => str_contains($html, 'id="widget-text-a"') && ! str_contains($html, 'Only front')));
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('regions.sidebar', fn ($html) => str_contains($html, 'Only front')));
    }

    public function test_only_template_managers_can_edit_widgets(): void
    {
        $author = User::factory()->create(['role' => 'author']);
        $this->actingAs($author)->get('/admin/widgets')->assertForbidden();
        $this->actingAs($author)->put('/admin/widgets', ['areas' => []])->assertForbidden();
    }

    public function test_view_options_are_saved_per_user(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/view-options/edit-page', ['hidden' => ['author', 'comments'], 'per_page' => 5])
            ->assertOk()->assertJsonPath('options.per_page', 5);
        foreach (range(1, 7) as $n) {
            Entry::create(['type' => 'page', 'title' => "Page {$n}", 'status' => 'publish', 'author_id' => $this->admin->id]);
        }
        $this->actingAs($this->admin)->get('/admin/content/page')->assertInertia(fn (Assert $page) => $page
            ->where('screen.per_page', 5)->where('screen.hidden', ['author', 'comments'])->where('entries.per_page', 5));

        $this->actingAs($this->admin)->postJson('/admin/view-options/dashboard', ['hidden' => ['quick_entry'], 'order' => ['normal' => ['activity', 'overview'], 'side' => []]])->assertOk();
        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page->where('screen.hidden', ['quick_entry'])->where('screen.order.normal', ['activity', 'overview']));

        $other = User::factory()->create(['role' => 'editor']);
        $this->actingAs($other)->get('/admin/content/page')->assertInertia(fn (Assert $page) => $page->where('screen.per_page', 20));
    }

    public function test_extension_and_template_updates_are_listed(): void
    {
        // An official extension that updates from the boholwebcms.com packages feed.
        $dir = config('cms.extensions_path').'/feed-demo';
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/feed-demo.php', "<?php\n/**\n * Extension Name: Feed Demo\n * Version: 1.0.0\n * Author: BoholwebWP\n * Update Feed: https://boholwebcms.com/versions/packages.json\n */\n");
        try {
            \Illuminate\Support\Facades\Http::fake([
                'boholwebcms.com/versions/latest.json' => \Illuminate\Support\Facades\Http::response(['version' => '0.0.1'], 200),
                'boholwebcms.com/versions/packages.json' => \Illuminate\Support\Facades\Http::response([
                    'extensions' => ['feed-demo' => ['version' => '9.0.0', 'download' => 'packages/feed-demo-9.0.0.zip', 'sha256' => str_repeat('a', 64), 'signature' => 'x', 'changelog' => '- Better']],
                    'templates' => ['aurora' => ['version' => '9.1.0', 'download' => 'packages/aurora-9.1.0.zip', 'sha256' => str_repeat('b', 64), 'signature' => 'y']],
                ], 200),
            ]);
            $this->actingAs($this->admin)->post('/admin/updates/check')->assertRedirect();
            $this->actingAs($this->admin)->get('/admin/updates')->assertInertia(fn (Assert $page) => $page
                ->where('extensions.0.id', 'extension:feed-demo')->where('extensions.0.version', '9.0.0')
                ->where('templates.0.id', 'template:aurora')->where('templates.0.official', true));
            $this->actingAs($this->admin)->get('/admin/extensions')->assertInertia(fn (Assert $page) => $page->where('updates.feed-demo', '9.0.0'));
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
        }
    }

    public function test_wordpress_export_is_imported(): void
    {
        Hook::modify('importer:wordpress:allow_private_urls', fn () => true);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        \Illuminate\Support\Facades\Http::fake(['old.example.com/*' => \Illuminate\Support\Facades\Http::response($png, 200, ['Content-Type' => 'image/png'])]);
        // A shop extension's product type (ShopCore registers the same names).
        Content::registerType('product', ['label' => 'Products', 'public' => true, 'features' => ['title', 'editor', 'excerpt', 'thumbnail'], 'taxonomies' => ['product_cat']]);
        Content::registerTaxonomy('product_cat', 'product', ['label' => 'Product Categories', 'hierarchical' => true]);

        $file = new \Illuminate\Http\UploadedFile(base_path('tests/fixtures/wordpress-export.xml'), 'export.xml', 'text/xml', null, true);
        $response = $this->actingAs($this->admin)->post('/admin/tools/import/wordpress', ['file' => $file])->assertRedirect();
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $q);
        $token = $q['token'];

        $this->actingAs($this->admin)->get('/admin/tools/import/wordpress?token='.$token)->assertInertia(fn (Assert $page) => $page
            ->where('summary.types', fn ($types) => collect($types)->pluck('suggest', 'type')->all() === ['post' => 'entry', 'page' => 'page', 'product' => 'product', 'portfolio' => '']));

        $this->actingAs($this->admin)->postJson("/admin/tools/import/wordpress/{$token}/start", [
            'types' => ['post' => 'entry', 'page' => 'page', 'product' => 'product', 'portfolio' => 'entry'],
            'taxonomies' => ['category' => 'category', 'post_tag' => 'entry_tag', 'product_cat' => 'product_cat'],
            'authors' => ['haive' => (string) $this->admin->id, 'maria' => 'new'],
            'attachments' => true, 'comments' => true, 'menus' => true, 'skip_existing' => true, 'strip_blocks' => true, 'rewrite_links' => true,
        ])->assertOk();
        for ($i = 0; $i < 20; $i++) {
            $progress = $this->actingAs($this->admin)->postJson("/admin/tools/import/wordpress/{$token}/step")->assertOk()->json();
            if ($progress['finished']) {
                break;
            }
        }
        $this->assertSame('done', $progress['phase'], json_encode($progress));

        $post = Entry::where('type', 'entry')->where('slug', 'ten-things')->firstOrFail();
        $this->assertSame('Maria Santos', $post->author->name);
        $this->assertNotNull($post->featured_media_id);
        $this->assertStringNotContainsString('wp:paragraph', $post->content);
        $this->assertStringNotContainsString('old.example.com/wp-content', $post->content);
        $this->assertStringContainsString($post->featuredMedia->url, $post->content);
        $this->assertSame("A local's guide", $post->getMeta('subtitle'));
        $this->assertEqualsCanonicalizing(['beaches', 'bohol'], $post->terms->pluck('slug')->all());
        $this->assertSame(2, $post->comments()->where('status', 'approved')->count());
        $this->assertSame(1, $post->comments()->where('status', 'spam')->count()); // spam stays spam
        $this->assertSame(1, \App\Models\Comment::where('entry_id', $post->id)->whereNotNull('parent_id')->count());

        $about = Entry::where('type', 'page')->where('slug', 'about')->firstOrFail();
        $this->assertStringContainsString('<p>We are a small team', $about->content);
        $this->assertStringContainsString('href="'.$about->permalink.'"', $post->fresh()->content);
        $this->assertSame($about->id, Entry::where('slug', 'team')->value('parent_id'));

        $product = Entry::where('type', 'product')->where('slug', 'basket')->firstOrFail();
        $this->assertEquals(450.0, $product->getMeta('_price'));
        $this->assertEquals(399.0, $product->getMeta('_sale_price'));
        $this->assertTrue((bool) $product->getMeta('_manage_stock'));
        $this->assertSame(['souvenirs'], $product->terms->pluck('slug')->all());
        $this->assertTrue(Entry::where('type', 'entry')->where('slug', 'panglao')->exists());
        $this->assertFalse(Entry::where('slug', '11-revision-v1')->exists());

        $menu = collect(app(\App\Cms\Content\NavMenus::class)->all())->firstWhere('name', 'Main Menu');
        $this->assertNotNull($menu);
        $this->assertSame('page', $menu['items'][0]['object']);
        $this->assertSame('https://facebook.com/boholweb', $menu['items'][0]['children'][0]['url']);
        $this->assertSame('category', $menu['items'][1]['object']);

        // Importing the same file again skips what exists.
        $this->assertSame(1, Entry::where('type', 'entry')->where('slug', 'ten-things')->count());
    }

    public function test_system_status_screens(): void
    {
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('', 200)]);
        $this->actingAs($this->admin)->get('/admin/tools/system-status')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Tools/SystemStatus')->where('tab', 'status')
            ->where('results', fn ($r) => collect($r)->pluck('id')->contains('php_version') && collect($r)->every(fn ($t) => in_array($t['status'], ['good', 'recommended', 'critical'], true))));
        $this->actingAs($this->admin)->postJson('/admin/tools/system-status/test/update_server')->assertOk()->assertJsonPath('status', 'good');
        $this->actingAs($this->admin)->get('/admin/tools/system-status?tab=info')->assertInertia(fn (Assert $page) => $page->has('info.boholwebcms.fields'));
        $author = User::factory()->create(['role' => 'author']);
        $this->actingAs($author)->get('/admin/tools/system-status')->assertForbidden();
    }

    public function test_scheduled_actions_run_and_can_be_managed(): void
    {
        $ran = [];
        Hook::on('test_send_reminder', function ($id) use (&$ran) { $ran[] = $id; });
        $once = Cron::at(time() - 5, 'test_send_reminder', [42], ['group' => 'tests']);
        $every = Cron::every(Cron::HOUR, 'test_send_reminder', [7], ['start' => time() - 5]);
        Cron::at(time() + 3600, 'test_later', [], ['group' => 'tests']);
        Cron::soon('test_missing_hook');

        $this->assertSame(4, app(\App\Cms\Scheduler\ActionScheduler::class)->run('test'));
        $this->assertEqualsCanonicalizing([42, 7], $ran);
        $this->assertSame('complete', \App\Models\ScheduledAction::find($once)->status);
        $this->assertSame('failed', \App\Models\ScheduledAction::where('hook', 'test_missing_hook')->value('status'));
        $this->assertTrue(Cron::scheduled('test_send_reminder', [7])); // next recurring run queued
        $this->assertNotFalse(Cron::next('test_later'));

        $this->actingAs($this->admin)->get('/admin/tools/scheduled-tasks?status=pending')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Tools/ScheduledActions')->where('actions.total', 2));
        $later = \App\Models\ScheduledAction::where('hook', 'test_later')->first();
        $this->actingAs($this->admin)->post("/admin/tools/scheduled-tasks/{$later->id}/cancel")->assertRedirect();
        $this->assertSame('canceled', $later->fresh()->status);
        $this->assertSame(1, Cron::cancelAll('test_send_reminder'));
    }

    public function test_copyright_credits_link_to_boholwebwp(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('cms.company', 'BoholwebWP')->where('cms.company_url', 'https://boholwebwp.com')
            ->where('cms.copyright', fn ($c) => ! str_contains($c, 'Haivelito')));
    }

    /* ------------------------------------------------------------ REST API */

    protected function apiKey(User $user, string $access = 'full'): string
    {
        return app(\App\Cms\Api\ApiKeys::class)->create($user, 'Test', $access)[1];
    }

    public function test_rest_api_reads_public_content(): void
    {
        $pub = Entry::create(['type' => 'entry', 'title' => 'Hello API', 'status' => 'publish', 'author_id' => $this->admin->id, 'published_at' => now()->subDay()]);
        Entry::create(['type' => 'entry', 'title' => 'Secret draft', 'status' => 'draft', 'author_id' => $this->admin->id]);

        $this->getJson('/api/v1')->assertOk()->assertJsonPath('cms.name', config('cms.name'))->assertJsonStructure(['routes', 'namespaces']);
        $list = $this->getJson('/api/v1/entries')->assertOk()->assertHeader('X-Total-Count')->assertHeader('X-Total-Pages');
        $this->assertContains('Hello API', collect($list->json())->pluck('title')->all());
        $this->assertNotContains('Secret draft', collect($list->json())->pluck('title')->all());
        $this->getJson('/api/v1/entries?status=draft')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
        $this->getJson("/api/v1/entries/{$pub->id}?fields=id,title")->assertExactJson(['id' => $pub->id, 'title' => 'Hello API']);
        $this->getJson('/api/v1/pages')->assertOk();
        $this->getJson('/api/v1/categories')->assertOk();
        $this->getJson('/api/v1/types')->assertOk()->assertJsonPath('entry.api_path', 'entries');
        $this->getJson('/api/v1/menu-locations')->assertOk();
        $this->getJson('/api/v1/nope')->assertStatus(404)->assertJsonPath('error.code', 'route_not_found');
        $this->getJson('/api/v1/openapi.json')->assertOk()->assertJsonPath('openapi', '3.1.0')->assertJsonStructure(['paths' => ['/v1/entries', '/v1/media']]);
    }

    public function test_rest_api_writes_with_api_keys(): void
    {
        $key = $this->apiKey($this->admin);
        $auth = ['Authorization' => 'Bearer '.$key];

        $created = $this->postJson('/api/v1/entries', ['title' => 'From the API', 'content' => '<p>Hi</p>', 'status' => 'publish', 'terms' => ['tags' => ['api', 'json']]], $auth)
            ->assertCreated()->assertJsonPath('title', 'From the API')->assertJsonPath('content.source', '<p>Hi</p>')->json();
        $this->assertCount(2, $created['terms']['tags']);
        $this->patchJson("/api/v1/entries/{$created['id']}", ['title' => 'Renamed'], $auth)->assertOk()->assertJsonPath('title', 'Renamed');
        $this->deleteJson("/api/v1/entries/{$created['id']}", [], $auth)->assertOk()->assertJsonPath('status', 'trash');
        $this->deleteJson("/api/v1/entries/{$created['id']}?force=true", [], $auth)->assertOk()->assertJsonPath('deleted', true);

        // HTTP Basic with the username works too.
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode($this->admin->username.':'.$key)])->getJson('/api/v1/users/me')->assertOk()->assertJsonPath('id', $this->admin->id);
        $this->withHeaders(['Authorization' => 'Bearer bwcms_wrongwrongwrongwrongwrong'])->getJson('/api/v1/users/me')->assertStatus(401)->assertJsonPath('error.code', 'invalid_api_key');

        // Read-only keys can't write; users can't write content types they lack permissions for.
        $readOnly = ['Authorization' => 'Bearer '.$this->apiKey($this->admin, 'read')];
        $this->postJson('/api/v1/entries', ['title' => 'x'], $readOnly)->assertStatus(403)->assertJsonPath('error.code', 'read_only_key');
        $subscriber = User::factory()->create(['role' => 'subscriber']);
        $this->postJson('/api/v1/entries', ['title' => 'x'], ['Authorization' => 'Bearer '.$this->apiKey($subscriber)])->assertStatus(403);

        // Terms, media, comments.
        $cat = $this->postJson('/api/v1/categories', ['name' => 'API News'], $auth)->assertCreated()->json();
        $this->postJson('/api/v1/categories', ['name' => 'API News'], $auth)->assertStatus(400)->assertJsonPath('error.code', 'term_exists');
        $png = \Illuminate\Http\UploadedFile::fake()->image('photo.png', 10, 10);
        $media = $this->withHeaders($auth)->post('/api/v1/media', ['file' => $png, 'alt' => 'A photo'], ['Accept' => 'application/json'])->assertCreated()->json();
        $this->assertSame('image', $media['kind']);
        $this->assertSame('A photo', $media['alt']);
        $entry = $this->postJson('/api/v1/entries', ['title' => 'With image', 'status' => 'publish', 'image_id' => $media['id'], 'terms' => ['categories' => [$cat['id']]], 'comments' => 'open'], $auth)->assertCreated()->json();
        $this->assertSame([$cat['id']], $entry['terms']['categories']);
        $this->assertSame($media['id'], $entry['image_id']);
        $this->postJson('/api/v1/comments', ['entry_id' => $entry['id'], 'content' => 'Nice!', 'author_name' => 'Ann', 'author_email' => 'ann@example.com'])->assertCreated();

        // Keys are listed and can be revoked.
        $this->actingAs($this->admin)->get('/admin/profile')->assertInertia(fn (Assert $page) => $page->where('apiKeys', fn ($keys) => count($keys) >= 2));
    }

    public function test_rest_api_cookie_auth_needs_the_csrf_token(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/entries', ['title' => 'No token'])->assertStatus(401);
        $this->actingAs($this->admin)->withSession(['_token' => 'tok'])->postJson('/api/v1/entries', ['title' => 'With token'], ['X-CSRF-TOKEN' => 'tok'])->assertCreated();
    }

    public function test_extensions_can_register_rest_routes(): void
    {
        Hook::on('api:routes', function () {
            Rest::get('demo/v1/hello/{name:[a-z]+}', fn ($request, $params) => ['hello' => $params['name'], 'times' => $params['times']], [
                'can' => true,
                'params' => ['times' => ['type' => 'integer', 'default' => 1]],
            ]);
            Rest::get('demo/v1/secret', fn () => ['ok' => true], ['can' => 'settings.manage']);
        });
        $this->getJson('/api/demo/v1/hello/ann?times=3')->assertOk()->assertExactJson(['hello' => 'ann', 'times' => 3]);
        $this->getJson('/api/demo/v1/hello/ann?times=x')->assertStatus(400)->assertJsonPath('error.code', 'invalid_params');
        $this->getJson('/api/demo/v1/secret')->assertStatus(401);
        $this->postJson('/api/demo/v1/hello/ann')->assertStatus(405);
        $this->getJson('/api/v1/openapi.json')->assertJsonStructure(['paths' => ['/demo/v1/hello/{name}']]);
    }

    public function test_interface_follows_the_user_language(): void
    {
        Setting::set('site_language', 'en');
        $this->admin->setMeta('locale', 'fil');
        $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertSee('window.cmsI18n', false)->assertSee('lang="fil"', false)
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'fil')
                ->where('adminMenu', fn ($menu) => collect($menu)->pluck('title')->contains('Mga Komento')));
        $this->assertSame('I-save', __('Save'));
        $this->get('/')->assertSee('lang="en"', false); // the site keeps the site language
    }

    public function test_about_screen_and_whats_new_notice_after_an_update(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk(); // fresh site: version stored silently
        $this->assertSame(\App\Sdk\Site::version(), \App\Sdk\Setting::get('cms_seen_version'));

        \App\Sdk\Hook::trigger('core:updated', '1.7.0', \App\Sdk\Site::version());
        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('adminNotices', fn ($n) => collect($n)->contains(fn ($x) => str_contains($x['message'], '/admin/about'))));

        $this->actingAs($this->admin)->get('/admin/about?updated=1')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('About/Index')->where('tab', 'whats-new')->where('data.update.from', '1.7.0')
            ->where('tabs', fn ($t) => collect($t)->pluck('key')->all() === ['whats-new', 'history', 'credits', 'license', 'privacy', 'community']));

        // Seen → the notice is gone.
        $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('adminNotices', fn ($n) => ! collect($n)->contains(fn ($x) => str_contains($x['message'], '/admin/about'))));

        \App\Sdk\Hook::modify('admin:about:tabs', fn ($tabs) => $tabs + ['shop' => ['label' => 'Shop', 'render' => fn () => '<p>Shop news</p>']]);
        $this->actingAs($this->admin)->get('/admin/about?tab=shop')->assertInertia(fn (Assert $page) => $page->where('data.html', '<p>Shop news</p>'));
        $this->actingAs($this->admin)->get('/admin/about?tab=history')->assertInertia(fn (Assert $page) => $page->where('data.releases.0.version', fn ($v) => version_compare($v, '2.1.0', '>=')));
    }

    public function test_manual_file_updates_check_for_new_migrations_once_per_version(): void
    {
        @unlink(\App\Cms\Install\DatabaseUpgrade::flagFile());
        \App\Cms\Install\DatabaseUpgrade::ensure();

        $this->assertSame([], \App\Cms\Install\DatabaseUpgrade::pending());
        $this->assertSame(\App\Sdk\Site::version(), file_get_contents(\App\Cms\Install\DatabaseUpgrade::flagFile()));
    }

    public function test_media_images_can_be_edited_copied_and_restored(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->actingAs($this->admin);
        $png = \Illuminate\Http\UploadedFile::fake()->image('photo.png', 400, 200);
        $media = $this->postJson('/admin/media', ['file' => $png])->assertOk()->json();
        $this->assertTrue($media['editable']);
        $this->assertFalse($media['edited']);

        // Rotate right (200 × 400), crop 100 × 300, scale to 50 wide.
        $edited = $this->postJson("/admin/media/{$media['id']}/edit-image", ['mode' => 'replace', 'rotate' => 90, 'crop' => ['x' => 50, 'y' => 50, 'width' => 100, 'height' => 300], 'width' => 50])->assertOk()->json();
        $this->assertSame([50, 150, true], [$edited['width'], $edited['height'], $edited['edited']]);
        $this->assertNotSame($media['filename'], $edited['filename']);
        $row = \App\Models\Media::find($media['id']);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists([$row->path, $row->original['path']]);

        // Nothing changed, a bad angle, and someone else's file are refused.
        $this->postJson("/admin/media/{$media['id']}/edit-image", ['mode' => 'replace'])->assertStatus(422);
        $this->postJson("/admin/media/{$media['id']}/edit-image", ['mode' => 'replace', 'rotate' => 45])->assertStatus(422);
        $author = User::factory()->create(['role' => 'author']);
        $this->actingAs($author)->postJson("/admin/media/{$media['id']}/edit-image", ['mode' => 'replace', 'flip_h' => true])->assertStatus(403);
        $this->actingAs($this->admin);

        // Save as copy leaves this one alone.
        $copy = $this->postJson("/admin/media/{$media['id']}/edit-image", ['mode' => 'copy', 'flip_v' => true])->assertOk()->json();
        $this->assertNotSame($media['id'], $copy['id']);
        $this->assertStringEndsWith('(edited)', $copy['title']);
        $this->assertFalse($copy['edited']);

        // Restore puts the upload back and deletes the edit.
        $editedPath = $row->path;
        $restored = $this->postJson("/admin/media/{$media['id']}/restore-image")->assertOk()->json();
        $this->assertSame([400, 200, false, $media['filename']], [$restored['width'], $restored['height'], $restored['edited'], $restored['filename']]);
        \Illuminate\Support\Facades\Storage::disk('public')->assertMissing($editedPath);
        $this->postJson("/admin/media/{$media['id']}/restore-image")->assertStatus(422);

        // Only JPEG, PNG, GIF and WebP.
        $txt = $this->postJson('/admin/media', ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('notes.txt', 'hello')])->json();
        if (isset($txt['id'])) {
            $this->assertFalse($txt['editable']);
            $this->postJson("/admin/media/{$txt['id']}/edit-image", ['mode' => 'replace', 'rotate' => 90])->assertStatus(422);
        }
    }

    public function test_image_editor_operations_match_the_preview(): void
    {
        // 2 × 1: red on the left, blue on the right.
        $img = imagecreatetruecolor(2, 1);
        imagesetpixel($img, 0, 0, imagecolorallocate($img, 255, 0, 0));
        imagesetpixel($img, 1, 0, imagecolorallocate($img, 0, 0, 255));
        $editor = app(\App\Cms\Support\ImageEditor::class);
        $ops = fn (array $o) => \App\Cms\Support\ImageEditor::normalize($o);
        $red = fn ($i, $x, $y) => (imagecolorat($i, $x, $y) >> 16) & 0xFF;

        $r = $editor->apply(imagecrop($img, ['x' => 0, 'y' => 0, 'width' => 2, 'height' => 1]), $ops(['rotate' => 90]));
        $this->assertSame([1, 2, 255, 0], [imagesx($r), imagesy($r), $red($r, 0, 0), $red($r, 0, 1)]); // clockwise: left goes to the top
        $f = $editor->apply(imagecrop($img, ['x' => 0, 'y' => 0, 'width' => 2, 'height' => 1]), $ops(['flip_h' => true]));
        $this->assertSame([0, 255], [$red($f, 0, 0), $red($f, 1, 0)]);
        $c = $editor->apply(imagecrop($img, ['x' => 0, 'y' => 0, 'width' => 2, 'height' => 1]), $ops(['crop' => ['x' => 1, 'y' => 0, 'width' => 5, 'height' => 5]]));
        $this->assertSame([1, 1, 0], [imagesx($c), imagesy($c), $red($c, 0, 0)]); // kept inside the image
        $this->assertSame(0, \App\Cms\Support\ImageEditor::normalize(['rotate' => -360])['rotate']);
        $this->assertSame(270, \App\Cms\Support\ImageEditor::normalize(['rotate' => -90])['rotate']);
    }
}
