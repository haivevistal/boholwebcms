<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\GraphQL;

/**
 * How GraphQL reaches the content: through the REST API's own controllers, in the same PHP request.
 * So GraphQL answers exactly what /api/v1 would — same permissions, drafts, passwords, hooks and validation.
 */
interface RestCaller
{
    /**
     * @param string $path relative to /api, e.g. "v1/pages" or "simple-shop/v1/orders/12"
     * @param array  $query query string parameters
     * @param array  $body  JSON body (POST / PATCH)
     *
     * @throws RestCallException when the endpoint answers with an error (4xx/5xx)
     */
    public function call(string $method, string $path, array $query = [], array $body = []): RestResult;
}
