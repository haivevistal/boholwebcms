<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\GraphQL;

use App\Sdk\Hook;
use GraphQL\Language\AST\BooleanValueNode;
use GraphQL\Language\AST\FloatValueNode;
use GraphQL\Language\AST\IntValueNode;
use GraphQL\Language\AST\ListValueNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\NullValueNode;
use GraphQL\Language\AST\ObjectValueNode;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Type\Definition\CustomScalarType;
use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Type\SchemaConfig;

/**
 * Builds the GraphQL schema from what the site has registered: every entry type and taxonomy that is in the
 * REST API (`'in_api' => true`) gets list and single fields — pages / page, products / product, categories / category —
 * next to the generic entries / entry, terms / term, media, comments, users, menus, settings, site and search.
 *
 * Every resolver goes through the REST API (see RestCaller), so permissions and output are the same.
 *
 * Extensions add fields with App\Sdk\GraphQL::query(), ::mutation() and ::type(), or the modifiers
 * graphql:query, graphql:mutation and graphql:types.
 */
final class SchemaBuilder
{
    /** @var array<string, Type> */
    private array $types = [];

    /**
     * @param array<string, array> $entryTypes name => ['name','label','api_path','hierarchical', …] (in_api only)
     * @param array<string, array> $taxonomies name => ['name','label','api_path','hierarchical','entry_types', …] (in_api only)
     */
    public function __construct(
        private RestCaller $rest,
        private array $entryTypes,
        private array $taxonomies,
    ) {
    }

    public function build(): Schema
    {
        $query = new ObjectType(['name' => 'Query', 'fields' => fn () => $this->queryFields()]);
        $mutation = new ObjectType(['name' => 'Mutation', 'fields' => fn () => $this->mutationFields()]);
        $extra = (array) Hook::process('graphql:types', \App\Sdk\GraphQL::registeredTypes($this), $this);

        return new Schema((new SchemaConfig())->setQuery($query)->setMutation($mutation)->setTypes(array_values(array_filter($extra, fn ($t) => $t instanceof Type))));
    }

    /* ================================================================ types */

    /** A named type, created once. Extensions use $builder->type('Entry') to point at core types. */
    public function type(string $name): Type
    {
        return $this->types[$name] ??= match ($name) {
            'JSON' => $this->jsonScalar(),
            'Entry' => $this->entryType(),
            'EntryConnection' => $this->connection('EntryConnection', 'Entry', 'Entries of one type, one page at a time.'),
            'Term' => $this->termType(),
            'TermConnection' => $this->connection('TermConnection', 'Term', 'Terms of one taxonomy, one page at a time.'),
            'MediaItem' => $this->mediaType(),
            'MediaConnection' => $this->connection('MediaConnection', 'MediaItem', 'Media library items.'),
            'Comment' => $this->commentType(),
            'CommentConnection' => $this->connection('CommentConnection', 'Comment', 'Comments.'),
            'User' => $this->userType(),
            'UserConnection' => $this->connection('UserConnection', 'User', 'Users.'),
            'Menu' => $this->menuType(),
            'MenuItem' => $this->menuItemType(),
            'MenuLocation' => $this->menuLocationType(),
            'ContentType' => $this->contentTypeType(),
            'Taxonomy' => $this->taxonomyType(),
            'Site' => $this->siteType(),
            'SearchResult' => $this->searchResultType(),
            'SearchConnection' => $this->connection('SearchConnection', 'SearchResult', 'Search results across public entry types.'),
            'DeleteResult' => new ObjectType(['name' => 'DeleteResult', 'fields' => [
                'deleted' => ['type' => Type::nonNull(Type::boolean()), 'description' => 'True when it was deleted for good; false when it was moved to the trash.'],
                'id' => Type::id(),
                'previous' => ['type' => $this->type('JSON'), 'description' => 'The item as it was (REST shape).'],
            ]]),
            'ContentFormat' => new EnumType(['name' => 'ContentFormat', 'values' => [
                'RENDERED' => ['value' => 'rendered', 'description' => 'HTML after shortcodes and modifiers — what visitors see.'],
                'RAW' => ['value' => 'raw', 'description' => 'The stored source (needs permission to edit the entry).'],
            ]]),
            'SortDirection' => new EnumType(['name' => 'SortDirection', 'values' => ['ASC' => ['value' => 'asc'], 'DESC' => ['value' => 'desc']]]),
            'EntrySort' => new EnumType(['name' => 'EntrySort', 'values' => [
                'PUBLISHED_AT' => ['value' => 'published_at'], 'UPDATED_AT' => ['value' => 'updated_at'], 'TITLE' => ['value' => 'title'],
                'SLUG' => ['value' => 'slug'], 'ID' => ['value' => 'id'], 'ORDER' => ['value' => 'order'], 'COMMENT_COUNT' => ['value' => 'comment_count'],
            ]]),
            'Seo' => new ObjectType(['name' => 'Seo', 'description' => 'What search engines get for an entry.', 'fields' => [
                'description' => ['type' => Type::string(), 'description' => 'The meta description: written in the Search engines box, or the excerpt, or the start of the content.'],
                'written' => ['type' => Type::string(), 'description' => 'The Search engines box as typed (with view: EDIT).'],
                'noindex' => ['type' => Type::boolean(), 'description' => 'Hidden from search engines and the sitemap.'],
                'title' => ['type' => Type::string(), 'description' => 'The SEO title typed in the box ("" = "Title – Site name").'],
                'canonical' => ['type' => Type::string(), 'description' => 'The canonical URL typed in the box ("" = the entry\'s own address).'],
                'imageId' => ['type' => Type::id(), 'description' => 'The social image (Media ID).', 'resolve' => fn (array $s) => $s['image_id'] ?? null],
            ]]),
            'Revision' => new ObjectType(['name' => 'Revision', 'description' => 'A saved state of an entry (newest first).', 'fields' => [
                'id' => Type::nonNull(Type::id()),
                'createdAt' => ['type' => Type::string(), 'resolve' => fn (array $r) => $r['created_at'] ?? null],
                'authorId' => ['type' => Type::id(), 'resolve' => fn (array $r) => $r['author_id'] ?? null],
                'author' => ['type' => Type::string(), 'description' => 'The name of who saved it.'],
                'note' => Type::string(),
                'current' => ['type' => Type::boolean(), 'description' => 'The newest revision: how the entry is now.'],
                'title' => Type::string(),
                'content' => ['type' => Type::string(), 'description' => 'With withContent: true.'],
                'excerpt' => Type::string(),
                'meta' => ['type' => $this->type('JSON'), 'description' => 'The revisioned meta fields (with withContent: true).'],
            ]]),
            'SeoInput' => new InputObjectType(['name' => 'SeoInput', 'fields' => [
                'description' => ['type' => Type::string(), 'description' => 'Plain text, at most 320 characters; "" to use the excerpt.'],
                'noindex' => Type::boolean(),
                'title' => ['type' => Type::string(), 'description' => 'SEO title, at most 120 characters; "" for "Title – Site name".'],
                'canonical' => ['type' => Type::string(), 'description' => 'An absolute http(s) URL; "" for the entry\'s own address.'],
                'imageId' => ['type' => Type::id(), 'description' => 'Media ID of the social image; 0 to remove it.'],
            ]]),
            'EntryInput' => $this->entryInputType(),
            'TermInput' => new InputObjectType(['name' => 'TermInput', 'fields' => [
                'name' => Type::string(), 'slug' => Type::string(), 'description' => Type::string(), 'parentId' => Type::id(),
            ]]),
            'MediaInput' => new InputObjectType(['name' => 'MediaInput', 'fields' => [
                'title' => Type::string(), 'alt' => Type::string(), 'caption' => Type::string(), 'description' => Type::string(),
            ]]),
            'CommentInput' => new InputObjectType(['name' => 'CommentInput', 'fields' => [
                'entryId' => Type::id(), 'parentId' => Type::id(), 'content' => Type::string(),
                'authorName' => Type::string(), 'authorEmail' => Type::string(), 'authorUrl' => Type::string(), 'status' => Type::string(),
            ]]),
            'UserInput' => new InputObjectType(['name' => 'UserInput', 'fields' => [
                'username' => Type::string(), 'email' => Type::string(), 'password' => Type::string(), 'name' => Type::string(),
                'firstName' => Type::string(), 'lastName' => Type::string(), 'website' => Type::string(), 'bio' => Type::string(),
                'role' => Type::string(), 'locale' => Type::string(),
            ]]),
            'MenuInput' => new InputObjectType(['name' => 'MenuInput', 'fields' => [
                'name' => Type::string(),
                'items' => ['type' => $this->type('JSON'), 'description' => 'The full item tree: [{type, object, object_id, title, url, target, classes, children}].'],
                'locations' => Type::listOf(Type::nonNull(Type::string())),
            ]]),
            default => \App\Sdk\GraphQL::registeredTypes($this)[$name] ?? throw new \InvalidArgumentException("Unknown GraphQL type {$name}."),
        };
    }

