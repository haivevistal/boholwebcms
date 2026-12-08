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
use App\Sdk\Content;
use App\Sdk\Extension;
use App\Sdk\Hook;
use App\Sdk\Respond;
use App\Sdk\Setting;
use App\Sdk\Shortcode;
use App\Sdk\Site;
use App\Sdk\ContentBlock;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;

/**
 * Everything visitors see: shortcodes, routes, content filters, assets.
 */
class Frontend
{
    public static function boot(): void
    {
        Hook::on('cms:init', [static::class, 'shortcodes']);
        Hook::on('routes:register', [static::class, 'routes']);
        Hook::on('content_blocks:register', [static::class, 'widgets']);

        // Single product pages get price + add-to-cart above the description.
        Hook::modify('entry:content', [static::class, 'productContent'], 5);

        // "Cart (2)" in every template's primary menu.
        Hook::modify('navigation:menu', function (array $items, string $location) {
            if ($location === 'primary') {
                $items[] = ['id' => 'shop-cart', 'title' => sprintf(__('Cart (%d)', 'simple-shop'), Cart::count()), 'url' => Shop::pageUrl('cart'), 'children' => []];
            }

            return $items;
        }, 20);

        // Front-end assets.
        Hook::on('front:assets', function () {
            Asset::style('simple-shop', Extension::url(SIMPLE_SHOP_FILE, 'assets/shop.css'), ['version' => SIMPLE_SHOP_VERSION]);
            Asset::script('simple-shop', Extension::url(SIMPLE_SHOP_FILE, 'assets/shop.js'), ['version' => SIMPLE_SHOP_VERSION]);
            Asset::data('simple-shop', 'SimpleShop', ['cartUrl' => Shop::pageUrl('cart'), 'count' => Cart::count()]);
        });

        // Front-end AJAX: POST /cms-ajax {handler: 'shop_add_to_cart', product_id, qty}
        $add = function (Request $request) {
            $product = Entry::where('type', 'product')->where('status', 'publish')->find((int) $request->input('product_id'));
            if (! $product) {
                Respond::error('Product not found', 404);
            }
            $qty = max(1, (int) $request->input('qty', 1));
            if (! Shop::inStock($product, (Cart::items()[$product->id] ?? 0) + $qty)) {
                Respond::error('Sorry, not enough stock.', 422);
            }
            Cart::add($product->id, $qty);
            Respond::json(['count' => Cart::count(), 'total' => Shop::money(Cart::total()), 'message' => "“{$product->title}” added to your cart."]);
        };
        Hook::on('ajax:shop_add_to_cart', $add);
        Hook::on('ajax:guest:shop_add_to_cart', $add);
    }

    /* ------------------------------------------------------------ routes */

    public static function routes(Router $router): void
    {
        $router->post('/shop/cart/add', function (Request $request) {
            $product = Entry::where('type', 'product')->where('status', 'publish')->findOrFail((int) $request->input('product_id'));
            $qty = max(1, (int) $request->input('qty', 1));
            if (! Shop::inStock($product, (Cart::items()[$product->id] ?? 0) + $qty)) {
                return back()->with('error', 'Sorry, not enough stock for “'.$product->title.'”.');
            }
            Cart::add($product->id, $qty);

            return back()->with('success', '“'.$product->title.'” has been added to your cart.');
        })->name('shop.cart.add');

        $router->post('/shop/cart/update', function (Request $request) {
            foreach ((array) $request->input('qty', []) as $id => $qty) {
                Cart::set((int) $id, (int) $qty);
            }

            return back()->with('success', 'Cart updated.');
        })->name('shop.cart.update');

        $router->post('/shop/cart/remove/{id}', function (int $id) {
            Cart::set($id, 0);

            return back()->with('success', 'Item removed.');
        })->name('shop.cart.remove');

        $router->post('/shop/checkout', [static::class, 'checkout'])->name('shop.checkout');
    }

