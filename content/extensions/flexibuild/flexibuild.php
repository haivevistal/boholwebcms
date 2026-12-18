<?php
/**
 * Extension Name: FlexiBuild
 * Description: Visual drag & drop page builder for BoholwebCMS — design pages, headers, footers, site layouts, global blocks, popups and forms with live responsive editing, global styles, dynamic data and display conditions.
 * Version: 2.11.11
 * Requires CMS: 2.0
 * Requires PHP: 8.2
 * Author: BoholwebWP
 * Author Website: https://boholwebwp.com
 * Website: https://boholwebcms.com/extensions/flexibuild
 * License: MIT
 * Translation Domain: flexibuild
 * Tags: page builder, design, landing pages, headers, popups, forms
 * Tested up to: 2.8
 *
 * Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). Released under the MIT License.
 */

defined('CMS_LOADED') || exit;

// Safe to include more than once (activation + normal loading in the same request).
if (defined('FLEXIBUILD_VERSION')) {
    return;
}
define('FLEXIBUILD_VERSION', '2.11.11');
define('FLEXIBUILD_FILE', __FILE__);
define('FLEXIBUILD_DIR', __DIR__);

spl_autoload_register(function (string $class): void {
    if (! str_starts_with($class, 'FlexiBuild\\')) {
        return;
    }
    $path = __DIR__.'/src/'.str_replace('\\', '/', substr($class, strlen('FlexiBuild\\'))).'.php';
    if (is_file($path)) {
        require $path;
    }
});

// Short name for the public API, like the CMS's own Hook::, Setting:: … (FlexiBuild::element(), FlexiBuild::render() …).
if (! class_exists('FlexiBuild', false)) {
    class_alias(FlexiBuild\FlexiBuild::class, 'FlexiBuild');
}

FlexiBuild\Compat::onActivate([FlexiBuild\Plugin::class, 'activate']);
FlexiBuild\Compat::onDeactivate([FlexiBuild\Plugin::class, 'deactivate']);

try {
    FlexiBuild\Plugin::instance()->boot();
} catch (\Throwable $e) {
    FlexiBuild\Guard::report($e, 'boot');
}
