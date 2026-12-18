<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Content;

use App\Sdk\Hook;
use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * HTML and CSS → a FlexiBuild design: real elements the owner can edit in FlexiBuild (sections, boxes, headings, text,
 * buttons, images, shortcodes), plus the same markup FlexiBuild's editor saves for them. Anything without a matching
 * element (forms, tables with markup, SVG, embeds) becomes a Code element, so nothing is lost.
 *
 * 2.24.0: uses FlexiBuild's real field names (text → content.html, shortcode → content.code, images → content.src,
 * classes and ids → advanced.cssClasses / advanced.cssId, buttons as separate Button elements). Before, FlexiBuild
 * drew such pages with empty text, buttons and shortcodes once it re-rendered them. Shared with the Boholweb MCP
 * extension, so pages built by the BoholwebAI chat and by a connected Claude come out the same.
 *
 * Modifier: boholwebai:flexibuild:node ($node) — change any element as it is made.
 */
final class HtmlToFlexiBuild
{
    private const BOXES = ['div', 'section', 'article', 'aside', 'header', 'footer', 'nav', 'figure', 'main'];
    private const TEXT = ['p', 'ul', 'ol', 'blockquote', 'dl', 'pre', 'address'];
    private const INLINE = ['a', 'span', 'strong', 'em', 'b', 'i', 'u', 's', 'small', 'code', 'br', 'sub', 'sup', 'mark', 'abbr', 'time', 'cite', 'q'];

    private array $counts = [];

    /** The element tree only (kept for 2.x callers). @return list<array> */
    public function convert(string $html): array
    {
        return $this->build($html, '')['data'];
    }

    public static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @return array{data: array, html: string, css: string, counts: array} */
    public function build(string $html, string $css): array
    {
        // <style> blocks belong with the CSS.
        $html = preg_replace_callback('#<style\b[^>]*>(.*?)</style>#is', function ($m) use (&$css) {
            $css .= "\n".$m[1];

            return '';
        }, $html) ?? $html;
        $css = trim(str_ireplace('</style', '', $css));
        $doc = new DOMDocument;
        $old = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($old);
        $body = $doc->getElementsByTagName('body')->item(0);

        $data = $loose = [];
        $flush = function () use (&$data, &$loose) {
            if ($loose && ($kids = $this->children($loose))) {
                $data[] = $this->node('section', ['tag' => 'section', 'width' => 'boxed'], [], $kids);
            }
            $loose = [];
        };
        foreach ($body ? iterator_to_array($body->childNodes) : [] as $n) {
            if ($n instanceof DOMElement && in_array($n->nodeName, ['section', 'header', 'footer', 'main', 'article'], true)) {
                $flush();
                $width = $n->getAttribute('data-width');
                $data[] = $this->node('section', ['tag' => $n->nodeName, 'width' => in_array($width, ['boxed', 'wide', 'full'], true) ? $width : 'boxed'], $this->advanced($n), $this->children(iterator_to_array($n->childNodes)));
            } elseif (! $n instanceof DOMComment) {
                $loose[] = $n;
            }
        }
        $flush();
        // The page's CSS lives in the first element, where FlexiBuild keeps it when the owner edits and saves.
        if ($data && $css !== '') {
            $data[0]['advanced']['customCss'] = $css;
        }
        $out = '';
        foreach ($data as $n) {
            $out .= $this->render($n);
        }

        return ['data' => $data, 'html' => $out, 'css' => '/*flx:2*/'.$css, 'counts' => $this->counts];
    }

