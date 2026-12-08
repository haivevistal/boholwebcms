<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Frontend\AjaxController;
use App\Http\Controllers\Frontend\AssetController;
use App\Http\Controllers\Frontend\CommentController;
use App\Http\Controllers\Frontend\FrontendController;
use App\Sdk\Hook;
use App\Sdk\Site;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/login/two-factor', [AuthController::class, 'showTwoFactor'])->name('login.two-factor');
    Route::post('/login/two-factor', [AuthController::class, 'twoFactor'])->middleware('throttle:10,1');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');

    // Lost password
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->name('password.email')->middleware('throttle:5,1');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update')->middleware('throttle:10,1');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/confirm-email/{id}/{hash}', [AuthController::class, 'confirmEmail'])->name('email.confirm')
    ->whereNumber('id')->where('hash', '[a-f0-9]{40}')->middleware(['signed', 'throttle:20,1']);
Route::get('/logout', [AuthController::class, 'logoutGet'])->name('logout.get');

/*
|--------------------------------------------------------------------------
| Web installer (locked after installation)
|--------------------------------------------------------------------------
*/
Route::middleware(\App\Http\Middleware\EnsureNotInstalled::class)->prefix('install')->group(function () {
    Route::get('/', [\App\Http\Controllers\Install\InstallController::class, 'show'])->name('install.notice');
    Route::post('/database', [\App\Http\Controllers\Install\InstallController::class, 'checkDatabase'])->name('install.database')->middleware('throttle:20,1');
    Route::post('/run', [\App\Http\Controllers\Install\InstallController::class, 'run'])->name('install.run')->middleware('throttle:5,1');
});

