<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\ContentBlocks;

use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Safe;
use App\Sdk\Setting;
use Closure;
use Throwable;

/**
 * Widgets (Design and Branding → Content Blocks).
 *
 * Widget *areas* are the regions a template declares in template.json
 * ("regions": {"sidebar": "Sidebar"}) plus areas registered in code with
 * ContentBlock::area(). Widget *types* are registered with
 * ContentBlock::register('type', [...]); core types live in CoreContentBlocks.
 *
 * Placements are stored in the `widgets` option:
 *   { "areas": { "sidebar": [ {id, type, settings}, … ] }, "inactive": [ … ] }
 * Areas from a previously active template are kept, so switching templates
 * and back doesn't lose anything.
 *
 * Rendering happens on the server: each area's widgets become HTML that the
 * template shows with <Region name="sidebar" />, so every template supports
 * widgets without changes.
 *
 * Widget type definition:
 *   'name'        => 'Recent Entries',
 *   'description' => 'Your latest entries.',
 *   'icon'        => 'list',                       // lucide icon name
 *   'fields'      => [ ['name' => 'title', 'label' => 'Title', 'type' => 'text', 'default' => ''], … ],
 *   'render'      => fn (array $settings, array $widget, array $context): string => '…',   // inner HTML
 *   'sanitize'    => fn (array $settings, array $raw): array => $settings,                // optional
 *   'permission'  => 'templates.customize',      // who may add it (optional)
 *
 * Hooks:
 *   action widgets_init                                 register widget types & areas here
 *   filter widget_display ($show, $widget, $area, $context)   return false to hide
 *   filter widget_title   ($title, $widget, $area)
 *   filter widget_output  ($html, $widget, $area, $context)   the full <section>
 *   filter widget_area_output ($html, $area, $context)
 *   filter widget_types / widget_areas
 *   action cms_widgets_saved ($state)
 */
class ContentBlockManager
{
    public const OPTION = 'widgets';

    public const INACTIVE = 'inactive';

    public const MAX_PER_AREA = 50;

    /** Field added to every widget: where it is shown. */
    public const VISIBILITY = [
        'everywhere' => 'Everywhere',
        'front' => 'Front page only',
        'not_front' => 'Everywhere except the front page',
        'entries' => 'Single entries only',
        'pages' => 'Pages only',
        'lists' => 'Lists (blog, archives, search)',
    ];

    /** @var array<string, array> */
    protected array $types = [];

    /** @var array<string, array{name:string, description:string}> */
    protected array $areas = [];

    /** @var Closure|null () => array of template regions (id => label) */
    protected ?Closure $templateRegions = null;

    /**
     * Starting widgets for a new site (installer) or a site updated from
     * before widgets existed (the sidebar it already showed).
     */
    public static function defaultState(bool $withSearch = true): array
    {
        $sidebar = [];
        if ($withSearch) {
            $sidebar[] = ['id' => 'search-1', 'type' => 'search', 'settings' => ['title' => 'Search']];
        }
        $sidebar[] = ['id' => 'recent_entries-1', 'type' => 'recent_entries', 'settings' => ['title' => 'Recent Entries', 'count' => 5]];
        $sidebar[] = ['id' => 'categories-1', 'type' => 'categories', 'settings' => ['title' => 'Categories', 'show_count' => true]];

        return ['areas' => ['sidebar' => $sidebar], 'inactive' => []];
    }

    /* ---------------------------------------------------------- registry */

    public function register(string $type, array $args): void
    {
        $type = preg_replace('/[^a-z0-9_\-]/', '', strtolower($type));
        if ($type === '' || ! isset($args['render']) || ! is_callable($args['render'])) {
            throw new \InvalidArgumentException('A widget needs a type name and a "render" callback.');
        }
        $this->types[$type] = array_merge([
            'type' => $type,
            'name' => ucwords(str_replace(['_', '-'], ' ', $type)),
            'description' => '',
            'icon' => 'box',
            'fields' => [],
            'sanitize' => null,
            'permission' => 'templates.customize',
        ], $args, ['type' => $type]);
    }

    public function unregister(string $type): void
    {
        unset($this->types[$type]);
    }

    public function type(string $type): ?array
    {
        return $this->types()[$type] ?? null;
    }

    /** @return array<string, array> */
    public function types(): array
    {
        return (array) Hook::process('content_blocks:types', $this->types);
    }

    public function registerArea(string $id, string $name, string $description = ''): void
    {
        $this->areas[$id] = ['name' => $name, 'description' => $description];
    }

    public function setTemplateRegions(?Closure $resolver): void
    {
        $this->templateRegions = $resolver;
    }

