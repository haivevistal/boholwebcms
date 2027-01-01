<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

/** Turns a page into what matters about it: title, headings, text, page data. Understands Inertia pages. */
final class PageReader
{
    public static function read(string $html, bool $withHtml, string $find): array
    {
        $out = [];
        $body = $html;
        // BoholwebCMS 2.24.2+ writes data-page in single quotes (no &quot; escaping); older cores use double quotes.
        if (preg_match('/data-page=(?:"([^"]+)"|\'([^\']+)\')/', $html, $m) && is_array($page = json_decode(html_entity_decode(($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? ''), ENT_QUOTES | ENT_HTML5), true))) {
            $out['component'] = (string) ($page['component'] ?? '');
            $props = (array) ($page['props'] ?? []);
            foreach ((array) ($props['flash'] ?? []) as $k => $v) {
                is_string($v) && $v !== '' && $out['messages'][$k] = $v;
            }
            // Screens that an extension draws itself, and public pages with server-made content.
            $ext = (array) ($props['page'] ?? []);
            $bits = [];
            isset($ext['title']) && is_string($ext['title']) && $out['screen_title'] = $ext['title'];
            array_walk_recursive($props, function ($v, $k) use (&$bits) {
                if (is_string($v) && strlen($v) > 2 && str_contains($v, '<') && ! str_contains($v, '<svg')) {
                    $bits[] = $v;
                }
            });
            $body = implode("\n", array_unique($bits)) ?: $html;
            if ($withHtml) {
                unset($props['menu'], $props['adminMenu'], $props['translations'], $props['i18n'], $props['cms'], $props['auth']);
                $out['data'] = mb_substr(Redact::text((string) json_encode($props, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), 0, 20000);
            }
        }
        $doc = new \DOMDocument;
        $old = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.($html !== '' ? $html : '<p></p>'), LIBXML_NONET);
        $title = trim((string) $doc->getElementsByTagName('title')->item(0)?->textContent);
        $title !== '' && $out = ['title' => $title] + $out;
        $part = new \DOMDocument;
        $part->loadHTML('<?xml encoding="UTF-8"><body>'.($body !== '' ? $body : '<p></p>').'</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($old);
        $x = new \DOMXPath($part);
        foreach (iterator_to_array($x->query('//script|//style|//noscript|//template')) as $n) {
            $n->parentNode?->removeChild($n);
        }
        foreach ($x->query('//h1|//h2|//h3') as $h) {
            if (($t = self::tidy($h->textContent)) !== '' && count($out['headings'] ?? []) < 40) {
                $out['headings'][] = $h->nodeName.': '.mb_substr($t, 0, 120);
            }
        }
        foreach ($x->query('//p|//div|//li|//h1|//h2|//h3|//h4|//tr|//section|//br') as $b) {
            $b->appendChild($part->createTextNode("\n"));
        }
        $text = Redact::text(trim(preg_replace(['/[ \t\x{a0}]+/u', '/\s*\n\s*/u'], [' ', "\n"], (string) $part->textContent) ?? ''));
        $out['text'] = mb_substr($text, 0, 6000).(mb_strlen($text) > 6000 ? '…' : '');
        if ($find !== '') {
            $hay = $text."\n".$html;
            $at = mb_stripos($hay, $find);
            $out['found'] = $at === false ? false : mb_substr($hay, max(0, $at - 150), 300 + mb_strlen($find));
        }
        if ($withHtml) {
            $out['html'] = mb_substr(Redact::text($body), 0, 25000);
        }

        return $out;
    }

    private static function tidy(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    }
}