    private function jsonScalar(): CustomScalarType
    {
        $literal = function (Node $node) use (&$literal) {
            return match (true) {
                $node instanceof StringValueNode, $node instanceof BooleanValueNode => $node->value,
                $node instanceof IntValueNode => (int) $node->value,
                $node instanceof FloatValueNode => (float) $node->value,
                $node instanceof NullValueNode => null,
                $node instanceof ListValueNode => array_map(fn ($n) => $literal($n), iterator_to_array($node->values)),
                $node instanceof ObjectValueNode => array_combine(
                    array_map(fn ($f) => $f->name->value, iterator_to_array($node->fields)),
                    array_map(fn ($f) => $literal($f->value), iterator_to_array($node->fields))
                ),
                default => null,
            };
        };

        return new CustomScalarType([
            'name' => 'JSON',
            'description' => 'Any JSON value (objects, lists, strings, numbers, booleans).',
            'serialize' => fn ($v) => $v,
            'parseValue' => fn ($v) => $v,
            'parseLiteral' => fn (Node $node) => $literal($node),
        ]);
    }

    private function connection(string $name, string $node, string $description): ObjectType
    {
        return new ObjectType([
            'name' => $name,
            'description' => $description,
            'fields' => fn () => [
                'nodes' => Type::nonNull(Type::listOf(Type::nonNull($this->type($node)))),
                'total' => ['type' => Type::nonNull(Type::int()), 'description' => 'Items across all pages.'],
                'pages' => ['type' => Type::nonNull(Type::int()), 'description' => 'Number of pages.'],
                'page' => Type::nonNull(Type::int()),
                'perPage' => Type::nonNull(Type::int()),
                'hasNextPage' => Type::nonNull(Type::boolean()),
            ],
        ]);
    }

    private function entryType(): ObjectType
    {
        $pick = fn (string $key) => fn (array $e) => $e[$key] ?? null;

        return new ObjectType([
            'name' => 'Entry',
            'description' => 'An entry of any type: entry (post), page, product … The REST shape is in `raw`.',
            'fields' => fn () => [
                'id' => Type::nonNull(Type::id()),
                'type' => ['type' => Type::nonNull(Type::string()), 'description' => 'The entry type name, e.g. "entry", "page", "product".'],
                'slug' => Type::string(),
                'status' => Type::string(),
                'url' => Type::string(),
                'title' => Type::string(),
                'content' => [
                    'type' => Type::string(),
                    'args' => ['format' => ['type' => $this->type('ContentFormat'), 'defaultValue' => 'rendered']],
                    'resolve' => fn (array $e, array $a) => $a['format'] === 'raw' ? ($e['content']['source'] ?? null) : ($e['content']['html'] ?? null),
                ],
                'excerpt' => [
                    'type' => Type::string(),
                    'args' => ['format' => ['type' => $this->type('ContentFormat'), 'defaultValue' => 'rendered']],
                    'resolve' => fn (array $e, array $a) => $a['format'] === 'raw' ? ($e['excerpt']['source'] ?? null) : ($e['excerpt']['text'] ?? null),
                ],
                'isPasswordProtected' => ['type' => Type::boolean(), 'resolve' => fn (array $e) => (bool) ($e['content']['locked'] ?? false)],
                'publishedAt' => ['type' => Type::string(), 'resolve' => $pick('published_at')],
                'updatedAt' => ['type' => Type::string(), 'resolve' => $pick('updated_at')],
                'authorId' => ['type' => Type::id(), 'resolve' => $pick('author_id')],
                'author' => ['type' => $this->type('User'), 'resolve' => fn (array $e) => $e['expanded']['author'] ?? (! empty($e['author_id']) ? $this->tryGet('v1/users/'.$e['author_id']) : null)],
                'imageId' => ['type' => Type::id(), 'resolve' => $pick('image_id')],
                'image' => ['type' => $this->type('MediaItem'), 'description' => 'The featured image.', 'resolve' => fn (array $e) => $e['expanded']['image'] ?? (! empty($e['image_id']) ? $this->tryGet('v1/media/'.$e['image_id']) : null)],
                'parentId' => ['type' => Type::id(), 'resolve' => $pick('parent_id')],
                'parent' => ['type' => $this->type('Entry'), 'resolve' => fn (array $e) => ! empty($e['parent_id']) ? $this->tryGet('v1/'.$this->entryPath($e['type']).'/'.$e['parent_id'], ['expand' => 'author,image,terms']) : null],
                'children' => [
                    'type' => $this->type('EntryConnection'),
                    'description' => 'Child entries (hierarchical types such as pages).',
                    'args' => $this->pageArgs(),
                    'resolve' => fn (array $e, array $a) => $this->list('v1/'.$this->entryPath($e['type']), ['parent' => $e['id'], 'expand' => 'author,image,terms'] + $this->pageQuery($a)),
                ],
                'order' => Type::int(),
                'layout' => ['type' => Type::string(), 'description' => 'The page layout chosen in the editor.'],
                'commentStatus' => ['type' => Type::string(), 'resolve' => fn (array $e) => $e['comments']['status'] ?? null],
                'commentCount' => ['type' => Type::int(), 'resolve' => fn (array $e) => (int) ($e['comments']['count'] ?? 0)],
                'comments' => [
                    'type' => $this->type('CommentConnection'),
                    'args' => $this->pageArgs(),
                    'resolve' => fn (array $e, array $a) => $this->list('v1/comments', ['entry' => $e['id']] + $this->pageQuery($a)),
                ],
                'terms' => [
                    'type' => Type::nonNull(Type::listOf(Type::nonNull($this->type('Term')))),
                    'args' => ['taxonomy' => ['type' => Type::string(), 'description' => 'Only this taxonomy (name), e.g. "category".']],
                    'resolve' => fn (array $e, array $a) => array_values(array_filter((array) ($e['expanded']['terms'] ?? []), fn ($t) => empty($a['taxonomy']) || ($t['taxonomy'] ?? '') === $a['taxonomy'])),
                ],
                'seo' => ['type' => $this->type('Seo'), 'resolve' => fn (array $e) => $e['seo'] ?? null],
                'revisions' => [
                    'type' => Type::listOf(Type::nonNull($this->type('Revision'))),
                    'description' => 'Saved states, newest first (needs permission to edit the entry; null otherwise).',
                    'args' => ['first' => ['type' => Type::int(), 'defaultValue' => 20], 'withContent' => ['type' => Type::boolean(), 'defaultValue' => false]],
                    'resolve' => fn (array $e, array $a) => $this->tryGet('v1/'.$this->entryPath($e['type']).'/'.(int) $e['id'].'/revisions',
                        array_filter(['per_page' => max(1, min(100, (int) $a['first'])), 'with' => $a['withContent'] ? 'content' : null])),
                ],
                'meta' => ['type' => $this->type('JSON'), 'description' => 'Public meta fields (and every editable one with view: EDIT).'],
                'metaValue' => ['type' => $this->type('JSON'), 'args' => ['key' => Type::nonNull(Type::string())], 'resolve' => fn (array $e, array $a) => ((array) ($e['meta'] ?? []))[$a['key']] ?? null],
                'raw' => ['type' => $this->type('JSON'), 'description' => 'The entry exactly as the REST API returns it.', 'resolve' => fn (array $e) => $e],
            ] + $this->extraFields('Entry'),
        ]);
    }

