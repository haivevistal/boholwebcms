<?php
/**
 * GraphQL API: schema from content types, queries and mutations through the REST layer, errors, limits, extensions.
 *   php tests/standalone/graphql.php
 * Needs webonyx/graphql-php: vendor/ (composer install), or GRAPHQL_PHP_SRC=/path/to/graphql-php/src.
 */

$base = dirname(__DIR__, 2);
$lib = getenv('GRAPHQL_PHP_SRC') ?: $base.'/vendor/webonyx/graphql-php/src';
if (! is_dir($lib)) {
    echo "skipped: webonyx/graphql-php is not installed (composer install, or set GRAPHQL_PHP_SRC)\n0 passed, 0 failed\n";
    exit(0);
}
spl_autoload_register(function ($class) use ($base, $lib) {
    if (str_starts_with($class, 'GraphQL\\')) {
        $f = $lib.'/'.str_replace('\\', '/', substr($class, 8)).'.php';
    } elseif (str_starts_with($class, 'App\\')) {
        $f = $base.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
    } else {
        return;
    }
    if (is_file($f)) {
        require $f;
    }
});

// Stand-ins for the SDK and Laravel helpers.
eval('namespace App\Sdk; final class Hook { public static array $on = []; public static function process($n, $v, ...$a) { return $v; } public static function trigger($n, ...$a) { foreach (self::$on[$n] ?? [] as $cb) { $cb(...$a); } } public static function on($n, $cb) { self::$on[$n][] = $cb; } }');
eval('namespace App\Sdk; final class Setting { public static array $v = ["site_title" => "Bohol Dive Co", "site_tagline" => "Reefs and wrecks", "home_shows" => "page", "home_page" => 2]; public static function get($k, $d = null) { return self::$v[$k] ?? $d; } }');
eval('namespace App\Sdk; final class Site { public static function url() { return "https://dive.test"; } public static function version() { return "2.4.0"; } }');
eval('namespace App\Sdk; final class Account { public static bool $in = true; public static function loggedIn() { return self::$in; } }');
$GLOBALS['container'] = [];
function app($abstract = null) {
    if ($abstract === null) {
        return new class { public function bound($k) { return array_key_exists($k, $GLOBALS['container']); } };
    }
    return $GLOBALS['container'][$abstract] ?? null;
}
function __($s, $r = []) { return $s; }

use App\Cms\GraphQL\GraphQLServer;
use App\Cms\GraphQL\RestCallException;
use App\Cms\GraphQL\RestCaller;
use App\Cms\GraphQL\RestResult;
use App\Sdk\GraphQL;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;

$pass = 0; $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++; echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
}

/** REST answers keyed by "METHOD path", recording every call. */
final class FakeRest implements RestCaller
{
    public array $calls = [];
    public array $routes = [];
    public function call(string $method, string $path, array $query = [], array $body = []): RestResult
    {
        $this->calls[] = [$method, $path, $query, $body];
        foreach ($this->routes as $pattern => $answer) {
            [$m, $p] = explode(' ', $pattern, 2);
            if ($m === $method && preg_match('#^'.$p.'$#', $path, $mm)) {
                $r = $answer instanceof Closure ? $answer($query, $body, $mm) : $answer;
                if ($r instanceof RestCallException) {
                    throw $r;
                }
                return $r instanceof RestResult ? $r : new RestResult($r);
            }
        }
        throw new RestCallException('There is no API route for this address and method.', 'route_not_found', 404);
    }
}

$author = ['id' => 1, 'name' => 'Haive', 'username' => 'haive', 'avatar' => 'https://g/a.png', 'url' => 'https://dive.test/author/haive', 'bio' => ''];
$image = ['id' => 7, 'title' => 'Reef', 'alt' => 'Coral reef', 'kind' => 'image', 'url' => 'https://dive.test/storage/reef.jpg', 'sizes' => ['thumbnail' => 'https://dive.test/storage/reef-150.jpg'], 'width' => 1600, 'height' => 900];
$cat = ['id' => 3, 'name' => 'Trips', 'slug' => 'trips', 'taxonomy' => 'category', 'description' => '', 'parent_id' => null, 'count' => 4, 'url' => 'https://dive.test/category/trips'];
$entry = fn (int $id, string $title, string $type = 'entry', array $extra = []) => $extra + [
    'id' => $id, 'type' => $type, 'slug' => strtolower(str_replace(' ', '-', $title)), 'status' => 'publish', 'url' => "https://dive.test/{$id}",
    'published_at' => '2026-10-01T09:00:00+08:00', 'updated_at' => '2026-10-02T09:00:00+08:00', 'title' => $title,
    'content' => ['html' => "<p>{$title} body</p>", 'locked' => false], 'excerpt' => ['text' => "{$title} excerpt"],
    'author_id' => 1, 'image_id' => 7, 'parent_id' => null, 'order' => 0, 'layout' => '', 'comments' => ['status' => 'open', 'count' => 2],
    'seo' => ['description' => "{$title} excerpt", 'noindex' => false],
    'terms' => ['categories' => [3]], 'meta' => ['_price' => 49.5],
    'expanded' => ['author' => $author, 'image' => $image, 'terms' => [$cat]],
];