    /** @param list<DOMNode> $nodes */
    private function children(array $nodes): array
    {
        $out = [];
        $text = '';
        $inline = '';
        $closeInline = function () use (&$text, &$inline) {
            if (trim(strip_tags($inline, '<img>')) !== '') {
                $text .= '<p>'.trim($inline).'</p>';
            }
            $inline = '';
        };
        $flush = function () use (&$out, &$text, $closeInline) {
            $closeInline();
            if ($text !== '') {
                $out[] = $this->node('text', ['html' => $text]);
            }
            $text = '';
        };
        foreach ($nodes as $n) {
            if ($n instanceof DOMComment) {
                continue;
            }
            if ($n instanceof DOMText) {
                if (preg_match('/^\s*(\[[a-z][\w-]*(?:\s[^\]]*)?\](?:.*\[\/[a-z][\w-]*\])?)\s*$/s', $n->data, $m)) {
                    $flush();
                    $out[] = $this->node('shortcode', ['code' => $m[1]]);
                } else {
                    $inline .= self::esc($n->data);
                }
                continue;
            }
            if (! $n instanceof DOMElement || in_array($n->nodeName, ['script', 'template', 'noscript', 'link', 'meta'], true)) {
                continue;
            }
            $tag = $n->nodeName;
            if (in_array($tag, self::TEXT, true)) {
                if (preg_match('/^\s*(\[[a-z][\w-]*(?:\s[^\]]*)?\])\s*$/s', $n->textContent, $m) && $n->childElementCount === 0) {
                    $flush();
                    $out[] = $this->node('shortcode', ['code' => $m[1]]);
                    continue;
                }
                if ($tag === 'p' && ($buttons = $this->onlyButtons($n))) {
                    $flush();
                    array_push($out, ...array_map(fn ($b) => $this->button($b), $buttons));
                    continue;
                }
                $closeInline();
                $text .= $this->outer($n);
                continue;
            }
            if (in_array($tag, self::INLINE, true) && ! ($tag === 'a' && ($this->isButton($n) || $this->hasBlocks($n)))) {
                $inline .= $this->outer($n);
                continue;
            }
            $flush();
            $out[] = match (true) {
                (bool) preg_match('/^h[1-6]$/', $tag) => $this->node('heading', ['text' => $this->inner($n), 'tag' => $tag], $this->advanced($n)),
                $tag === 'a' && $this->isButton($n) && ! $this->hasBlocks($n) => $this->button($n),
                $tag === 'a' => $this->node('div', ['tag' => 'div', 'link' => ['url' => $n->getAttribute('href') ?: '#'] + ($n->getAttribute('target') === '_blank' ? ['newTab' => true] : [])], $this->advanced($n), $this->children(iterator_to_array($n->childNodes))),
                $tag === 'img' => $this->image($n, '', $n),
                $tag === 'figure' && ($img = $this->soleImage($n)) !== null => $this->image($img, trim((string) $n->getElementsByTagName('figcaption')->item(0)?->textContent), $n),
                in_array($tag, self::BOXES, true) => $this->node('div', ['tag' => $tag === 'main' ? 'div' : $tag], $this->advanced($n), $this->children(iterator_to_array($n->childNodes))),
                default => $this->node('code', ['code' => $this->outer($n)]),
            };
        }
        $flush();

        return $out;
    }

    private function node(string $type, array $content, array $advanced = [], ?array $children = null): array
    {
        $this->counts[$type] = ($this->counts[$type] ?? 0) + 1;
        $n = ['id' => 'm'.substr(bin2hex(random_bytes(5)), 0, 8), 'type' => $type, 'content' => $content, 'style' => [], 'advanced' => $advanced];
        if ($children !== null) {
            $n['children'] = $children;
        }

        return (array) Hook::process('boholwebai:flexibuild:node', $n);
    }

    private function advanced(DOMElement $el): array
    {
        $a = [];
        if (($c = trim(preg_replace('/[^\w\- ]+/', ' ', $el->getAttribute('class')) ?? '')) !== '') {
            $a['cssClasses'] = preg_replace('/\s+/', ' ', $c);
        }
        if (preg_match('/^[A-Za-z][\w-]*$/', $id = $el->getAttribute('id'))) {
            $a['cssId'] = $id;
        }
        $extra = [];
        foreach ($el->attributes as $attr) {
            if (preg_match('/^(aria-[a-z]+|role|lang|style|data-[a-z-]+)$/', $attr->name) && $attr->name !== 'data-width') {
                $extra[] = ['name' => $attr->name, 'value' => $attr->value];
            }
        }
        if ($extra) {
            $a['attributes'] = $extra;
        }

        return $a;
    }

    private function isButton(DOMElement $a): bool
    {
        return (bool) preg_match('/(^|[\s_-])(btn|button|cta)([\s_-]|$)/i', $a->getAttribute('class'));
    }

