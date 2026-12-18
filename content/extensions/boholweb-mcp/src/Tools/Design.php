<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp\Tools;

use App\Cms\Content\NavMenus;
use App\Cms\ContentBlocks\ContentBlockManager;
use App\Cms\Extensions\TemplateManager;
use App\Http\Controllers\Admin\TemplateController;
use App\Sdk\Hook;
use App\Sdk\Setting;
use BoholwebMcp\Design\Flexi;
use BoholwebMcp\Plugin;
use BoholwebMcp\Rest;
use BoholwebMcp\Server;
use BoholwebMcp\Tool;
use BoholwebMcp\ToolError;

/** Menus, content blocks, template options, settings and FlexiBuild designs. */
final class Design
{
    /** Settings an app may never change: who can get in, where email goes, what the site's address is. */
    private const PROTECTED = '/(password|secret|token|api_?key|license|^smtp_|^mail_|two_factor|registration|user_role|email_confirm|owner_email|admin_email|site_url|^bwmcp_|^boholwebai_|^active_|head(er)?_code|footer_code|custom_php)/i';

    public static function tools(): array
    {
        $kind = ['type' => 'string', 'enum' => ['entry', 'template'], 'default' => 'entry', 'description' => '"entry" for a page or entry; "template" for a FlexiBuild header, footer, layout, popup or global block.'];
        $id = ['type' => 'integer', 'required' => true];

        return [
            new Tool('get_page_design', 'Read a FlexiBuild design', 'The elements (text, links, images, styles) of a page designed in FlexiBuild, with its CSS. Without id and with kind "template": the list of headers, footers and other FlexiBuild templates.', ['kind' => $kind, 'id' => ['type' => 'integer']], fn (array $in) => self::readDesign($in)),
            new Tool('edit_page_design', 'Edit a FlexiBuild design', 'Change texts, links, image addresses or colours inside an existing FlexiBuild design without touching its layout. Each "find" must match the design exactly as get_page_design shows it. FlexiBuild keeps a revision.', [
                'kind' => $kind, 'id' => $id, 'replacements' => ['type' => 'array', 'required' => true, 'items' => ['type' => 'object', 'properties' => ['find' => ['type' => 'string'], 'replace' => ['type' => 'string']], 'required' => ['find', 'replace']]],
            ], fn (array $in) => ['changed' => Flexi::replace($in['kind'], $in['id'], $in['replacements'])], 'build', true),
            new Tool('save_page_design', 'Design a page with FlexiBuild', 'Design (or redesign) a page from HTML and CSS. It becomes real FlexiBuild elements the owner can edit: <section> blocks, boxes (<div>), headings, text, buttons (<a class="btn">), images, [shortcodes]. '
                .'Style with classes in css, all starting with one prefix of your own so nothing else on the site changes, with @media rules for phones. A button\'s classes land on a box around the link: style the link itself with ".your-class .flx-btn". '
                .'Use data-width="full" on a <section> for edge-to-edge. Most templates print the page title as the <h1> above the design, so start with <h2> unless page_width is "blank". Replaces the whole design; FlexiBuild keeps the old one as a revision. Create the page first with save_content.', [
                'id' => $id, 'html' => ['type' => 'string', 'required' => true, 'description' => 'The page body. No <script>.'], 'css' => ['type' => 'string', 'default' => ''],
                'page_width' => ['type' => 'string', 'enum' => ['full', 'content', 'blank'], 'default' => 'full', 'description' => '"full": full width between the template\'s header and footer; "content": inside its content column; "blank": nothing but this design.'],
            ], fn (array $in) => ['saved' => true, 'elements' => Flexi::build($in['id'], $in['html'], $in['css'], $in['page_width']), 'next' => 'Look at it with view_page. A draft can be seen by the owner at '.Plugin::base().'/?page_id='.$in['id'].'&preview=1 or in the editor.', 'edit_url' => \FlexiBuild::editorUrl($in['id'], 'entry')], 'build', true),
            new Tool('get_menus', 'Read menus', 'Every menu with its items, and the menu locations of the template.', [], fn () => ['menus' => Rest::get('menus')->data, 'locations' => array_map(fn ($l) => ['label' => $l['description'], 'menu_id' => $l['menu'] ?: null], (array) Rest::get('menu-locations')->data)]),
            new Tool('save_menu', 'Create or change a menu', 'Create a menu (leave id out) or replace the items of one, and place it. Items: {"type": "entry_type", "object": "page", "object_id": 12} for a page or entry, {"type": "taxonomy", "object": "category", "object_id": 3}, or {"type": "custom", "title": "Shop", "url": "/shop"}; any item can have "title" and "children".', [
                'id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'items' => ['type' => 'array', 'items' => ['type' => 'object']], 'locations' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Menu locations to show it in, from get_menus.'],
            ], fn (array $in) => self::saveMenu($in), 'build', true),
            new Tool('get_content_blocks', 'Read content blocks', 'The sidebar and footer areas, the blocks in them, and the block types with their fields.', [], fn () => self::blocks()),
            new Tool('save_content_blocks', 'Change content blocks', 'Replace the blocks of one area (sidebar, footer …). Send the full list: [{"id" (keep it for existing ones), "type", "settings": {}}].', [
                'area' => ['type' => 'string', 'required' => true], 'blocks' => ['type' => 'array', 'required' => true, 'items' => ['type' => 'object']],
            ], fn (array $in) => self::saveBlocks($in), 'build', true),
            new Tool('get_design_options', 'Read design options', 'The options of the Site Designer for the active template (logo, colours, hero, additional CSS …) with their current values and choices.', [], fn () => self::options()),
            new Tool('update_design_options', 'Change design options', 'Change Site Designer options, e.g. {"accent_color": "#0f766e"}. Takes effect on the live site at once.', ['settings' => ['type' => 'object', 'required' => true]], fn (array $in) => self::saveOptions($in['settings']), 'build', true),
            new Tool('get_settings', 'Read settings', 'The site\'s Configuration settings (passwords and keys are never included).', ['search' => ['type' => 'string', 'description' => 'Only names containing this.']], function (array $in) {
                $all = array_filter((array) Rest::get('settings')->data, fn ($k) => ! preg_match(self::secretNames(), $k), ARRAY_FILTER_USE_KEY);

                return ($in['search'] ?? '') === '' ? $all : array_filter($all, fn ($k) => stripos($k, $in['search']) !== false, ARRAY_FILTER_USE_KEY);
            }),
            new Tool('update_settings', 'Change settings', 'Change Configuration settings by name, e.g. {"home_shows": "page", "home_page": 12}. Sign-up, roles, email server and site address can only be changed by the owner in the admin.', ['settings' => ['type' => 'object', 'required' => true]], fn (array $in) => self::saveSettings($in['settings']), 'build', true),
            new Tool('clear_cache', 'Clear caches', 'Clear the site\'s caches, when a change doesn\'t show.', [], function () {
                Server::need('tools.clear_cache');
                \Illuminate\Support\Facades\Artisan::call('cache:clear');
                \Illuminate\Support\Facades\Artisan::call('view:clear');
                Hook::trigger('cache:cleared');

                return 'Caches cleared.';
            }, 'build', true),
        ];
    }

    private static function secretNames(): string
    {
        return '/(password|secret|token|api_?key|license|private)/i';
    }

    private static function readDesign(array $in): array
    {
        if (! isset($in['id'])) {
            if ($in['kind'] === 'entry') {
                throw new ToolError('Give the id of a page (see list_content).');
            }
            if (! Flexi::ready()) {
                throw new ToolError('FlexiBuild is not active on this site.');
            }
            Server::need('templates.customize');

            return ['templates' => \FlexiBuild\Storage::templateList()];
        }
        $d = Flexi::load($in['kind'], $in['id']);
        if (! $d['data']) {
            return ['title' => $d['title'], 'design' => 'empty', 'note' => 'This page has no FlexiBuild design yet. Make one with save_page_design.'];
        }

        return ['title' => $d['title'], 'status' => $d['status'], 'page_width' => ($d['settings']['mode'] ?? 'template') !== 'template' ? $d['settings']['mode'] : (($d['settings']['width'] ?? 'full') === 'contained' ? 'content' : 'full'), 'elements' => Flexi::outline($d['data']), 'css' => $d['css']];
    }

    private static function saveMenu(array $in): array
    {
        Server::need('templates.customize');
        $menus = app(NavMenus::class);
        $id = $in['id'] ?? null;
        if (! $id) {
            if (trim($in['name'] ?? '') === '') {
                throw new ToolError('A new menu needs a name.');
            }
            $id = (int) $menus->create($in['name'])['id'];
        }
        if ($bad = array_diff($in['locations'] ?? [], array_keys($menus->locations()))) {
            throw new ToolError('Unknown menu location: '.implode(', ', $bad).'. This template has: '.implode(', ', array_keys($menus->locations())).'.');
        }
        $sent = self::countItems($in['items'] ?? []);
        $m = (array) Rest::send('PATCH', 'menus/'.$id, array_intersect_key($in, ['name' => 1, 'items' => 1, 'locations' => 1]))->data;
        if (isset($in['items']) && ($kept = self::countItems($menus->get($id)['items'] ?? [])) < $sent) {
            $m['note'] = ($sent - $kept).' item(s) were left out because they were not valid (check type, object and object_id, or the url).';
        }

        return $m;
    }

    private static function countItems(array $items): int
    {
        return array_sum(array_map(fn ($i) => 1 + self::countItems(is_array($i) ? (array) ($i['children'] ?? []) : []), $items));
    }

    private static function blocks(): array
    {
        Server::need('templates.customize');
        $m = app(ContentBlockManager::class);
        $areas = [];
        foreach ($m->areas() as $id => $a) {
            $areas[$id] = ['name' => $a['name'] ?? $id, 'blocks' => $m->placed($id)];
        }
        $types = [];
        foreach ($m->types() as $id => $t) {
            $types[$id] = ['name' => $t['name'] ?? $id, 'description' => $t['description'] ?? '', 'fields' => array_map(fn ($f) => array_filter(['name' => $f['name'] ?? '', 'type' => $f['type'] ?? '', 'label' => is_string($f['label'] ?? null) ? $f['label'] : '']), array_values($m->fields($id)))];
        }

        return ['areas' => $areas, 'types' => $types];
    }

    private static function saveBlocks(array $in): array
    {
        Server::need('templates.customize');
        $m = app(ContentBlockManager::class);
        if (! isset($m->areas()[$in['area']])) {
            throw new ToolError('Unknown area. This template has: '.implode(', ', array_keys($m->areas())).'.');
        }
        foreach ($in['blocks'] as $b) {
            if (! is_array($b) || ! $m->type((string) ($b['type'] ?? ''))) {
                throw new ToolError('Unknown block type: '.(is_array($b) ? (string) ($b['type'] ?? '?') : '?').'. See get_content_blocks.');
            }
        }
        $state = $m->state();
        $m->save([$in['area'] => $in['blocks']] + $state['areas'], $state['inactive']);

        return ['area' => $in['area'], 'blocks' => $m->placed($in['area'])];
    }

    /** The Site Designer's own sections and cleaning, so the same options and checks apply as in the admin. */
    private static function designer(): array
    {
        Server::need('templates.customize');
        $c = app(TemplateController::class);
        $sections = \Closure::bind(fn () => $this->sections(), $c, $c)();
        $clean = \Closure::bind(fn (array $control, mixed $v) => $this->sanitize($control, $v), $c, $c);
        $controls = [];
        foreach ($sections as $s) {
            foreach ($s['controls'] as $ctl) {
                $controls[$ctl['id']] = $ctl + ['section' => (string) $s['title']];
            }
        }

        return [$controls, $clean];
    }

    private static function options(): array
    {
        [$controls] = self::designer();
        $values = app(TemplateManager::class)->settings();
        $out = [];
        foreach ($controls as $id => $c) {
            $choices = $c['choices'] ?? null;
            $out[$c['section']][$id] = array_filter([
                'label' => $c['label'] ?? '', 'type' => $c['type'],
                'choices' => is_array($choices) && count($choices) <= 40 ? $choices : null,
                'value' => ($c['store'] ?? '') === 'site' ? Setting::get($id) : ($values[$id] ?? $c['default'] ?? null),
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $out;
    }

    private static function saveOptions(array $values): array
    {
        [$controls, $clean] = self::designer();
        if ($bad = array_diff(array_keys($values), array_keys($controls))) {
            throw new ToolError('Unknown option: '.implode(', ', $bad).'. See get_design_options.');
        }
        $saved = [];
        foreach ($values as $id => $v) {
            $c = $controls[$id];
            $new = Hook::process("customizer:clean:{$id}", $clean($c, $v), $c);
            if ($new === null && $v !== null && $v !== '') {
                throw new ToolError("\"{$id}\" doesn't accept that value (type {$c['type']}). Saved so far: ".(implode(', ', array_keys($saved)) ?: 'nothing').'.');
            }
            ($c['store'] ?? '') === 'site' ? Setting::set($id, $new) : app(TemplateManager::class)->saveSetting($id, $new);
            $saved[$id] = $new;
        }
        Hook::trigger('customizer:saved', $values);

        return ['saved' => $saved];
    }

    private static function saveSettings(array $values): array
    {
        $protected = array_filter(array_keys($values), fn ($k) => preg_match(self::PROTECTED, (string) $k) || Hook::process('boholweb-mcp:protected_setting', false, $k));
        if ($protected) {
            throw new ToolError('Only the owner can change this, in the admin: '.implode(', ', $protected).'. Nothing was changed.');
        }
        $after = (array) Rest::send('PATCH', 'settings', $values)->data;

        return ['saved' => array_intersect_key($after, $values)];
    }
}