$rest = new FakeRest();
$rest->routes = [
    'GET v1/entries' => fn ($q) => isset($q['slug']) ? new RestResult([$entry(5, 'Night Dive')], 200, 1, 1) : new RestResult([$entry(5, 'Night Dive'), $entry(6, 'Wreck Week')], 200, 12, 6),
    'GET v1/entries/(\d+)' => fn ($q, $b, $m) => $m[1] === '99' ? new RestCallException('Not found.', 'not_found', 404) : $entry((int) $m[1], 'Night Dive', 'entry', isset($q['view']) && $q['view'] === 'edit' ? ['content' => ['html' => '<p>x</p>', 'source' => 'x [gallery]', 'locked' => false]] : []),
    'GET v1/pages' => fn ($q) => new RestResult(isset($q['parent']) ? [$entry(11, 'Our Team', 'page', ['parent_id' => 2])] : [$entry(2, 'About', 'page')], 200, 1, 1),
    'GET v1/pages/(\d+)' => fn ($q, $b, $m) => $entry((int) $m[1], 'About', 'page'),
    'GET v1/products' => new RestResult([$entry(30, 'Mask', 'product')], 200, 1, 1),
    'GET v1/categories' => new RestResult([$cat], 200, 1, 1),
    'GET v1/categories/(\d+)' => $cat,
    'GET v1/comments' => fn ($q) => new RestResult([['id' => 40, 'entry_id' => (int) ($q['entry'] ?? 0), 'author' => ['name' => 'Ana', 'url' => '', 'avatar' => 'x'], 'content' => ['html' => '<p>Great!</p>'], 'status' => 'approved', 'created_at' => '2026-10-03']], 200, 1, 1),
    'GET v1/users/me' => ['id' => 1, 'name' => 'Haive', 'username' => 'haive', 'avatar' => ['small' => 's', 'medium' => 'm', 'large' => 'l'], 'email' => 'h@dive.test', 'role' => 'administrator'],
    'GET v1/menu-locations' => ['primary' => ['name' => 'primary', 'description' => 'Primary Menu', 'menu' => 4, 'items' => [
        ['id' => 'a', 'title' => 'Home', 'url' => '/', 'target' => '', 'classes' => '', 'type' => 'custom', 'object' => '', 'object_id' => null, 'children' => [['id' => 'b', 'title' => 'Trips', 'url' => '/trips', 'target' => '', 'classes' => 'x y', 'type' => 'taxonomy', 'object' => 'category', 'object_id' => 3, 'children' => []]]],
    ]]],
    'GET v1/settings' => new RestCallException('You don’t have permission for this.', 'forbidden', 403),
    'GET v1/search' => new RestResult([['id' => 5, 'title' => 'Night Dive', 'url' => 'https://dive.test/5', 'type' => 'entry']], 200, 1, 1),
    'GET v1/entries/(\d+)/revisions' => fn ($q, $b, $m) => $m[1] === '6' ? new RestCallException('Sorry.', 'forbidden', 403) : [
        ['id' => 12, 'created_at' => '2026-10-08T10:00:00+08:00', 'author_id' => 1, 'author' => 'Haive', 'current' => true, 'title' => 'Night Dive'] + (($q['with'] ?? '') === 'content' ? ['content' => '<p>v2</p>'] : []),
        ['id' => 11, 'created_at' => '2026-10-07T10:00:00+08:00', 'author_id' => 1, 'author' => 'Haive', 'current' => false, 'title' => 'Night Dives', 'note' => null],
    ],
    'POST v1/entries/(\d+)/revisions/(\d+)/restore' => fn ($q, $b, $m) => $entry((int) $m[1], 'Restored from '.$m[2]),
    'POST v1/entries' => fn ($q, $b) => $entry(50, $b['title'] ?? 'x', 'entry', ['status' => $b['status'] ?? 'draft'] + (isset($b['seo']) ? ['seo' => ['description' => $b['seo']['description'] ?? '', 'noindex' => (bool) ($b['seo']['noindex'] ?? false)]] : [])),
    'PATCH v1/pages/(\d+)' => fn ($q, $b, $m) => $entry((int) $m[1], $b['title'] ?? 'About', 'page'),
    'DELETE v1/entries/(\d+)' => fn ($q, $b, $m) => ($q['force'] ?? '') === 'true' ? ['deleted' => true, 'previous' => $entry((int) $m[1], 'Gone')] : $entry((int) $m[1], 'Gone', 'entry', ['status' => 'trash']),
    'PATCH v1/entries/(\d+)' => new RestCallException('You don’t have permission to edit this.', 'forbidden', 403),
    'POST v1/comments' => fn ($q, $b) => ['id' => 41, 'entry_id' => $b['entry_id'], 'author' => ['name' => $b['author_name'] ?? ''], 'content' => ['html' => $b['content']], 'status' => 'pending'],
    'GET simple-shop/v1/orders' => fn ($q) => [['id' => 900, 'total' => 120.5, 'status' => $q['status'] ?? 'any']],
];
$types = [
    'entry' => ['name' => 'entry', 'label' => 'Entries', 'api_path' => 'entries', 'hierarchical' => false],
    'page' => ['name' => 'page', 'label' => 'Pages', 'api_path' => 'pages', 'hierarchical' => true],
    'product' => ['name' => 'product', 'label' => 'Products', 'api_path' => 'products', 'hierarchical' => false],
];
$taxes = [
    'category' => ['name' => 'category', 'label' => 'Categories', 'api_path' => 'categories', 'hierarchical' => true, 'entry_types' => ['entry']],
    'tag' => ['name' => 'tag', 'label' => 'Tags', 'api_path' => 'tags', 'hierarchical' => false, 'entry_types' => ['entry']],
    'product_cat' => ['name' => 'product_cat', 'label' => 'Product Categories', 'api_path' => 'product-categories', 'hierarchical' => true, 'entry_types' => ['product']],
];

