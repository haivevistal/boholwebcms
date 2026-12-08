<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

use App\Sdk\Hook;

/**
 * Minimal Journal template functions — runs on every request while the template is active.
 */

defined('CMS_LOADED') || exit;

// Minimal 2.0 had its own "Content width" setting. It now lives in Site Designer → Layout as the
// site width; carry over what a site had chosen until the new setting is saved.
Hook::modify('template:settings', function (array $settings) {
    if (! isset($settings['layout_width']) && is_numeric($settings['content_width'] ?? null)) {
        $settings['layout_width'] = (int) $settings['content_width'];
    }

    return $settings;
}, 5);
