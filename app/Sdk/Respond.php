<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

/**
 * End the request from inside a hook, shortcode or AJAX handler.
 *
 *   Hook::on('ajax:add_to_cart', fn (Request $r) => Respond::success(['count' => 3]));
 */
final class Respond
{
    public static function with(Response $response): never
    {
        throw new HttpResponseException($response);
    }

    /** JSON: {"ok": true|false, "data": …} */
    public static function json(mixed $data = null, int $status = 200): never
    {
        static::with(response()->json(['ok' => $status < 400, 'data' => $data], $status));
    }

    public static function success(mixed $data = null): never
    {
        static::json($data, 200);
    }

    public static function error(mixed $data = null, int $status = 400): never
    {
        static::with(response()->json(['ok' => false, 'data' => $data], $status));
    }

    public static function redirect(string $url, int $status = 302): never
    {
        static::with(redirect()->to($url, $status));
    }
}
