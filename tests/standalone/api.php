<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/**
 * Framework-free tests for REST API helpers:  php tests/standalone/api.php
 * (The endpoints themselves are covered by tests/Feature/CmsTest.php.)
 */

$base = dirname(__DIR__, 2);
spl_autoload_register(function ($class) use ($base) {
    if (str_starts_with($class, 'App\\')) {
        $file = $base.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) require $file;
    }
});
if (! class_exists(\Illuminate\Http\Request::class)) {
    eval('namespace Illuminate\Http; class Request { public function __construct(public array $q = []) {} public function query($k = null, $d = null) { return $k === null ? $this->q : ($this->q[$k] ?? $d); } }');
}
function __($t) { return $t; }
function config($k, $d = null) { return $k === 'app.key' ? 'base64:test-key' : $d; }
function app($a = null) { return null; }

use App\Cms\Api\ApiKeys;
use App\Cms\Api\RestError;
use App\Cms\Api\RestServer;

$pass = 0; $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++; echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
}
function throwsWith(callable $fn): string { try { $fn(); return 'no exception'; } catch (Throwable $e) { return $e->getMessage(); } }

echo "Extension routes\n";
$match = fn ($ns, $route, $path) => preg_match(RestServer::pattern($ns, $route), $path, $m) ? array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY) : null;
check('{param:regex} parameter', $match('shop/v1', '/orders/{id:\d+}/notes', '/shop/v1/orders/7/notes'), ['id' => '7']);
check('{param:regex} rejects other values', $match('shop/v1', '/orders/{id:\d+}', '/shop/v1/orders/abc'), null);
check('{param} matches one segment', [$match('shop/v1', '/items/{slug}', '/shop/v1/items/abc'), $match('shop/v1', '/items/{slug}', '/shop/v1/items/a/b')], [['slug' => 'abc'], null]);
check('trailing slash allowed, other namespaces not', [$match('shop/v1', '/orders', '/shop/v1/orders/') !== null, $match('shop/v1', '/orders', '/other/v1/orders')], [true, null]);
check('dots in routes are literal', $match('shop/v1', '/feed.json', '/shop/v1/feedxjson'), null);
check('path → namespace + route', [RestServer::splitPath('shop/v1/orders/{id}'), RestServer::splitPath('acme/shop/v2/x'), RestServer::splitPath('shop/v1')], [['shop/v1', '/orders/{id}'], ['acme/shop/v2', '/x'], ['shop/v1', '']]);
$server = new RestServer;
check('"can" is required', str_contains(throwsWith(fn () => $server->add('GET', 'shop/v1/x', fn () => [])), '"can"'), true);
check('handler must be callable', str_contains(throwsWith(fn () => $server->add('GET', 'shop/v1/x', 'no_such_function', ['can' => true])), 'callable'), true);
check('path without a version rejected', str_contains(throwsWith(fn () => $server->add('GET', 'shop/x', fn () => [], ['can' => true])), 'version'), true);
$server->add('GET', 'shop/v1/orders', fn () => [], ['can' => true]);
$server->add(['PUT', 'PATCH'], 'shop/v1/orders/{id:\d+}', fn () => [], ['can' => 'shop.manage']);
check('routes keep their methods', array_map(fn ($r) => $r['methods'], array_values($server->routes())), [['GET'], ['PUT', 'PATCH']]);
check('documented route hides the regex', RestServer::displayRoute('/orders/{id:\d+}'), '/orders/{id}');

echo "\nParams\n";
$rules = ['count' => ['type' => 'integer', 'default' => 10], 'status' => ['type' => 'string', 'choices' => ['paid', 'pending'], 'required' => true], 'flag' => ['type' => 'boolean'], 'name' => ['type' => 'string', 'clean' => 'strtoupper'], 'code' => ['check' => fn ($v) => strlen((string) $v) === 3]];
check('cast, defaults, clean', $server->validateParams($rules, ['status' => 'paid', 'flag' => 'true', 'name' => 'ann']), ['status' => 'paid', 'flag' => true, 'name' => 'ANN', 'count' => 10]);
$err = $server->validateParams($rules, ['count' => 'abc', 'status' => 'lost', 'code' => 'toolong']);
check('invalid params → invalid_params with details', [$err instanceof RestError ? $err->code : null, $err instanceof RestError ? array_keys($err->details['params']) : null, $err->status ?? null], ['invalid_params', ['count', 'status', 'code'], 400]);
check('required param missing', array_keys($server->validateParams($rules, [])->details['params']), ['status']);

echo "\nResponses\n";
$item = ['id' => 5, 'content' => ['html' => '<p>Hi</p>', 'source' => 'Hi'], 'slug' => 'hi', 'meta' => ['a' => 1]];
check('fields picks fields (dot paths)', RestServer::fields($item, new \Illuminate\Http\Request(['fields' => 'id,content.html'])), ['id' => 5, 'content' => ['html' => '<p>Hi</p>']]);
check('fields on lists', RestServer::fields([$item, $item], new \Illuminate\Http\Request(['fields' => 'slug'])), [['slug' => 'hi'], ['slug' => 'hi']]);
check('no fields = everything', RestServer::fields($item, new \Illuminate\Http\Request([])), $item);
check('per_page between 1 and 100', [RestServer::perPage(new \Illuminate\Http\Request(['per_page' => 500])), RestServer::perPage(new \Illuminate\Http\Request(['per_page' => 0])), RestServer::perPage(new \Illuminate\Http\Request([]))], [100, 1, 10]);

echo "\nAPI keys\n";
$h1 = ApiKeys::hash('bwcms_abc');
check('hash is an HMAC (64 hex chars, keyed)', [strlen($h1), ctype_xdigit($h1), $h1 === hash('sha256', 'bwcms_abc')], [64, true, false]);
check('same key, same hash', ApiKeys::hash('bwcms_abc'), $h1);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