    private function termType(): ObjectType
    {
        return new ObjectType([
            'name' => 'Term',
            'description' => 'A category, tag, or term of any taxonomy.',
            'fields' => fn () => [
                'id' => Type::nonNull(Type::id()),
                'name' => Type::string(),
                'slug' => Type::string(),
                'taxonomy' => Type::string(),
                'description' => Type::string(),
                'parentId' => ['type' => Type::id(), 'resolve' => fn (array $t) => $t['parent_id'] ?? null],
                'parent' => ['type' => $this->type('Term'), 'resolve' => fn (array $t) => ! empty($t['parent_id']) ? $this->tryGet('v1/'.$this->taxonomyPath($t['taxonomy']).'/'.$t['parent_id']) : null],
                'count' => Type::int(),
                'url' => Type::string(),
                'entries' => [
                    'type' => $this->type('EntryConnection'),
                    'description' => 'Entries with this term.',
                    'args' => $this->pageArgs() + ['type' => ['type' => Type::string(), 'description' => 'Entry type name (default: the first type of the taxonomy).']],
                    'resolve' => function (array $t, array $a) {
                        $tax = $this->taxonomies[$t['taxonomy']] ?? null;
                        $type = $a['type'] ?? ($tax['entry_types'][0] ?? 'entry');

                        return $this->list('v1/'.$this->entryPath($type), ['terms' => [$tax['api_path'] ?? $t['taxonomy'] => $t['id']], 'expand' => 'author,image,terms'] + $this->pageQuery($a));
                    },
                ],
                'raw' => ['type' => $this->type('JSON'), 'resolve' => fn (array $t) => $t],
            ] + $this->extraFields('Term'),
        ]);
    }

    private function mediaType(): ObjectType
    {
        return new ObjectType([
            'name' => 'MediaItem',
            'fields' => fn () => [
                'id' => Type::nonNull(Type::id()),
                'title' => Type::string(), 'alt' => Type::string(), 'caption' => Type::string(), 'description' => Type::string(),
                'kind' => ['type' => Type::string(), 'description' => 'image, video, audio or file'],
                'mime' => Type::string(), 'url' => Type::string(), 'filename' => Type::string(),
                'size' => ['type' => Type::int(), 'description' => 'Bytes.'],
                'width' => Type::int(), 'height' => Type::int(),
                'sizes' => ['type' => $this->type('JSON'), 'description' => 'URLs of the generated sizes, e.g. {"thumbnail": "…", "large": "…"}.'],
                'sizeUrl' => ['type' => Type::string(), 'args' => ['size' => Type::nonNull(Type::string())], 'resolve' => fn (array $m, array $a) => ((array) ($m['sizes'] ?? []))[$a['size']] ?? ($m['url'] ?? null)],
                'createdAt' => ['type' => Type::string(), 'resolve' => fn (array $m) => $m['created_at'] ?? null],
                'raw' => ['type' => $this->type('JSON'), 'resolve' => fn (array $m) => $m],
            ] + $this->extraFields('MediaItem'),
        ]);
    }

    private function commentType(): ObjectType
    {
        return new ObjectType([
            'name' => 'Comment',
            'fields' => fn () => [
                'id' => Type::nonNull(Type::id()),
                'entryId' => ['type' => Type::id(), 'resolve' => fn (array $c) => $c['entry_id'] ?? null],
                'parentId' => ['type' => Type::id(), 'resolve' => fn (array $c) => $c['parent_id'] ?? null],
                'authorName' => ['type' => Type::string(), 'resolve' => fn (array $c) => $c['author']['name'] ?? null],
                'authorUrl' => ['type' => Type::string(), 'resolve' => fn (array $c) => $c['author']['url'] ?? null],
                'authorAvatar' => ['type' => Type::string(), 'resolve' => fn (array $c) => $c['author']['avatar'] ?? null],
                'authorEmail' => ['type' => Type::string(), 'description' => 'Moderators only.', 'resolve' => fn (array $c) => $c['author']['email'] ?? null],
                'content' => [
                    'type' => Type::string(),
                    'args' => ['format' => ['type' => $this->type('ContentFormat'), 'defaultValue' => 'rendered']],
                    'resolve' => fn (array $c, array $a) => $a['format'] === 'raw' ? ($c['content']['source'] ?? null) : ($c['content']['html'] ?? null),
                ],
                'status' => Type::string(),
                'createdAt' => ['type' => Type::string(), 'resolve' => fn (array $c) => $c['created_at'] ?? null],
                'url' => Type::string(),
                'raw' => ['type' => $this->type('JSON'), 'resolve' => fn (array $c) => $c],
            ] + $this->extraFields('Comment'),
        ]);
    }

