<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/**
 * Runs when Simple Shop is deleted from Extensions → Installed Extensions.
 * Removes everything the extension created (uninstall.php runs when the extension is deleted).
 */

defined('CMS_UNINSTALL_EXTENSION') || exit;

use App\Models\Entry;
use App\Models\Role;
use App\Models\Term;
use App\Sdk\Setting;
use Illuminate\Support\Facades\Schema;

Schema::dropIfExists('shop_orders');

Entry::where('type', 'product')->get()->each->delete();
Term::where('taxonomy', 'product_cat')->delete();

foreach (['shop_currency', 'shop_currency_position', 'shop_cart_page', 'shop_checkout_page', 'shop_guest_checkout', 'shop_order_email', 'shop_payment_instructions', 'shop_low_stock'] as $option) {
    Setting::forget($option);
}

Role::where('slug', 'shop_manager')->delete();
