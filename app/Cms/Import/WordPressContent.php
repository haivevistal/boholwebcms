<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Import;

/**
 * Converts WordPress data to BoholwebCMS conventions. Plain PHP, no database.
 */
class WordPressContent
{
    /** Post types that are never content (WordPress internals). */
    public const INTERNAL_TYPES = [
        'attachment', 'nav_menu_item', 'revision', 'customize_changeset', 'oembed_cache', 'user_request',
        'wp_global_styles', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_font_family', 'wp_font_face',
        'custom_css', 'scheduled-action', 'shop_order', 'shop_order_refund', 'shop_order_placehold', 'shop_coupon',
        'product_variation', 'acf-field-group', 'acf-field', 'acf-post-type', 'acf-taxonomy', 'wpforms', 'wpcf7_contact_form',
        'elementor_library', 'et_pb_layout', 'fl-builder-template', 'br_template', 'breakdance_template', 'breakdance_header',
        'breakdance_footer', 'breakdance_block', 'breakdance_popup', 'wp_block',
    ];

    /** Taxonomies that are never imported as terms. */
    public const INTERNAL_TAXONOMIES = ['nav_menu', 'link_category', 'post_format', 'product_type', 'product_visibility', 'product_shipping_class', 'wp_theme', 'wp_template_part_area', 'wp_pattern_category'];

    /** Meta keys WordPress uses internally — not copied. */
    public const SKIP_META = [
        '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_page_template', '_wp_attached_file',
        '_wp_attachment_metadata', '_wp_attachment_image_alt', '_encloseme', '_pingme', '_wp_trash_meta_status',
        '_wp_trash_meta_time', '_wp_desired_post_slug', '_thumbnail_id', '_product_image_gallery', '_wp_attachment_backup_sizes',
        '_menu_item_type', '_menu_item_menu_item_parent', '_menu_item_object_id', '_menu_item_object', '_menu_item_target',
        '_menu_item_classes', '_menu_item_xfn', '_menu_item_url', '_elementor_css', '_elementor_page_assets', '_wp_suggested_privacy_policy_content',
    ];

    public const SKIP_META_PREFIXES = ['_oembed_', '_transient_', '_wp_trash_', '_elementor_controls_usage'];

    /** Default CMS entry type for a WordPress post type (null = ask/skip). */
    public static function suggestType(string $wpType, array $cmsTypes): ?string
    {
        $map = ['post' => 'entry', 'page' => 'page'];
        $target = $map[$wpType] ?? $wpType;

        return in_array($target, $cmsTypes, true) ? $target : null;
    }

    public static function suggestTaxonomy(string $wpTaxonomy, array $cmsTaxonomies): ?string
    {
        $map = ['post_tag' => 'entry_tag'];
        $target = $map[$wpTaxonomy] ?? $wpTaxonomy;

        return in_array($target, $cmsTaxonomies, true) ? $target : null;
    }

    /** WordPress post status → entry status (null = don't import). */
    public static function status(string $status): ?string
    {
        return match ($status) {
            'publish' => 'publish',
            'future' => 'future',
            'draft' => 'draft',
            'pending' => 'pending',
            'private' => 'private',
            'trash' => 'trash',
            default => null, // auto-draft, inherit, …
        };
    }

    /** WordPress comment_approved → comment status (null = don't import). */
    public static function commentStatus(string $approved): ?string
    {
        return match ($approved) {
            '1', 'approve', 'approved' => 'approved',
            '0', 'hold', 'pending' => 'pending',
            'spam' => 'spam',
            'trash', 'post-trashed' => 'trash',
            default => null,
        };
    }