    private function hasBlocks(DOMElement $el): bool
    {
        foreach ($el->getElementsByTagName('*') as $c) {
            if (! in_array($c->nodeName, self::INLINE, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<DOMElement> the links of a paragraph that holds nothing but button links */
    private function onlyButtons(DOMElement $p): array
    {
        $found = [];
        foreach ($p->childNodes as $c) {
            if ($c instanceof DOMElement && $c->nodeName === 'a' && $this->isButton($c)) {
                $found[] = $c;
            } elseif (! ($c instanceof DOMText && trim($c->data) === '')) {
                return [];
            }
        }

        return $found;
    }

    private function button(DOMElement $a): array
    {
        $class = $a->getAttribute('class');
        $variant = preg_match('/outline|ghost/i', $class) ? 'outline' : (preg_match('/secondary/i', $class) ? 'secondary' : 'primary');
        $link = ['url' => $a->getAttribute('href') ?: '#'];
        if ($a->getAttribute('target') === '_blank') {
            $link['newTab'] = true;
        }

        return $this->node('button', ['text' => $this->inner($a), 'variant' => $variant, 'size' => 'md', 'action' => 'link', 'link' => $link, 'iconPosition' => 'after'], $this->advanced($a));
    }

    private function soleImage(DOMElement $figure): ?DOMElement
    {
        $imgs = $figure->getElementsByTagName('img');
        foreach ($figure->childNodes as $c) {
            if ($c instanceof DOMElement && ! in_array($c->nodeName, ['img', 'figcaption'], true)) {
                return null;
            }
        }

        return $imgs->length === 1 ? $imgs->item(0) : null;
    }

    private function image(DOMElement $img, string $caption, DOMElement $holder): array
    {
        return $this->node('image', array_filter(['src' => $img->getAttribute('src'), 'alt' => $img->getAttribute('alt'), 'caption' => $caption], fn ($v) => $v !== '') + ['alt' => '', 'lazy' => true], $this->advanced($holder));
    }

    private function outer(DOMNode $n): string
    {
        return (string) $n->ownerDocument->saveHTML($n);
    }

    private function inner(DOMElement $el): string
    {
        $s = '';
        foreach ($el->childNodes as $c) {
            $s .= $el->ownerDocument->saveHTML($c);
        }

        return trim($s);
    }

    /* The markup FlexiBuild's editor saves for these elements (editor-src/src/render.js, elements/*.js). */

    private function render(array $n): string
    {
        $c = $n['content'];
        $kids = implode('', array_map(fn ($k) => $this->render($k), $n['children'] ?? []));

        return match ($n['type']) {
            'section' => $this->root($n, $c['tag'], 'flx-section--'.$c['width'], '<div class="flx-section__inner">'.$kids.'</div>'),
            'div' => isset($c['link']) ? $this->root($n, 'a', 'flx-div--link', $kids, $this->href($c['link'])) : $this->root($n, $c['tag'], '', $kids),
            'heading' => $this->root($n, $c['tag'], '', '<span>'.$c['text'].'</span>'),
            'text' => $this->root($n, 'div', '', '<div class="flx-text__inner">'.$c['html'].'</div>'),
            'button' => $this->root($n, 'div', '', '<a class="flx-button__btn flx-btn flx-btn--'.$c['variant'].' flx-btn--md"'.$this->href($c['link']).'><span class="flx-button__text">'.$c['text'].'</span></a>'),
            'image' => ($c['src'] ?? '') === '' ? '' : $this->root($n, 'figure', '', '<img class="flx-image__img" src="'.$this->url($c['src']).'" alt="'.self::esc($c['alt']).'" loading="lazy" decoding="async">'.(isset($c['caption']) ? '<figcaption class="flx-image__caption">'.self::esc($c['caption']).'</figcaption>' : '')),
            'shortcode' => $this->root($n, 'div', '', '<!--flx:dyn:'.$n['id'].':'.base64_encode((string) json_encode(['kind' => 'shortcode', 'code' => $c['code']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)).'--><!--/flx:dyn:'.$n['id'].'-->'),
            'code' => $this->root($n, 'div', '', $c['code']),
            default => '', // an element type changed by the modifier: FlexiBuild draws it when the page is opened
        };
    }

    private function root(array $n, string $tag, string $extra, string $inner, string $attrs = ''): string
    {
        $a = $n['advanced'];
        $class = implode(' ', array_filter(['flx-el', 'flx-'.$n['type'], 'flx-n-'.$n['id'], $extra, $a['cssClasses'] ?? '']));
        $s = isset($a['cssId']) ? ' id="'.self::esc($a['cssId']).'"' : '';
        foreach ($a['attributes'] ?? [] as $at) {
            $s .= ' '.$at['name'].'="'.self::esc($at['value']).'"';
        }

        return '<'.$tag.' class="'.self::esc($class).'"'.$s.($attrs !== '' ? ' '.trim($attrs) : '').'>'.$inner.'</'.$tag.'>';
    }

    private function href(array $link): string
    {
        return ' href="'.$this->url($link['url']).'"'.(! empty($link['newTab']) ? ' target="_blank" rel="noopener"' : '');
    }

    private function url(string $u): string
    {
        $u = trim($u);

        return preg_match('/^\s*(javascript|vbscript|data):/i', $u) && ! preg_match('/^data:image\//i', $u) ? '#' : self::esc($u);
    }
}