    public static function checkout(Request $request)
    {
        $lines = Cart::lines();
        if (! $lines) {
            return redirect(Shop::pageUrl('cart'))->with('error', 'Your cart is empty.');
        }
        if (! Setting::get('shop_guest_checkout', true) && ! Account::loggedIn()) {
            return back()->with('error', 'Please log in to place an order.');
        }

        $data = $request->validate([
            'customer_name' => 'required|string|max:190',
            'email' => 'required|email|max:190',
            'phone' => 'nullable|string|max:50',
            'address' => 'required|string|max:2000',
            'notes' => 'nullable|string|max:2000',
        ]);

        foreach ($lines as $line) {
            if (! Shop::inStock($line['product'], $line['qty'])) {
                return back()->with('error', '“'.$line['product']->title.'” is out of stock.');
            }
        }

        $data = Hook::process('shop:checkout:data', $data, $lines);

        $order = Order::create($data + [
            'number' => strtoupper(Str::random(3)).'-'.now()->format('ymd').'-'.random_int(1000, 9999),
            'status' => 'processing',
            'user_id' => Account::id() ?: null,
            'items' => array_map(fn ($l) => ['product_id' => $l['product']->id, 'title' => $l['product']->title, 'sku' => $l['product']->getMeta('_sku'), 'qty' => $l['qty'], 'price' => $l['price']], $lines),
            'subtotal' => Cart::subtotal(),
            'total' => Cart::total(),
            'currency' => Shop::currency(),
            'payment_method' => 'cod',
        ]);

        foreach ($lines as $line) {
            if ($line['product']->getMeta('_manage_stock')) {
                $line['product']->setMeta('_stock', max(0, (int) $line['product']->getMeta('_stock', 0) - $line['qty']));
            }
        }

        Cart::clear();
        session()->push('shop_my_orders', $order->number);

        Hook::trigger('shop:order:created', $order);

        return redirect(Shop::pageUrl('checkout').'?order='.$order->number)->with('success', 'Thank you! Your order has been received.');
    }

    /* ----------------------------------------------------------- widgets */

    /** Design and Branding → Content Blocks: a compact product list and a cart link. */
    public static function widgets(): void
    {
        ContentBlock::register('shop_products', [
            'name' => 'Products',
            'description' => __('A list of products from your shop.', 'simple-shop'),
            'icon' => 'shopping-bag',
            'fields' => [
                ['name' => 'title', 'label' => __('Title', 'simple-shop'), 'type' => 'text', 'default' => 'Products'],
                ['name' => 'count', 'label' => __('Number of products', 'simple-shop'), 'type' => 'number', 'default' => 4, 'width' => 'small', 'attributes' => ['min' => 1, 'max' => 20]],
                ['name' => 'sort', 'label' => __('Show', 'simple-shop'), 'type' => 'select', 'default' => 'published_at', 'choices' => ['published_at' => 'Newest products', 'menu_order' => 'Shop order', 'title' => __('By name', 'simple-shop')]],
                ['name' => 'category', 'label' => __('Category slug (optional)', 'simple-shop'), 'type' => 'text', 'default' => ''],
            ],
            'render' => function (array $s) {
                $sort = (string) ($s['sort'] ?? $s['orderby'] ?? 'published_at');
                $args = ['type' => 'product', 'limit' => (int) $s['count'], 'sort' => $sort, 'direction' => $sort === 'published_at' ? 'desc' : 'asc'];
                if ($s['category'] !== '') {
                    $args += ['term' => [$s['category']], 'taxonomy' => 'product_cat'];
                }
                $products = Content::entries($args);
                if ($products->isEmpty()) {
                    return '';
                }
                $html = '<ul class="shop-widget-products">';
                foreach ($products as $product) {
                    $html .= '<li><a href="'.e($product->permalink).'">'.e($product->title).'</a> <span class="shop-price">'.Shop::priceHtml($product).'</span></li>';
                }

                return $html.'</ul>';
            },
        ]);

        ContentBlock::register('shop_cart', [
            'name' => 'Cart',
            'description' => __('A link to the cart with the number of items.', 'simple-shop'),
            'icon' => 'shopping-cart',
            'fields' => [['name' => 'title', 'label' => __('Title', 'simple-shop'), 'type' => 'text', 'default' => 'Your cart']],
            'render' => fn () => '<p><a href="'.e(Shop::pageUrl('cart')).'">View cart</a> (<span data-shop-cart-count>'.Cart::count().'</span> items)</p>',
        ]);
    }

    /* -------------------------------------------------------- shortcodes */

