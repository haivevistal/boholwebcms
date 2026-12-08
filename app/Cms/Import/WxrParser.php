<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Import;

use DOMDocument;
use RuntimeException;
use SimpleXMLElement;
use XMLReader;

/**
 * Streaming reader for WordPress eXtended RSS (WXR) export files — the .xml
 * file from WordPress' Tools → Export (WXR 1.0 – 1.2).
 *
 * Plain PHP (no framework) so it can be tested on its own. It reads the file
 * item by item, so large exports don't need much memory:
 *
 *   $wxr = new WxrParser($file);
 *   $wxr->header();               // site, authors, categories, tags, terms
 *   foreach ($wxr->items() as $item) { … }   // posts, pages, products, attachments, menu items …
 */
class WxrParser
{
    public const WP_NS = [
        'http://wordpress.org/export/1.2/',
        'http://wordpress.org/export/1.1/',
        'http://wordpress.org/export/1.0/',
    ];

    public const CONTENT_NS = 'http://purl.org/rss/1.0/modules/content/';

    public const EXCERPT_NS = [
        'http://wordpress.org/export/1.2/excerpt/',
        'http://wordpress.org/export/1.1/excerpt/',
        'http://wordpress.org/export/1.0/excerpt/',
    ];

    public const DC_NS = 'http://purl.org/dc/elements/1.1/';

    protected ?string $wp = null;

    protected ?string $excerpt = null;

    public function __construct(protected string $file)
    {
        if (! is_file($file) || ! is_readable($file)) {
            throw new RuntimeException('The export file could not be read.');
        }
    }

    /**
     * Everything outside the <item>s: site details, authors and terms.
     *
     * @return array{version:string, title:string, link:string, base_url:string, base_blog_url:string, language:string,
     *               authors:array, categories:array, tags:array, terms:array}
     */
    public function header(): array
    {
        $out = ['version' => '', 'title' => '', 'link' => '', 'base_url' => '', 'base_blog_url' => '', 'language' => '', 'authors' => [], 'categories' => [], 'tags' => [], 'terms' => []];
        $reader = $this->open();
        $sawRss = false;

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($reader->localName === 'rss') {
                $sawRss = true;
                $this->detectNamespaces($reader);

                continue;
            }
            if ($reader->localName === 'item') {
                break; // header is done; items follow
            }
            if ($reader->depth !== 2) {
                continue; // only direct children of <channel>
            }

            $ns = $reader->namespaceURI;
            $name = $reader->localName;
            if ($ns === '' && in_array($name, ['title', 'link', 'language'], true)) {
                $out[$name] = trim($reader->readString());

                continue;
            }
            if (! $this->isWp($ns)) {
                continue;
            }
            $node = $this->expand($reader);
            $wp = $node->children($ns);
            switch ($name) {
                case 'wxr_version':
                    $out['version'] = trim((string) $node);
                    break;
                case 'base_site_url':
                    $out['base_url'] = trim((string) $node);
                    break;
                case 'base_blog_url':
                    $out['base_blog_url'] = trim((string) $node);
                    break;
                case 'author':
                    $login = trim((string) $wp->author_login);
                    if ($login !== '') {
                        $out['authors'][$login] = [
                            'id' => (int) $wp->author_id,
                            'login' => $login,
                            'email' => trim((string) $wp->author_email),
                            'display_name' => trim((string) $wp->author_display_name) ?: $login,
                            'first_name' => trim((string) $wp->author_first_name),
                            'last_name' => trim((string) $wp->author_last_name),
                        ];
                    }
                    break;
                case 'category':
                    $out['categories'][] = [
                        'id' => (int) $wp->term_id, 'taxonomy' => 'category',
                        'slug' => trim((string) $wp->category_nicename), 'name' => trim((string) $wp->cat_name),
                        'parent' => trim((string) $wp->category_parent), 'description' => trim((string) $wp->category_description),
                    ];
                    break;
                case 'tag':
                    $out['tags'][] = [
                        'id' => (int) $wp->term_id, 'taxonomy' => 'post_tag',
                        'slug' => trim((string) $wp->tag_slug), 'name' => trim((string) $wp->tag_name),
                        'parent' => '', 'description' => trim((string) $wp->tag_description),
                    ];
                    break;
                case 'term':
                    $out['terms'][] = [
                        'id' => (int) $wp->term_id, 'taxonomy' => trim((string) $wp->term_taxonomy),
                        'slug' => trim((string) $wp->term_slug), 'name' => trim((string) $wp->term_name),
                        'parent' => trim((string) $wp->term_parent), 'description' => trim((string) $wp->term_description),
                    ];
                    break;
            }
        }
        $reader->close();

        if (! $sawRss || ! $this->wp) {
            throw new RuntimeException('This is not a WordPress export (WXR) file. In WordPress, use Tools → Export → “All content”.');
        }
        $out['base_blog_url'] = $out['base_blog_url'] ?: $out['link'];
        $out['base_url'] = $out['base_url'] ?: $out['base_blog_url'];

