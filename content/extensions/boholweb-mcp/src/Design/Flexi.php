<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp\Design;

use App\Sdk\Content;
use App\Sdk\Extension;
use BoholwebMcp\ToolError;
use FlexiBuild\Editor;
use FlexiBuild\Storage;

/** FlexiBuild designs: read them, change text, links and colours in place, or build a page from HTML and CSS. */
final class Flexi
{
    public static function ready(): bool
    {
        return Extension::active('flexibuild') && class_exists(Storage::class) && method_exists(Storage::class, 'save');
    }

    public static function usedOn(int $entryId): bool
    {
        return self::ready() && (bool) Content::meta($entryId, '_flx_enabled', false);
    }

    public static function load(string $kind, int $id): array
    {
        if (! self::ready()) {
            throw new ToolError('FlexiBuild is not active on this site. Pages hold standard HTML: use get_content and save_content.');
        }
        if (! Editor::canEdit($kind, $id)) {
            throw new ToolError('This account can\'t edit that design, or it does not exist.');
        }

        return Storage::load($kind, $id) ?? throw new ToolError('There is no design with that id.');
    }

    /** The element tree without empty parts, so it stays readable. */
    public static function outline(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $n) {
            $n = json_decode((string) json_encode($n), true);
            $style = array_filter((array) ($n['style'] ?? []));
            $adv = array_filter((array) ($n['advanced'] ?? []));
            unset($adv['customCss']);
            $out[] = array_filter(['id' => $n['id'] ?? '', 'type' => $n['type'] ?? '', 'content' => $n['content'] ?? [], 'style' => $style, 'advanced' => $adv, 'children' => self::outline((array) ($n['children'] ?? []))], fn ($v) => $v !== [] && $v !== '');
        }

        return $out;
    }

    /** Replace text everywhere in a design: the elements, the saved HTML and the CSS. */
    public static function replace(string $kind, int $id, array $pairs): array
    {
        $doc = self::load($kind, $id);
        $data = json_decode((string) json_encode($doc['data']), true);
        $html = (string) $doc['html'];
        $css = (string) $doc['css'];
        $report = [];
        foreach ($pairs as $p) {
            $find = is_array($p) && is_string($p['find'] ?? null) ? $p['find'] : '';
            $with = is_array($p) && is_string($p['replace'] ?? null) ? $p['replace'] : null;
            if ($find === '' || $with === null) {
                throw new ToolError('Each replacement needs "find" and "replace".');
            }
            $n = 0;
            $swap = function (&$v, $k) use (&$n, $find, $with) {
                if (is_string($v) && $k !== 'id' && str_contains($v, $find)) {
                    $v = str_replace($find, $with, $v, $c);
                    $n += $c;
                }
            };
            array_walk_recursive($data, $swap);
            if ($n === 0) {
                throw new ToolError('Not found in this design: "'.mb_substr($find, 0, 120).'". Nothing was changed. Copy the text exactly from get_page_design.');
            }
            // Server-drawn parts keep their settings as base64 JSON inside a comment.
            $html = preg_replace_callback('/(<!--flx:dyn:[A-Za-z0-9_-]+:)([A-Za-z0-9+\/=]+)(-->)/', function ($m) use ($find, $with) {
                $s = json_decode((string) base64_decode($m[2]), true);
                if (! is_array($s)) {
                    return $m[0];
                }
                array_walk_recursive($s, function (&$v) use ($find, $with) {
                    is_string($v) && $v = str_replace($find, $with, $v);
                });

                return $m[1].base64_encode((string) json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)).$m[3];
            }, $html) ?? $html;
            $html = str_replace($find, $with, $html);
            if (($esc = PageBuilder::esc($find)) !== $find) {
                $html = str_replace($esc, PageBuilder::esc($with), $html);
            }
            $css = str_replace($find, $with, $css);
            $report[] = ['find' => mb_substr($find, 0, 80), 'places' => $n];
        }
        Storage::save($kind, $id, ['data' => $data, 'html' => $html, 'css' => $css] + array_intersect_key($doc, array_flip(['fonts', 'settings', 'conditions', 'priority', 'title', 'status'])));

        return $report;
    }

    public static function build(int $id, string $html, string $css, string $width): array
    {
        $doc = self::load('entry', $id);
        // One converter for the BoholwebAI chat and connected apps: the core's when it has the shared one (BoholwebCMS 2.24+).
        $b = class_exists(\App\Cms\Ai\Content\HtmlToFlexiBuild::class) && method_exists(\App\Cms\Ai\Content\HtmlToFlexiBuild::class, 'build')
            ? new \App\Cms\Ai\Content\HtmlToFlexiBuild : new PageBuilder;
        $built = $b->build($html, $css);
        if (! $built['data']) {
            throw new ToolError('The HTML has no content.');
        }
        Storage::save('entry', $id, [
            'data' => $built['data'], 'html' => $built['html'], 'css' => $built['css'], 'fonts' => $doc['fonts'],
            'settings' => ['mode' => $width === 'blank' ? 'blank' : 'template', 'width' => $width === 'content' ? 'contained' : 'full'] + (array) $doc['settings'],
        ]);

        return $built['counts'];
    }
}