// An extension adds a field, a type, a query and a mutation.
GraphQL::field('Entry', 'price', ['type' => 'Float', 'resolve' => fn (array $e) => (float) ($e['meta']['_price'] ?? 0)]);
GraphQL::type('Order', fn ($s) => new ObjectType(['name' => 'Order', 'fields' => ['id' => Type::id(), 'total' => Type::float(), 'status' => Type::string()]]));
GraphQL::query('orders', fn ($s) => ['type' => '[Order]', 'args' => ['status' => 'String'], 'resolve' => fn ($r, $a) => GraphQL::rest('simple-shop/v1/orders', array_filter(['status' => $a['status'] ?? null]))]);

$server = fn (array $opts = []) => new GraphQLServer($rest, $types, $taxes, $opts + ['debug' => true]);
$gql = function (string $q, array $vars = null, array $opts = [], bool $get = false) use ($server) {
    return $server($opts)->handle(['query' => $q, 'variables' => $vars], $get)[0];
};

echo "Schema\n";
$s = $server()->schema();
$q = $s->getQueryType()->getFieldNames();
check('fields for every type and taxonomy', array_values(array_intersect(['entries', 'entry', 'pages', 'page', 'products', 'product', 'categories', 'category', 'tags', 'tag', 'productCategories', 'productCat'], $q)),
    ['entries', 'entry', 'pages', 'page', 'products', 'product', 'categories', 'category', 'tags', 'tag', 'productCategories', 'productCat']);
check('core fields', array_values(array_intersect(['site', 'viewer', 'media', 'mediaItem', 'comments', 'users', 'menus', 'menuLocation', 'menuLocations', 'settings', 'search', 'contentTypes', 'taxonomies', 'rest', 'orders'], $q)),
    ['site', 'viewer', 'media', 'mediaItem', 'comments', 'users', 'menus', 'menuLocation', 'menuLocations', 'settings', 'search', 'contentTypes', 'taxonomies', 'rest', 'orders']);
