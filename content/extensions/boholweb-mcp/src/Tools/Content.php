<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp\Tools;

use App\Cms\Extensions\ExtensionManager;
use App\Cms\Extensions\TemplateManager;
use App\Sdk\Account;
use App\Sdk\Content as Cms;
use App\Sdk\Safe;
use App\Sdk\Setting;
use App\Sdk\Site;
use BoholwebMcp\Design\Flexi;
use BoholwebMcp\Plugin;
use BoholwebMcp\Probe;
use BoholwebMcp\Redact;
use BoholwebMcp\Rest;
use BoholwebMcp\Server;
use BoholwebMcp\Tool;
use BoholwebMcp\ToolError;

/** The site at a glance, content, terms, media and looking at pages. */
final class Content
{
    public static function tools(): array
    {
        $type = ['type' => 'string', 'description' => 'Content type: "page", "entry" (blog) or a custom type from site_overview.'];
        $id = ['type' => 'integer', 'required' => true];
        $page = ['type' => 'integer', 'default' => 1, 'minimum' => 1];

        return [
            new Tool('site_overview', 'Site overview', 'What this site is and what is on it: versions, active template, extensions, content types with counts, menus, front page, problems, and what this connection may do. Call it first.', [], fn (array $in, Server $s) => self::overview($s)),
            new Tool('list_content', 'List content', 'Pages, entries or custom content, newest first, drafts included when the account may see them.', [
                'type' => $type + ['default' => 'page'], 'search' => ['type' => 'string'],
                'status' => ['type' => 'string', 'enum' => ['any', 'publish', 'draft', 'pending', 'private', 'scheduled', 'trash'], 'default' => 'any'],
                'page' => $page, 'per_page' => ['type' => 'integer', 'default' => 30, 'minimum' => 1, 'maximum' => 100],
            ], fn (array $in) => self::list($in)),
            new Tool('get_content', 'Read content', 'One page or entry with its source HTML, terms, search-engine fields and whether it is a FlexiBuild design.', ['type' => $type + ['required' => true], 'id' => $id], fn (array $in) => self::read($in['type'], $in['id'])),
            new Tool('save_content', 'Create or change content', 'Create a page or entry (leave id out) or change one (give id; only the fields you send change). New content is a draft unless status says otherwise. Every save keeps a revision.', [
                'type' => $type + ['required' => true], 'id' => ['type' => 'integer'], 'title' => ['type' => 'string'],
                'content' => ['type' => 'string', 'description' => 'HTML. Shortcodes such as [gallery] are allowed.'], 'excerpt' => ['type' => 'string'], 'slug' => ['type' => 'string'],
                'status' => ['type' => 'string', 'enum' => ['draft', 'publish', 'pending', 'private', 'scheduled']], 'published_at' => ['type' => 'string', 'description' => 'ISO 8601, for a scheduled or backdated item.'],
                'parent_id' => ['type' => 'integer'], 'order' => ['type' => 'integer'], 'layout' => ['type' => 'string', 'description' => 'A page layout key of the active template (site_overview).'],
                'image_id' => ['type' => 'integer', 'description' => 'Featured image: a media id.'],
                'terms' => ['type' => 'object', 'description' => 'By taxonomy path, ids or names, e.g. {"categories": ["News"], "tags": ["sale"]}.'],
                'seo' => ['type' => 'object', 'description' => '{"title", "description", "canonical", "noindex", "image_id"}'],
                'meta' => ['type' => 'object', 'description' => 'Extra fields the content type exposes in the API.'],
            ], fn (array $in) => self::save($in), 'build', true),
            new Tool('trash_content', 'Move to trash', 'Move a page or entry to the trash. The owner can restore it in the admin.', ['type' => $type + ['required' => true], 'id' => $id], function (array $in) {
                Rest::send('DELETE', Rest::typePath($in['type']).'/'.$in['id']);

                return 'Moved to the trash.';
            }, 'build', true, true),
            new Tool('list_revisions', 'List revisions', 'Earlier versions of a page or entry.', ['type' => $type + ['required' => true], 'id' => $id], fn (array $in) => Rest::get(Rest::typePath($in['type']).'/'.$in['id'].'/revisions')->data),
            new Tool('restore_revision', 'Restore a revision', 'Put an earlier version of a page or entry back. The current one stays in the history.', ['type' => $type + ['required' => true], 'id' => $id, 'revision_id' => $id], function (array $in) {
                Rest::send('POST', Rest::typePath($in['type']).'/'.$in['id'].'/revisions/'.$in['revision_id'].'/restore');

                return 'Restored.';
            }, 'build', true),
            new Tool('list_terms', 'List categories or tags', 'Terms of a taxonomy with their ids, parents and counts.', ['taxonomy' => ['type' => 'string', 'default' => 'categories', 'description' => '"categories", "tags" or a custom taxonomy.'], 'search' => ['type' => 'string'], 'page' => $page], function (array $in) {
                $r = Rest::get(Rest::taxonomyPath($in['taxonomy']), ['search' => $in['search'] ?? '', 'page' => $in['page'], 'per_page' => 100]);

                return ['total' => $r->total, 'terms' => $r->data];
            }),
            new Tool('save_term', 'Create or change a category or tag', 'Create a term (leave id out) or change one.', [
                'taxonomy' => ['type' => 'string', 'required' => true], 'id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'slug' => ['type' => 'string'], 'description' => ['type' => 'string'], 'parent' => ['type' => 'integer'],
            ], function (array $in) {
                $path = Rest::taxonomyPath($in['taxonomy']);
                $body = array_diff_key($in, ['taxonomy' => 1, 'id' => 1]);

                return Rest::send(isset($in['id']) ? 'PATCH' : 'POST', $path.(isset($in['id']) ? '/'.$in['id'] : ''), $body)->data;
            }, 'build', true),
            new Tool('list_media', 'List media', 'Files in the Media Library with ids and addresses.', ['search' => ['type' => 'string'], 'kind' => ['type' => 'string', 'enum' => ['image', 'video', 'audio', 'document']], 'page' => $page], function (array $in) {
                $r = Rest::get('media', ['search' => $in['search'] ?? '', 'kind' => $in['kind'] ?? '', 'page' => $in['page'], 'per_page' => 40]);

                return ['total' => $r->total, 'pages' => $r->pages, 'media' => $r->data];
            }),
            new Tool('upload_media', 'Upload media', 'Add a file to the Media Library from a public web address or from base64 data, with alt text.', [
                'url' => ['type' => 'string', 'description' => 'Public https address of an image the site may use.'], 'base64' => ['type' => 'string', 'description' => 'The file itself (up to about 7 MB), when there is no address.'],
                'filename' => ['type' => 'string', 'required' => true, 'description' => 'For example team-photo.jpg'], 'alt' => ['type' => 'string'], 'title' => ['type' => 'string'],
            ], fn (array $in) => \BoholwebMcp\MediaUpload::run($in), 'build', true, false, true),
            new Tool('view_page', 'Open a page', 'Open a page of this site in a fresh request and get its status, title, headings, text, and any errors it wrote to the log. as_admin opens admin screens as the connected person (read only). Use it after every change.', [
                'path' => ['type' => 'string', 'required' => true, 'description' => 'For example /, /about or /admin/page/my-extension'],
                'as_admin' => ['type' => 'boolean', 'default' => false], 'html' => ['type' => 'boolean', 'default' => false, 'description' => 'Also return the HTML (and, for pages drawn in the browser, their data).'],
                'find' => ['type' => 'string', 'description' => 'Say whether this text is in the page, with what surrounds it.'],
            ], fn (array $in, Server $s) => self::view($in, $s)),
        ];
    }

