<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Bridge;

/**
 * What BoholwebAI needs from core beyond the public SDK. One class implements it
 * (config('boholwebai.bridge')); swap it out or edit DefaultCoreBridge to match core's real storage.
 */
interface CoreBridge
{
    /** Slug of the template visitors currently see. */
    public function activeTemplate(): string;

    /** Make $slug the active template (as Design and Branding → Templates → Activate would). */
    public function activateTemplate(string $slug): void;

    /** content/templates */
    public function templatesPath(): string;

    /** @return list<array{slug:string,name:string,version:string,active:bool,ai:bool}> */
    public function templates(): array;

    /** Name of the setting holding the active template — previews override it for one request. */
    public function activeTemplateSetting(): string;

    /** @return array<string,string> location => label, for a template (default: the active one) */
    public function menuLocations(?string $templateSlug = null): array;

    /** @return list<array{id:int|string,name:string,locations:list<string>,items:array}> */
    public function menus(): array;

    /**
     * Create (or replace the items of) a menu and assign it to $location.
     * $items: [{title, url?, entry_id?, children: [...]}]
     *
     * @return int|string the menu id
     */
    public function saveMenu(string $name, string $location, array $items): int|string;

    public function deleteMenu(int|string $id): void;

    /** @return array<string,string> area id => label for a template */
    public function widgetAreas(?string $templateSlug = null): array;

    /** @return array<string,array{name:string,description:string,fields:array}> */
    public function widgetTypes(): array;

    /**
     * Replace the widgets in $area. $widgets: [{type, settings: {…}, show_on?: string}]
     */
    public function saveWidgets(string $area, array $widgets): void;

    /** @return array{mode:string, front_page_id:?int, blog_page_id:?int} */
    public function reading(): array;

    public function setReading(string $mode, ?int $frontPageId, ?int $blogPageId): void;

    /** Everything the build may change, so a failed activation can be put back. */
    public function snapshot(): array;

    public function restore(array $snapshot): void;

    /** @return array{state:string, version:?string, editor:bool} state: active | inactive | missing */
    public function flexibuild(): array;

    /** Store a FlexiBuild design on an entry; $html is the static fallback shown until the editor compiles it. */
    public function saveFlexiBuild(int $entryId, array $tree, string $html, string $css = ''): void;

    public function flexibuildEditorUrl(int $entryId): ?string;
}
