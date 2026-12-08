<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

use App\Sdk\Content;
use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Shortcode;
use App\Sdk\Site;
use App\Sdk\Template;

/**
 * Aurora template functions — runs on every request while the template is active,
 * so it can add hooks, shortcodes and widgets.
 */

defined('CMS_LOADED') || exit;

// Made for BoholwebCMS 2.x: stop with a clear message on an older core instead of a fatal error.
if (! class_exists(\App\Sdk\Hook::class)) {
    throw new \RuntimeException('Aurora 2.x needs BoholwebCMS 2.0 or newer. Update BoholwebCMS first (Dashboard → System Updates, or upload the new core files), or put back Aurora 1.x.');
}

Hook::on('template:booted', function () {
    Template::support('custom-logo');
    Template::support('entry-thumbnails');
    Template::support('menus');
    Content::imageSize('aurora-card', 720, 450, true);
});

// Sidebar content is managed in Design and Branding → Content Blocks. Until widgets have been
// set up (a site that never saved any), show sensible defaults.
Hook::on('template:region:sidebar', function () {
    if (Setting::get('widgets') !== null) {
        return;
    }
    echo '<section class="cms-block"><h2 class="cms-block-title">Search</h2><form class="search-form" role="search" method="get" action="'.e(Site::url()).'"><input type="search" name="s" placeholder="Search…" aria-label="Search"><button type="submit">Search</button></form></section>';
    echo '<section class="cms-block"><h2 class="cms-block-title">Recent Entries</h2>'.Shortcode::render('[recent_entries count="5"]').'</section>';
    echo '<section class="cms-block"><h2 class="cms-block-title">Categories</h2>'.Shortcode::render('[categories]').'</section>';
}, 20);

// Expose the template accent colour to core shortcodes (.cms-button etc.).
Hook::on('front:head', function () {
    $accent = Template::get('accent_color', '#4f46e5');
    if (preg_match('/^#[0-9a-f]{3,8}$/i', (string) $accent)) {
        echo '<style>:root{--cms-accent:'.$accent.'}</style>';
    }
});

// Shorter excerpts on cards.
Hook::modify('entry:excerpt', fn ($excerpt) => \Illuminate\Support\Str::words(strip_tags((string) $excerpt), 32, '…'), 20);

// Aurora 2.1 had its own "Site width" and "Use the full browser width" settings. They now live in
// Site Designer → Layout; carry over what a site had chosen until the new settings are saved.
Hook::modify('template:settings', function (array $settings) {
    if (! isset($settings['layout_width']) && is_numeric($settings['content_width'] ?? null)) {
        $settings['layout_width'] = (int) $settings['content_width'];
    }
    if (! empty($settings['full_width_site'])) {
        foreach (['layout_header', 'layout_content', 'layout_footer'] as $key) {
            $settings[$key] ??= 'full';
        }
    }

    return $settings;
}, 5);
