<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Api;

use App\Cms\Admin\SettingsRegistry;
use App\Cms\Api\OpenApi;
use App\Cms\Api\RestError;
use App\Cms\Api\RestServer;
use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Content\NavMenus;
use App\Cms\Content\TaxonomyRegistry;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\I18n;
use App\Sdk\Safe;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Http\Request;

/**
 * Site-wide endpoints: the index, types & taxonomies, menus, settings, search, OpenAPI.
 */
class SiteController extends Controller
{
    public function index(RestServer $server)
    {
        $namespaces = array_values(array_unique(array_merge(['v1'], array_column($server->init()->routes(), 'namespace'))));

        return response()->json(Hook::process('api:index', [
            'name' => Site::info('title'),
            'description' => Site::info('tagline'),
            'url' => Site::url(),
            'language' => I18n::locale(),
            'timezone' => (string) Setting::get('timezone', 'UTC'),
            'cms' => ['name' => config('cms.name'), 'version' => Site::version()],
            'namespaces' => $namespaces,
            'authentication' => [
                'api-keys' => ['endpoints' => ['authorization' => url('/admin/profile#api-keys')]],
                'schemes' => ['Bearer <API key>', 'Basic <username:API key>', 'Cookie + X-CSRF-TOKEN (logged-in admin)'],
            ],
            'routes' => OpenApi::routeList($server),
            'documentation' => url('/api/v1/openapi.json'),
            'links' => ['help' => 'https://boholwebcms.com'],
        ]));
    }

    /** /api/{namespace}/… routes registered by extensions. */
    public function extension(Request $request, RestServer $server, string $path)
    {
        return $server->dispatch($request, $path);
    }

    public function openapi(RestServer $server)
    {
        return response()->json(OpenApi::build($server));
    }

    public function types(Request $request, EntryTypeRegistry $types, TaxonomyRegistry $taxonomies, ?string $type = null)
    {
        $out = [];
        foreach ($types->all() as $name => $t) {
            if (! $t['in_api']) {
                continue;
            }
            $out[$name] = [
                'name' => $name,
                'label' => __($t['label']),
                'description' => (string) $t['description'],
                'hierarchical' => (bool) $t['hierarchical'],
                'archive' => (bool) $t['archive'],
                'api_path' => $t['api_path'],
                'features' => array_values($t['features']),
                'taxonomies' => array_values(array_keys($taxonomies->forType($name))),
                'labels' => I18n::strings(['labels' => $t['labels']])['labels'],
                'links' => ['collection' => url('/api/v1/'.$t['api_path'])],
            ];
        }
        if ($type !== null) {
            return isset($out[$type]) ? response()->json($out[$type]) : RestError::notFound('type')->toResponse();
        }

        return response()->json($out);
    }

    public function taxonomies(Request $request, TaxonomyRegistry $taxonomies, ?string $taxonomy = null)
    {
        $out = [];
        foreach ($taxonomies->all() as $name => $t) {
            if (! $t['in_api']) {
                continue;
            }
            if ($request->filled('type') && ! in_array($request->query('type'), $t['entry_types'], true)) {
                continue;
            }
            $out[$name] = [
                'name' => $name,
                'label' => __($t['label']),
                'hierarchical' => (bool) $t['hierarchical'],
                'api_path' => $t['api_path'],
                'entry_types' => array_values($t['entry_types']),
                'labels' => I18n::strings(['labels' => $t['labels']])['labels'],
                'links' => ['collection' => url('/api/v1/'.$t['api_path'])],
            ];
        }
        if ($taxonomy !== null) {
            return isset($out[$taxonomy]) ? response()->json($out[$taxonomy]) : RestError::notFound('taxonomy')->toResponse();
        }

        return response()->json($out);
    }

    /* -------------------------------------------------------------- menus */

    public function menus(NavMenus $menus)
    {
        return response()->json(array_map(fn ($m) => $this->presentMenu($menus, $m), $menus->all()));
    }

    public function menu(NavMenus $menus, int $id)
    {
        $menu = $menus->get($id);

        return $menu ? response()->json($this->presentMenu($menus, $menu)) : RestError::notFound('menu')->toResponse();
    }

    /** Menu locations with their resolved items — what a headless front end needs. */
    public function menuLocations(NavMenus $menus)
    {
        $out = [];
        $assigned = $menus->assignments();
        foreach ($menus->locations() as $location => $label) {
            $out[$location] = [
                'name' => $location,
                'description' => __($label),
                'menu' => $assigned[$location] ?? 0,
                'items' => $menus->itemsFor($location) ?? [],
            ];
        }

        return response()->json($out);
    }

