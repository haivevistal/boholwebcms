<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

use App\Http\Controllers\Api;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| REST API — /api/v1 (core) and /api/{namespace} (extensions)
|--------------------------------------------------------------------------
| Loaded by routes/web.php inside the "api" prefix with the cms.api
| middleware (authentication, CORS, rate limit). Documentation:
| GET /api/v1/openapi.json and the README "REST API" section.
*/

Route::prefix('v1')->group(function () {
    Route::get('/', [Api\SiteController::class, 'index'])->name('index');
    Route::get('/openapi.json', [Api\SiteController::class, 'openapi'])->name('openapi');
    Route::get('/types/{type?}', [Api\SiteController::class, 'types'])->name('types');
    Route::get('/taxonomies/{taxonomy?}', [Api\SiteController::class, 'taxonomies'])->name('taxonomies');
    Route::get('/search', [Api\SiteController::class, 'search'])->name('search');
    Route::get('/menus', [Api\SiteController::class, 'menus'])->name('menus');
    Route::get('/menus/{id}', [Api\SiteController::class, 'menu'])->whereNumber('id');
    Route::match(['PUT', 'PATCH', 'POST'], '/menus/{id}', [Api\SiteController::class, 'updateMenu'])->whereNumber('id');
    Route::get('/menu-locations', [Api\SiteController::class, 'menuLocations'])->name('menu-locations');
    Route::get('/settings', [Api\SiteController::class, 'settings'])->name('settings');
    Route::match(['PUT', 'PATCH', 'POST'], '/settings', [Api\SiteController::class, 'updateSettings']);

    Route::get('/media', [Api\MediaController::class, 'index'])->name('media');
    Route::post('/media', [Api\MediaController::class, 'store']);
    Route::get('/media/{id}', [Api\MediaController::class, 'show'])->whereNumber('id');
    Route::match(['PUT', 'PATCH', 'POST'], '/media/{id}', [Api\MediaController::class, 'update'])->whereNumber('id');
    Route::delete('/media/{id}', [Api\MediaController::class, 'destroy'])->whereNumber('id');

    Route::get('/comments', [Api\CommentsController::class, 'index'])->name('comments');
    Route::post('/comments', [Api\CommentsController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/comments/{id}', [Api\CommentsController::class, 'show'])->whereNumber('id');
    Route::match(['PUT', 'PATCH', 'POST'], '/comments/{id}', [Api\CommentsController::class, 'update'])->whereNumber('id');
    Route::delete('/comments/{id}', [Api\CommentsController::class, 'destroy'])->whereNumber('id');

    Route::get('/users', [Api\UsersController::class, 'index'])->name('users');
    Route::post('/users', [Api\UsersController::class, 'store']);
    Route::get('/users/me', [Api\UsersController::class, 'me']);
    Route::get('/users/{id}', [Api\UsersController::class, 'show'])->whereNumber('id');
    Route::match(['PUT', 'PATCH', 'POST'], '/users/{id}', [Api\UsersController::class, 'update'])->where('id', 'me|\d+');
    Route::delete('/users/{id}', [Api\UsersController::class, 'destroy'])->whereNumber('id');
    Route::get('/users/{id}/api-keys', [Api\UsersController::class, 'apiKeys'])->where('id', 'me|\d+');
    Route::post('/users/{id}/api-keys', [Api\UsersController::class, 'createApiKey'])->where('id', 'me|\d+');
    Route::delete('/users/{id}/api-keys/{key}', [Api\UsersController::class, 'revokeApiKey'])->where('id', 'me|\d+')->whereNumber('key');

    // Entry types and taxonomies by their api_path: /entries, /pages, /products, /categories, /tags …
    Route::get('/{base}', [Api\ContentController::class, 'index'])->where('base', '[a-z0-9_\-]+');
    Route::post('/{base}', [Api\ContentController::class, 'store'])->where('base', '[a-z0-9_\-]+');
    // Revisions of an entry (permission to edit it)
    Route::get('/{base}/{id}/revisions', [Api\RevisionsController::class, 'index'])->where('base', '[a-z0-9_\-]+')->whereNumber('id');
    Route::get('/{base}/{id}/revisions/{rid}', [Api\RevisionsController::class, 'show'])->where('base', '[a-z0-9_\-]+')->whereNumber(['id', 'rid']);
    Route::get('/{base}/{id}/revisions/{rid}/compare', [Api\RevisionsController::class, 'compare'])->where('base', '[a-z0-9_\-]+')->whereNumber(['id', 'rid']);
    Route::post('/{base}/{id}/revisions/{rid}/restore', [Api\RevisionsController::class, 'restore'])->where('base', '[a-z0-9_\-]+')->whereNumber(['id', 'rid']);
    Route::get('/{base}/{id}', [Api\ContentController::class, 'show'])->where('base', '[a-z0-9_\-]+')->whereNumber('id');
    Route::match(['PUT', 'PATCH', 'POST'], '/{base}/{id}', [Api\ContentController::class, 'update'])->where('base', '[a-z0-9_\-]+')->whereNumber('id');
    Route::delete('/{base}/{id}', [Api\ContentController::class, 'destroy'])->where('base', '[a-z0-9_\-]+')->whereNumber('id');
});

// Extension endpoints — Rest::get('my-extension/v1/things', …) in the `api:routes` event —
// are matched when a request arrives (works with `php artisan route:cache`).
Route::any('/{path}', [Api\SiteController::class, 'extension'])->where('path', '.*')->name('extension');
