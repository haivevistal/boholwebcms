<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/**
 * Framework-free tests for the WordPress importer's parser and converters:
 *   php tests/standalone/import.php
 */

$base = dirname(__DIR__, 2);
require $base.'/app/Cms/Import/WxrParser.php';
require $base.'/app/Cms/Import/WordPressContent.php';

use App\Cms\Import\WordPressContent as WP;
use App\Cms\Import\WxrParser;

$pass = 0; $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++; echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
}

echo "WXR parser\n";
$wxr = new WxrParser($base.'/tests/fixtures/wordpress-export.xml');
$h = $wxr->header();
check('site details', [$h['title'], $h['base_blog_url'], $h['version']], ['Bohol Old Site', 'https://old.example.com', '1.2']);
check('authors by login', array_keys($h['authors']), ['haive', 'maria']);
check('author details', [$h['authors']['maria']['display_name'], $h['authors']['maria']['id']], ['Maria Santos', 2]);
check('categories with parent slug', [$h['categories'][1]['slug'], $h['categories'][1]['parent'], $h['categories'][1]['description']], ['beaches', 'travel', 'Sand & sea']);
check('tags', $h['tags'][0]['slug'], 'bohol');
check('custom taxonomy terms', array_column($h['terms'], 'taxonomy'), ['product_cat', 'nav_menu']);
$items = iterator_to_array($wxr->items(), false);
check('every item read', count($items), 10);
$post = $items[1];
check('post fields', [$post['id'], $post['post_type'], $post['slug'], $post['status'], $post['creator'], $post['sticky']], [11, 'post', 'ten-things', 'publish', 'maria', true]);
check('post content (CDATA, HTML kept)', str_contains($post['content'], '<a href="https://old.example.com/about/">About page</a>'), true);
check('post terms with taxonomy', $post['terms'], [['taxonomy' => 'category', 'slug' => 'beaches', 'name' => 'Beaches'], ['taxonomy' => 'post_tag', 'slug' => 'bohol', 'name' => 'Bohol']]);
check('post meta', WP::metaValue($post['meta'], 'subtitle'), "A local's guide");
check('comments with parents', array_map(fn ($c) => [$c['id'], $c['parent'], $c['approved']], $post['comments']), [[100, 0, '1'], [101, 100, '1'], [102, 0, 'spam']]);
check('attachment url', $items[0]['attachment_url'], 'https://old.example.com/wp-content/uploads/2024/01/chocolate-hills.jpg');
check('excerpt namespace', $items[0]['excerpt'], 'The famous hills');
check('child page parent', [$items[3]['post_type'], $items[3]['parent']], ['page', 12]);
check('counts by post type', $wxr->counts(), ['attachment' => 1, 'post' => 1, 'page' => 2, 'product' => 1, 'portfolio' => 1, 'revision' => 1, 'nav_menu_item' => 3]);

$bad = tempnam(sys_get_temp_dir(), 'wxr');
file_put_contents($bad, '<?xml version="1.0"?><rss><channel><title>x</title></channel></rss>');
try { (new WxrParser($bad))->header(); check('plain RSS rejected', 'no exception', 'exception'); }
catch (RuntimeException $e) { check('plain RSS rejected', str_contains($e->getMessage(), 'not a WordPress export'), true); }
// External entities are never loaded.
file_put_contents($bad, '<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss xmlns:wp="http://wordpress.org/export/1.2/"><channel><title>&x;</title><wp:wxr_version>1.2</wp:wxr_version></channel></rss>');
$hx = (new WxrParser($bad))->header();
check('external entities are not expanded', str_contains($hx['title'], 'root:'), false);
// WXR 1.1 namespaces
file_put_contents($bad, '<?xml version="1.0"?><rss xmlns:wp="http://wordpress.org/export/1.1/" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><wp:wxr_version>1.1</wp:wxr_version><item><title>Old</title><content:encoded><![CDATA[Hi]]></content:encoded><wp:post_id>5</wp:post_id><wp:post_type>post</wp:post_type><wp:status>publish</wp:status></item></channel></rss>');
$old = iterator_to_array((new WxrParser($bad))->items(), false);
check('WXR 1.1 files', [$old[0]['id'], $old[0]['content']], [5, 'Hi']);
@unlink($bad);

echo "\nConverting content\n";
check('block markup removed, HTML kept', WP::content("<!-- wp:paragraph -->\n<p>Hi</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:image {\"id\":10} -->\n<figure><img src=\"a.jpg\"/></figure>\n<!-- /wp:image -->"), "<p>Hi</p>\n\n<figure><img src=\"a.jpg\"/></figure>");
check('block markup can be kept', str_contains(WP::content('<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->', false), '<!-- wp:paragraph -->'), true);
check('classic text gets paragraphs and line breaks', WP::content("We are here.\n\nSecond para\nnext line."), "<p>We are here.</p>\n<p>Second para<br>\nnext line.</p>");
check('block elements are not wrapped', WP::paragraphs("<h2>Title</h2>\nText\n\n<ul><li>a</li></ul>"), "<h2>Title</h2>\n<p>Text</p>\n<ul>\n<li>a</li>\n</ul>");
check('lone shortcode not wrapped', WP::paragraphs("Intro\n\n[gallery ids=\"1,2\"]"), "<p>Intro</p>\n[gallery ids=\"1,2\"]");
check('<pre> kept as is', WP::paragraphs("<pre>a\n\nb</pre>"), "<pre>a\n\nb</pre>");