    public function updateMenu(Request $request, NavMenus $menus, int $id)
    {
        if (! Account::can('templates.customize')) {
            return RestError::forbidden()->toResponse();
        }
        $menu = $menus->get($id);
        if (! $menu) {
            return RestError::notFound('menu')->toResponse();
        }
        $data = $request->validate(['name' => 'sometimes|string|max:100', 'items' => 'sometimes|array|max:'.NavMenus::MAX_ITEMS, 'locations' => 'sometimes|array']);
        $saved = $menus->update($id, $data['name'] ?? $menu['name'], $data['items'] ?? $menu['items']);
        if (isset($data['locations'])) {
            $menus->assignMenuTo($id, array_map('strval', $data['locations']));
        }

        return response()->json($this->presentMenu($menus, $saved));
    }

    protected function presentMenu(NavMenus $menus, array $menu): array
    {
        $locations = array_keys(array_filter($menus->assignments(), fn ($m) => (int) $m === (int) $menu['id']));

        return [
            'id' => (int) $menu['id'],
            'name' => $menu['name'],
            'locations' => $locations,
            'items' => $menus->itemsForMenu((int) $menu['id'], 'rest'),
        ];
    }

    /* ----------------------------------------------------------- settings */

    /** Every option on a settings page the user can manage (Configuration → General, Reading …). */
    public function settings(SettingsRegistry $settings)
    {
        if (! Account::can('settings.manage')) {
            return RestError::forbidden()->toResponse();
        }
        $out = [];
        foreach ($this->settingFields($settings) as $name => $field) {
            $out[$name] = $field['type'] === 'password' ? null : Setting::get($name, $field['default'] ?? null);
        }

        return response()->json($out);
    }

    public function updateSettings(Request $request, SettingsRegistry $settings)
    {
        if (! Account::can('settings.manage')) {
            return RestError::forbidden()->toResponse();
        }
        $fields = $this->settingFields($settings);
        $unknown = array_diff(array_keys($request->all()), array_keys($fields));
        if ($unknown) {
            return RestServer::error('invalid_params', __('Unknown settings: ').implode(', ', $unknown), 400);
        }
        foreach ($request->all() as $name => $value) {
            $field = $fields[$name];
            $value = match ($field['type']) {
                'checkbox', 'toggle' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'number' => is_numeric($value) ? $value + 0 : ($field['default'] ?? 0),
                'page', 'category', 'media' => (int) $value,
                'select', 'radio' => is_scalar($value) && (! empty($field['attributes']['allow_custom']) || array_key_exists((string) $value, (array) (is_callable($field['choices']) ? call_user_func($field['choices']) : $field['choices']))) ? $value : ($field['default'] ?? null),
                'textarea', 'code' => (string) $value,
                default => is_scalar($value) ? Safe::text((string) $value) : $value,
            };
            if (is_callable($field['sanitize'] ?? null)) {
                $value = call_user_func($field['sanitize'], $value);
            }
            Setting::set($name, Hook::process("setting:clean:{$name}", $value, $name));
        }
        Hook::trigger('api:settings:saved', $request->all());

        return $this->settings($settings);
    }

    protected function settingFields(SettingsRegistry $settings): array
    {
        $fields = [];
        foreach ($settings->all() as $slug => $page) {
            if (! Account::can($page['permission'] ?? 'settings.manage')) {
                continue;
            }
            foreach ($settings->fields($slug) as $name => $field) {
                if (($field['in_api'] ?? true) && ! in_array($field['type'], ['password', 'html'], true)) {
                    $fields[$name] = $field;
                }
            }
        }

        return (array) Hook::process('api:settings:fields', $fields);
    }

    /* ------------------------------------------------------------- search */

    public function search(Request $request, EntryTypeRegistry $types)
    {
        $term = trim((string) $request->query('search', ''));
        $public = array_keys(array_filter($types->all(), fn ($t) => $t['public'] && $t['searchable'] && $t['in_api']));
        $wanted = $request->filled('types') ? array_intersect(explode(',', (string) $request->query('types')), $public) : $public;

        $q = Entry::query()->visible()->whereIn('type', $wanted ?: ['__none__']);
        if ($term !== '') {
            $q->whereSearch(['title', 'content', 'excerpt'], $term);
        }
        $q->orderByDesc('published_at');
        $page = $q->paginate(RestServer::perPage($request), ['id', 'type', 'title', 'slug', 'parent_id', 'published_at', 'status'], 'page', max(1, (int) $request->query('page', 1)));

        return RestServer::paginated($page, array_map(fn (Entry $e) => [
            'id' => $e->id,
            'title' => $e->title,
            'url' => $e->permalink,
            'type' => $e->type,
            'links' => ['self' => url('/api/v1/'.($types->get($e->type)['api_path'] ?? $e->type).'/'.$e->id)],
        ], $page->items()), $request);
    }
}
