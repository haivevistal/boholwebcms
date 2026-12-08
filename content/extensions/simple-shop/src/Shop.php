<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace SimpleShop;

use App\Models\Entry;
use App\Models\Role;
use App\Models\Term;
use App\Sdk\Content;
use App\Sdk\Hook;
use App\Sdk\Panel;
use App\Sdk\Safe;
use App\Sdk\Setting;

/**
 * Shared helpers + lifecycle for Simple Shop.
 */
class Shop
{
    public const CURRENCIES = ['USD' => '$', 'EUR' => '€', 'GBP' => '£', 'PHP' => '₱', 'JPY' => '¥', 'AUD' => 'A$'];

    public static function registerContent(): void
    {
        Content::registerType('product', [
            'label' => __('Products', 'simple-shop'),
            'labels' => ['singular' => __('Product', 'simple-shop'), 'all' => __('All Products', 'simple-shop'), 'add' => __('Add Product', 'simple-shop')],
            'public' => true,
            'archive' => true,
            'url' => ['slug' => 'shop'],
            'icon' => 'shopping-bag',
            'menu_order' => 26,
            'features' => ['title', 'editor', 'excerpt', 'thumbnail'],
            'taxonomies' => ['product_cat'],
            'permission_type' => 'product',
        ]);

        Content::registerTaxonomy('product_cat', 'product', [
            'label' => __('Product Categories', 'simple-shop'),
            'labels' => ['singular' => __('Product Category', 'simple-shop'), 'menu' => __('Categories', 'simple-shop')],
            'hierarchical' => true,
            'url' => ['slug' => 'product-category'],
            'api_path' => 'product-categories',
            'permission' => 'shop.manage',
        ]);

        Panel::editorPanel('product_data', [
            'title' => 'Product data',
            'types' => 'product',
            'column' => 'main',
            'order' => 1,
            'fields' => [
                ['name' => '_price', 'label' => __('Regular price', 'simple-shop'), 'type' => 'number', 'attributes' => ['step' => '0.01', 'min' => 0], 'width' => 'small'],
                ['name' => '_sale_price', 'label' => __('Sale price', 'simple-shop'), 'type' => 'number', 'attributes' => ['step' => '0.01', 'min' => 0], 'width' => 'small', 'description' => __('Leave empty when the product is not on sale.', 'simple-shop')],
                ['name' => '_sku', 'label' => __('SKU', 'simple-shop'), 'type' => 'text', 'width' => 'small'],
                ['name' => '_manage_stock', 'label' => __('Track stock quantity for this product', 'simple-shop'), 'type' => 'checkbox', 'default' => false],
                ['name' => '_stock', 'label' => __('Stock quantity', 'simple-shop'), 'type' => 'number', 'width' => 'small', 'default' => 0],
            ],
        ]);

        // Example of an HTML editor panel: its inputs are posted as editor_panel[...]
        Panel::editorPanel('product_badge', [
            'title' => 'Badge',
            'types' => 'product',
            'column' => 'side',
            'render' => function (?Entry $entry) {
                $badge = $entry?->getMeta('_badge') ?? '';
                $options = ['' => 'None', 'new' => 'New', 'hot' => 'Hot', 'limited' => 'Limited'];
                $html = '<select name="editor_panel[product_badge]" style="width:100%">';
                foreach ($options as $value => $label) {
                    $html .= '<option value="'.e($value).'"'.Safe::selected($badge, $value).'>'.e($label).'</option>';
                }

                return $html.'</select><p class="pm-help">Shown on the product card.</p>';
            },
        ]);

        Hook::on('entry:saved:product', function (Entry $entry, bool $update, $request = null) {
            if ($request && $request->has('editor_panel.product_badge')) {
                $entry->setMeta('_badge', Safe::key($request->input('editor_panel.product_badge')));
            }
        });

        // Let templates read product data from entry.meta.
        Hook::modify('entry:public_meta', function (array $meta, Entry $entry) {
            if ($entry->type !== 'product') {
                return $meta;
            }

            return $meta + [
                'price' => static::price($entry),
                'regular_price' => (float) $entry->getMeta('_price', 0),
                'on_sale' => static::onSale($entry),
                'price_html' => static::priceHtml($entry),
                'sku' => $entry->getMeta('_sku'),
                'in_stock' => static::inStock($entry),
                'badge' => $entry->getMeta('_badge'),
            ];
        });
    }

    /* ---------------------------------------------------------------- pricing */

    public static function price(Entry $product): float
    {
        return static::onSale($product) ? (float) $product->getMeta('_sale_price') : (float) $product->getMeta('_price', 0);
    }

    public static function onSale(Entry $product): bool
    {
        $sale = $product->getMeta('_sale_price');

        return $sale !== null && $sale !== '' && (float) $sale < (float) $product->getMeta('_price', 0);
    }

    public static function inStock(Entry $product, int $qty = 1): bool
    {
        if (! $product->getMeta('_manage_stock')) {
            return true;
        }

        return (int) $product->getMeta('_stock', 0) >= $qty;
    }