    public static function shortcodes(): void
    {
        // [products limit="8" category="apparel" columns="4" sort="menu_order" direction="asc"]
        Shortcode::add('products', function ($atts) {
            $atts = is_array($atts) ? $atts : [];
            // Pages written before 2.0 may still say orderby="…" order="…".
            $atts += array_filter(['sort' => $atts['orderby'] ?? null, 'direction' => $atts['order'] ?? null]);
            $a = Shortcode::attributes(['limit' => 8, 'category' => '', 'columns' => 4, 'sort' => 'menu_order', 'direction' => 'asc', 'ids' => ''], $atts, 'products');
            $args = ['type' => 'product', 'limit' => (int) $a['limit'], 'sort' => $a['sort'], 'direction' => $a['direction']];
            if ($a['category'] !== '') {
                $args['term'] = array_map('trim', explode(',', $a['category']));
                $args['taxonomy'] = 'product_cat';
            }
            if ($a['ids'] !== '') {
                $args['include'] = array_map('intval', explode(',', $a['ids']));
            }
            $products = Content::entries($args);
            if ($products->isEmpty()) {
                return '<p class="shop-empty">No products found.</p>';
            }

            $html = '<div class="shop-grid" style="--shop-cols:'.max(1, min(6, (int) $a['columns'])).'">';
            foreach ($products as $product) {
                $html .= static::card($product);
            }

            return $html.'</div>';
        });

        // [add_to_cart id="12" show_price="true"]
        Shortcode::add('add_to_cart', function ($atts) {
            $a = Shortcode::attributes(['id' => 0, 'show_price' => 'true'], $atts, 'add_to_cart');
            $product = Entry::where('type', 'product')->find((int) $a['id']);
            if (! $product) {
                return '';
            }

            return '<div class="shop-add">'.(filter_var($a['show_price'], FILTER_VALIDATE_BOOLEAN) ? '<span class="shop-price">'.Shop::priceHtml($product).'</span> ' : '').static::addToCartForm($product).'</div>';
        });

        // [cart_count]
        Shortcode::add('cart_count', fn () => '<span data-shop-cart-count>'.Cart::count().'</span>');

        Shortcode::add('cart', [static::class, 'cartShortcode']);
        Shortcode::add('checkout', [static::class, 'checkoutShortcode']);
    }

    public static function card(Entry $product): string
    {
        $img = $product->featuredMedia?->sizeUrl('medium');
        $badge = $product->getMeta('_badge');
        $cats = $product->terms->where('taxonomy', 'product_cat')->pluck('name')->implode(', ');

        $html = '<div class="shop-card">';
        $html .= '<a class="shop-card__media" href="'.e($product->permalink).'">'
            .($img ? '<img src="'.e($img).'" alt="'.e($product->title).'" loading="lazy">' : '<span class="shop-card__ph">'.e(mb_substr($product->title, 0, 1)).'</span>')
            .($badge ? '<span class="shop-badge shop-badge--'.e($badge).'">'.e(ucfirst($badge)).'</span>' : '')
            .(Shop::onSale($product) ? '<span class="shop-badge shop-badge--sale">Sale</span>' : '')
            .'</a>';
        $html .= '<div class="shop-card__body">';
        if ($cats) {
            $html .= '<span class="shop-card__cat">'.e($cats).'</span>';
        }
        $html .= '<h3 class="shop-card__title"><a href="'.e($product->permalink).'">'.e($product->title).'</a></h3>';
        $html .= '<div class="shop-card__foot"><span class="shop-price">'.Shop::priceHtml($product).'</span>'.static::addToCartForm($product, true).'</div>';

        return $html.'</div></div>';
    }

    public static function addToCartForm(Entry $product, bool $compact = false): string
    {
        if (! Shop::inStock($product)) {
            return '<span class="shop-stock shop-stock--out">Out of stock</span>';
        }

        return '<form class="shop-add-form" method="post" action="'.e(route('shop.cart.add')).'" data-shop-ajax>'
            .csrf_field()
            .'<input type="hidden" name="product_id" value="'.$product->id.'">'
            .($compact ? '' : '<input class="shop-qty" type="number" name="qty" value="1" min="1">')
            .'<button type="submit" class="cms-button shop-button">Add to cart</button></form>';
    }

    public static function productContent(string $content, $entry = null): string
    {
        if (! $entry instanceof Entry || $entry->type !== 'product' || Hook::running('entry:excerpt')) {
            return $content;
        }

        $stock = $entry->getMeta('_manage_stock')
            ? (Shop::inStock($entry) ? '<span class="shop-stock">'.(int) $entry->getMeta('_stock').' in stock</span>' : '<span class="shop-stock shop-stock--out">Out of stock</span>')
            : '';
        $sku = $entry->getMeta('_sku') ? '<span class="shop-sku">SKU: '.e($entry->getMeta('_sku')).'</span>' : '';

        $box = '<div class="shop-product-summary">'
            .'<p class="shop-price shop-price--lg">'.Shop::priceHtml($entry).'</p>'
            .($entry->excerpt ? '<p class="shop-excerpt">'.e($entry->excerpt).'</p>' : '')
            .static::addToCartForm($entry)
            .'<p class="shop-meta">'.$stock.' '.$sku.'</p></div>';

        return Hook::process('shop:product:summary', $box, $entry).$content;
    }