echo "\nMapping\n";
check('post → entry, page → page', [WP::suggestType('post', ['entry', 'page']), WP::suggestType('page', ['entry', 'page'])], ['entry', 'page']);
check('product only when the type exists', [WP::suggestType('product', ['entry', 'page']), WP::suggestType('product', ['entry', 'product'])], [null, 'product']);
check('post_tag → entry_tag', WP::suggestTaxonomy('post_tag', ['category', 'entry_tag']), 'entry_tag');
check('statuses', array_map([WP::class, 'status'], ['publish', 'draft', 'private', 'future', 'auto-draft', 'inherit']), ['publish', 'draft', 'private', 'future', null, null]);
check('comment statuses', array_map([WP::class, 'commentStatus'], ['1', '0', 'spam', 'trash', 'weird']), ['approved', 'pending', 'spam', 'trash', null]);
check('GMT date, local fallback, empty', [WP::date('2024-01-02 01:00:00', 'x'), WP::date('0000-00-00 00:00:00', '2024-01-02 09:00:00'), WP::date('', '')], ['2024-01-02 01:00:00', '2024-01-02 09:00:00', null]);
check('internal meta skipped', WP::meta([['key' => '_edit_lock', 'value' => '1'], ['key' => '_oembed_abc', 'value' => 'x'], ['key' => 'subtitle', 'value' => 'Hi'], ['key' => '_yoast_wpseo_title', 'value' => 'SEO']]), ['subtitle' => 'Hi', '_yoast_wpseo_title' => 'SEO']);
check('serialized arrays decoded', WP::meta([['key' => 'list', 'value' => 'a:2:{i:0;s:1:"a";i:1;s:1:"b";}']]), ['list' => ['a', 'b']]);
check('serialized objects never created', WP::unserialize('O:8:"stdClass":1:{s:1:"a";i:1;}'), 'O:8:"stdClass":1:{s:1:"a";i:1;}');
check('nested objects never created', WP::unserialize('a:1:{i:0;O:8:"stdClass":0:{}}'), 'a:1:{i:0;O:8:"stdClass":0:{}}');
$product = WP::productMeta(WP::meta([['key' => '_regular_price', 'value' => '450'], ['key' => '_sale_price', 'value' => '399'], ['key' => '_price', 'value' => '399'], ['key' => '_sku', 'value' => 'BSK-01'], ['key' => '_manage_stock', 'value' => 'yes'], ['key' => '_stock', 'value' => '12'], ['key' => 'total_sales', 'value' => '3']]));
check('WooCommerce product → Simple Shop fields', $product, ['_sale_price' => 399.0, '_price' => 450.0, '_sku' => 'BSK-01', '_manage_stock' => true, '_stock' => 12]);

echo "\nRewriting URLs\n";
$map = ['https://old.example.com/wp-content/uploads/2024/01/chocolate-hills.jpg' => '/storage/media/2024/01/chocolate-hills.jpg'];
check('original and resized images', WP::replaceUrls('<img src="https://old.example.com/wp-content/uploads/2024/01/chocolate-hills.jpg"><img src="http://old.example.com/wp-content/uploads/2024/01/chocolate-hills-300x200.jpg"><img src="//old.example.com/wp-content/uploads/2024/01/chocolate-hills-scaled.jpg">', $map),
    '<img src="/storage/media/2024/01/chocolate-hills.jpg"><img src="/storage/media/2024/01/chocolate-hills.jpg"><img src="/storage/media/2024/01/chocolate-hills.jpg">');
check('other files untouched', WP::replaceUrls('<img src="https://old.example.com/wp-content/uploads/2024/01/chocolate-hills-2.jpg">', $map), '<img src="https://old.example.com/wp-content/uploads/2024/01/chocolate-hills-2.jpg">');
check('page links rewritten (with or without slash)', WP::replaceLinks('<a href="https://old.example.com/about/">A</a> <a href=\'https://old.example.com/about\'>B</a> <a href="https://old.example.com/about/team/">C</a>', ['https://old.example.com/about/' => 'http://new.test/about', 'https://old.example.com/about/team/' => 'http://new.test/about/team']),
    '<a href="http://new.test/about">A</a> <a href=\'http://new.test/about\'>B</a> <a href="http://new.test/about/team">C</a>');
check('text mentioning the URL untouched', WP::replaceLinks('Visit https://old.example.com/about/ today', ['https://old.example.com/about/' => '/about']), 'Visit https://old.example.com/about/ today');

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
