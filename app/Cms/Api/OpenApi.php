<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Api;

use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Content\TaxonomyRegistry;
use App\Sdk\Hook;
use App\Sdk\Site;

/**
 * An OpenAPI 3.1 description of this site's API (GET /api/v1/openapi.json):
 * import it in Postman, Insomnia or Swagger UI, or generate a client.
 * Entry types, taxonomies and extension routes are included automatically.
 */
class OpenApi
{
    /** "GET /v1/entries" style list for the API index. */
    public static function routeList(RestServer $server): array
    {
        $routes = [];
        foreach (static::build($server)['paths'] as $path => $ops) {
            $routes[$path] = ['methods' => array_values(array_map('strtoupper', array_keys($ops)))];
        }

        return $routes;
    }

    public static function build(RestServer $server): array
    {
        $paths = [];
        $list = ['page' => 'integer', 'per_page' => 'integer', 'search' => 'string', 'sort' => 'string', 'direction' => 'string', 'ids' => 'string', 'exclude' => 'string', 'fields' => 'string'];
        $idParam = [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]];
        $force = [['name' => 'force', 'in' => 'query', 'schema' => ['type' => 'boolean'], 'description' => 'Delete permanently instead of moving to the trash.']];
        $q = fn (array $params) => array_map(fn ($name, $type) => ['name' => $name, 'in' => 'query', 'schema' => ['type' => $type]], array_keys($params), $params);
        $json = fn (string $schema) => ['content' => ['application/json' => ['schema' => ['$ref' => "#/components/schemas/{$schema}"]]]];
        $listOf = fn (string $schema) => ['description' => 'OK (the X-Total-Count and X-Total-Pages headers hold the totals)', 'content' => ['application/json' => ['schema' => ['type' => 'array', 'items' => ['$ref' => "#/components/schemas/{$schema}"]]]]];
        $one = fn (string $schema) => ['description' => 'OK'] + $json($schema);

        $crud = function (string $base, string $schema, string $tag, array $extraQuery = [], bool $trash = true) use (&$paths, $q, $list, $idParam, $force, $json, $listOf, $one) {
            $paths["/v1/{$base}"] = [
                'get' => ['tags' => [$tag], 'summary' => "List {$tag}", 'parameters' => $q($list + $extraQuery), 'responses' => ['200' => $listOf($schema)]],
                'post' => ['tags' => [$tag], 'summary' => "Create", 'security' => [['bearer' => []], ['basic' => []]], 'requestBody' => $json($schema.'Input'), 'responses' => ['201' => $one($schema), '400' => ['$ref' => '#/components/responses/Error'], '401' => ['$ref' => '#/components/responses/Error']]],
            ];
            $paths["/v1/{$base}/{id}"] = [
                'get' => ['tags' => [$tag], 'summary' => 'Get one', 'parameters' => $idParam, 'responses' => ['200' => $one($schema), '404' => ['$ref' => '#/components/responses/Error']]],
                'put' => ['tags' => [$tag], 'summary' => 'Update', 'parameters' => $idParam, 'security' => [['bearer' => []], ['basic' => []]], 'requestBody' => $json($schema.'Input'), 'responses' => ['200' => $one($schema)]],
                'patch' => ['tags' => [$tag], 'summary' => 'Update some fields', 'parameters' => $idParam, 'security' => [['bearer' => []], ['basic' => []]], 'requestBody' => $json($schema.'Input'), 'responses' => ['200' => $one($schema)]],
                'delete' => ['tags' => [$tag], 'summary' => $trash ? 'Move to the trash (or delete with force=true)' : 'Delete (force=true)', 'parameters' => array_merge($idParam, $force), 'security' => [['bearer' => []], ['basic' => []]], 'responses' => ['200' => ['description' => 'Deleted']]],
            ];
        };

        $taxonomies = app(TaxonomyRegistry::class);
        foreach (app(EntryTypeRegistry::class)->all() as $name => $type) {
            if (! $type['in_api']) {
                continue;
            }
            $taxParams = [];
            foreach ($taxonomies->forType($name) as $tax) {
                $taxParams['terms['.$tax['api_path'].']'] = 'string';
            }
            $crud($type['api_path'], 'Entry', $type['label'], ['status' => 'string', 'author' => 'string', 'parent' => 'string', 'slug' => 'string', 'after' => 'string', 'before' => 'string', 'view' => 'string', 'expand' => 'string'] + $taxParams);
        }
        foreach ($taxonomies->all() as $tax) {
            if ($tax['in_api']) {
                $crud($tax['api_path'], 'Term', $tax['label'], ['parent' => 'integer', 'non_empty' => 'boolean', 'slug' => 'string'], false);
            }
        }
        $crud('media', 'Media', 'Media', ['kind' => 'string', 'mime' => 'string'], false);
        $crud('comments', 'Comment', 'Comments', ['entry' => 'string', 'parent' => 'string', 'status' => 'string']);
        $crud('users', 'User', 'Users', ['role' => 'string'], false);
        $paths['/v1/media']['post']['requestBody'] = ['content' => ['multipart/form-data' => ['schema' => ['type' => 'object', 'properties' => ['file' => ['type' => 'string', 'format' => 'binary'], 'title' => ['type' => 'string'], 'alt' => ['type' => 'string'], 'caption' => ['type' => 'string']]]]]];