    private function userType(): ObjectType
    {
        $avatar = fn (array $u) => is_array($u['avatar'] ?? null) ? ($u['avatar']['large'] ?? null) : ($u['avatar'] ?? null);

        return new ObjectType([
            'name' => 'User',
            'description' => 'A user. Email, role and names are only filled for people allowed to see them.',
            'fields' => fn () => [
                'id' => Type::nonNull(Type::id()),
                'name' => Type::string(), 'username' => Type::string(), 'website' => Type::string(), 'bio' => Type::string(), 'url' => Type::string(),
                'avatar' => ['type' => Type::string(), 'resolve' => $avatar],
                'email' => Type::string(),
                'firstName' => ['type' => Type::string(), 'resolve' => fn (array $u) => $u['first_name'] ?? null],
                'lastName' => ['type' => Type::string(), 'resolve' => fn (array $u) => $u['last_name'] ?? null],
                'role' => Type::string(),
                'locale' => Type::string(),
                'createdAt' => ['type' => Type::string(), 'resolve' => fn (array $u) => $u['created_at'] ?? null],
                'entries' => [
                    'type' => $this->type('EntryConnection'),
                    'args' => $this->pageArgs() + ['type' => ['type' => Type::string(), 'defaultValue' => 'entry']],
                    'resolve' => fn (array $u, array $a) => $this->list('v1/'.$this->entryPath($a['type']), ['author' => $u['id'], 'expand' => 'author,image,terms'] + $this->pageQuery($a)),
                ],
                'raw' => ['type' => $this->type('JSON'), 'resolve' => fn (array $u) => $u],
            ] + $this->extraFields('User'),
        ]);
    }

    private function menuItemType(): ObjectType
    {
        return new ObjectType([
            'name' => 'MenuItem',
            'fields' => fn () => [
                'id' => Type::string(),
                'title' => Type::string(),
                'url' => Type::string(),
                'target' => Type::string(),
                'classes' => ['type' => Type::string(), 'resolve' => fn (array $i) => is_array($i['classes'] ?? null) ? implode(' ', $i['classes']) : ($i['classes'] ?? null)],
                'type' => ['type' => Type::string(), 'description' => 'entry_type, taxonomy or custom.'],
                'object' => ['type' => Type::string(), 'description' => 'The entry type or taxonomy it points at.'],
                'objectId' => ['type' => Type::id(), 'resolve' => fn (array $i) => $i['object_id'] ?? null],
                'children' => ['type' => Type::nonNull(Type::listOf(Type::nonNull($this->type('MenuItem')))), 'resolve' => fn (array $i) => (array) ($i['children'] ?? [])],
            ],
        ]);
    }

    private function menuType(): ObjectType
    {
        return new ObjectType(['name' => 'Menu', 'fields' => fn () => [
            'id' => Type::nonNull(Type::id()),
            'name' => Type::string(),
            'locations' => Type::listOf(Type::nonNull(Type::string())),
            'items' => Type::nonNull(Type::listOf(Type::nonNull($this->type('MenuItem')))),
        ]]);
    }

    private function menuLocationType(): ObjectType
    {
        return new ObjectType(['name' => 'MenuLocation', 'fields' => fn () => [
            'name' => Type::nonNull(Type::string()),
            'description' => Type::string(),
            'menuId' => ['type' => Type::id(), 'resolve' => fn (array $l) => $l['menu'] ?: null],
            'items' => ['type' => Type::nonNull(Type::listOf(Type::nonNull($this->type('MenuItem')))), 'resolve' => fn (array $l) => (array) ($l['items'] ?? [])],
        ]]);
    }

    private function contentTypeType(): ObjectType
    {
        return new ObjectType(['name' => 'ContentType', 'description' => 'An entry type: entry, page, product …', 'fields' => fn () => [
            'name' => Type::nonNull(Type::string()), 'label' => Type::string(), 'description' => Type::string(),
            'hierarchical' => Type::boolean(), 'archive' => Type::boolean(),
            'apiPath' => ['type' => Type::string(), 'resolve' => fn (array $t) => $t['api_path'] ?? null],
            'graphqlField' => ['type' => Type::string(), 'description' => 'The query field that lists this type.', 'resolve' => fn (array $t) => $this->listFieldName($t['api_path'] ?? $t['name'])],
            'features' => Type::listOf(Type::string()),
            'taxonomies' => Type::listOf(Type::string()),
            'labels' => $this->type('JSON'),
        ]]);
    }

    private function taxonomyType(): ObjectType
    {
        return new ObjectType(['name' => 'Taxonomy', 'fields' => fn () => [
            'name' => Type::nonNull(Type::string()), 'label' => Type::string(), 'hierarchical' => Type::boolean(),
            'apiPath' => ['type' => Type::string(), 'resolve' => fn (array $t) => $t['api_path'] ?? null],
            'entryTypes' => ['type' => Type::listOf(Type::string()), 'resolve' => fn (array $t) => $t['entry_types'] ?? []],
            'labels' => $this->type('JSON'),
        ]]);
    }

    private function siteType(): ObjectType
    {
        return new ObjectType(['name' => 'Site', 'fields' => fn () => [
            'title' => Type::string(), 'tagline' => Type::string(), 'url' => Type::string(), 'language' => Type::string(),
            'timezone' => Type::string(), 'cmsVersion' => Type::string(),
            'homeShows' => ['type' => Type::string(), 'description' => '"entries" (latest entries) or "page" (a static page).'],
            'homePageId' => Type::id(), 'entriesPageId' => Type::id(),
        ] + $this->extraFields('Site')]);
    }

    private function searchResultType(): ObjectType
    {
        return new ObjectType(['name' => 'SearchResult', 'fields' => fn () => [
            'id' => Type::nonNull(Type::id()), 'title' => Type::string(), 'url' => Type::string(), 'type' => Type::string(),
            'entry' => ['type' => $this->type('Entry'), 'resolve' => fn (array $r) => $this->tryGet('v1/'.$this->entryPath($r['type']).'/'.$r['id'], ['expand' => 'author,image,terms'])],
        ]]);
    }