    public static function currency(): string
    {
        return (string) Setting::get('shop_currency', 'USD');
    }

    public static function money(float $amount): string
    {
        $symbol = static::CURRENCIES[static::currency()] ?? static::currency().' ';
        $formatted = number_format($amount, 2);
        $out = Setting::get('shop_currency_position', 'left') === 'right' ? $formatted.' '.$symbol : $symbol.$formatted;

        return Hook::process('shop:money', $out, $amount);
    }

    public static function priceHtml(Entry $product): string
    {
        if (static::onSale($product)) {
            return '<del>'.e(static::money((float) $product->getMeta('_price'))).'</del> <ins>'.e(static::money(static::price($product))).'</ins>';
        }

        return '<span>'.e(static::money(static::price($product))).'</span>';
    }

    public static function pageUrl(string $which): string
    {
        $id = (int) Setting::get("shop_{$which}_page");
        $page = $id ? Entry::find($id) : null;

        return $page ? $page->permalink : url('/');
    }

    /* -------------------------------------------------------------- lifecycle */

    public static function activate(): void
    {
        // Defaults (Setting::add never overwrites existing values).
        Setting::add('shop_currency', 'USD');
        Setting::add('shop_currency_position', 'left');
        Setting::add('shop_guest_checkout', true);
        Setting::add('shop_order_email', Setting::get('owner_email'));
        Setting::add('shop_low_stock', 2);
        Setting::add('shop_payment_instructions', 'Pay with cash on delivery.');

        // Cart & checkout pages with their shortcodes.
        foreach (['cart' => ['Cart', '[cart]'], 'checkout' => ['Checkout', '[checkout]']] as $key => [$title, $shortcode]) {
            $id = (int) Setting::get("shop_{$key}_page");
            if (! $id || ! Entry::find($id)) {
                $page = Content::save(['type' => 'page', 'status' => 'publish', 'title' => $title, 'slug' => $key, 'content' => "<p>{$shortcode}</p>", 'comment_status' => 'closed', 'menu_order' => 50]);
                Setting::set("shop_{$key}_page", $page->id);
            }
        }

        // A role for store staff.
        Role::firstOrCreate(['slug' => 'shop_manager'], [
            'name' => 'Shop Manager',
            'capabilities' => ['site.read', 'media.upload', 'shop.manage', 'products.edit', 'products.edit_others', 'products.publish', 'products.delete', 'products.delete_others', 'products.read_private'],
        ]);
    }

    public static function deactivate(): void
    {
        // Keep data; uninstall.php removes it when the extension is deleted.
    }

    public static function createDemoContent(): void
    {
        if (Entry::where('type', 'product')->exists()) {
            return;
        }
        $apparel = Term::firstOrCreate(['taxonomy' => 'product_cat', 'slug' => 'apparel'], ['name' => 'Apparel']);
        $home = Term::firstOrCreate(['taxonomy' => 'product_cat', 'slug' => 'home'], ['name' => 'Home & Living']);

        $products = [
            ['Classic Tee', 'A soft cotton tee for everyday wear.', 24, 19, 'TEE-01', $apparel, 'new'],
            ['Everyday Hoodie', 'Warm fleece hoodie with a relaxed fit.', 59, null, 'HOOD-01', $apparel, 'hot'],
            ['Canvas Cap', 'Adjustable cap with an embroidered logo.', 18, null, 'CAP-01', $apparel, ''],
            ['Ceramic Mug', 'Stoneware mug, 350 ml, dishwasher safe.', 14, 11, 'MUG-01', $home, ''],
            ['Linen Throw', 'Stonewashed linen throw blanket.', 89, null, 'THR-01', $home, 'limited'],
            ['Scented Candle', 'Hand-poured soy candle, 40 hour burn.', 22, null, 'CAN-01', $home, ''],
        ];

        foreach ($products as $i => [$title, $excerpt, $price, $sale, $sku, $cat, $badge]) {
            Content::save([
                'type' => 'product', 'status' => 'publish', 'title' => $title, 'excerpt' => $excerpt,
                'content' => "<p>{$excerpt} Designed to last and made with care.</p><ul><li>Free returns within 30 days</li><li>Ships in 1–2 business days</li></ul>",
                'menu_order' => $i,
                'terms' => ['product_cat' => [$cat->id]],
                'meta' => ['_price' => $price, '_sale_price' => $sale, '_sku' => $sku, '_manage_stock' => true, '_stock' => 10 + $i * 3, '_badge' => $badge],
            ]);
        }

        // A shop page using the [products] shortcode.
        if (! Entry::where('type', 'page')->where('slug', 'store')->exists()) {
            Content::save(['type' => 'page', 'status' => 'publish', 'title' => __('Store', 'simple-shop'), 'slug' => 'store', 'menu_order' => 5, 'comment_status' => 'closed',
                'content' => '<h2>Featured products</h2><p>[products limit="6" columns="3"]</p>']);
        }
    }
}
