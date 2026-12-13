<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Public PHP API, available everywhere as `FlexiBuild::` (like the CMS's Hook::, Setting:: …).
 *
 *     Hook::on('flexibuild:elements:register', function () {
 *         FlexiBuild::element('price-tag', ['name' => 'Price Tag', 'render' => fn (array $c, array $ctx) => '…']);
 *     });
 */

namespace FlexiBuild;

final class FlexiBuild
{
    /** Register a server-rendered element (inside the `flexibuild:elements:register` event). */
    public static function element(string $type, array $args): void
    {
        Elements::register($type, $args);
    }

    public static function removeElement(string $type): void
    {
        Elements::unregister($type);
    }

    /** Is the entry designed with FlexiBuild? */
    public static function usedOn(int $entryId): bool
    {
        return Storage::isBuilderEntry($entryId);
    }

    /** URL of the visual editor for an entry ('entry') or a builder template ('template'). */
    public static function editorUrl(int $id, string $kind = 'entry'): string
    {
        return Editor::url($kind, $id);
    }

    /** Render a header, footer, layout, global block or popup by ID (HTML incl. its CSS). */
    public static function render(int $templateId, ?array $context = null): string
    {
        $doc = Storage::load('template', $templateId);

        return $doc ? Renderer::document($doc, $context ?? Context::current()) : '';
    }

    /** Render an entry's builder design. */
    public static function renderEntry(int $entryId, ?array $context = null): string
    {
        $doc = Storage::isBuilderEntry($entryId) ? Storage::load('entry', $entryId) : null;

        return $doc ? Renderer::document($doc, $context ?? Context::forEntry($doc['entry'])) : '';
    }

    /** Resolve {{ dynamic.tokens }} in a string for the current request. */
    public static function dynamic(string $text, ?array $context = null): string
    {
        return Renderer::tokens($text, $context ?? Context::current());
    }

    public static function globals(): array
    {
        return Globals::get();
    }

    /** Create a builder template. Kinds: header, footer, layout, block, popup, section. */
    public static function createTemplate(string $kind, string $title, array $args = []): int
    {
        return Storage::createTemplate($kind, $title, $args);
    }

    public static function templates(?string $kind = null): array
    {
        return Storage::templateList($kind);
    }
}
