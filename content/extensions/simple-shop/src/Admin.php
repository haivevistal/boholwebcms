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
use App\Sdk\Account;
use App\Sdk\Asset;
use App\Sdk\Extension;
use App\Sdk\Hook;
use App\Sdk\Panel;
use App\Sdk\Respond;
use App\Sdk\Safe;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin integration — every extension point of the admin is used here:
 * top-level menu + submenus, a submenu under Tools, a settings page under
 * Settings, a tool card, a dashboard card, list-table columns, row
 * actions, a React page, admin form handlers and admin AJAX.
 */
class Admin
{
    public static function boot(): void
    {
        // Capability shown on Users → Roles.
        Hook::modify('access:permissions', function (array $groups) {
            $groups['Simple Shop'] = array_merge($groups['Simple Shop'] ?? [], ['shop.manage']);

            return $groups;
        });

        Hook::on('admin:menu', [static::class, 'menus']);
        Hook::on('cms:init', [static::class, 'settings']);
        Hook::on('cms:init', [static::class, 'tool']);

        Panel::dashboardCard('shop_sales', ['title' => 'Store overview', 'render' => [static::class, 'dashboardCard'], 'column' => 'side', 'order' => 1, 'permission' => 'shop.manage']);

        // Products list table: extra columns.
        Hook::modify('admin:entries:columns:product', function (array $columns) {
            $date = $columns['date'] ?? 'Date';
            unset($columns['date']);

            return $columns + ['price' => 'Price', 'sku' => 'SKU', 'stock' => 'Stock', 'date' => $date];
        });
        Hook::modify('admin:entries:cell:product', function (string $html, string $column, Entry $entry) {
            return match ($column) {
                'price' => Shop::priceHtml($entry),
                'sku' => e($entry->getMeta('_sku') ?: '—'),
                'stock' => $entry->getMeta('_manage_stock')
                    ? ((int) $entry->getMeta('_stock') <= (int) Setting::get('shop_low_stock', 2)
                        ? '<span style="color:#b45309;font-weight:600">'.(int) $entry->getMeta('_stock').' (low)</span>'
                        : '<span style="color:#15803d">'.(int) $entry->getMeta('_stock').' in stock</span>')
                    : '<span class="pm-muted">—</span>',
                default => $html,
            };
        });

        // Extension action link on the Extensions screen.
        Hook::modify('admin:extension_links:simple-shop/simple-shop.php', fn ($links) => $links + [
            'settings' => '<a href="'.e(Panel::url('settings/shop')).'">Settings</a>',
        ]);

        // React screen (no build step: assets/admin.js uses CMS.React.createElement).
        Hook::on('admin:assets', function () {
            Asset::script('simple-shop-admin', Extension::url(SIMPLE_SHOP_FILE, 'assets/admin.js'), ['version' => SIMPLE_SHOP_VERSION]);
        });

        // Admin AJAX used by the React reports page.
        Hook::on('admin:ajax:shop_report', function (Request $request) {
            abort_unless(Account::can('shop.manage'), 403);
            $days = max(7, min(90, (int) $request->input('days', 14)));
            $rows = Order::where('created_at', '>=', now()->subDays($days - 1)->startOfDay())
                ->whereNotIn('status', ['cancelled', 'refunded'])
                ->get(['total', 'created_at'])
                ->groupBy(fn ($o) => $o->created_at->format('Y-m-d'));
            $series = [];
            for ($i = $days - 1; $i >= 0; $i--) {
                $d = now()->subDays($i)->format('Y-m-d');
                $series[] = ['date' => $d, 'total' => round((float) ($rows[$d] ?? collect())->sum('total'), 2), 'orders' => ($rows[$d] ?? collect())->count()];
            }
            Respond::json(['series' => $series, 'currency' => Shop::currency(), 'symbol' => Shop::CURRENCIES[Shop::currency()] ?? '']);
        });

        // Order status change from the Orders screen (an admin form handler).
        Hook::on('admin:form:shop_update_order', function (Request $request) {
            abort_unless(Account::can('shop.manage'), 403);
            $order = Order::findOrFail((int) $request->input('order_id'));
            $status = $request->input('status');
            abort_unless(array_key_exists($status, Order::STATUSES), 422);
            $old = $order->status;
            $order->update(['status' => $status]);
            Hook::trigger('shop:order:status_changed', $order, $old, $status);
            Respond::with(back()->with('success', "Order {$order->number} marked as ".Order::STATUSES[$status].'.'));
        });

        // Tools → Shop Tools: export orders as CSV.
        Hook::on('admin:form:shop_export_orders', function () {
            abort_unless(Account::can('shop.manage'), 403);
            Respond::with(response()->streamDownload(function () {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Number', 'Date', 'Status', 'Customer', 'Email', 'Total', 'Currency']);
                Order::orderBy('id')->chunk(200, function ($orders) use ($out) {
                    foreach ($orders as $o) {
                        fputcsv($out, [$o->number, $o->created_at, $o->status, $o->customer_name, $o->email, $o->total, $o->currency]);
                    }
                });
                fclose($out);
            }, 'orders-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']));
        });
    }

    public static function menus(): void
    {
        Panel::menu('shop', ['title' => 'Shop', 'permission' => 'shop.manage', 'render' => [static::class, 'overviewPage'], 'icon' => 'store', 'order' => 25.5]);
        Panel::submenu('shop', 'shop-orders', ['title' => 'Orders', 'permission' => 'shop.manage', 'render' => [static::class, 'ordersPage']]);
        Panel::submenu('shop', 'shop-reports', ['title' => 'Reports', 'permission' => 'shop.manage', 'render' => fn () => [
            'component' => 'simple-shop/Reports',
            'props' => ['ordersUrl' => Panel::pageUrl('shop-orders')],
        ]]);
        Panel::submenu('shop', Panel::url('settings/shop'), ['title' => 'Settings', 'permission' => 'settings.manage']);

        // A page under Tools (requirement: extend any core menu).
        Panel::submenu('tools', 'shop-tools', ['title' => 'Shop Tools', 'permission' => 'shop.manage', 'render' => [static::class, 'toolsPage']]);

        // Badge with today's new orders.
        Hook::modify('admin:menu:items', function (array $items) {
            $count = Order::whereDate('created_at', today())->count();
            foreach ($items as &$item) {
                if ($item['slug'] === 'shop' && $count) {
                    $item['badge'] = $count;
                }
            }

            return $items;
        });
    }

    public static function settings(): void
    {
        // Appears automatically under Configuration → Shop.
        Panel::settingsPage('shop', [
            'title' => __('Shop Settings', 'simple-shop'),
            'menu_title' => __('Shop', 'simple-shop'),
            'permission' => 'shop.manage',
            'order' => 90,
            'sections' => [
                ['id' => 'currency', 'title' => __('Currency', 'simple-shop'), 'fields' => [
                    ['name' => 'shop_currency', 'label' => __('Currency', 'simple-shop'), 'type' => 'select', 'default' => 'USD', 'choices' => [
                        'USD' => 'US Dollar ($)', 'EUR' => 'Euro (€)', 'GBP' => 'Pound sterling (£)', 'PHP' => 'Philippine peso (₱)', 'JPY' => 'Japanese yen (¥)', 'AUD' => 'Australian dollar (A$)',
                    ]],
                    ['name' => 'shop_currency_position', 'label' => __('Currency position', 'simple-shop'), 'type' => 'radio', 'default' => 'left', 'choices' => ['left' => 'Left ($99.00)', 'right' => 'Right (99.00 $)']],
                ]],
                ['id' => 'pages', 'title' => __('Pages', 'simple-shop'), 'fields' => [
                    ['name' => 'shop_cart_page', 'label' => __('Cart page', 'simple-shop'), 'type' => 'page', 'description' => __('Must contain the [cart] shortcode.', 'simple-shop'),
                        'choices' => fn () => ['0' => '— Select —'] + Entry::where('type', 'page')->pluck('title', 'id')->all()],
                    ['name' => 'shop_checkout_page', 'label' => __('Checkout page', 'simple-shop'), 'type' => 'page', 'description' => __('Must contain the [checkout] shortcode.', 'simple-shop'),
                        'choices' => fn () => ['0' => '— Select —'] + Entry::where('type', 'page')->pluck('title', 'id')->all()],
                ]],
                ['id' => 'checkout', 'title' => __('Checkout', 'simple-shop'), 'fields' => [
                    ['name' => 'shop_guest_checkout', 'label' => __('Guest checkout', 'simple-shop'), 'type' => 'toggle', 'default' => true, 'description' => __('Allow customers to place orders without an account', 'simple-shop')],
                    ['name' => 'shop_payment_instructions', 'label' => __('Payment instructions', 'simple-shop'), 'type' => 'textarea', 'default' => 'Pay with cash on delivery.'],
                    ['name' => 'shop_order_email', 'label' => __('New order email', 'simple-shop'), 'type' => 'email', 'rules' => 'nullable|email'],
                    ['name' => 'shop_low_stock', 'label' => __('Low stock threshold', 'simple-shop'), 'type' => 'number', 'default' => 2, 'width' => 'small'],
                ]],
            ],
        ]);

        // Example of extending a CORE settings page from an extension.
        Panel::settingsField('general', 'site', [
            'name' => 'shop_store_address', 'label' => __('Store address', 'simple-shop'), 'type' => 'textarea',
            'description' => __('Added to Configuration → General by the Simple Shop extension.', 'simple-shop'),
        ]);
    }

    public static function tool(): void
    {
        Panel::tool('shop-tools', [
            'title' => __('Shop Tools', 'simple-shop'),
            'description' => __('Export orders to CSV and audit low-stock products.', 'simple-shop'),
            'icon' => 'shopping-cart',
            'permission' => 'shop.manage',
            'url' => Panel::pageUrl('shop-tools'),
            'action_label' => 'Open shop tools',
        ]);
    }

    /* ---------------------------------------------------------------- pages */

    public static function overviewPage(): string
    {
        $revenue = (float) Order::whereNotIn('status', ['cancelled', 'refunded'])->sum('total');
        $orders = Order::count();
        $products = Entry::where('type', 'product')->where('status', 'publish')->count();
        $processing = Order::where('status', 'processing')->count();

        $stat = fn ($label, $value) => '<div class="pm-card"><div class="pm-muted">'.e($label).'</div><div class="pm-stat">'.e($value).'</div></div>';

        $html = '<p>Welcome to <strong>Simple Shop</strong>. This page is a plain PHP callback returning HTML — the simplest way to add an admin screen.</p>';
        $html .= '<div class="pm-grid">'.$stat('Revenue', Shop::money($revenue)).$stat('Orders', (string) $orders).$stat('Awaiting fulfilment', (string) $processing).$stat('Products', (string) $products).'</div>';
        $html .= '<h2>Quick links</h2><p>'
            .'<a class="pm-btn pm-btn-primary" href="'.e(Panel::url('content/product/create')).'">Add product</a> '
            .'<a class="pm-btn" href="'.e(Panel::pageUrl('shop-orders')).'">View orders</a> '
            .'<a class="pm-btn" href="'.e(Panel::pageUrl('shop-reports')).'">Reports</a> '
            .'<a class="pm-btn" href="'.e(Panel::url('settings/shop')).'">Settings</a></p>';
        $html .= '<h2>Shortcodes</h2><table class="pm-table"><tbody>'
            .'<tr><td><code>[products limit="8" category="apparel" columns="4"]</code></td><td>Product grid</td></tr>'
            .'<tr><td><code>[add_to_cart id="12"]</code></td><td>Price + add-to-cart button</td></tr>'
            .'<tr><td><code>[cart]</code> / <code>[checkout]</code></td><td>Cart and checkout pages</td></tr>'
            .'<tr><td><code>[cart_count]</code></td><td>Number of items in the cart</td></tr></tbody></table>';

        return $html;
    }

    public static function ordersPage(Request $request): string
    {
        $status = $request->query('status');
        $orders = Order::when($status, fn ($q) => $q->where('status', $status))->latest()->paginate(20)->withQueryString();
        $counts = Order::select('status', DB::raw('count(*) as c'))->groupBy('status')->pluck('c', 'status');

        $html = '<p>';
        $html .= '<a href="'.e(Panel::pageUrl('shop-orders')).'">All ('.$counts->sum().')</a>';
        foreach (Order::STATUSES as $key => $label) {
            $html .= ' | <a href="'.e(Panel::pageUrl('shop-orders', ['status' => $key])).'">'.e($label).' ('.($counts[$key] ?? 0).')</a>';
        }
        $html .= '</p>';

        if ($orders->isEmpty()) {
            return $html.'<div class="pm-notice"><p>No orders yet. Place one from the <a href="'.e(Shop::pageUrl('cart')).'">store front</a>.</p></div>';
        }

        $html .= '<table class="pm-table"><thead><tr><th>Order</th><th>Date</th><th>Customer</th><th>Items</th><th>Total</th><th>Status</th></tr></thead><tbody>';
        foreach ($orders as $o) {
            $items = collect($o->items)->map(fn ($i) => e($i['title']).' × '.(int) $i['qty'])->implode('<br>');
            $select = '<form method="post" action="'.e(Panel::url('form')).'" style="display:flex;gap:6px">'.csrf_field()
                .'<input type="hidden" name="handler" value="shop_update_order"><input type="hidden" name="order_id" value="'.$o->id.'">'
                .'<select name="status" style="min-width:0">';
            foreach (Order::STATUSES as $key => $label) {
                $select .= '<option value="'.$key.'"'.Safe::selected($o->status, $key).'>'.e($label).'</option>';
            }
            $select .= '</select><button type="submit" class="pm-btn">Save</button></form>';

            $html .= '<tr><td><strong>#'.e($o->number).'</strong></td><td>'.e(Site::date($o->created_at, 'M j, Y g:i a')).'</td>'
                .'<td>'.e($o->customer_name).'<br><span class="pm-muted">'.e($o->email).'</span><br><span class="pm-muted">'.nl2br(e((string) $o->address)).'</span></td>'
                .'<td>'.$items.'</td><td>'.e(Shop::money((float) $o->total)).'</td><td>'.$select.'</td></tr>';
        }
        $html .= '</tbody></table>';

        if ($orders->hasPages()) {
            $html .= '<p>'.($orders->previousPageUrl() ? '<a class="pm-btn" href="'.e($orders->previousPageUrl()).'">← Newer</a> ' : '')
                .($orders->nextPageUrl() ? '<a class="pm-btn" href="'.e($orders->nextPageUrl()).'">Older →</a>' : '').'</p>';
        }

        return $html;
    }

    public static function toolsPage(): string
    {
        $low = Entry::where('type', 'product')->get()->filter(fn ($p) => $p->getMeta('_manage_stock') && (int) $p->getMeta('_stock') <= (int) Setting::get('shop_low_stock', 2));

        $html = '<div class="pm-card"><h2>Export orders</h2><p>Download every order as a CSV file.</p>'
            .'<form method="post" action="'.e(Panel::url('form')).'" data-cms-native>'.csrf_field()
            .'<input type="hidden" name="handler" value="shop_export_orders"><button type="submit" class="pm-btn pm-btn-primary">Download CSV</button></form></div>';

        $html .= '<div class="pm-card"><h2>Low stock</h2>';
        if ($low->isEmpty()) {
            $html .= '<p>All good — no products at or below the low-stock threshold.</p>';
        } else {
            $html .= '<table class="pm-table"><thead><tr><th>Product</th><th>Stock</th></tr></thead><tbody>';
            foreach ($low as $p) {
                $html .= '<tr><td><a href="'.e(Panel::url('content/product/'.$p->id.'/edit')).'">'.e($p->title).'</a></td><td>'.(int) $p->getMeta('_stock').'</td></tr>';
            }
            $html .= '</tbody></table>';
        }

        return $html.'</div>';
    }

    public static function dashboardCard(): string
    {
        $today = Order::whereDate('created_at', today())->whereNotIn('status', ['cancelled', 'refunded']);
        $week = Order::where('created_at', '>=', now()->subDays(7))->whereNotIn('status', ['cancelled', 'refunded']);

        return '<div class="pm-grid" style="grid-template-columns:1fr 1fr">'
            .'<div><div class="pm-muted">Today</div><div class="pm-stat">'.e(Shop::money((float) $today->sum('total'))).'</div><div class="pm-muted">'.$today->count().' orders</div></div>'
            .'<div><div class="pm-muted">Last 7 days</div><div class="pm-stat">'.e(Shop::money((float) $week->sum('total'))).'</div><div class="pm-muted">'.$week->count().' orders</div></div>'
            .'</div><p><a href="'.e(Panel::pageUrl('shop-orders')).'">View all orders →</a></p>';
    }
}