        return $out;
    }

    /**
     * Every <item> as an array.
     *
     * @return \Generator<int, array>
     */
    public function items(): \Generator
    {
        $reader = $this->open();
        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($reader->localName === 'rss') {
                $this->detectNamespaces($reader);

                continue;
            }
            if ($reader->localName !== 'item' || $reader->namespaceURI !== '') {
                continue;
            }
            yield $this->item($this->expand($reader));
            $reader->next(); // skip the item's children
        }
        $reader->close();
    }

    /** Count items by post type (for the import summary). */
    public function counts(): array
    {
        $counts = [];
        foreach ($this->items() as $item) {
            $counts[$item['post_type']] = ($counts[$item['post_type']] ?? 0) + 1;
        }

        return $counts;
    }

    /* ------------------------------------------------------------ helpers */

    protected function item(SimpleXMLElement $node): array
    {
        $wp = $node->children($this->wp);
        $content = $node->children(self::CONTENT_NS);
        $excerpt = $this->excerpt ? $node->children($this->excerpt) : null;
        $dc = $node->children(self::DC_NS);

        $item = [
            'id' => (int) $wp->post_id,
            'title' => (string) $node->title,
            'link' => trim((string) $node->link),
            'guid' => trim((string) $node->guid),
            'creator' => trim((string) $dc->creator),
            'content' => (string) $content->encoded,
            'excerpt' => $excerpt ? (string) $excerpt->encoded : '',
            'date' => trim((string) $wp->post_date),
            'date_gmt' => trim((string) $wp->post_date_gmt),
            'comment_status' => trim((string) $wp->comment_status) ?: 'closed',
            'slug' => trim((string) $wp->post_name),
            'status' => trim((string) $wp->status) ?: 'draft',
            'parent' => (int) $wp->post_parent,
            'menu_order' => (int) $wp->menu_order,
            'post_type' => trim((string) $wp->post_type) ?: 'post',
            'password' => (string) $wp->post_password,
            'sticky' => (int) $wp->is_sticky === 1,
            'attachment_url' => trim((string) $wp->attachment_url),
            'terms' => [],
            'meta' => [],
            'comments' => [],
        ];

        foreach ($node->category as $cat) {
            $domain = (string) $cat['domain'];
            $nicename = (string) $cat['nicename'];
            if ($domain === '' || $nicename === '') {
                continue; // RSS-only <category> without a taxonomy
            }
            $item['terms'][] = ['taxonomy' => $domain, 'slug' => $nicename, 'name' => trim((string) $cat)];
        }

        foreach ($wp->postmeta as $meta) {
            $m = $meta->children($this->wp);
            $item['meta'][] = ['key' => (string) $m->meta_key, 'value' => (string) $m->meta_value];
        }

        foreach ($wp->comment as $comment) {
            $c = $comment->children($this->wp);
            $meta = [];
            foreach ($c->commentmeta as $cm) {
                $x = $cm->children($this->wp);
                $meta[(string) $x->meta_key] = (string) $x->meta_value;
            }
            $item['comments'][] = [
                'id' => (int) $c->comment_id,
                'author' => (string) $c->comment_author,
                'author_email' => (string) $c->comment_author_email,
                'author_url' => (string) $c->comment_author_url,
                'author_ip' => (string) $c->comment_author_IP,
                'date' => (string) $c->comment_date,
                'date_gmt' => (string) $c->comment_date_gmt,
                'content' => (string) $c->comment_content,
                'approved' => (string) $c->comment_approved,
                'type' => (string) $c->comment_type,
                'parent' => (int) $c->comment_parent,
                'user_id' => (int) $c->comment_user_id,
                'meta' => $meta,
            ];
        }

        return $item;
    }

    protected function open(): XMLReader
    {
        $reader = new XMLReader;
        // LIBXML_NONET: never fetch anything from the network while parsing.
        if (! $reader->open($this->file, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            throw new RuntimeException('The export file could not be opened.');
        }

        return $reader;
    }

    protected function expand(XMLReader $reader): SimpleXMLElement
    {
        $node = @$reader->expand();
        if (! $node) {
            throw new RuntimeException('The export file is damaged (invalid XML near “'.$reader->localName.'”).');
        }
        $doc = new DOMDocument;

        return simplexml_import_dom($doc->importNode($node, true));
    }

    protected function detectNamespaces(XMLReader $reader): void
    {
        if ($reader->moveToFirstAttribute()) {
            do {
                if ($reader->prefix === 'xmlns' || $reader->name === 'xmlns') {
                    if (in_array($reader->value, self::WP_NS, true)) {
                        $this->wp = $reader->value;
                    }
                    if (in_array($reader->value, self::EXCERPT_NS, true)) {
                        $this->excerpt = $reader->value;
                    }
                }
            } while ($reader->moveToNextAttribute());
            $reader->moveToElement();
        }
    }

    protected function isWp(string $ns): bool
    {
        return $ns !== '' && $ns === $this->wp;
    }
}