check('mutations', array_values(array_intersect(['createEntry', 'updateEntry', 'deleteEntry', 'createTerm', 'updateMediaItem', 'createComment', 'updateUser', 'updateMenu', 'updateSettings', 'restCall'], $s->getMutationType()->getFieldNames())),
    ['createEntry', 'updateEntry', 'deleteEntry', 'createTerm', 'updateMediaItem', 'createComment', 'updateUser', 'updateMenu', 'updateSettings', 'restCall']);
check('schema is valid', (function () use ($s) { $s->assertValid(); return true; })(), true);

echo "Queries\n";
$rest->calls = [];
$r = $gql('{ entries(perPage: 2, page: 1, search: "dive", terms: {categories: [3]}) { total pages page hasNextPage nodes { id title url author { name avatar } image { alt sizeUrl(size: "thumbnail") } terms(taxonomy: "category") { name } price } } }');
check('entries list → one REST call with filters and expand', [$rest->calls[0][1], $rest->calls[0][2]], ['v1/entries', ['expand' => 'author,image,terms', 'page' => 1, 'per_page' => 2, 'search' => 'dive', 'terms' => ['categories' => '3']]]);
check('connection totals from REST headers', [$r['data']['entries']['total'], $r['data']['entries']['pages'], $r['data']['entries']['hasNextPage']], [12, 6, true]);
check('nested author, image, terms and extension field (no extra calls)', [$r['data']['entries']['nodes'][0]['author']['name'], $r['data']['entries']['nodes'][0]['image']['sizeUrl'], $r['data']['entries']['nodes'][0]['terms'][0]['name'], $r['data']['entries']['nodes'][0]['price'], count($rest->calls)],
    ['Haive', 'https://dive.test/storage/reef-150.jpg', 'Trips', 49.5, 1]);

$rest->calls = [];
$r = $gql('{ page(slug: "about") { title children { nodes { title parentId } } } }');
check('page by slug + children', [$r['data']['page']['title'], $r['data']['page']['children']['nodes'][0]['title'], $rest->calls[0][2]['slug'], $rest->calls[1][2]['parent']], ['About', 'Our Team', 'about', 2]);
$r = $gql('query($id: ID!) { entry(id: $id, view: EDIT) { content(format: RAW) excerpt isPasswordProtected commentCount } }', ['id' => 5]);
check('entry by id, raw content in edit view', $r['data']['entry'], ['content' => 'x [gallery]', 'excerpt' => 'Night Dive excerpt', 'isPasswordProtected' => false, 'commentCount' => 2]);
check('view: EDIT passed to REST', end($rest->calls)[2]['view'], 'edit');
$r = $gql('{ entry(id: 99) { title } }');
check('missing entry → null, no error', [$r['data']['entry'], isset($r['errors'])], [null, false]);
$r = $gql('{ products { nodes { title } } productCategories { nodes { name } } }');
check('extension entry type and taxonomy fields', [$r['data']['products']['nodes'][0]['title'], isset($r['errors'])], ['Mask', true]);
check('…unknown REST route reported, not a crash', $r['errors'][0]['extensions']['code'] ?? null, 'route_not_found');
$r = $gql('{ menuLocation(name: "primary") { items { title children { title classes object objectId } } } }');
check('menu with nested items', $r['data']['menuLocation']['items'][0]['children'][0], ['title' => 'Trips', 'classes' => 'x y', 'object' => 'category', 'objectId' => '3']);
$r = $gql('{ site { title tagline cmsVersion homeShows homePageId } viewer { email avatar role } }');
check('site and viewer', [$r['data']['site']['title'], $r['data']['site']['homePageId'], $r['data']['viewer']['avatar'], $r['data']['viewer']['role']], ['Bohol Dive Co', '2', 'l', 'administrator']);
$r = $gql('{ search(query: "night") { nodes { title entry { title } } } entry(id: 5) { comments { nodes { authorName content } } } }');
check('search with lazy entry; comments of an entry', [$r['data']['search']['nodes'][0]['entry']['title'], $r['data']['entry']['comments']['nodes'][0]['authorName']], ['Night Dive', 'Ana']);
$r = $gql('{ orders(status: "paid") { id total status } rest(path: "/api/simple-shop/v1/orders", query: {status: "x"}) }');
check('extension query through its REST endpoint; generic rest field', [$r['data']['orders'][0]['status'], $r['data']['rest'][0]['status']], ['paid', 'x']);

