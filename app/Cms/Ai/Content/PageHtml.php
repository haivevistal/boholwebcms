<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Content;

/**
 * Cleans the HTML the AI writes for page content: no scripts, event handlers, javascript: URLs, styles blocks or
 * frames other than YouTube/Vimeo embeds. Classes, ids, data-* and aria-* stay so the template's CSS applies.
 */
final class PageHtml
{
    private const DROP_TAGS = ['script', 'style', 'object', 'embed', 'applet', 'base', 'meta', 'link', 'frame', 'frameset', 'noscript', 'template'];
    private const FRAME_HOSTS = '#^https://(www\.)?(youtube(-nocookie)?\.com/embed/|player\.vimeo\.com/video/|www\.google\.com/maps/embed)#i';

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="bwai-root">'.$html.'</div>', LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $xp = new \DOMXPath($doc);

        foreach (self::DROP_TAGS as $tag) {
            foreach (iterator_to_array($doc->getElementsByTagName($tag)) as $el) {
                $el->parentNode?->removeChild($el);
            }
        }
        foreach (iterator_to_array($doc->getElementsByTagName('iframe')) as $el) {
            if (! preg_match(self::FRAME_HOSTS, $el->getAttribute('src'))) {
                $el->parentNode?->removeChild($el);
            }
        }
        foreach (iterator_to_array($xp->query('//comment()')) as $c) {
            $c->parentNode?->removeChild($c);
        }
        foreach (iterator_to_array($xp->query('//*')) as $el) {
            /** @var \DOMElement $el */
            foreach (iterator_to_array($el->attributes) as $attr) {
                $name = strtolower($attr->name);
                $value = trim($attr->value);
                if (str_starts_with($name, 'on') || $name === 'srcdoc' || $name === 'formaction') {
                    $el->removeAttribute($attr->name);
                } elseif (in_array($name, ['href', 'src', 'action', 'poster', 'xlink:href', 'data'], true)
                    && preg_match('#^\s*(javascript|vbscript|data:(?!image/(png|jpe?g|gif|webp|svg\+xml);))#i', $value)) {
                    $el->removeAttribute($attr->name);
                } elseif ($name === 'style' && preg_match('/expression\s*\(|javascript:|url\s*\(\s*[\'"]?\s*javascript/i', $value)) {
                    $el->removeAttribute('style');
                }
            }
            if ($el->nodeName === 'a' && $el->getAttribute('target') === '_blank') {
                $el->setAttribute('rel', trim($el->getAttribute('rel').' noopener'));
            }
        }

        $root = $doc->getElementById('bwai-root') ?? $xp->query('//div[@id="bwai-root"]')->item(0);
        $out = '';
        foreach ($root?->childNodes ?? [] as $c) {
            $out .= $doc->saveHTML($c);
        }

        return trim($out);
    }

    /** Plain-text excerpt. */
    public static function excerpt(string $html, int $words = 30): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('#<(h[1-6]|nav|button)[^>]*>.*?</\1>#is', ' ', $html)))));
        $parts = preg_split('/\s+/u', $text);

        return implode(' ', array_slice($parts, 0, $words)).(count($parts) > $words ? '…' : '');
    }
}