    /** "2024-01-02 01:00:00" (GMT, falling back to local) → ISO string or null. */
    public static function date(string $gmt, string $local = ''): ?string
    {
        foreach ([$gmt, $local] as $value) {
            $value = trim($value);
            if ($value !== '' && ! str_starts_with($value, '0000-00-00') && preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $value)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Post content → editor HTML: block-editor comments removed (their HTML is
     * kept), classic-editor text (blank lines between paragraphs) gets <p> tags.
     */
    public static function content(string $html, bool $stripBlocks = true): string
    {
        $html = str_replace(["\r\n", "\r"], "\n", $html);
        $isBlocks = str_contains($html, '<!-- wp:');
        if ($stripBlocks && $isBlocks) {
            $html = preg_replace('/<!--\s*\/?wp:[^>]*?-->\n?/', '', $html);
        }
        if (! $isBlocks) {
            $html = static::paragraphs($html);
        }

        return trim((string) $html);
    }

    /** Plain text with blank lines between paragraphs → <p> paragraphs and <br> line breaks; block elements, <pre> and lone shortcodes are left as they are. */
    public static function paragraphs(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        $blocks = 'table|thead|tfoot|caption|col|colgroup|tbody|tr|td|th|div|dl|dd|dt|ul|ol|li|pre|form|map|area|blockquote|address|math|style|p|h[1-6]|hr|fieldset|legend|section|article|aside|hgroup|header|footer|nav|figure|figcaption|details|menu|summary|iframe|script|video|audio';

        // Keep <pre> blocks untouched.
        $pre = [];
        $text = preg_replace_callback('#<pre[^>]*>.*?</pre>#is', function ($m) use (&$pre) {
            $key = '<pre-'.count($pre).'>';
            $pre[$key] = $m[0];

            return "\n\n".$key."\n\n";
        }, $text);

        // Line breaks around block elements become paragraph breaks.
        $text = preg_replace('#(<(?:'.$blocks.')[\s/>])#i', "\n\n$1", $text);
        $text = preg_replace('#(</(?:'.$blocks.')>)#i', "$1\n\n", $text);
        $text = preg_replace("/\n\n+/", "\n\n", $text);

        $out = '';
        foreach (preg_split('/\n\s*\n/', $text) as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '') {
                continue;
            }
            if (isset($pre[$chunk]) || preg_match('#^</?(?:'.$blocks.')[\s/>]#i', $chunk) || preg_match('#^\[[a-z_\-]+[^\]]*\]$#i', $chunk)) {
                $out .= $chunk."\n"; // block element or a lone shortcode
            } else {
                $out .= '<p>'.preg_replace('#(?<!<br />|<br>)\s*\n#', "<br>\n", $chunk)."</p>\n";
            }
        }

        return trim(strtr($out, $pre));
    }

    /**
     * Post meta worth keeping, as key => value (duplicate keys keep the last).
     *
     * @param  array<int, array{key:string, value:string}>  $meta
     */
    public static function meta(array $meta): array
    {
        $out = [];
        foreach ($meta as $m) {
            $key = (string) ($m['key'] ?? '');
            if ($key === '' || in_array($key, self::SKIP_META, true)) {
                continue;
            }
            foreach (self::SKIP_META_PREFIXES as $prefix) {
                if (str_starts_with($key, $prefix)) {
                    continue 2;
                }
            }
            $out[$key] = static::unserialize((string) ($m['value'] ?? ''));
        }

        return $out;
    }

    /** First value of a meta key in the raw list. */
    public static function metaValue(array $meta, string $key): ?string
    {
        foreach ($meta as $m) {
            if (($m['key'] ?? null) === $key) {
                return (string) $m['value'];
            }
        }

        return null;
    }

    /**
     * WooCommerce product meta → shop product meta (_price is the regular price,
     * _sale_price, _sku, _manage_stock, _stock).
     */
    public static function productMeta(array $meta): array
    {
        $regular = $meta['_regular_price'] ?? null;
        if ($regular !== null && $regular !== '') {
            $meta['_price'] = $regular;
        }
        unset($meta['_regular_price']);
        if (isset($meta['_manage_stock'])) {
            $meta['_manage_stock'] = in_array(strtolower((string) $meta['_manage_stock']), ['yes', '1', 'true'], true);
        }
        if (isset($meta['_stock']) && $meta['_stock'] !== '') {
            $meta['_stock'] = (int) $meta['_stock'];
        }
        foreach (['_price', '_sale_price'] as $key) {
            if (isset($meta[$key]) && $meta[$key] !== '' && is_numeric($meta[$key])) {
                $meta[$key] = (float) $meta[$key];
            }
        }
        // Analytics/internal WooCommerce values that mean nothing here.
        foreach (['total_sales', '_wc_average_rating', '_wc_rating_count', '_wc_review_count', '_product_version', '_product_attributes', '_downloadable_files', '_children', '_crosssell_ids', '_upsell_ids'] as $key) {
            unset($meta[$key]);
        }

        return $meta;
    }

    /**
     * WordPress stores arrays as PHP-serialized strings. Only plain data is
     * accepted (no objects), so nothing in the file can create PHP objects.
     */
    public static function unserialize(string $value): mixed
    {
        if (! preg_match('/^(a|s|i|d|b):[0-9:]/', $value) && $value !== 'N;') {
            return $value;
        }
        $data = @unserialize($value, ['allowed_classes' => false]);

        return ($data === false && $value !== 'b:0;') || static::hasObject($data) ? $value : $data;
    }

    protected static function hasObject(mixed $data): bool
    {
        if (is_object($data)) {
            return true;
        }
        if (is_array($data)) {
            foreach ($data as $v) {
                if (static::hasObject($v)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Replace old upload URLs (including WordPress' resized "-300x200" copies)
     * with the new media URLs.
     *
     * @param  array<string, string>  $map  old original URL => new URL
     */
    public static function replaceUrls(string $html, array $map): string
    {
        if ($html === '' || ! $map) {
            return $html;
        }
        // Longest first, so /a/b-1.jpg is replaced before /a/b.jpg.
        uksort($map, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($map as $old => $new) {
            $path = (string) parse_url($old, PHP_URL_PATH);
            $host = (string) parse_url($old, PHP_URL_HOST);
            $ext = pathinfo($path, PATHINFO_EXTENSION);
            if ($host === '' || $ext === '') {
                $html = str_replace($old, $new, $html);

                continue;
            }
            $stem = substr($path, 0, -strlen($ext) - 1);
            // http://, https:// or protocol-relative; original, "-300x200" sizes and "-scaled".
            $pattern = '#(?:https?:)?//'.preg_quote($host.$stem, '#').'(?:-\d+x\d+|-scaled)?\.'.preg_quote($ext, '#').'#i';
            $html = (string) preg_replace($pattern, $new, $html);
        }

        return $html;
    }

    /** Replace links to old pages with their new addresses (longest first). */
    public static function replaceLinks(string $html, array $map): string
    {
        if ($html === '' || ! $map) {
            return $html;
        }
        $pairs = [];
        foreach ($map as $old => $new) {
            $old = rtrim((string) $old, '/');
            if ($old === '' || $old === $new) {
                continue;
            }
            // Only inside attribute values: href="old" or href="old/".
            foreach (['"', "'"] as $q) {
                $pairs[$q.$old.'/'.$q] = $q.$new.$q;
                $pairs[$q.$old.$q] = $q.$new.$q;
            }
        }

        return strtr($html, $pairs);
    }
}