echo "Errors\n";
$r = $gql('{ settings site { title } }');
check('forbidden → error with code and status, rest of the data still returned', [$r['errors'][0]['message'], $r['errors'][0]['extensions']['code'], $r['errors'][0]['extensions']['status'], $r['errors'][0]['path'], $r['data']['site']['title']],
    ['You don’t have permission for this.', 'forbidden', 403, ['settings'], 'Bohol Dive Co']);
$r = $gql('{ nope }');
check('unknown field → validation error, no data', [isset($r['data']), str_contains($r['errors'][0]['message'], 'nope')], [false, true]);
[$body, $status] = $server()->handle(['query' => '']);
check('empty query → 400', [$status, $body['errors'][0]['extensions']['code']], [400, 'no_query']);
$r = $gql('{ rest(path: "../etc/passwd") }');
check('rest path traversal refused', $r['errors'][0]['extensions']['code'] ?? null, 'invalid_params');

echo "Mutations\n";
$rest->calls = [];
$r = $gql('mutation($in: EntryInput!) { createEntry(input: $in) { id title status } }', ['in' => ['title' => 'New Trip', 'status' => 'draft', 'publishedAt' => '2026-11-01', 'commentStatus' => 'closed', 'terms' => ['categories' => [3]], 'meta' => ['_price' => 10]]]);
check('createEntry → POST with REST field names', [$r['data']['createEntry']['title'], $rest->calls[0][0], $rest->calls[0][1], $rest->calls[0][3]],
    ['New Trip', 'POST', 'v1/entries', ['title' => 'New Trip', 'status' => 'draft', 'published_at' => '2026-11-01', 'comments' => 'closed', 'terms' => ['categories' => [3]], 'meta' => ['_price' => 10]]]);
$r = $gql('mutation { updateEntry(id: 2, type: "page", input: {title: "About us"}) { title } }');
check('updateEntry on a page → PATCH v1/pages/2', [$r['data']['updateEntry']['title'], end($rest->calls)[1]], ['About us', 'v1/pages/2']);
$r = $gql('mutation { updateEntry(id: 5, type: "entry", input: {title: "x"}) { title } }');
check('REST refusal passed on', [$r['data']['updateEntry'], $r['errors'][0]['extensions']['code']], [null, 'forbidden']);
$r = $gql('mutation { a: deleteEntry(id: 5, type: "entry") { deleted } b: deleteEntry(id: 6, type: "entry", force: true) { deleted previous } }');
check('delete: trash vs force', [$r['data']['a']['deleted'], $r['data']['b']['deleted'], $r['data']['b']['previous']['title']], [false, true, 'Gone']);
$r = $gql('mutation { createComment(input: {entryId: 5, content: "Lovely", authorName: "Ana", authorEmail: "a@b.c"}) { id status } }');
check('createComment → REST names', [$r['data']['createComment']['status'], end($rest->calls)[3]], ['pending', ['entry_id' => '5', 'content' => 'Lovely', 'author_name' => 'Ana', 'author_email' => 'a@b.c']]);
[$body] = $server()->handle(['query' => 'mutation { deleteEntry(id: 5, type: "entry") { deleted } }'], true);
check('GET can\'t run mutations (checked before anything runs)', [$body['errors'][0]['extensions']['code'], end($rest->calls)[0]], ['method_not_allowed', 'POST']);
$GLOBALS['container']['cms.api_key'] = (object) ['scopes' => ['read']];
$GLOBALS['container'][App\Cms\Api\ApiKeys::class] = new class { public function isReadOnly($k) { return ($k->scopes ?? null) === ['read']; } };
$before = count($rest->calls);
$r = $gql('mutation { createEntry(input: {title: "x"}) { id } }');
check('read-only API key: mutation refused before REST', [$r['errors'][0]['extensions']['code'], count($rest->calls) === $before], ['read_only_key', true]);
$r = $gql('{ entries { total } }');
check('…but it can still query', $r['data']['entries']['total'], 12);
unset($GLOBALS['container']['cms.api_key']);

