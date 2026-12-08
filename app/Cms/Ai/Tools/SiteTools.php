<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Tools;

use App\Cms\Ai\AiSettings;
use App\Cms\Ai\Web\ReferenceFetcher;
use App\Sdk\Content;
use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Site;

/** Read-only tools: the site, its content, the template kit and reference sites. */
final class SiteTools
{
    /** @return list<Tool> */
    public static function tools(): array
    {
        return [
            new Tool(
                'get_site_overview',
                'Everything about this BoholwebCMS site needed to plan a template: title, tagline, URL, language, active template, '
                .'installed templates, entry types, page list, menu locations and widget areas of the active template, widget types, '
                .'Reading settings, whether FlexiBuild is active, and whether the server can build templates. Call this first.',
                Tool::schema(),
                fn (array $in, ToolContext $ctx) => self::overview($ctx),
                label: 'Read site overview',
            ),
            new Tool(
                'list_content',
                'List entries of one type (page, entry, or a custom type such as product) with id, title, slug, status, parent and URL.',
                Tool::schema([
                    'type' => ['type' => 'string', 'description' => 'Entry type, e.g. page or entry.'],
                    'search' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'description' => 'publish, draft, any (default any)'],
                    'limit' => ['type' => 'integer', 'description' => 'Max 100 (default 50).'],
                ], ['type']),
                fn (array $in) => self::listContent($in),
                label: 'List content',
            ),
            new Tool(
                'get_entry',
                'Read one entry (title, slug, status, type, layout, content HTML).',
                Tool::schema(['id' => ['type' => 'integer']], ['id']),
                fn (array $in) => self::entry((int) $in['id']),
                label: 'Read entry',
            ),
            new Tool(
                'get_template_kit_reference',
                'The official reference for writing a BoholwebCMS template (template.json, src/index.jsx, view hierarchy, '
                .'@boholwebcms/template helpers, regions, menus, Customizer). Read it before writing any template file.',
                Tool::schema(),
                fn () => self::kitReference(),
                label: 'Read template kit reference',
            ),
            new Tool(
                'list_template_files',
                'List the files of any installed template (default: this build\'s template) — use it on the bundled "aurora" template to see a complete working example.',
                Tool::schema(['slug' => ['type' => 'string']]),
                fn (array $in, ToolContext $ctx) => $ctx->files->list(self::slugOrOwn($in, $ctx)),
                label: 'List template files',
            ),
            new Tool(
                'read_template_file',
                'Read a text file from any installed template (template.json, functions.php, src/…, assets/…).',
                Tool::schema(['slug' => ['type' => 'string'], 'path' => ['type' => 'string']], ['path']),
                fn (array $in, ToolContext $ctx) => $ctx->files->read(self::slugOrOwn($in, $ctx), (string) ($in['path'] ?? '')),
                label: 'Read template file',
            ),
            new Tool(
                'fetch_reference_site',
                'Analyse a public web page the owner wants the new site to resemble. Returns its structure (header, nav, sections, '
                .'footer), navigation items, headings outline, colour palette, CSS custom properties, fonts, type scale, radius, shadows, '
                .'breakpoints and links to other pages on that site. Use it on the home page and 1–3 key inner pages. '
                .'Use this to mimic layout and visual style only — never copy the site\'s text, logo, images or brand name.',
                Tool::schema(['url' => ['type' => 'string', 'description' => 'Absolute http(s) URL.']], ['url']),
                fn (array $in) => self::reference((string) $in['url']),
                label: 'Analyse reference site',
            ),
            new Tool(
                'get_reference_css',
                'The raw (minified, truncated) CSS of a reference page, for styling details the summary leaves out.',
                Tool::schema(['url' => ['type' => 'string'], 'max_chars' => ['type' => 'integer']], ['url']),
                fn (array $in) => self::referenceCss((string) $in['url'], (int) ($in['max_chars'] ?? 30000)),
                label: 'Read reference CSS',
            ),
        ];
    }

    public static function overview(ToolContext $ctx): array
    {
        $bridge = $ctx->bridge;
        $active = $bridge->activeTemplate();
        $pages = [];
        foreach (self::entries(['type' => 'page', 'status' => 'any', 'limit' => 100]) as $p) {
            $pages[] = $p;
        }

        return [
            'site' => [
                'title' => Site::info('title'),
                'tagline' => Site::info('tagline'),
                'url' => Site::url(),
                'cms_version' => Site::version(),
                'language' => Site::info('language'),
            ],
            'active_template' => $active,
            'templates' => $bridge->templates(),
            'active_template_menu_locations' => $bridge->menuLocations(),
            'active_template_widget_areas' => $bridge->widgetAreas(),
            'menus' => self::safe(fn () => array_map(fn ($m) => ['id' => $m['id'], 'name' => $m['name'], 'locations' => $m['locations']], $bridge->menus())),
            'widget_types' => $bridge->widgetTypes(),
            'entry_types' => self::entryTypes(),
            'pages' => $pages,
            'reading' => self::safe(fn () => $bridge->reading()),
            'page_builder' => self::builderStatus($ctx),
            'template_build' => $ctx->builder->requirements(),
            'this_build' => [
                'id' => $ctx->buildId,
                'template' => $ctx->templateSlug(),
                'status' => $ctx->build()['status'],
                'planned_pages' => count($ctx->plan()['pages'] ?? []),
            ],
            'owner_instructions' => AiSettings::extraInstructions() ?: null,
        ];
    }

    public static function builderStatus(ToolContext $ctx): array
    {
        $fb = $ctx->bridge->flexibuild();

        return $fb + [
            'use_for_pages' => $fb['state'] === 'active' ? 'flexibuild' : 'standard',
            'note' => match ($fb['state']) {
                'active' => 'FlexiBuild is active: pages you create are saved as editable FlexiBuild designs automatically.',
                'inactive' => 'FlexiBuild is installed but not active, so pages use the standard editor. Mention once to the owner that activating FlexiBuild (Extensions → Installed Extensions) would make the pages editable visually; then continue with the standard editor.',
                default => 'FlexiBuild is not installed, so pages use the standard editor.',
            },
        ];
    }

    private static function safe(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            return ['unavailable' => $e->getMessage()];
        }
    }

    public static function entryTypes(): array
    {
        $out = [];
        foreach (Content::types(true) as $name) {
            $t = (array) Content::type($name);
            $out[] = ['name' => $name, 'label' => $t['label'] ?? $name, 'hierarchical' => (bool) ($t['hierarchical'] ?? false), 'archive' => (bool) ($t['archive'] ?? false)];
        }

        return $out;
    }

    /** @return list<array> */
    public static function entries(array $args): array
    {
        $out = [];
        foreach (Content::entries($args) as $e) {
            $out[] = [
                'id' => (int) $e->id,
                'title' => (string) $e->title,
                'slug' => (string) $e->slug,
                'status' => (string) $e->status,
                'parent_id' => $e->parent_id ?? null,
                'url' => self::safe(fn () => Content::url($e)),
                'built_by_ai' => (bool) Content::meta($e->id, '_boholwebai_build'),
            ];
        }

        return $out;
    }

    private static function listContent(array $in): array
    {
        // The assistant sees only what its user may see (2.21.1): drafts, private and trashed entries need editing rights.
        $status = \App\Sdk\Account::can('entries.edit_others') ? ($in['status'] ?? 'any') : 'publish';

        return self::entries(array_filter([
            'type' => (string) $in['type'],
            'search' => $in['search'] ?? null,
            'status' => $status,
            'limit' => min(100, max(1, (int) ($in['limit'] ?? 50))),
        ], fn ($v) => $v !== null && $v !== ''));
    }

    private static function entry(int $id): array
    {
        $e = Content::entry($id);
        if (! $e) {
            throw new ToolException("Entry {$id} not found.");
        }
        // Unpublished or password-protected entries only for users who may edit them (2.21.1).
        if (($e->status !== 'publish' || ! empty($e->password)) && ! \App\Sdk\Account::can('entry.edit', $e)) {
            throw new ToolException("Entry {$id} isn't published, and you don't have permission to edit it.");
        }

        return [
            'id' => (int) $e->id, 'type' => (string) $e->type, 'title' => (string) $e->title, 'slug' => (string) $e->slug,
            'status' => (string) $e->status, 'layout' => (string) ($e->template ?? ''), 'parent_id' => $e->parent_id ?? null,
            'url' => self::safe(fn () => Content::url($e)),
            'content' => mb_substr((string) $e->content, 0, 30000),
            'flexibuild' => (bool) Content::meta($e->id, '_flx_enabled'),
        ];
    }

    private static function kitReference(): string
    {
        $parts = [];
        $readme = base_path('template-kit/README.md');
        if (is_file($readme)) {
            $parts[] = "# template-kit/README.md (official)\n\n".mb_substr((string) file_get_contents($readme), 0, 35000);
        }
        $parts[] = <<<'MD'
# BoholwebAI rules for AI-built templates

Folder content/templates/{slug}/:
- template.json — {"name","version":"1.0.0","description","author":"BoholwebAI","requires":"2.0",
  "translation_domain":"{slug}","regions":{"sidebar":"Sidebar","footer":"Footer Widgets"},
  "menus":{"primary":"Primary Menu","footer":"Footer Menu"},"page_layouts":{…},"customizer":{…}}
- src/index.jsx — `export default { Layout, views: { index, single, page, archive, search, 404 } }` (plus `front-page`
  when the home page is special). Import helpers from '@boholwebcms/template' (Content, Menu, Region, Slot, Comments,
  Pagination, SearchForm, useTemplate, useTemplateSetting, __ …) and Link/usePage/Head from '@inertiajs/react'; React is
  shared by the site, import it normally. Every view gets `site`, `template`, `view` (kind, templates, title, entry,
  entries, pagination, archive, search_query), `menus` and `regions` as props — Aurora's src/ shows them in use.
- src/*.css — import CSS from index.jsx; the kit bundles it.
- functions.php (optional) — `<?php defined('CMS_LOADED') || exit;` then only Hook::on / Hook::modify / Shortcode::add /
  Template::support calls. No includes, no file or network access, no shell, no DB.
- Never write dist/ — build_template runs the template kit (`node template-kit/build-all.mjs <slug>`).
- Page layouts: keys in "page_layouts" become `layout-{key}` views; pages pick one with create_page's `layout`.

Quality bar:
- Header with site logo/title + <Menu location="primary" />, responsive mobile menu (button with aria-expanded), footer with
  <Menu location="footer" /> and <Region name="footer" />, sidebar <Region name="sidebar" /> where the design has one.
- Semantic, W3C-valid markup: one h1 per page, no skipped heading levels, landmarks (header, nav with aria-label, main, aside, footer),
  a skip link, alt text, visible focus styles, colour contrast ≥ 4.5:1.
- Entry HTML only through <Content />. All visible strings through __('…', '{slug}').
- Mobile first; no horizontal scroll at 360px; images max-width:100%.
- CSS custom properties for the palette and type scale; Customizer controls for accent colour and logo where useful.
MD;

        return implode("\n\n---\n\n", $parts);
    }

    private static function fetcher(): ReferenceFetcher
    {
        if (! AiSettings::referenceFetchEnabled()) {
            throw new ToolException('Reading reference sites is turned off in Configuration → BoholwebAI. Ask the owner to describe the look instead.');
        }

        return new ReferenceFetcher((array) config('boholwebai.reference', []));
    }

    private static function reference(string $url): array
    {
        try {
            return self::fetcher()->analyze($url);
        } catch (ToolException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new ToolException('Could not read '.$url.': '.$e->getMessage());
        }
    }

    private static function referenceCss(string $url, int $max): string
    {
        try {
            return self::fetcher()->css($url, max(2000, min(60000, $max)));
        } catch (ToolException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new ToolException('Could not read CSS of '.$url.': '.$e->getMessage());
        }
    }

    /** The slug the AI asked for, or the template this build owns when it left it out. */
    private static function slugOrOwn(array $in, ToolContext $ctx): string
    {
        $slug = trim((string) ($in['slug'] ?? ''));
        if ($slug === '') {
            $slug = (string) ($ctx->templateSlug() ?? '');
        }
        if ($slug === '') {
            throw new ToolException('Give the template slug, e.g. "aurora".');
        }

        return $slug;
    }
}