    /** @return array<string, array{name:string, description:string}> available areas */
    public function areas(): array
    {
        $areas = [];
        try {
            $regions = $this->templateRegions
                ? ($this->templateRegions)()
                : app(\App\Cms\Extensions\TemplateManager::class)->regions();
            foreach ((array) $regions as $id => $label) {
                $areas[$id] = ['name' => (string) $label, 'description' => ''];
            }
        } catch (Throwable) {
            // no template yet
        }

        return (array) Hook::process('content_blocks:areas', array_merge($areas, $this->areas));
    }

    /* ----------------------------------------------------------- storage */

    /** @return array{areas: array<string, array>, inactive: array} */
    public function state(): array
    {
        $state = Setting::get(self::OPTION, []);
        $state = is_array($state) ? $state : [];

        return [
            'areas' => array_map(fn ($list) => array_values(array_filter((array) $list, 'is_array')), (array) ($state['areas'] ?? [])),
            'inactive' => array_values(array_filter((array) ($state['inactive'] ?? []), 'is_array')),
        ];
    }

    /** Widgets placed in an area (as stored). */
    public function placed(string $area): array
    {
        return $this->state()['areas'][$area] ?? [];
    }

    public function has(string $area): bool
    {
        foreach ($this->placed($area) as $widget) {
            if ($this->type($widget['type'] ?? '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Save the editor's state. Unknown types and areas are dropped, settings
     * are sanitized per field type (and the widget's own sanitize callback).
     *
     * @param  array<string, array>  $areas  area id => list of {id, type, settings}
     */
    public function save(array $areas, array $inactive = []): array
    {
        $known = $this->areas();
        $current = $this->state();
        $state = ['areas' => [], 'inactive' => []];

        // Areas of other templates aren't editable here: keep them as they are.
        foreach ($current['areas'] as $id => $list) {
            if (! isset($known[$id])) {
                $state['areas'][$id] = $list;
            }
        }
        foreach ($areas as $id => $list) {
            if (isset($known[$id]) && is_array($list)) {
                $state['areas'][$id] = $this->cleanList($list);
            }
        }
        $state['inactive'] = $this->cleanList($inactive);

        Setting::set(self::OPTION, $state);
        Hook::trigger('content_blocks:saved', $state);

        return $state;
    }

    /** Add one widget to an area (used by the installer and extensions). */
    public function add(string $area, string $type, array $settings = []): ?array
    {
        if (! $this->type($type)) {
            return null;
        }
        $state = $this->state();
        $widget = ['id' => $this->newId($type), 'type' => $type, 'settings' => $this->sanitize($type, $settings)];
        $state['areas'][$area][] = $widget;
        Setting::set(self::OPTION, $state);

        return $widget;
    }

    protected function cleanList(array $list): array
    {
        $out = [];
        foreach (array_slice($list, 0, self::MAX_PER_AREA) as $raw) {
            if (! is_array($raw) || ! ($type = $this->type((string) ($raw['type'] ?? '')))) {
                continue;
            }
            $id = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($raw['id'] ?? '')) ?: $this->newId($type['type']);
            $out[] = ['id' => substr($id, 0, 60), 'type' => $type['type'], 'settings' => $this->sanitize($type['type'], (array) ($raw['settings'] ?? []))];
        }

        return $out;
    }

    public function newId(string $type): string
    {
        return $type.'-'.bin2hex(random_bytes(4));
    }

    /** All fields of a widget type, including the shared "Show on" field. */
    public function fields(string $type): array
    {
        $fields = array_values((array) ($this->type($type)['fields'] ?? []));
        $fields[] = ['name' => '_visibility', 'label' => 'Show on', 'type' => 'select', 'default' => 'everywhere', 'choices' => self::VISIBILITY];

        return array_map(function (array $f) {
            // Settings fields elsewhere (editor panels, settings pages) call them "options": accept both.
            if (! isset($f['choices']) && isset($f['options']) && (is_array($f['options']) || $f['options'] instanceof Closure)) {
                $f['choices'] = $f['options'];
            }
            if (isset($f['choices']) && $f['choices'] instanceof Closure) {
                $f['choices'] = ($f['choices'])();
            }

            return $f;
        }, $fields);
    }

    public function defaults(string $type): array
    {
        $out = [];
        foreach ($this->fields($type) as $f) {
            $out[$f['name']] = $f['default'] ?? null;
        }

        return $out;
    }

    /** Sanitize settings according to the field types. */
    public function sanitize(string $type, array $raw): array
    {
        $def = $this->type($type);
        $clean = [];
        foreach ($this->fields($type) as $field) {
            $name = $field['name'];
            $value = array_key_exists($name, $raw) ? $raw[$name] : ($field['default'] ?? null);
            $clean[$name] = static::sanitizeField($field, $value);
        }
        if ($def && is_callable($def['sanitize'])) {
            $clean = (array) ($def['sanitize'])($clean, $raw);
        }

        return $clean;
    }

    public static function sanitizeField(array $field, mixed $value): mixed
    {
        $attrs = $field['attributes'] ?? [];

        switch ($field['type'] ?? 'text') {
            case 'number':
            case 'range':
                $n = is_numeric($value) ? (int) $value : (int) ($field['default'] ?? 0);
                if (isset($attrs['min'])) {
                    $n = max((int) $attrs['min'], $n);
                }
                if (isset($attrs['max'])) {
                    $n = min((int) $attrs['max'], $n);
                }

                return $n;
            case 'checkbox':
            case 'toggle':
                return filter_var($value, FILTER_VALIDATE_BOOLEAN);
            case 'select':
            case 'radio':
                $choices = array_map('strval', array_keys((array) ($field['choices'] ?? [])));

                return in_array((string) $value, $choices, true) ? (string) $value : (string) ($field['default'] ?? ($choices[0] ?? ''));
            case 'media':
            case 'page':
            case 'category':
                return $value ? (int) $value : null;
            case 'textarea':
                // Basic formatting allowed; scripts never.
                return Safe::richText((string) $value);
            case 'code':
                // Raw HTML only for users trusted with it (the html.unfiltered permission).
                $html = (string) $value;

                return Account::can('html.unfiltered') ? $html : Safe::richText($html);
            case 'url':
                $url = trim((string) $value);

                return $url === '' || preg_match('#^(https?://|/|\#|mailto:|tel:)#i', $url) ? $url : '';
            default:
                return trim(strip_tags((string) $value));
        }
    }

    /* --------------------------------------------------------- rendering */

    /**
     * HTML for an area: each widget wrapped in
     * <section class="cms-block cms-block-{type}" id="cms-block-{id}"><h2 class="cms-block-title">…</h2>…</section>
     * (a <div> when the widget has no title).
     *
     * @param  array  $context  the front-end request context (kind, entry, is_front_page, …)
     */
    public function render(string $area, array $context = []): string
    {
        $html = '';
        foreach ($this->placed($area) as $widget) {
            $html .= $this->renderWidget($widget, $area, $context);
        }

        return (string) Hook::process('content_blocks:area_html', $html, $area, $context);
    }

    public function renderWidget(array $widget, string $area, array $context = []): string
    {
        $type = $this->type($widget['type'] ?? '');
        if (! $type) {
            return '';
        }
        $settings = array_merge($this->defaults($type['type']), (array) ($widget['settings'] ?? []));
        $widget['settings'] = $settings;

        $show = static::visible((string) ($settings['_visibility'] ?? 'everywhere'), $context);
        if (! Hook::process('content_block:display', $show, $widget, $area, $context)) {
            return '';
        }

        try {
            $body = (string) ($type['render'])($settings, $widget, $context);
        } catch (Throwable $e) {
            report($e);

            return Account::can('templates.customize')
                ? '<section class="cms-block cms-block-error"><p>Content block “'.e($type['name']).'” failed: '.e($e->getMessage()).'</p></section>'
                : '';
        }
        if (trim($body) === '') {
            return ''; // nothing to show (e.g. no recent comments yet)
        }

        $title = (string) Hook::process('content_block:title', (string) ($settings['title'] ?? ''), $widget, $area);
        $id = e($widget['id'] ?? $type['type']);
        // Titled widgets are <section>s with a heading (h2 by default: widget_title_tag);
        // untitled ones are plain <div>s, so the outline has no unnamed sections.
        $tag = preg_match('/^h[2-6]$/', $t = (string) Hook::process('content_block:title_tag', 'h2', $widget, $area)) ? $t : 'h2';
        $wrap = $title !== '' ? 'section' : 'div';
        $html = '<'.$wrap.' class="cms-block cms-block-'.e($type['type']).'" id="cms-block-'.$id.'">'
            .($title !== '' ? '<'.$tag.' class="cms-block-title">'.e($title).'</'.$tag.'>' : '')
            .$body
            .'</'.$wrap.'>';

        return (string) Hook::process('content_block:html', $html, $widget, $area, $context);
    }

    /** Does the "Show on" rule match the current page? */
    public static function visible(string $rule, array $context): bool
    {
        $kind = $context['kind'] ?? null;
        $front = (bool) ($context['is_front_page'] ?? false);

        return match ($rule) {
            'front' => $front,
            'not_front' => ! $front,
            'entries' => $kind === 'single',
            'pages' => $kind === 'page' && ! $front,
            'lists' => in_array($kind, ['home', 'entries_page', 'archive', 'search'], true),
            default => true,
        };
    }
}