    public static function cartShortcode(): string
    {
        $lines = Cart::lines();
        if (! $lines) {
            return '<div class="shop-cart-empty"><p>Your cart is currently empty.</p><p><a class="cms-button" href="'.e(Content::archiveUrl('product') ?? url('/')).'">Return to shop</a></p></div>';
        }

        $html = '<form class="shop-cart" method="post" action="'.e(route('shop.cart.update')).'">'.csrf_field();
        $html .= '<table class="shop-table"><thead><tr><th>Product</th><th>Price</th><th>Quantity</th><th>Subtotal</th><th></th></tr></thead><tbody>';
        foreach ($lines as $l) {
            $p = $l['product'];
            $html .= '<tr><td><a href="'.e($p->permalink).'">'.e($p->title).'</a></td>'
                .'<td>'.e(Shop::money($l['price'])).'</td>'
                .'<td><input class="shop-qty" type="number" min="0" name="qty['.$p->id.']" value="'.$l['qty'].'"></td>'
                .'<td>'.e(Shop::money($l['line'])).'</td>'
                .'<td><button type="submit" formaction="'.e(route('shop.cart.remove', $p->id)).'" class="shop-remove" aria-label="Remove">×</button></td></tr>';
        }
        $html .= '</tbody></table>';
        $html .= '<div class="shop-cart__actions"><button type="submit" class="cms-button cms-button--secondary">Update cart</button>'
            .'<div class="shop-totals"><span>Total</span><strong>'.e(Shop::money(Cart::total())).'</strong></div></div>';
        $html .= '<p class="shop-proceed"><a class="cms-button" href="'.e(Shop::pageUrl('checkout')).'">Proceed to checkout →</a></p></form>';

        return Hook::process('shop:cart_html', $html, $lines);
    }

    public static function checkoutShortcode(): string
    {
        // Thank-you view.
        if (($number = request()->query('order')) && in_array($number, (array) session('shop_my_orders', []), true)) {
            $order = Order::where('number', $number)->first();
            if ($order) {
                $html = '<div class="shop-thanks"><h2>Thank you. Your order has been received.</h2>'
                    .'<ul class="shop-order-overview"><li>Order number: <strong>'.e($order->number).'</strong></li><li>Date: <strong>'.e(Site::date($order->created_at)).'</strong></li>'
                    .'<li>Total: <strong>'.e(Shop::money((float) $order->total)).'</strong></li><li>Payment: <strong>Cash on delivery</strong></li></ul>'
                    .'<p>'.e((string) Setting::get('shop_payment_instructions')).'</p><table class="shop-table"><tbody>';
                foreach ($order->items as $item) {
                    $html .= '<tr><td>'.e($item['title']).' × '.(int) $item['qty'].'</td><td>'.e(Shop::money($item['price'] * $item['qty'])).'</td></tr>';
                }

                return $html.'</tbody></table></div>';
            }
        }

        $lines = Cart::lines();
        if (! $lines) {
            return '<p>Your cart is empty. <a href="'.e(Content::archiveUrl('product') ?? url('/')).'">Continue shopping</a>.</p>';
        }

        $errors = session('errors');
        $err = fn ($k) => $errors && $errors->has($k) ? '<span class="shop-error">'.e($errors->first($k)).'</span>' : '';
        $old = fn ($k, $d = '') => e(old($k, $d));
        $user = Account::user();

        $html = '<form class="shop-checkout" method="post" action="'.e(route('shop.checkout')).'">'.csrf_field()
            .'<div class="shop-checkout__grid"><div class="shop-checkout__fields"><h3>Billing details</h3>'
            .'<p><label>Full name *<input name="customer_name" value="'.$old('customer_name', $user?->name ?? '').'" required></label>'.$err('customer_name').'</p>'
            .'<p><label>Email *<input type="email" name="email" value="'.$old('email', $user?->email ?? '').'" required></label>'.$err('email').'</p>'
            .'<p><label>Phone<input name="phone" value="'.$old('phone').'"></label></p>'
            .'<p><label>Shipping address *<textarea name="address" rows="3" required>'.$old('address').'</textarea></label>'.$err('address').'</p>'
            .'<p><label>Order notes<textarea name="notes" rows="2">'.$old('notes').'</textarea></label></p></div>'
            .'<div class="shop-checkout__review"><h3>Your order</h3><table class="shop-table"><tbody>';
        foreach ($lines as $l) {
            $html .= '<tr><td>'.e($l['product']->title).' × '.$l['qty'].'</td><td>'.e(Shop::money($l['line'])).'</td></tr>';
        }
        $html .= '<tr class="shop-total-row"><th>Total</th><th>'.e(Shop::money(Cart::total())).'</th></tr></tbody></table>'
            .'<p class="shop-payment">💵 Cash on delivery — '.e((string) Setting::get('shop_payment_instructions')).'</p>'
            .Hook::process('shop:checkout:before_button', '')
            .'<button type="submit" class="cms-button shop-place-order">Place order</button></div></div></form>';

        return $html;
    }
}
