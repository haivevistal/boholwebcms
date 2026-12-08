<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Api\RestError;
use App\Cms\Api\RestServer;

/**
 * Endpoints in the REST API. Register them in the "api:routes" event:
 *
 *   Hook::on('api:routes', function () {
 *       Rest::get('simple-shop/v1/orders/{id:\d+}', fn (Request $request, array $params) => Order::find($params['id']), [
 *           'can' => 'shop.manage',                         // a permission, a callable, or true for public
 *           'params' => ['status' => ['type' => 'string', 'choices' => ['pending', 'paid']]],
 *       ]);
 *   });
 *   → GET /api/simple-shop/v1/orders/12
 *
 * The path starts with a namespace ending in a version ("simple-shop/v1").
 * Handlers return an array (sent as JSON), a Laravel response, or a
 * RestError (→ {"error": {"code", "message", "status"}}).
 * Param rules: type, required, default, choices, check (callable → bool), clean (callable → value).
 */
final class Rest
{
    public static function route(string|array $methods, string $path, callable|array|string $handler, array $options = []): void
    {
        app(RestServer::class)->add($methods, $path, $handler, $options);
    }

    public static function get(string $path, callable|array|string $handler, array $options = []): void
    {
        static::route('GET', $path, $handler, $options);
    }

    public static function post(string $path, callable|array|string $handler, array $options = []): void
    {
        static::route('POST', $path, $handler, $options);
    }

    public static function put(string $path, callable|array|string $handler, array $options = []): void
    {
        static::route(['PUT', 'PATCH'], $path, $handler, $options);
    }

    public static function delete(string $path, callable|array|string $handler, array $options = []): void
    {
        static::route('DELETE', $path, $handler, $options);
    }

    /**
     * Read and write an entry meta field through the API:
     * Rest::meta('product', '_price', ['type' => 'number']). Use '*' for every type.
     * Options: type, single, description, clean (callable), can (permission or callable).
     */
    public static function meta(string $entryType, string $key, array $options = []): void
    {
        app(RestServer::class)->registerMeta($entryType, $key, $options);
    }

    /** Full URL of an API path: Rest::url('v1/entries') → https://example.com/api/v1/entries */
    public static function url(string $path = ''): string
    {
        return url('/api/'.ltrim($path, '/'));
    }

    /** Is the current request an /api request? */
    public static function isRequest(): bool
    {
        return app()->bound('cms.rest_request');
    }

    /** An error to return from a handler: return Rest::error('not_ready', 'Try later', 409). */
    public static function error(string $code, string $message, int $status = 400, array $details = []): RestError
    {
        return new RestError($code, $message, $status, $details);
    }
}
