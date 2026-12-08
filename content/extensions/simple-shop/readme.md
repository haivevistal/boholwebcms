# Simple Shop (example extension)

A small but complete store that demonstrates every BoholwebCMS extension point:

| Feature | API used |
|---|---|
| Products & categories | `Content::registerType()`, `Content::registerTaxonomy()` |
| Price / SKU / stock fields | `Panel::editorPanel()` (declarative fields) + an HTML editor panel handled on `entry:saved:product` |
| Product grid, cart, checkout | `Shortcode::add()` — `[products]`, `[add_to_cart]`, `[cart]`, `[checkout]`, `[cart_count]` |
| Cart & checkout endpoints | `Hook::on('routes:register', fn ($router) => …)` |
| AJAX add to cart | `Hook::on('ajax:guest:shop_add_to_cart')` + `CMS.ajax('shop_add_to_cart')` in `assets/shop.js` |
| Price box on product pages | `Hook::modify('entry:content')` |
| "Cart (n)" menu item | `Hook::modify('navigation:menu')` |
| Shop admin menu (+ badge) | `Panel::menu()`, `Panel::submenu()`, `Hook::modify('admin:menu:items')` |
| Page under Tools | `Panel::submenu('tools', …)` + `Panel::tool()` |
| Configuration → Shop | `Panel::settingsPage()`; adds a field to Configuration → General with `Panel::settingsField()` |
| React reports screen | `['component' => 'simple-shop/Reports']` + `CMS.registerAdminComponent()` |
| Orders table | extension migration in `migrations/` (runs on activation) |
| Status updates, CSV export | `admin:form:{handler}` events |
| Dashboard widget | `Panel::dashboardCard()` |
| List-table columns | `admin:entries:columns:product` / `admin:entries:cell:product` modifiers |
| Shop Manager role, `shop.manage` permission | activation hook + `access:permissions` modifier |
| Cleanup | `uninstall.php` |