        $auth = [['bearer' => []], ['basic' => []]];
        $paths['/v1'] = ['get' => ['tags' => ['Site'], 'summary' => 'Site details and the list of routes', 'responses' => ['200' => ['description' => 'OK']]]];
        $paths['/v1/users/me'] = [
            'get' => ['tags' => ['Users'], 'summary' => 'The authenticated user', 'security' => $auth, 'responses' => ['200' => $one('User'), '401' => ['$ref' => '#/components/responses/Error']]],
            'patch' => ['tags' => ['Users'], 'summary' => 'Update your profile', 'security' => $auth, 'requestBody' => $json('UserInput'), 'responses' => ['200' => $one('User')]],
        ];
        $paths['/v1/users/{id}/api-keys'] = [
            'get' => ['tags' => ['Users'], 'summary' => 'List API keys ("me" for yourself)', 'security' => $auth, 'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]], 'responses' => ['200' => ['description' => 'OK']]],
            'post' => ['tags' => ['Users'], 'summary' => 'Create one (signed-in cookie session only); the key is returned once', 'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]], 'requestBody' => ['content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => ['type' => 'string'], 'access' => ['type' => 'string', 'enum' => ['full', 'read']]]]]]], 'responses' => ['201' => ['description' => 'Created']]],
        ];
        $paths['/v1/types'] = ['get' => ['tags' => ['Site'], 'summary' => 'Entry types', 'responses' => ['200' => ['description' => 'OK']]]];
        $paths['/v1/taxonomies'] = ['get' => ['tags' => ['Site'], 'summary' => 'Taxonomies', 'parameters' => $q(['type' => 'string']), 'responses' => ['200' => ['description' => 'OK']]]];
        $paths['/v1/menus'] = ['get' => ['tags' => ['Menus'], 'summary' => 'Navigation menus with resolved items', 'responses' => ['200' => ['description' => 'OK']]]];
        $paths['/v1/menus/{id}'] = [
            'get' => ['tags' => ['Menus'], 'summary' => 'One menu', 'parameters' => $idParam, 'responses' => ['200' => ['description' => 'OK']]],
            'put' => ['tags' => ['Menus'], 'summary' => 'Save a menu (name, items, locations)', 'parameters' => $idParam, 'security' => $auth, 'responses' => ['200' => ['description' => 'OK']]],
        ];
        $paths['/v1/menu-locations'] = ['get' => ['tags' => ['Menus'], 'summary' => 'Template menu locations and their items', 'responses' => ['200' => ['description' => 'OK']]]];
        $paths['/v1/settings'] = [
            'get' => ['tags' => ['Settings'], 'summary' => 'Site settings (settings.manage)', 'security' => $auth, 'responses' => ['200' => ['description' => 'OK']]],
            'patch' => ['tags' => ['Settings'], 'summary' => 'Change settings', 'security' => $auth, 'requestBody' => ['content' => ['application/json' => ['schema' => ['type' => 'object']]]], 'responses' => ['200' => ['description' => 'OK']]],
        ];
        $paths['/v1/search'] = ['get' => ['tags' => ['Site'], 'summary' => 'Search published content of every public type', 'parameters' => $q(['search' => 'string', 'types' => 'string', 'page' => 'integer', 'per_page' => 'integer']), 'responses' => ['200' => ['description' => 'OK']]]];

        // Extension routes.
        foreach ($server->init()->routes() as $def) {
            $path = '/'.$def['namespace'].RestServer::displayRoute($def['route']);
            preg_match_all('/\{(\w+)\}/', $path, $m);
            foreach ($def['methods'] as $method) {
                $paths[$path][strtolower($method)] = [
                    'tags' => [explode('/', $def['namespace'])[0]],
                    'summary' => $def['description'] ?: $def['namespace'].$def['route'],
                    'parameters' => array_merge(
                        array_map(fn ($p) => ['name' => $p, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']], $m[1]),
                        array_map(fn ($name, $rule) => ['name' => $name, 'in' => 'query', 'required' => ! empty($rule['required']), 'schema' => array_filter(['type' => $rule['type'] ?? 'string', 'enum' => $rule['choices'] ?? null])], array_keys($def['params']), $def['params'])
                    ),
                    'responses' => ['200' => ['description' => 'OK']],
                ];
            }
        }

        $str = ['type' => 'string'];
        $int = ['type' => 'integer'];
        $obj = ['type' => 'object'];
        $ints = ['type' => 'array', 'items' => $int];

        return (array) Hook::process('api:openapi', [
            'openapi' => '3.1.0',
            'info' => [
                'title' => Site::info('title').' API',
                'version' => Site::version(),
                'description' => 'REST API of a BoholwebCMS site. Public content needs no authentication; to write, send an API key (Profile → API Keys) as "Authorization: Bearer <key>" or HTTP Basic with your username.',
            ],
            'servers' => [['url' => url('/api')]],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => [
                    'bearer' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'An API key (bwcms_…)'],
                    'basic' => ['type' => 'http', 'scheme' => 'basic', 'description' => 'username:API key'],
                ],
                'responses' => ['Error' => ['description' => 'Error', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]]],
                'schemas' => [
                    'Error' => ['type' => 'object', 'properties' => ['error' => ['type' => 'object', 'properties' => ['code' => $str, 'message' => $str, 'status' => $int, 'details' => $obj]]]],
                    'Entry' => ['type' => 'object', 'properties' => [
                        'id' => $int, 'type' => $str, 'slug' => $str, 'status' => $str, 'url' => $str, 'published_at' => $str, 'updated_at' => $str,
                        'title' => $str, 'content' => ['type' => 'object', 'properties' => ['html' => $str, 'source' => $str, 'locked' => ['type' => 'boolean']]],
                        'excerpt' => ['type' => 'object', 'properties' => ['text' => $str, 'source' => $str]],
                        'author_id' => $int, 'image_id' => $int, 'parent_id' => $int, 'order' => $int, 'layout' => $str,
                        'comments' => ['type' => 'object', 'properties' => ['status' => $str, 'count' => $int]],
                        'seo' => ['type' => 'object', 'description' => 'Meta description search engines get (written in the Search engines box, or the excerpt, or the start of the content); "written" with view=edit.', 'properties' => ['description' => $str, 'written' => $str, 'noindex' => ['type' => 'boolean'], 'title' => $str, 'canonical' => $str, 'image_id' => ['type' => 'integer', 'nullable' => true]]],
                        'terms' => $obj, 'meta' => $obj, 'links' => $obj,
                    ]],
                    'EntryInput' => ['type' => 'object', 'properties' => [
                        'title' => $str, 'content' => $str, 'excerpt' => $str, 'slug' => $str, 'status' => ['type' => 'string', 'enum' => ['publish', 'future', 'draft', 'pending', 'private', 'trash']],
                        'published_at' => $str, 'author_id' => $int, 'image_id' => $int, 'parent_id' => $int, 'order' => $int, 'comments' => ['type' => 'string', 'enum' => ['open', 'closed']],
                        'layout' => $str, 'password' => $str, 'meta' => $obj,
                        'seo' => ['type' => 'object', 'description' => 'The Search engines box: SEO title (≤120 characters; "" for “Title – Site”), meta description (plain text, ≤320 characters; "" to use the excerpt), canonical URL, social image (Media ID, 0 removes it) and noindex.', 'properties' => ['title' => $str, 'description' => $str, 'canonical' => $str, 'image_id' => ['type' => 'integer'], 'noindex' => ['type' => 'boolean']]],
                        'terms' => ['type' => 'object', 'description' => 'Term ids (or new tag names) by taxonomy: {"categories": [3], "tags": ["news"]}'],
                    ]],
                    'Term' => ['type' => 'object', 'properties' => ['id' => $int, 'name' => $str, 'slug' => $str, 'taxonomy' => $str, 'description' => $str, 'parent_id' => $int, 'count' => $int, 'url' => $str]],
                    'TermInput' => ['type' => 'object', 'properties' => ['name' => $str, 'slug' => $str, 'description' => $str, 'parent_id' => $int]],
                    'Media' => ['type' => 'object', 'properties' => ['id' => $int, 'title' => $str, 'alt' => $str, 'caption' => $str, 'description' => $str, 'kind' => $str, 'mime' => $str, 'url' => $str, 'filename' => $str, 'size' => $int, 'width' => $int, 'height' => $int, 'sizes' => $obj]],
                    'MediaInput' => ['type' => 'object', 'properties' => ['title' => $str, 'alt' => $str, 'caption' => $str, 'description' => $str]],
                    'Comment' => ['type' => 'object', 'properties' => ['id' => $int, 'entry_id' => $int, 'parent_id' => $int, 'user_id' => $int, 'author' => $obj, 'content' => ['type' => 'object', 'properties' => ['html' => $str, 'source' => $str]], 'status' => $str, 'created_at' => $str, 'url' => $str]],
                    'CommentInput' => ['type' => 'object', 'properties' => ['entry_id' => $int, 'parent_id' => $int, 'content' => $str, 'author_name' => $str, 'author_email' => $str, 'author_url' => $str, 'status' => $str]],
                    'User' => ['type' => 'object', 'properties' => ['id' => $int, 'name' => $str, 'username' => $str, 'website' => $str, 'bio' => $str, 'url' => $str, 'avatar' => $obj, 'email' => $str, 'role' => $str]],
                    'UserInput' => ['type' => 'object', 'properties' => ['username' => $str, 'email' => $str, 'password' => $str, 'name' => $str, 'first_name' => $str, 'last_name' => $str, 'website' => $str, 'bio' => $str, 'role' => $str, 'locale' => $str]],
                ],
            ],
        ]);
    }
}
