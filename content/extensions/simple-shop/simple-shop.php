<?php
/**
 * Extension Name: Simple Shop
 * Website: https://boholwebcms.com
 * Description: Turns the site into a store — products (custom entry type), categories, cart & checkout shortcodes, orders, a Shop admin menu, a settings page under Settings, a tool under Tools, a dashboard card and a React reports screen. A reference implementation of the BoholwebCMS extension API.
 * Version: 2.1.0
 * Author: BoholwebWP
 * Author Website: https://boholwebwp.com
 * Update Feed: https://boholwebcms.com/versions/packages.json
 * Requires CMS: 2.10
 * Requires PHP: 8.2
 * Translation Domain: simple-shop
 * Translations Folder: /languages
 * License: MIT
 * Copyright: (c) 2026 BoholwebWP
 */

defined('CMS_LOADED') || exit;

// Made for BoholwebCMS 2.10+: stop with a clear message on an older core instead of a fatal error.
if (! class_exists(\App\Sdk\ContentBlock::class)) {
    throw new \RuntimeException('Simple Shop 2.1 needs BoholwebCMS 2.10 or newer. Update BoholwebCMS first (Dashboard → System Updates, or upload the new core files).');
}

define('SIMPLE_SHOP_FILE', __FILE__);
define('SIMPLE_SHOP_VERSION', '2.1.0');

require_once __DIR__.'/src/Order.php';
require_once __DIR__.'/src/Shop.php';
require_once __DIR__.'/src/Cart.php';
require_once __DIR__.'/src/Frontend.php';
require_once __DIR__.'/src/Admin.php';

use App\Sdk\Extension;
use App\Sdk\Hook;
use SimpleShop\Admin;
use SimpleShop\Frontend;
use SimpleShop\Shop;

/*
|--------------------------------------------------------------------------
| Lifecycle
|--------------------------------------------------------------------------
*/
Extension::onActivate(__FILE__, [Shop::class, 'activate']);
Extension::onDeactivate(__FILE__, [Shop::class, 'deactivate']);

// `php artisan cms:install --demo` / `cms:extension activate simple-shop --demo-content`
Hook::on('install:demo_content', [Shop::class, 'createDemoContent']);

/*
|--------------------------------------------------------------------------
| Content model: entry type, taxonomy, editor panels
|--------------------------------------------------------------------------
*/
Hook::on('cms:init', [Shop::class, 'registerContent']);

/*
|--------------------------------------------------------------------------
| Front end: shortcodes, routes, content filters, assets, menu item
|--------------------------------------------------------------------------
*/
Frontend::boot();

/*
|--------------------------------------------------------------------------
| Admin: menus, settings page, tools, dashboard card, columns, scripts
|--------------------------------------------------------------------------
*/
Admin::boot();
