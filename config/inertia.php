<?php

/**
 * BoholwebCMS — Inertia settings.
 *
 * Server-side rendering (SSR) of the public site is off until INERTIA_SSR_ENABLED=true is set in .env and
 * the SSR service runs (`php artisan inertia:start-ssr`, kept alive by Supervisor, pm2 or systemd).
 * See the SSR lines in .env.example. The admin is never server-rendered.
 */

return [

    'ssr' => [

        'enabled' => (bool) env('INERTIA_SSR_ENABLED', false),

        'url' => env('INERTIA_SSR_URL', 'http://127.0.0.1:13714'),

        'ensure_bundle_exists' => (bool) env('INERTIA_SSR_ENSURE_BUNDLE_EXISTS', true),

        // Seconds. When the SSR service is down or slow, the page falls back to rendering in the browser.
        'connect_timeout' => (float) env('INERTIA_SSR_CONNECT_TIMEOUT', 1),
        'timeout' => (float) env('INERTIA_SSR_TIMEOUT', 5),

    ],

    // The other Inertia options keep the package defaults (vendor/inertiajs/inertia-laravel/config/inertia.php).

];
