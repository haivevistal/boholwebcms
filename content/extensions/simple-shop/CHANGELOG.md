# Simple Shop changelog

## 2.1.0

- Changed: uses the BoholwebCMS 2.10 developer names and admin classes (`pm-btn`, `pm-table`) — `ContentBlock::register()` for the Products and Cart blocks, `Panel::dashboardCard()`, `Panel::editorPanel()` and `editor_panel[…]` inputs. Needs BoholwebCMS 2.10 or newer.

## 2.0.2

- Help text follows the BoholwebCMS 2.9 menu names (Configuration, System Updates, Design and Branding → Content Blocks).

## 2.0.1

- On a BoholwebCMS 1.x site it now stops with a clear message (“needs BoholwebCMS 2.0 or newer”) instead of “Class "App\Sdk\Hook" not found”.

## 2.0.0

- Uses the BoholwebCMS 2.0 developer API (Hook, Panel, Content …), the `shop.manage` / `products.*` permissions and `shop:*` hook names. The [products] shortcode takes `sort` and `direction` (old `orderby`/`order` still read). Needs BoholwebCMS 2.0.

## 1.2.0

- Translatable (text domain "simple-shop", Filipino included); product categories at /api/v1/product-categories. Needs BoholwebCMS 1.7.

## 1.1.0

- New: Products and Cart widgets for Appearance → Widgets.

## 1.0.0

- First release.