/*
|--------------------------------------------------------------------------
| Admin  (/admin)
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');
    Route::post('/quick-entry', [Admin\DashboardController::class, 'quickEntry'])->name('quick-entry')->middleware('permission:entries.edit');

    // About BoholwebCMS (What's New after an update, credits, privacy …)
    Route::get('/about', [Admin\AboutController::class, 'show'])->name('about');
    Route::post('/about/dismiss', [Admin\AboutController::class, 'dismiss'])->name('about.dismiss');
    Route::post('/notices/{key}/dismiss', [Admin\NoticeController::class, 'dismiss'])->name('notices.dismiss')->where('key', '[a-z0-9]{1,40}');

    // Dashboard → System Updates (one-click core updates)
    Route::controller(Admin\UpdateController::class)->prefix('updates')->middleware('permission:core.update')->group(function () {
        Route::get('/', 'index')->name('updates');
        Route::post('/check', 'check')->name('updates.check')->middleware('throttle:10,1');
        Route::post('/install', 'install')->name('updates.install')->middleware('throttle:3,1');
        Route::post('/packages', 'packages')->name('updates.packages')->middleware('throttle:10,1');
        Route::get('/finish', 'finish')->name('updates.finish');              // with the one-time token
        Route::post('/finish', 'finishPending')->name('updates.finish-pending'); // CSRF-protected button
    });

    // Entries, Pages and custom entry types
    Route::controller(Admin\EntryController::class)->prefix('content/{type}')->name('content.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/bulk', 'bulk')->name('bulk');
        Route::post('/bulk-edit', 'bulkEdit')->name('bulk-edit')->middleware('throttle:60,1');
        Route::post('/empty-trash', 'emptyTrash')->name('empty-trash');
        Route::get('/{entry}/edit', 'edit')->name('edit')->whereNumber('entry');
        Route::put('/{entry}', 'update')->name('update')->whereNumber('entry');
        Route::post('/{entry}/heartbeat', 'heartbeat')->name('heartbeat')->whereNumber('entry')->middleware('throttle:20,1');
        Route::post('/{entry}/unlock', 'unlock')->name('unlock')->whereNumber('entry');
        Route::post('/{entry}/quick', 'quickEdit')->name('quick-edit')->whereNumber('entry')->middleware('throttle:120,1');
        Route::post('/{entry}/trash', 'trash')->name('trash')->whereNumber('entry');
        Route::post('/{entry}/restore', 'restore')->name('restore')->whereNumber('entry');
        Route::post('/{entry}/duplicate', 'duplicate')->name('duplicate')->whereNumber('entry');
        Route::delete('/{entry}', 'destroy')->name('destroy')->whereNumber('entry');
    });
    Route::controller(Admin\RevisionController::class)->prefix('content/{type}/{entry}/revisions')->name('content.revisions')->where(['entry' => '[0-9]+'])->group(function () {
        Route::get('/', 'index')->name('');
        Route::get('/compare', 'compare')->name('.compare');
        Route::post('/{revision}/restore', 'restore')->name('.restore')->whereNumber('revision')->middleware('throttle:30,1');
    });

    // Categories, Tags and custom taxonomies
    Route::controller(Admin\TermController::class)->prefix('terms/{taxonomy}')->name('terms.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/json', 'json')->name('json');
        Route::post('/', 'store')->name('store');
        Route::post('/bulk', 'bulk')->name('bulk');
        Route::put('/{term}', 'update')->name('update')->whereNumber('term');
        Route::delete('/{term}', 'destroy')->name('destroy')->whereNumber('term');
    });

    // Comments
    Route::controller(Admin\CommentController::class)->prefix('comments')->name('comments.')->middleware('permission:comments.moderate')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/bulk', 'bulk')->name('bulk');
        Route::patch('/{comment}/status', 'status')->name('status');
        Route::put('/{comment}', 'update')->name('update');
        Route::post('/{comment}/reply', 'reply')->name('reply');
        Route::delete('/{comment}', 'destroy')->name('destroy');
    });

    // Media library
    Route::controller(Admin\MediaController::class)->prefix('media')->name('media.')->middleware('permission:media.upload')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/json', 'json')->name('json');
        Route::post('/', 'store')->name('store')->middleware('throttle:60,1');
        Route::post('/bulk-delete', 'bulkDestroy')->name('bulk-destroy');
        Route::get('/attach-search', 'attachSearch')->name('attach-search');
        Route::post('/move', 'move')->name('move');
        Route::post('/folders', 'folderStore')->name('folders.store');
        Route::put('/folders/{folder}', 'folderUpdate')->name('folders.update')->whereNumber('folder');
        Route::delete('/folders/{folder}', 'folderDestroy')->name('folders.destroy')->whereNumber('folder');
        Route::get('/{media}/usage', 'usage')->name('usage')->whereNumber('media');
        Route::post('/{media}/attach', 'attach')->name('attach')->whereNumber('media');
        Route::post('/{media}/replace', 'replace')->name('replace')->whereNumber('media')->middleware('throttle:30,1');
        Route::put('/{media}', 'update')->name('update');
        Route::post('/{media}/edit-image', 'editImage')->name('edit-image')->middleware('throttle:30,1');
        Route::post('/{media}/restore-image', 'restoreImage')->name('restore-image');
        Route::delete('/{media}', 'destroy')->name('destroy');
    });

    // Appearance
    Route::controller(Admin\TemplateController::class)->group(function () {
        Route::get('/templates', 'index')->name('templates.index')->middleware('permission:templates.switch');
        Route::post('/templates/upload', 'upload')->name('templates.upload')->middleware('permission:templates.install');
        Route::post('/templates/dismiss-error', 'dismissError')->name('templates.dismiss-error');
        Route::post('/templates/{slug}/activate', 'activate')->name('templates.activate')->middleware('permission:templates.switch');
        Route::post('/templates/install', 'installFromDirectory')->name('templates.install')->middleware(['permission:templates.install', 'throttle:10,1']);
        Route::post('/templates/update', 'update')->name('templates.update')->middleware(['permission:templates.update', 'throttle:10,1']);
        Route::post('/templates/check-updates', 'checkUpdates')->name('templates.check-updates')->middleware(['permission:templates.update', 'throttle:10,1']);
        Route::post('/templates/license', 'license')->name('templates.license')->middleware(['permission:templates.update', 'throttle:10,1']);
        Route::delete('/templates/{slug}', 'destroy')->name('templates.destroy')->middleware('permission:templates.delete');
        Route::get('/customize', 'customize')->name('customize')->middleware('permission:templates.customize');
        Route::post('/customize', 'saveCustomize')->name('customize.save')->middleware('permission:templates.customize');
    });
    // View Options (per user)
    Route::post('/view-options/{screen}', [Admin\ViewOptionsController::class, 'update'])->name('view-options')->where('screen', '[A-Za-z0-9_\-]+');

    // Design and Branding → Content Blocks
    Route::get('/widgets', [Admin\WidgetController::class, 'index'])->middleware('permission:templates.customize')->name('widgets');
    Route::put('/widgets', [Admin\WidgetController::class, 'update'])->middleware('permission:templates.customize')->name('widgets.update');

    // Design and Branding → Navigation
    Route::controller(Admin\MenuController::class)->prefix('menus')->middleware('permission:templates.customize')->group(function () {
        Route::get('/', 'index')->name('menus');
        Route::post('/', 'store')->name('menus.store');
        Route::post('/locations', 'locations')->name('menus.locations');
        Route::put('/{id}', 'update')->name('menus.update')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->name('menus.destroy')->whereNumber('id');
    });
    // Extensions → Add / Templates → Add: search the whole directory
    Route::get('/directory/{type}/search', [Admin\DirectorySearchController::class, 'search'])->name('directory.search')
        ->where('type', 'extension|template')->middleware('throttle:60,1');

    // Extensions / Templates → History (saved versions and file revisions)
    Route::controller(Admin\PackageHistoryController::class)->prefix('package-history')->name('package-history.')->group(function () {
        Route::get('/{type}/{slug}', 'show')->name('show')->where(['type' => 'extension|template', 'slug' => '[A-Za-z0-9_.\-]+']);
        Route::post('/{type}/{slug}', 'store')->name('store')->where(['type' => 'extension|template', 'slug' => '[A-Za-z0-9_.\-]+'])->middleware('throttle:10,1');
        Route::get('/{type}/{slug}/files', 'fileRevisions')->name('files')->where(['type' => 'extension|template', 'slug' => '[A-Za-z0-9_.\-]+']);
        Route::post('/snapshots/{revision}/restore', 'restore')->name('restore')->whereNumber('revision')->middleware('throttle:10,1');
        Route::get('/snapshots/{revision}/download', 'download')->name('download')->whereNumber('revision');
        Route::delete('/snapshots/{revision}', 'destroy')->name('destroy')->whereNumber('revision');
        Route::get('/files/{revision}/compare', 'compareFile')->name('file.compare')->whereNumber('revision');
        Route::post('/files/{revision}/restore', 'restoreFile')->name('file.restore')->whereNumber('revision')->middleware('throttle:30,1');
    });

    Route::get('/template-editor', [Admin\FileEditorController::class, 'template'])->name('template-editor')->middleware('permission:templates.edit_files');
    Route::post('/template-editor', [Admin\FileEditorController::class, 'saveTemplate'])->name('template-editor.save')->middleware('permission:templates.edit_files');

    // Extensions
    Route::controller(Admin\ExtensionController::class)->prefix('extensions')->name('extensions.')->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:extensions.activate');
        Route::get('/add', 'add')->name('add')->middleware('permission:extensions.install');
        Route::post('/upload', 'upload')->name('upload')->middleware('permission:extensions.install');
        Route::post('/install-pending', 'installPending')->name('install-pending')->middleware(['permission:extensions.install', 'throttle:10,1']);
        Route::post('/create', 'create')->name('create')->middleware('permission:extensions.install');
        Route::post('/activate', 'activate')->name('activate')->middleware('permission:extensions.activate');
        Route::post('/deactivate', 'deactivate')->name('deactivate')->middleware('permission:extensions.activate');
        Route::post('/bulk', 'bulk')->name('bulk')->middleware('permission:extensions.activate');
        Route::post('/delete', 'destroy')->name('destroy')->middleware('permission:extensions.delete');
        Route::post('/dismiss-errors', 'dismissErrors')->name('dismiss-errors')->middleware('permission:extensions.activate');
        Route::post('/install', 'installFromDirectory')->name('install')->middleware(['permission:extensions.install', 'throttle:10,1']);
        Route::post('/update', 'update')->name('update')->middleware(['permission:extensions.update', 'throttle:10,1']);
        Route::post('/check-updates', 'checkUpdates')->name('check-updates')->middleware(['permission:extensions.update', 'throttle:10,1']);
        Route::post('/license', 'license')->name('license')->middleware(['permission:extensions.update', 'throttle:10,1']);
    });
    Route::get('/extension-editor', [Admin\FileEditorController::class, 'extension'])->name('extension-editor')->middleware('permission:extensions.edit_files');
    Route::post('/extension-editor', [Admin\FileEditorController::class, 'saveExtension'])->name('extension-editor.save')->middleware('permission:extensions.edit_files');

    // Users & roles
    Route::get('/profile', [Admin\UserController::class, 'profile'])->name('profile');
    Route::put('/profile', [Admin\UserController::class, 'updateProfile'])->name('profile.update');
    Route::controller(Admin\TwoFactorController::class)->prefix('profile/two-factor')->name('two-factor.')->middleware('throttle:20,1')->group(function () {
        Route::post('/', 'start')->name('start');
        Route::post('/cancel', 'cancel')->name('cancel');
        Route::post('/confirm', 'confirm')->name('confirm');
        Route::post('/recovery-codes', 'recoveryCodes')->name('recovery-codes');
        Route::post('/disable', 'disable')->name('disable');
    });
    Route::post('/users/{user}/confirm-email', [Admin\UserController::class, 'confirmEmail'])->name('users.confirm-email')->middleware('permission:users.edit');
    Route::post('/users/{user}/two-factor/reset', [Admin\TwoFactorController::class, 'reset'])->name('users.two-factor.reset')->middleware('permission:users.edit');
    Route::controller(Admin\UserController::class)->prefix('users')->name('users.')->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:users.list');
        Route::get('/create', 'create')->name('create')->middleware('permission:users.create');
        Route::post('/', 'store')->name('store')->middleware('permission:users.create');
        Route::post('/bulk', 'bulk')->name('bulk')->middleware('permission:users.edit');
        Route::post('/{user}/send-reset', [PasswordResetController::class, 'sendForUser'])->name('send-reset')->middleware(['permission:users.edit', 'throttle:10,1']);
        Route::get('/{user}/edit', 'edit')->name('edit')->middleware('permission:users.edit');
        Route::post('/{user}/sessions/logout', 'logoutSessions')->name('sessions.logout')->middleware('throttle:20,1');
        Route::post('/{user}/api-keys', 'storeApiKey')->name('api-keys.store')->middleware('throttle:20,1');
        Route::delete('/{user}/api-keys/{key}', 'destroyApiKey')->name('api-keys.destroy')->whereNumber('key');
        Route::put('/{user}', 'update')->name('update')->middleware('permission:users.edit');
        Route::delete('/{user}', 'destroy')->name('destroy')->middleware('permission:users.delete');
    });
    Route::controller(Admin\RoleController::class)->prefix('roles')->name('roles.')->middleware('permission:roles.manage')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{role}', 'update')->name('update');
        Route::delete('/{role}', 'destroy')->name('destroy');
    });

    // Tools
    Route::controller(Admin\ToolController::class)->prefix('tools')->name('tools.')->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:entries.edit');
        Route::get('/export', 'export')->name('export')->middleware('permission:export');
        Route::post('/export', 'download')->name('export.download')->middleware('permission:export');
        Route::get('/import', 'import')->name('import')->middleware('permission:import');
        Route::post('/import', 'runImport')->name('import.run')->middleware('permission:import');
        Route::get('/system-status', 'systemStatus')->name('system-status')->middleware('permission:tools.system_status');
        Route::permanentRedirect('/site-health', '/admin/tools/system-status'); // address before 2.10
        Route::post('/system-status/test/{test}', 'systemStatusTest')->name('system-status.test')->middleware(['permission:tools.system_status', 'throttle:30,1'])->where('test', '[a-z0-9_\-]+');
        Route::get('/site-audit', 'siteAudit')->name('site-audit')->middleware('permission:tools.site_audit');
        Route::post('/site-audit/run', 'runSiteAudit')->name('site-audit.run')->middleware(['permission:tools.site_audit', 'throttle:10,1']);
        Route::get('/site-audit/download', 'downloadSiteAudit')->name('site-audit.download')->middleware('permission:tools.site_audit');
        Route::get('/graphql', 'graphql')->name('graphql')->middleware('permission:settings.manage');
        Route::get('/hooks', 'hooks')->name('hooks')->middleware('permission:settings.manage');
        Route::get('/clear-cache', 'clearCachePage')->name('clear-cache')->middleware('permission:tools.clear_cache');
        Route::post('/clear-cache', 'clearCache')->name('clear-cache.run')->middleware('permission:tools.clear_cache');
    });

    // Tools → Personal Data (2.18.0)
    Route::controller(Admin\PrivacyController::class)->prefix('tools/personal-data')->name('tools.personal-data.')->middleware('permission:privacy.manage')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store')->middleware('throttle:20,1');
        Route::post('/{privacyRequest}', 'action')->name('action')->whereNumber('privacyRequest')->middleware('throttle:30,1');
        Route::get('/{privacyRequest}/download', 'download')->name('download')->whereNumber('privacyRequest');
    });

    // Tools → Scheduled Tasks
    Route::controller(Admin\ScheduledActionController::class)->prefix('tools/scheduled-tasks')->name('tools.scheduled-tasks.')->middleware('permission:settings.manage')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/run-queue', 'runQueue')->name('run-queue')->middleware('throttle:10,1');
        Route::post('/bulk', 'bulk')->name('bulk');
        Route::post('/{scheduled}/run', 'run')->name('run')->whereNumber('scheduled');
        Route::post('/{scheduled}/cancel', 'cancel')->name('cancel')->whereNumber('scheduled');
    });

    // Tools → Import → WordPress
    Route::controller(Admin\WordPressImportController::class)->prefix('tools/import/wordpress')->name('tools.import.wordpress.')->middleware('permission:import')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'upload')->name('upload');
        Route::post('/{token}/start', 'start')->name('start')->where('token', '[A-Za-z0-9]+');
        Route::post('/{token}/step', 'step')->name('step')->where('token', '[A-Za-z0-9]+')->middleware('throttle:120,1');
        Route::delete('/{token}', 'cancel')->name('cancel')->where('token', '[A-Za-z0-9]+');
    });

    // Settings (core + extension settings pages)
    Route::get('/settings', function () {
        // The first Configuration page this user may open (each page has its own permission since 2.20.11).
        foreach (app(\App\Cms\Admin\SettingsRegistry::class)->all() as $slug => $page) {
            if (($page['parent'] ?? null) === 'settings' && \App\Sdk\Account::can((string) $page['permission'])) {
                return redirect()->route('admin.settings.show', $slug);
            }
        }
        abort(403);
    })->name('settings');
    Route::get('/settings/{page}', [Admin\SettingsController::class, 'show'])->name('settings.show');
    Route::post('/settings/{page}', [Admin\SettingsController::class, 'update'])->name('settings.update');

    // Pages registered by extensions/templates via Panel::menu() / Panel::submenu()
    Route::match(['get', 'post', 'put', 'patch', 'delete'], '/page/{slug}', [Admin\AdminPageController::class, 'show'])
        ->name('page')->where('slug', '[A-Za-z0-9_\-\.]+');

    // Form handler & AJAX for extensions: events "admin:form:{handler}" / "admin:ajax:{handler}"
    Route::post('/form', [Admin\AdminPageController::class, 'form'])->name('form');
    Route::post('/ajax', [Admin\AdminPageController::class, 'ajax'])->name('ajax');
});

/*
|--------------------------------------------------------------------------
| Public endpoints
|--------------------------------------------------------------------------
*/
Route::post('/cms-ajax', [AjaxController::class, 'handle'])->name('cms.ajax')->middleware('throttle:120,1');
Route::match(['get', 'post'], '/cms-webhook/{handler}', [AjaxController::class, 'webhook'])->name('cms.webhook')->where('handler', '[A-Za-z0-9_\-]+')->middleware('throttle:60,1');
Route::post('/comments', [CommentController::class, 'store'])->name('comments.store')->middleware('throttle:10,1');
Route::get('/privacy/confirm/{privacyRequest}', [Admin\PrivacyController::class, 'confirm'])->name('privacy.confirm')->whereNumber('privacyRequest')->middleware('throttle:20,1');
Route::get('/privacy/download/{privacyRequest}', [Admin\PrivacyController::class, 'publicDownload'])->name('privacy.download')->whereNumber('privacyRequest')->middleware('throttle:20,1');
Route::post('/entry-password/{entry}', [FrontendController::class, 'unlock'])->name('entry.unlock')->middleware('throttle:10,1');

