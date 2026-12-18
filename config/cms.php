<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Product name
    |--------------------------------------------------------------------------
    */
    'name' => env('CMS_NAME', 'BoholwebCMS'),

    'version' => '2.24.0',

    // Open the home page and dashboard right after an extension is activated, and switch it off again if they fail.
    'activation_check' => (bool) env('CMS_ACTIVATION_CHECK', true),

    /*
    |--------------------------------------------------------------------------
    | One-click core updates (Dashboard → System Updates)
    |--------------------------------------------------------------------------
    | The site reads `feed_url` (a small JSON file published with
    | `php tools/release.php build`) and installs newer versions from it.
    | Packages are only installed when signed by one of `public_keys`
    | (Ed25519, base64) — generate yours once with `php tools/release.php keygen`
    | and keep the secret key private (never in this repository).
    */
    /*
    |--------------------------------------------------------------------------
    | REST API (/api/v1) — see README "REST API"
    |--------------------------------------------------------------------------
    | cors_origins: sites allowed to call the API from a browser, comma
    | separated ("https://app.example.com") or "*" for any.
    */
    'api' => [
        'enabled' => env('CMS_API_ENABLED', true),
        'cors_origins' => env('CMS_API_CORS_ORIGINS', ''),
        'rate_limit' => (int) env('CMS_API_RATE_LIMIT', 300), // requests per minute per user/IP
    ],

    // GraphQL API at /graphql — switched on in Configuration → API. CMS_GRAPHQL_ENABLED=false forces it off.
    'graphql' => [
        'enabled' => env('CMS_GRAPHQL_ENABLED', true),
        'max_depth' => (int) env('CMS_GRAPHQL_MAX_DEPTH', 12),            // nesting levels
        'max_complexity' => (int) env('CMS_GRAPHQL_MAX_COMPLEXITY', 1000), // roughly: fields fetched
        'max_batch' => 10,                                                 // operations in one request
        'max_query_bytes' => 100_000,
    ],

    'updates' => [
        'enabled' => env('CMS_UPDATES_ENABLED', true),
        'feed_url' => env('CMS_UPDATE_FEED_URL', 'https://boholwebcms.com/versions/latest.json'),
        'public_keys' => array_filter([
            // Publisher key for official BoholwebCMS releases (BoholwebWP):
            'Uf4yaWkn7QjVHivMkBspYrQVDMB3xg/rE67pJk830Pc=',
            env('CMS_UPDATE_PUBLIC_KEY'),
        ]),
        'check_interval' => 12 * 3600, // seconds between automatic checks
        'max_download_bytes' => 200 * 1024 * 1024,
        'allow_http' => false,          // only for local testing
    ],

    /*
    |--------------------------------------------------------------------------
    | Extension & template directories (Add New Extension / Add New Template)
    |--------------------------------------------------------------------------
    | Packages published with `php tools/release.php publish <folder>`. Sites
    | install them from the Add screens and update the ones they have from
    | here — signed with the same key as core updates.
    */
    'directory' => [
        'enabled' => env('CMS_DIRECTORY_ENABLED', true),
        'extensions_url' => env('CMS_DIRECTORY_EXTENSIONS_URL', 'https://boholwebcms.com/extensions/packages.json'),
        'templates_url' => env('CMS_DIRECTORY_TEMPLATES_URL', 'https://boholwebcms.com/templates/packages.json'),
        // Search the whole directory (the Marketplace extension on boholwebcms.com); '' searches the downloaded list only.
        'search_url' => env('CMS_DIRECTORY_SEARCH_URL', 'https://boholwebcms.com/api/marketplace/v1/search'),
        // Keys allowed to sign directory packages, vouched for by the release key (see App\Cms\Updates\DirectoryKeys).
        'keys_url' => env('CMS_DIRECTORY_KEYS_URL', 'https://boholwebcms.com/versions/directory-keys.json'),
        'public_keys' => array_filter(explode(',', (string) env('CMS_DIRECTORY_PUBLIC_KEYS', ''))),
    ],

    // Paid extensions & templates: the License Manager on boholwebcms.com checks keys and hands out downloads.
    'licenses' => [
        'server' => env('CMS_LICENSE_SERVER', 'https://boholwebcms.com/api/license-manager/v1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Credits & copyright
    |--------------------------------------------------------------------------
    | BoholwebCMS is © BoholwebWP, released under the MIT
    | License (see LICENSE). The MIT License requires this copyright notice to
    | be kept in copies of the software, so keep these values intact.
    */
    'company' => 'BoholwebWP',
    'company_url' => 'https://boholwebwp.com',
    'website' => 'https://boholwebcms.com',
    'copyright_year' => 2026,
    'license' => 'MIT',

    /*
    |--------------------------------------------------------------------------
    | Content directories — Extensions (add-ons) and Templates (site designs)
    |--------------------------------------------------------------------------
    | Sites created before the rename keep content/plugins & content/themes
    | until the 1.3 upgrade moves them; until then those folders are used.
    */
    // Boholweb MCP (bundled, off until activated): its "build the site and fix code" access lets a connected app write
    // PHP on the server, so it also needs BOHOLWEB_MCP_CODE=true in .env (2.24.0).
    'mcp_code' => (bool) env('BOHOLWEB_MCP_CODE', false),

    'extensions_path' => env('CMS_EXTENSIONS_PATH', ! is_dir(base_path('content/extensions')) && is_dir(base_path('content/plugins'))
        ? base_path('content/plugins') : base_path('content/extensions')),
    'templates_path' => env('CMS_TEMPLATES_PATH', ! is_dir(base_path('content/templates')) && is_dir(base_path('content/themes'))
        ? base_path('content/themes') : base_path('content/templates')),

    /*
    | URL prefix that serves public assets (js/css/images/fonts) from
    | extensions and templates, e.g. /content/extensions/simple-shop/assets/shop.css
    */
    'content_url_prefix' => 'content',

    /*
    | Files of these types can be served publicly from extension/template
    | folders. PHP & config files are never served.
    */
    // Copy extension/template CSS, JS, images & fonts into public/content so web
    // servers that serve static files directly (nginx, CloudPanel…) find them.
    'publish_assets' => env('CMS_PUBLISH_ASSETS', true),

    'public_asset_extensions' => [
        'js', 'mjs', 'css', 'map', 'json', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'avif', 'ico',
        'woff', 'woff2', 'ttf', 'otf', 'eot', 'mp4', 'webm', 'mp3', 'txt',
    ],

    /*
    | File editors: which file types may be edited from the admin.
    */
    'editable_extensions' => ['php', 'js', 'jsx', 'mjs', 'ts', 'tsx', 'css', 'scss', 'json', 'md', 'txt', 'html', 'svg', 'blade.php'],

    'disallow_file_edit' => (bool) env('CMS_DISALLOW_FILE_EDIT', false),
    'disallow_file_mods' => (bool) env('CMS_DISALLOW_FILE_MODS', false),

    /*
    | Upload rules for the media library.
    */
    'media' => [
        'disk' => 'public',
        'directory' => 'media',
        'max_upload_kb' => 20480,
        'allowed_mimes' => 'jpg,jpeg,png,gif,webp,svg,avif,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip,mp3,mp4,webm,mov',
    ],

    'default_template' => 'aurora',

    /*
    | Marker file written by `php artisan cms:install`. Until it exists the
    | CMS does not boot extensions/templates and redirects to the install notice.
    */
    'installed_marker' => env('CMS_INSTALLED_MARKER', storage_path('app/.cms-installed')),

    /*
    | Old key names, kept for code written before the rename.
    */
    'plugins_path' => env('CMS_EXTENSIONS_PATH', ! is_dir(base_path('content/extensions')) && is_dir(base_path('content/plugins'))
        ? base_path('content/plugins') : base_path('content/extensions')),
    'themes_path' => env('CMS_TEMPLATES_PATH', ! is_dir(base_path('content/templates')) && is_dir(base_path('content/themes'))
        ? base_path('content/themes') : base_path('content/templates')),
    'default_theme' => 'aurora',
];