    private static function overview(Server $s): array
    {
        $types = [];
        foreach ((array) Rest::get('types')->data as $name => $t) {
            $types[$name] = ['label' => $t['label'], 'taxonomies' => $t['taxonomies'], 'total' => Rest::get($t['api_path'], ['per_page' => 1, 'fields' => 'id', 'status' => 'publish'])->total];
        }
        $em = app(ExtensionManager::class);
        $tpl = app(TemplateManager::class)->active() ?? [];
        $active = [];
        foreach ($em->activeKeys() as $key) {
            if ($e = $em->get($key)) {
                $active[$e['slug']] = $e['name'].' '.$e['version'];
            }
        }
        $menus = [];
        foreach ((array) Rest::get('menu-locations')->data as $loc => $m) {
            $menus[$loc] = ['label' => $m['description'], 'menu_id' => $m['menu'] ?: null];
        }

        return [
            'site' => ['title' => Site::info('title'), 'tagline' => (string) Setting::get('site_tagline', ''), 'url' => Plugin::base(), 'language' => (string) Setting::get('site_language', 'en'), 'timezone' => (string) Setting::get('timezone', 'UTC')],
            'versions' => ['boholwebcms' => Site::version(), 'php' => PHP_VERSION, 'laravel' => app()->version()],
            'this_connection' => ['may' => $s->access(), 'acts_as' => Account::user()->username, 'role' => Account::user()->role, 'file_editing_off' => (bool) config('cms.disallow_file_edit'), 'installs_off' => (bool) config('cms.disallow_file_mods')],
            'front_page' => ['shows' => (string) Setting::get('home_shows', 'entries'), 'page_id' => ((int) Setting::get('home_page', 0)) ?: null, 'entries_page_id' => ((int) Setting::get('entries_page', 0)) ?: null],
            'template' => ['slug' => $tpl['slug'] ?? '', 'name' => $tpl['name'] ?? '', 'version' => $tpl['version'] ?? '', 'page_layouts' => $tpl['page_layouts'] ?? [], 'block_areas' => $tpl['regions'] ?? []],
            'page_builder' => Flexi::ready() ? 'FlexiBuild is active: design pages with save_page_design' : 'none: pages hold standard HTML content',
            'content_types' => $types, 'menu_locations' => $menus, 'active_extensions' => $active,
            'extension_problems' => array_map(fn ($m) => Redact::text((string) $m), $em->errors()),
        ];
    }