// Public extension/template assets: /content/{extensions|templates}/{slug}/{path}
Route::get('/'.trim(config('cms.content_url_prefix', 'content'), '/').'/{type}/{path}', [AssetController::class, 'show'])
    ->where(['type' => 'extensions|templates', 'path' => '.*'])
    ->name('cms.asset');

// Uploaded media when public/storage isn't linked (local installs): the web server serves the file itself when the
// link works, so this only runs when it doesn't (2.20.4).
Route::get('/storage/{path}', [\App\Http\Controllers\Frontend\MediaFileController::class, 'show'])
    ->where('path', '.+')
    ->name('cms.media_file');

/*
|--------------------------------------------------------------------------
| REST API — /api/v1 (see routes/api.php)
|--------------------------------------------------------------------------
*/
if (Site::installed()) {
    Route::prefix('api')->name('api.')->middleware(['cms.api', 'throttle:cms-api'])->group(base_path('routes/api.php'));

    // GraphQL — /graphql (Configuration → API → Enable GraphQL API). Same API keys and permissions as REST.
    Route::match(['GET', 'POST', 'OPTIONS'], '/graphql', [\App\Http\Controllers\GraphQLController::class, 'handle'])
        ->middleware(['cms.graphql', 'throttle:cms-api'])->name('graphql');
}

/*
|--------------------------------------------------------------------------
| Sitemap and robots.txt (an extension can replace them: its routes come later)
|--------------------------------------------------------------------------
*/
if (Site::installed()) {
    Route::controller(\App\Http\Controllers\Frontend\SeoController::class)->group(function () {
        Route::get('/sitemap.xml', 'index')->name('sitemap');
        Route::get('/sitemap-{provider}-{page}.xml', 'show')->where(['provider' => '[a-z0-9_\-]+', 'page' => '[0-9]+'])->name('sitemap.show');
        Route::get('/sitemap.xsl', 'stylesheet')->name('sitemap.xsl');
        Route::get('/robots.txt', 'robots')->name('robots');
    });
}

/*
|--------------------------------------------------------------------------
| Extension routes
|--------------------------------------------------------------------------
| Hook::on('routes:register', function (\Illuminate\Routing\Router $router) {
|     $router->get('/shop/cart', [CartController::class, 'show']);
| });
*/
if (Site::installed()) {
    Hook::trigger('routes:register', app('router'));
}

/*
|--------------------------------------------------------------------------
| Front end (template) — must stay last
|--------------------------------------------------------------------------
*/
Route::get('/{path?}', [FrontendController::class, 'show'])->where('path', '.*')->name('front');