    private function entryInputType(): InputObjectType
    {
        return new InputObjectType(['name' => 'EntryInput', 'description' => 'Fields to set; leave out what should not change.', 'fields' => [
            'title' => Type::string(),
            'content' => ['type' => Type::string(), 'description' => 'HTML.'],
            'excerpt' => Type::string(),
            'status' => ['type' => Type::string(), 'description' => 'publish, draft, pending, private, future or trash.'],
            'slug' => Type::string(),
            'publishedAt' => Type::string(),
            'parentId' => Type::id(),
            'order' => Type::int(),
            'layout' => Type::string(),
            'commentStatus' => ['type' => Type::string(), 'description' => 'open or closed.'],
            'imageId' => Type::id(),
            'password' => Type::string(),
            'authorId' => Type::id(),
            'terms' => ['type' => $this->type('JSON'), 'description' => 'By taxonomy api path: {"categories": [3], "tags": ["news"]}.'],
            'seo' => ['type' => $this->type('SeoInput'), 'description' => 'The Search engines box.'],
            'meta' => ['type' => $this->type('JSON'), 'description' => 'Meta fields to save: {"_price": 12.5}.'],
        ]]);
    }

    /* =============================================================== query */

    private function queryFields(): array
    {
        $fields = [
            'site' => ['type' => Type::nonNull($this->type('Site')), 'resolve' => fn () => \App\Sdk\GraphQL::siteInfo()],
            'viewer' => ['type' => $this->type('User'), 'description' => 'The signed-in user (API key or login), or null.', 'resolve' => fn () => $this->tryGet('v1/users/me', ['view' => 'edit'], true)],
            'entries' => [
                'type' => $this->type('EntryConnection'),
                'description' => 'Entries of one type. Filters are those of GET /api/v1/{type}.',
                'args' => ['type' => ['type' => Type::string(), 'defaultValue' => 'entry', 'description' => 'Entry type name: entry, page, product …']] + $this->entryListArgs(),
                'resolve' => fn ($root, array $a) => $this->entryList($a['type'], $a),
            ],
            'entry' => [
                'type' => $this->type('Entry'),
                'description' => 'One entry by id, or by slug (with its type).',
                'args' => ['id' => Type::id(), 'slug' => Type::string(), 'type' => ['type' => Type::string(), 'defaultValue' => 'entry'], 'view' => $this->viewArg()],
                'resolve' => fn ($root, array $a) => $this->entryOne($a['type'], $a),
            ],
            'terms' => [
                'type' => $this->type('TermConnection'),
                'args' => ['taxonomy' => ['type' => Type::string(), 'defaultValue' => 'category']] + $this->termListArgs(),
                'resolve' => fn ($root, array $a) => $this->termList($a['taxonomy'], $a),
            ],
            'term' => [
                'type' => $this->type('Term'),
                'args' => ['id' => Type::id(), 'slug' => Type::string(), 'taxonomy' => ['type' => Type::string(), 'defaultValue' => 'category']],
                'resolve' => fn ($root, array $a) => $this->termOne($a['taxonomy'], $a),
            ],
            'media' => [
                'type' => $this->type('MediaConnection'),
                'args' => $this->pageArgs() + ['search' => Type::string(), 'kind' => Type::string(), 'mime' => Type::string()],
                'resolve' => fn ($root, array $a) => $this->list('v1/media', $this->only($a, ['search', 'kind', 'mime']) + $this->pageQuery($a)),
            ],
            'mediaItem' => ['type' => $this->type('MediaItem'), 'args' => ['id' => Type::nonNull(Type::id())], 'resolve' => fn ($root, array $a) => $this->tryGet('v1/media/'.(int) $a['id'])],
            'comments' => [
                'type' => $this->type('CommentConnection'),
                'args' => $this->pageArgs() + ['entryId' => Type::id(), 'status' => Type::string(), 'search' => Type::string()],
                'resolve' => fn ($root, array $a) => $this->list('v1/comments', array_filter(['entry' => $a['entryId'] ?? null, 'status' => $a['status'] ?? null, 'search' => $a['search'] ?? null], fn ($v) => $v !== null) + $this->pageQuery($a)),
            ],
            'comment' => ['type' => $this->type('Comment'), 'args' => ['id' => Type::nonNull(Type::id())], 'resolve' => fn ($root, array $a) => $this->tryGet('v1/comments/'.(int) $a['id'])],
            'users' => [
                'type' => $this->type('UserConnection'),
                'args' => $this->pageArgs() + ['search' => Type::string(), 'role' => Type::string()],
                'resolve' => fn ($root, array $a) => $this->list('v1/users', $this->only($a, ['search', 'role']) + $this->pageQuery($a)),
            ],
            'user' => ['type' => $this->type('User'), 'args' => ['id' => Type::nonNull(Type::id()), 'view' => $this->viewArg()], 'resolve' => fn ($root, array $a) => $this->tryGet('v1/users/'.(int) $a['id'], $this->only($a, ['view']))],
            'menus' => ['type' => Type::listOf(Type::nonNull($this->type('Menu'))), 'resolve' => fn () => array_values((array) $this->get('v1/menus')->data)],
            'menu' => ['type' => $this->type('Menu'), 'args' => ['id' => Type::nonNull(Type::id())], 'resolve' => fn ($root, array $a) => $this->tryGet('v1/menus/'.(int) $a['id'])],
            'menuLocations' => ['type' => Type::listOf(Type::nonNull($this->type('MenuLocation'))), 'resolve' => fn () => array_values((array) $this->get('v1/menu-locations')->data)],
            'menuLocation' => [
                'type' => $this->type('MenuLocation'),
                'description' => 'A menu location with its resolved items, e.g. menuLocation(name: "primary").',
                'args' => ['name' => Type::nonNull(Type::string())],
                'resolve' => fn ($root, array $a) => ((array) $this->get('v1/menu-locations')->data)[$a['name']] ?? null,
            ],
            'contentTypes' => ['type' => Type::listOf(Type::nonNull($this->type('ContentType'))), 'resolve' => fn () => array_values((array) $this->get('v1/types')->data)],
            'taxonomies' => ['type' => Type::listOf(Type::nonNull($this->type('Taxonomy'))), 'resolve' => fn () => array_values((array) $this->get('v1/taxonomies')->data)],
            'settings' => ['type' => $this->type('JSON'), 'description' => 'Every option on the Settings screens (administrators).', 'resolve' => fn () => $this->get('v1/settings')->data],
            'search' => [
                'type' => $this->type('SearchConnection'),
                'args' => $this->pageArgs() + ['query' => Type::nonNull(Type::string()), 'types' => Type::listOf(Type::nonNull(Type::string()))],
                'resolve' => fn ($root, array $a) => $this->list('v1/search', ['search' => $a['query']] + (! empty($a['types']) ? ['types' => implode(',', $a['types'])] : []) + $this->pageQuery($a)),
            ],
            'rest' => [
                'type' => $this->type('JSON'),
                'description' => 'Read any REST endpoint, including extension endpoints: rest(path: "simple-shop/v1/orders", query: {status: "paid"}).',
                'args' => ['path' => Type::nonNull(Type::string()), 'query' => $this->type('JSON')],
                'resolve' => fn ($root, array $a) => $this->get($this->restPath($a['path']), (array) ($a['query'] ?? []))->data,
            ],
        ];

        // pages / page, products / product, categories / category … for every type and taxonomy in the API.
        foreach ($this->entryTypes as $name => $t) {
            $list = $this->listFieldName($t['api_path']);
            $one = $this->singleFieldName($name);
            $fields[$list] ??= [
                'type' => $this->type('EntryConnection'),
                'description' => ($t['label'] ?? $name).' (entry type "'.$name.'").',
                'args' => $this->entryListArgs(),
                'resolve' => fn ($root, array $a) => $this->entryList($name, $a),
            ];
            $fields[$one] ??= [
                'type' => $this->type('Entry'),
                'description' => 'One '.$name.' by id or slug.',
                'args' => ['id' => Type::id(), 'slug' => Type::string(), 'view' => $this->viewArg()],
                'resolve' => fn ($root, array $a) => $this->entryOne($name, $a),
            ];
        }
        foreach ($this->taxonomies as $name => $t) {
            $list = $this->listFieldName($t['api_path']);
            $one = $this->singleFieldName($name);
            $fields[$list] ??= ['type' => $this->type('TermConnection'), 'args' => $this->termListArgs(), 'resolve' => fn ($root, array $a) => $this->termList($name, $a)];
            $fields[$one] ??= ['type' => $this->type('Term'), 'args' => ['id' => Type::id(), 'slug' => Type::string()], 'resolve' => fn ($root, array $a) => $this->termOne($name, $a)];
        }

        return (array) Hook::process('graphql:query', $fields + \App\Sdk\GraphQL::registeredFields('query', $this), $this);
    }