echo "Limits\n";
$deep = '{ entries { nodes { parent { parent { parent { parent { parent { parent { parent { parent { parent { parent { title } } } } } } } } } } } } }';
$r = $gql($deep, null, ['max_depth' => 8]);
check('query depth limit', str_contains($r['errors'][0]['message'] ?? '', 'depth'), true);
$r = $gql('{ a: entries { nodes { title } } b: entries { nodes { title } } c: entries { nodes { title } } }', null, ['max_complexity' => 5]);
check('complexity limit', str_contains(strtolower($r['errors'][0]['message'] ?? ''), 'complexity'), true);
[$body, $status] = $server(['max_batch' => 2])->handle([['query' => '{ site { title } }'], ['query' => '{ site { title } }'], ['query' => '{ site { title } }']]);
check('batch limit', [$status, $body['errors'][0]['extensions']['code']], [400, 'batch_too_large']);
[$body] = $server()->handle([['query' => '{ site { title } }'], ['query' => '{ page(id: 2) { title } }']]);
check('batches run each operation', [$body[0]['data']['site']['title'], $body[1]['data']['page']['title']], ['Bohol Dive Co', 'About']);
$r = $gql('{ __schema { queryType { name } } }', null, ['introspection' => false]);
check('introspection can be switched off', str_contains($r['errors'][0]['message'] ?? '', 'introspection'), true);
$r = $gql('{ __schema { queryType { name } } }');
check('introspection on by default (explorer, codegen)', $r['data']['__schema']['queryType']['name'], 'Query');
$r = $gql(str_repeat(' ', 100001).'{ site { title } }');
check('query size limit', $r['errors'][0]['extensions']['code'] ?? null, 'query_too_long');
$r = (new GraphQLServer($rest, $types, $taxes, ['debug' => false]))->handle(['query' => '{ entries(type: "nope") { total } }'])[0];
check('client-safe messages without debug', $r['errors'][0]['message'], 'The entry type "nope" is not in the API.');

echo "Search engines\n";
$r = $gql('{ entry(slug: "night-dive") { seo { description noindex } } }');
check('Entry.seo', $r['data']['entry']['seo'] ?? null, ['description' => 'Night Dive excerpt', 'noindex' => false]);
$r = $gql('mutation { createEntry(input: {title: "Muck dive", seo: {description: "Critters in the sand.", noindex: true}}) { seo { description noindex } } }');
check('EntryInput.seo goes to REST as {"seo": …}', $r['data']['createEntry']['seo'] ?? $r, ['description' => 'Critters in the sand.', 'noindex' => true]);

echo "Revisions\n";
$r = $gql('{ entry(id: 5) { revisions(first: 5, withContent: true) { id current title content createdAt author } } }');
check('Entry.revisions (newest first)', [$r['data']['entry']['revisions'][0]['id'] ?? null, $r['data']['entry']['revisions'][0]['content'] ?? null, $r['data']['entry']['revisions'][1]['current'] ?? null], ['12', '<p>v2</p>', false]);
$last = end($rest->calls);
check('…asks REST for that many, with content', [$last[1], $last[2]], ['v1/entries/5/revisions', ['per_page' => 5, 'with' => 'content']]);
$r = $gql('{ entry(id: 6) { title revisions { id } } }');
check('no permission → null, not an error', [$r['data']['entry']['revisions'], $r['errors'] ?? []], [null, []]);
$r = $gql('mutation { restoreRevision(entryId: 5, revisionId: 11, type: "entry") { id title } }');
check('restoreRevision', $r['data']['restoreRevision'] ?? $r, ['id' => '5', 'title' => 'Restored from 11']);

echo "Explorer (Tools → GraphQL)\n";
$jsx = file_get_contents(__DIR__.'/../../resources/js/admin/Pages/Tools/GraphQL.jsx');
preg_match_all('/query: `(.*?)`/s', $jsx, $m);
preg_match('/const INTROSPECTION = `(.*?)`;/s', $jsx, $intro);
$docs = array_merge([$intro[1]], array_filter($m[1], fn ($q) => ! str_contains($q, '${')));
$schemaObj = $server()->schema();
$bad = [];
foreach ($docs as $q) {
    $errs = \GraphQL\Validator\DocumentValidator::validate($schemaObj, \GraphQL\Language\Parser::parse($q));
    if ($errs) { $bad[] = $errs[0]->getMessage(); }
}
check('example queries and the schema browser query are valid ('.count($docs).')', $bad, []);

echo "\n".($fail ? "{$fail} failed, {$pass} passed\n" : "{$pass} passed, 0 failed\n");
exit($fail ? 1 : 0);
