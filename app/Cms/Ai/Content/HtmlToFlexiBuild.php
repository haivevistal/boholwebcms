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

/**
 * Turns the semantic HTML the AI writes for a page into a FlexiBuild element tree, so the page opens as
 * real, editable FlexiBuild elements (Section, Div, Columns, Heading, Text, Button, Image …) instead of one HTML block.
 *
 * The node shape follows FlexiBuild 2.0's tree as stored in `_flx_data`:
 *   { id, type, content: {…}, design: {}, advanced: { id, classes }, children: [] }
 * If FlexiBuild's real field names differ, change them here (or with the boholwebai:flexibuild:node modifier) —
 * nothing else in BoholwebAI depends on them.
 */
final class HtmlToFlexiBuild
{
    private const BLOCK_TEXT = ['p', 'ul', 'ol', 'blockquote', 'table', 'dl', 'pre', 'address'];
    private const CONTAINERS = ['section', 'div', 'article', 'header', 'footer', 'aside', 'main', 'nav', 'figure'];

    private int $seq = 0;

    /** @return list<array> */
    public function convert(string $html): array
    {
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $body = $doc->getElementsByTagName('body')->item(0);
        if (! $body) {
            return [];
        }

        $nodes = [];
        $loose = [];
        foreach ($this->children($body) as $child) {
            if ($child instanceof \DOMElement && $child->nodeName === 'section') {
                if ($loose) {
                    $nodes[] = $this->node('section', [], $this->convertChildren($loose));
                    $loose = [];
                }
                $nodes[] = $this->element($child, true);
            } else {
                $loose[] = $child;
            }
        }
        if ($loose) {
            $nodes[] = $this->node('section', [], $this->convertChildren($loose));
        }

        return array_values(array_filter($nodes));
    }

    /** @return list<\DOMNode> */
    private function children(\DOMNode $parent): array
    {
        $out = [];
        foreach ($parent->childNodes as $c) {
            if ($c instanceof \DOMText && trim($c->textContent) === '') {
                continue;
            }
            if ($c instanceof \DOMComment) {
                continue;
            }
            $out[] = $c;
        }

        return $out;
    }