    /* ============================================================ mutation */

    private function mutationFields(): array
    {
        $entryInput = Type::nonNull($this->type('EntryInput'));
        $fields = [
            'createEntry' => [
                'type' => $this->type('Entry'),
                'args' => ['type' => ['type' => Type::string(), 'defaultValue' => 'entry'], 'input' => $entryInput],
                'resolve' => fn ($root, array $a) => $this->write('POST', 'v1/'.$this->entryPath($a['type']), $this->entryBody($a['input'])),
            ],
            'updateEntry' => [
                'type' => $this->type('Entry'),
                'args' => ['id' => Type::nonNull(Type::id()), 'type' => ['type' => Type::string(), 'description' => 'Not needed: found from the id.'], 'input' => $entryInput],
                'resolve' => fn ($root, array $a) => $this->write('PATCH', 'v1/'.$this->entryPath($a['type'] ?? $this->typeOfEntry((int) $a['id'])).'/'.(int) $a['id'], $this->entryBody($a['input'])),
            ],
            'restoreRevision' => [
                'type' => $this->type('Entry'),
                'description' => 'Put an entry back the way a revision has it (title, content, excerpt, revisioned meta). The current state stays in the history.',
                'args' => ['entryId' => Type::nonNull(Type::id()), 'revisionId' => Type::nonNull(Type::id()), 'type' => Type::string()],
                'resolve' => fn ($root, array $a) => $this->write('POST', 'v1/'.$this->entryPath($a['type'] ?? $this->typeOfEntry((int) $a['entryId'])).'/'.(int) $a['entryId'].'/revisions/'.(int) $a['revisionId'].'/restore'),
            ],
            'deleteEntry' => [
                'type' => $this->type('DeleteResult'),
                'description' => 'Moves the entry to the trash, or deletes it for good with force: true.',
                'args' => ['id' => Type::nonNull(Type::id()), 'type' => Type::string(), 'force' => ['type' => Type::boolean(), 'defaultValue' => false]],
                'resolve' => function ($root, array $a) {
                    $r = $this->write('DELETE', 'v1/'.$this->entryPath($a['type'] ?? $this->typeOfEntry((int) $a['id'])).'/'.(int) $a['id'], [], ['force' => $a['force'] ? 'true' : 'false']);

                    return ['deleted' => (bool) ($r['deleted'] ?? false), 'id' => $a['id'], 'previous' => $r['previous'] ?? $r];
                },
            ],
            'createTerm' => [
                'type' => $this->type('Term'),
                'args' => ['taxonomy' => ['type' => Type::string(), 'defaultValue' => 'category'], 'input' => Type::nonNull($this->type('TermInput'))],
                'resolve' => fn ($root, array $a) => $this->write('POST', 'v1/'.$this->taxonomyPath($a['taxonomy']), self::snake($a['input'])),
            ],
            'updateTerm' => [
                'type' => $this->type('Term'),
                'args' => ['taxonomy' => ['type' => Type::string(), 'defaultValue' => 'category'], 'id' => Type::nonNull(Type::id()), 'input' => Type::nonNull($this->type('TermInput'))],
                'resolve' => fn ($root, array $a) => $this->write('PATCH', 'v1/'.$this->taxonomyPath($a['taxonomy']).'/'.(int) $a['id'], self::snake($a['input'])),
            ],
            'deleteTerm' => [
                'type' => $this->type('DeleteResult'),
                'args' => ['taxonomy' => ['type' => Type::string(), 'defaultValue' => 'category'], 'id' => Type::nonNull(Type::id())],
                'resolve' => fn ($root, array $a) => ['id' => $a['id']] + $this->write('DELETE', 'v1/'.$this->taxonomyPath($a['taxonomy']).'/'.(int) $a['id']),
            ],
            'updateMediaItem' => [
                'type' => $this->type('MediaItem'),
                'description' => 'Change title, alt text, caption or description. Upload files with POST /api/v1/media.',
                'args' => ['id' => Type::nonNull(Type::id()), 'input' => Type::nonNull($this->type('MediaInput'))],
                'resolve' => fn ($root, array $a) => $this->write('PATCH', 'v1/media/'.(int) $a['id'], $a['input']),
            ],
            'deleteMediaItem' => [
                'type' => $this->type('DeleteResult'),
                'args' => ['id' => Type::nonNull(Type::id())],
                'resolve' => fn ($root, array $a) => ['id' => $a['id']] + $this->write('DELETE', 'v1/media/'.(int) $a['id']),
            ],
            'createComment' => [
                'type' => $this->type('Comment'),
                'description' => 'Anyone can comment where comments are open; the Discussion settings decide whether it waits for approval.',
                'args' => ['input' => Type::nonNull($this->type('CommentInput'))],
                'resolve' => fn ($root, array $a) => $this->write('POST', 'v1/comments', self::commentBody($a['input'])),
            ],
            'updateComment' => [
                'type' => $this->type('Comment'),
                'args' => ['id' => Type::nonNull(Type::id()), 'input' => Type::nonNull($this->type('CommentInput'))],
                'resolve' => fn ($root, array $a) => $this->write('PATCH', 'v1/comments/'.(int) $a['id'], self::commentBody($a['input'])),
            ],
            'deleteComment' => [
                'type' => $this->type('DeleteResult'),
                'args' => ['id' => Type::nonNull(Type::id()), 'force' => ['type' => Type::boolean(), 'defaultValue' => false]],
                'resolve' => fn ($root, array $a) => ['id' => $a['id']] + $this->write('DELETE', 'v1/comments/'.(int) $a['id'], [], ['force' => $a['force'] ? 'true' : 'false']),
            ],
            'createUser' => [
                'type' => $this->type('User'),
                'args' => ['input' => Type::nonNull($this->type('UserInput'))],
                'resolve' => fn ($root, array $a) => $this->write('POST', 'v1/users', self::snake($a['input'])),
            ],
            'updateUser' => [
                'type' => $this->type('User'),
                'description' => 'id "me" (or leave it out) for the signed-in user.',
                'args' => ['id' => ['type' => Type::id(), 'defaultValue' => 'me'], 'input' => Type::nonNull($this->type('UserInput'))],
                'resolve' => fn ($root, array $a) => $this->write('PATCH', 'v1/users/'.($a['id'] === 'me' ? 'me' : (int) $a['id']), self::snake($a['input'])),
            ],
            'deleteUser' => [
                'type' => $this->type('DeleteResult'),
                'args' => ['id' => Type::nonNull(Type::id()), 'reassignTo' => ['type' => Type::id(), 'description' => 'Give their content to this user.']],
                'resolve' => fn ($root, array $a) => ['id' => $a['id']] + $this->write('DELETE', 'v1/users/'.(int) $a['id'], [], array_filter(['force' => 'true', 'reassign' => $a['reassignTo'] ?? null])),
            ],
            'updateMenu' => [
                'type' => $this->type('Menu'),
                'args' => ['id' => Type::nonNull(Type::id()), 'input' => Type::nonNull($this->type('MenuInput'))],
                'resolve' => fn ($root, array $a) => $this->write('PATCH', 'v1/menus/'.(int) $a['id'], array_filter($a['input'], fn ($v) => $v !== null)),
            ],
            'updateSettings' => [
                'type' => $this->type('JSON'),
                'description' => 'Change settings (administrators): updateSettings(input: {site_title: "Bohol Dive Co"}). Returns every setting.',
                'args' => ['input' => Type::nonNull($this->type('JSON'))],
                'resolve' => fn ($root, array $a) => $this->write('PATCH', 'v1/settings', (array) $a['input']),
            ],
            'restCall' => [
                'type' => $this->type('JSON'),
                'description' => 'Call any REST endpoint that changes something, including extension endpoints.',
                'args' => ['method' => ['type' => Type::string(), 'defaultValue' => 'POST'], 'path' => Type::nonNull(Type::string()), 'body' => $this->type('JSON'), 'query' => $this->type('JSON')],
                'resolve' => function ($root, array $a) {
                    $method = strtoupper((string) $a['method']);
                    if (! in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                        throw new RestCallException('method must be POST, PUT, PATCH or DELETE (use the rest query field to read).', 'invalid_params', 400);
                    }

                    return $this->write($method, $this->restPath($a['path']), (array) ($a['body'] ?? []), (array) ($a['query'] ?? []));
                },
            ],
        ];

        return (array) Hook::process('graphql:mutation', $fields + \App\Sdk\GraphQL::registeredFields('mutation', $this), $this);
    }