    private static function list(array $in): array
    {
        $r = Rest::get(Rest::typePath($in['type']), [
            'search' => $in['search'] ?? '', 'page' => $in['page'], 'per_page' => $in['per_page'],
            'status' => $in['status'] === 'any' ? (Account::can('entries.edit') || Account::can('pages.edit') ? 'any' : 'publish') : ($in['status'] === 'scheduled' ? 'future' : $in['status']),
            'fields' => 'id,title,slug,status,url,updated_at,parent_id,order',
        ]);

        return ['total' => $r->total, 'pages' => $r->pages, 'items' => $r->data];
    }

    private static function read(string $type, int $id): array
    {
        $canEdit = Account::can('entry.edit', $id);
        $e = (array) Rest::get(Rest::typePath($type).'/'.$id, ['view' => $canEdit ? 'edit' : '', 'expand' => 'terms'])->data;
        $e['flexibuild'] = Flexi::usedOn($id);
        if ($e['flexibuild']) {
            $e['content'] = 'This page is a FlexiBuild design. Read it with get_page_design.';
        }
        unset($e['links'], $e['password']);

        return $e;
    }

    private static function save(array $in): array
    {
        $path = Rest::typePath($in['type']);
        $id = $in['id'] ?? null;
        if ($id && isset($in['content']) && Flexi::usedOn($id)) {
            throw new ToolError('This page is a FlexiBuild design, so its content can\'t be replaced here. Use edit_page_design or save_page_design.');
        }
        $body = array_diff_key($in, ['type' => 1, 'id' => 1]);
        if (($body['status'] ?? '') === 'scheduled') {
            $body['status'] = 'future';
        }
        if (! $id) {
            if (trim($body['title'] ?? '') === '') {
                throw new ToolError('New content needs a title.');
            }
            $body += ['status' => 'draft'];
        }
        $e = (array) Rest::send($id ? 'PATCH' : 'POST', $path.($id ? '/'.$id : ''), $body)->data;

        return ['saved' => true, 'id' => $e['id'], 'title' => $e['title'], 'status' => $e['status'], 'slug' => $e['slug'], 'url' => $e['url'], 'edit_url' => Plugin::base().'/admin/content/'.rawurlencode($e['type']).'/'.$e['id'].'/edit'];
    }

    private static function view(array $in, Server $s): array
    {
        if ($in['as_admin']) {
            // Admin screens can show other people's details: the same bar as reading the code.
            if (! Plugin::allows($s->access(), 'code')) {
                throw new ToolError('Opening admin screens needs the access “Build the site and fix code”.');
            }
            if (! preg_match('#^(?:https?://[^/]+)?/?admin(?:[/?]|$)#i', $in['path'])) {
                throw new ToolError('as_admin is for /admin addresses.');
            }
        }
        $r = Probe::open($in['path'], $in['as_admin']);
        if ($r === null) {
            return ['opened' => false, 'why' => 'The server could not open its own address (a firewall, DNS or a single-process test server). Ask the person to look at the page, and use read_errors.'];
        }
        $out = ['status' => $r['status'], 'url' => $r['url']] + \BoholwebMcp\PageReader::read($r['html'], $in['html'], $in['find'] ?? '');
        if ($r['location'] !== '') {
            $out['redirects_to'] = $r['location'];
        }
        if ($r['errors']) {
            // Log entries name files and code: only for connections that may see code.
            $out['logged_errors'] = Plugin::allows($s->access(), 'code') ? $r['errors'] : count($r['errors']).' error(s) were written to the log.';
        }

        return $out;
    }
}