    /** @param list<\DOMNode> $nodes */
    private function convertChildren(array $nodes): array
    {
        $out = [];
        $textBuffer = '';
        $flush = function () use (&$out, &$textBuffer) {
            if (trim(strip_tags($textBuffer)) !== '' || str_contains($textBuffer, '<img')) {
                $out[] = $this->node('text', ['text' => trim($textBuffer)]);
            }
            $textBuffer = '';
        };

        foreach ($nodes as $n) {
            if ($n instanceof \DOMText) {
                $t = trim($n->textContent);
                if (preg_match('/^\[[a-z][\w-]*[^\]]*\](?:.*\[\/[a-z][\w-]*\])?$/s', $t)) {
                    $flush();
                    $out[] = $this->node('shortcode', ['shortcode' => $t]);
                } else {
                    $textBuffer .= '<p>'.htmlspecialchars($t, ENT_QUOTES).'</p>';
                }
                continue;
            }
            if (! $n instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($n->nodeName);
            if (in_array($tag, self::BLOCK_TEXT, true) && ! $this->isButtonGroupParagraph($n)) {
                $inner = trim($n->textContent);
                if ($tag === 'p' && preg_match('/^\[[a-z][\w-]*[^\]]*\]/', $inner) && $n->childElementCount === 0) {
                    $flush();
                    $out[] = $this->node('shortcode', ['shortcode' => $inner]);
                    continue;
                }
                $textBuffer .= $this->outer($n);
                continue;
            }
            $flush();
            $el = $this->element($n, false);
            if ($el) {
                $out[] = $el;
            }
        }
        $flush();

        return $out;
    }

    private function element(\DOMElement $el, bool $topSection): ?array
    {
        $tag = strtolower($el->nodeName);
        $classes = trim($el->getAttribute('class'));

        $node = match (true) {
            $tag === 'section' => $this->node('section', [], $this->convertChildren($this->children($el))),
            (bool) preg_match('/^h[1-6]$/', $tag) => $this->node('heading', ['text' => $this->inner($el), 'tag' => $tag]),
            $tag === 'img' => $this->image($el),
            $tag === 'hr' => $this->node('divider', []),
            $tag === 'a' && $this->looksLikeButton($el) => $this->button($el),
            $tag === 'button' => $this->node('button', ['text' => trim($el->textContent), 'link' => ['url' => '#']]),
            $tag === 'p' && $this->isButtonGroupParagraph($el) => $this->buttonGroup($el),
            $tag === 'figure' && $el->getElementsByTagName('img')->length && ! $el->getElementsByTagName('figcaption')->length => $this->image($el->getElementsByTagName('img')->item(0)),
            in_array($tag, self::CONTAINERS, true) && $this->isColumns($el) => $this->columns($el),
            in_array($tag, self::CONTAINERS, true) => $this->node('div', ['tag' => in_array($tag, ['article', 'header', 'footer', 'aside', 'nav'], true) ? $tag : 'div'], $this->convertChildren($this->children($el))),
            $tag === 'a' => $this->node('text', ['text' => '<p>'.$this->outer($el).'</p>']),
            in_array($tag, ['span', 'strong', 'em', 'b', 'i', 'small'], true) => $this->node('text', ['text' => '<p>'.$this->outer($el).'</p>']),
            default => $this->node('code', ['code' => $this->outer($el)]), // forms, iframes, tables of data, anything unusual
        };

        if ($node && ($classes !== '' || $el->getAttribute('id') !== '')) {
            $node['advanced'] = array_filter(['id' => $el->getAttribute('id'), 'classes' => $classes]);
        }
        if ($node && $topSection) {
            $node['type'] = 'section';
        }

        return $node ? Hook::process('boholwebai:flexibuild:node', $node, $el) : null;
    }

    private function isColumns(\DOMElement $el): bool
    {
        $kids = array_filter($this->children($el), fn ($c) => $c instanceof \DOMElement);
        if (count($kids) < 2 || count($kids) > 6) {
            return false;
        }
        if (! preg_match('/\b(grid|columns?|cols|row|cards?|features?)\b/i', $el->getAttribute('class'))) {
            return false;
        }
        foreach ($kids as $k) {
            if (! in_array(strtolower($k->nodeName), ['div', 'article', 'section', 'figure', 'aside'], true)) {
                return false;
            }
        }

        return true;
    }

    private function columns(\DOMElement $el): array
    {
        $cols = [];
        foreach ($this->children($el) as $c) {
            if ($c instanceof \DOMElement) {
                $col = $this->node('column', [], $this->convertChildren($this->children($c)));
                if ($c->getAttribute('class') !== '') {
                    $col['advanced'] = ['classes' => $c->getAttribute('class')];
                }
                $cols[] = $col;
            }
        }

        return $this->node('columns', ['columns' => count($cols)], $cols);
    }

    private function image(?\DOMElement $img): ?array
    {
        if (! $img) {
            return null;
        }
        $src = $img->getAttribute('src') ?: $img->getAttribute('data-src');

        return $this->node('image', ['image' => ['url' => $src, 'alt' => $img->getAttribute('alt')]]);
    }

    private function looksLikeButton(\DOMElement $a): bool
    {
        return (bool) preg_match('/\b(btn|button|cta)\b/i', $a->getAttribute('class').' '.$a->getAttribute('role'));
    }

    private function button(\DOMElement $a): array
    {
        return $this->node('button', [
            'text' => trim(preg_replace('/\s+/', ' ', $a->textContent)),
            'link' => ['url' => $a->getAttribute('href') ?: '#'],
            'style' => preg_match('/\b(secondary|outline|ghost)\b/i', $a->getAttribute('class')) ? 'secondary' : 'primary',
        ]);
    }

    private function isButtonGroupParagraph(\DOMElement $el): bool
    {
        if (strtolower($el->nodeName) !== 'p' && strtolower($el->nodeName) !== 'div') {
            return false;
        }
        $kids = array_filter($this->children($el), fn ($c) => ! ($c instanceof \DOMText && trim($c->textContent) === ''));
        if (! $kids) {
            return false;
        }
        foreach ($kids as $k) {
            if (! $k instanceof \DOMElement || strtolower($k->nodeName) !== 'a' || ! $this->looksLikeButton($k)) {
                return false;
            }
        }

        return true;
    }

    private function buttonGroup(\DOMElement $el): array
    {
        $buttons = [];
        foreach ($this->children($el) as $k) {
            if ($k instanceof \DOMElement) {
                $buttons[] = $this->button($k);
            }
        }

        return count($buttons) === 1 ? $buttons[0] : $this->node('button-group', [], $buttons);
    }

    private function node(string $type, array $content, array $children = []): array
    {
        $node = ['id' => $this->id(), 'type' => $type, 'content' => $content, 'design' => new \stdClass()];
        if ($children || in_array($type, ['section', 'div', 'columns', 'column', 'button-group'], true)) {
            $node['children'] = $children;
        }

        return $node;
    }

    private function id(): string
    {
        return 'ai'.base_convert((string) (++$this->seq), 10, 36).substr(bin2hex(random_bytes(3)), 0, 5);
    }

    private function outer(\DOMNode $n): string
    {
        return (string) $n->ownerDocument->saveHTML($n);
    }

    private function inner(\DOMElement $el): string
    {
        $html = '';
        foreach ($el->childNodes as $c) {
            $html .= $el->ownerDocument->saveHTML($c);
        }

        return trim($html);
    }
}