    /* ============================================================= helpers */

    /** GET through REST. */
    public function get(string $path, array $query = []): RestResult
    {
        return $this->rest->call('GET', $path, $query);
    }

    /** GET, but null when it isn't there or isn't allowed (for optional fields like author, parent, image). */
    public function tryGet(string $path, array $query = [], bool $anonymousOk = false): ?array
    {
        try {
            $data = $this->get($path, $query)->data;

            return is_array($data) ? $data : null;
        } catch (RestCallException $e) {
            if (in_array($e->status, [401, 403, 404], true)) {
                return null;
            }
            throw $e;
        }
    }

    /** A paged list → connection. */
    public function list(string $path, array $query): array
    {
        $result = $this->get($path, $query);
        $nodes = array_values(array_filter((array) $result->data, 'is_array'));
        $perPage = (int) ($query['per_page'] ?? 10);
        $page = (int) ($query['page'] ?? 1);
        $total = $result->total ?? count($nodes);
        $pages = $result->pages ?? (int) ceil($total / max(1, $perPage));

        return ['nodes' => $nodes, 'total' => $total, 'pages' => $pages, 'page' => $page, 'perPage' => $perPage, 'hasNextPage' => $page < $pages];
    }

    /** POST / PATCH / DELETE through REST (mutations). */
    public function write(string $method, string $path, array $body = [], array $query = []): mixed
    {
        \App\Sdk\GraphQL::assertCanWrite();

        return $this->rest->call($method, $path, $query, $body)->data;
    }

    private function entryList(string $type, array $a): array
    {
        $q = ['expand' => 'author,image,terms'] + $this->pageQuery($a);
        foreach (['search', 'view'] as $k) {
            if (isset($a[$k])) {
                $q[$k] = $a[$k];
            }
        }
        foreach (['status', 'author', 'parent', 'ids', 'exclude', 'slug'] as $k) {
            if (! empty($a[$k])) {
                $q[$k] = implode(',', (array) $a[$k]);
            }
        }
        foreach (['after', 'before', 'sort', 'direction'] as $k) {
            if (! empty($a[$k])) {
                $q[$k] = $a[$k];
            }
        }
        if (! empty($a['terms'])) {
            $q['terms'] = array_map(fn ($ids) => is_array($ids) ? implode(',', $ids) : $ids, (array) $a['terms']);
        }

        return $this->list('v1/'.$this->entryPath($type), $q);
    }

    private function entryOne(string $type, array $a): ?array
    {
        $q = ['expand' => 'author,image,terms'] + $this->only($a, ['view']);
        if (! empty($a['id'])) {
            return $this->tryGet('v1/'.$this->entryPath($type).'/'.(int) $a['id'], $q);
        }
        if (! empty($a['slug'])) {
            $status = ($a['view'] ?? null) === 'edit' ? ['status' => 'any'] : [];
            $nodes = $this->list('v1/'.$this->entryPath($type), $q + $status + ['slug' => $a['slug'], 'per_page' => 1])['nodes'];

            return $nodes[0] ?? null;
        }
        throw new RestCallException('Pass id or slug.', 'invalid_params', 400);
    }

    private function termList(string $taxonomy, array $a): array
    {
        $q = $this->only($a, ['search', 'sort', 'direction']) + $this->pageQuery($a);
        if (array_key_exists('parent', $a) && $a['parent'] !== null) {
            $q['parent'] = (int) $a['parent'];
        }
        if (! empty($a['nonEmpty'])) {
            $q['non_empty'] = 1;
        }
        foreach (['slug', 'ids'] as $k) {
            if (! empty($a[$k])) {
                $q[$k] = implode(',', (array) $a[$k]);
            }
        }

        return $this->list('v1/'.$this->taxonomyPath($taxonomy), $q);
    }

    private function termOne(string $taxonomy, array $a): ?array
    {
        if (! empty($a['id'])) {
            return $this->tryGet('v1/'.$this->taxonomyPath($taxonomy).'/'.(int) $a['id']);
        }
        if (! empty($a['slug'])) {
            return $this->list('v1/'.$this->taxonomyPath($taxonomy), ['slug' => $a['slug'], 'per_page' => 1])['nodes'][0] ?? null;
        }
        throw new RestCallException('Pass id or slug.', 'invalid_params', 400);
    }

    private function pageArgs(): array
    {
        return [
            'page' => ['type' => Type::int(), 'defaultValue' => 1],
            'perPage' => ['type' => Type::int(), 'defaultValue' => 10, 'description' => 'Up to 100.'],
        ];
    }

    private function pageQuery(array $a): array
    {
        return ['page' => max(1, (int) ($a['page'] ?? 1)), 'per_page' => max(1, min(100, (int) ($a['perPage'] ?? 10)))];
    }

    private function viewArg(): array
    {
        return ['type' => $this->viewEnum(), 'description' => 'EDIT adds raw content, the password and every meta field (needs permission to edit).'];
    }

    private function viewEnum(): EnumType
    {
        return $this->types['View'] ??= new EnumType(['name' => 'View', 'values' => ['VIEW' => ['value' => 'view'], 'EDIT' => ['value' => 'edit']]]);
    }

    private function entryListArgs(): array
    {
        return $this->pageArgs() + [
            'search' => Type::string(),
            'status' => ['type' => Type::listOf(Type::nonNull(Type::string())), 'description' => 'Default publish; others need permission to edit ("any" = all but trash).'],
            'author' => Type::listOf(Type::nonNull(Type::id())),
            'parent' => Type::listOf(Type::nonNull(Type::id())),
            'ids' => Type::listOf(Type::nonNull(Type::id())),
            'exclude' => Type::listOf(Type::nonNull(Type::id())),
            'slug' => Type::listOf(Type::nonNull(Type::string())),
            'after' => ['type' => Type::string(), 'description' => 'Published after (ISO date).'],
            'before' => Type::string(),
            'terms' => ['type' => $this->type('JSON'), 'description' => 'Term ids by taxonomy: {"categories": [3, 4]}.'],
            'sort' => $this->type('EntrySort'),
            'direction' => $this->type('SortDirection'),
            'view' => $this->viewArg(),
        ];
    }

    private function termListArgs(): array
    {
        return $this->pageArgs() + [
            'search' => Type::string(), 'parent' => Type::id(), 'nonEmpty' => Type::boolean(),
            'slug' => Type::listOf(Type::nonNull(Type::string())), 'ids' => Type::listOf(Type::nonNull(Type::id())),
            'sort' => ['type' => Type::string(), 'description' => 'name, slug, id or count'], 'direction' => $this->type('SortDirection'),
        ];
    }

    private function entryBody(array $in): array
    {
        $map = ['publishedAt' => 'published_at', 'parentId' => 'parent_id', 'imageId' => 'image_id', 'authorId' => 'author_id', 'commentStatus' => 'comments'];
        $out = [];
        foreach ($in as $k => $v) {
            $out[$map[$k] ?? $k] = $v;
        }
        if (isset($out['seo']) && is_array($out['seo']) && array_key_exists('imageId', $out['seo'])) {
            $out['seo']['image_id'] = $out['seo']['imageId'];
            unset($out['seo']['imageId']);
        }

        return $out;
    }

    private static function commentBody(array $in): array
    {
        $map = ['entryId' => 'entry_id', 'parentId' => 'parent_id', 'authorName' => 'author_name', 'authorEmail' => 'author_email', 'authorUrl' => 'author_url'];
        $out = [];
        foreach ($in as $k => $v) {
            $out[$map[$k] ?? $k] = $v;
        }

        return $out;
    }

    /** firstName → first_name, parentId → parent_id. */
    private static function snake(array $in): array
    {
        $out = [];
        foreach ($in as $k => $v) {
            $out[strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', (string) $k))] = $v;
        }

        return $out;
    }

    private function only(array $a, array $keys): array
    {
        return array_filter(array_intersect_key($a, array_flip($keys)), fn ($v) => $v !== null && $v !== '');
    }

    public function entryPath(?string $type): string
    {
        $t = $this->entryTypes[$type ?? 'entry'] ?? null;
        if (! $t) {
            throw new RestCallException("The entry type \"{$type}\" is not in the API.", 'invalid_type', 400);
        }

        return $t['api_path'];
    }

    public function taxonomyPath(?string $taxonomy): string
    {
        $t = $this->taxonomies[$taxonomy ?? ''] ?? null;
        if (! $t) {
            throw new RestCallException("The taxonomy \"{$taxonomy}\" is not in the API.", 'invalid_taxonomy', 400);
        }

        return $t['api_path'];
    }

    private function typeOfEntry(int $id): string
    {
        $type = \App\Sdk\GraphQL::entryTypeOf($id);
        if ($type === null) {
            throw new RestCallException('Entry not found.', 'not_found', 404);
        }

        return $type;
    }

    /** "/api/v1/pages", "api/v1/pages" or "v1/pages" → "v1/pages". */
    private function restPath(string $path): string
    {
        $path = ltrim(preg_replace('#^/?api/#', '', trim($path)), '/');
        if ($path === '' || str_contains($path, '..') || preg_match('#[\s?\#]#', $path)) {
            throw new RestCallException('Give a REST path such as "v1/pages" or "my-extension/v1/things" (query parameters go in query).', 'invalid_params', 400);
        }

        return $path;
    }

    /** "product-categories" → "productCategories". */
    public function listFieldName(string $apiPath): string
    {
        $name = lcfirst(str_replace(' ', '', ucwords(preg_replace('/[^a-zA-Z0-9]+/', ' ', $apiPath))));

        return preg_match('/^[A-Za-z_]/', $name) ? $name : '_'.$name;
    }

    /** "product_cat" → "productCat"; "entry" → "entry". */
    public function singleFieldName(string $name): string
    {
        return $this->listFieldName($name);
    }

    /** Fields extensions add to a core type with GraphQL::field('Entry', 'price', [...]). */
    private function extraFields(string $type): array
    {
        return (array) Hook::process('graphql:fields:'.$type, \App\Sdk\GraphQL::registeredFields($type, $this), $this);
    }
}
