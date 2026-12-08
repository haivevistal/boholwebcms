<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers;

use App\Cms\GraphQL\GraphQLServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /graphql  {"query": "…", "variables": {…}, "operationName": "…"}   (or a list: a batch)
 * POST /graphql  Content-Type: application/graphql — the body is the query
 * GET  /graphql?query=…&variables=…                                      (queries only)
 */
class GraphQLController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        @set_time_limit(60);
        if ($request->isMethod('GET')) {
            $body = ['query' => $request->query('query'), 'variables' => $request->query('variables'), 'operationName' => $request->query('operationName')];
        } elseif (str_contains((string) $request->header('Content-Type'), 'application/graphql')) {
            $body = ['query' => (string) $request->getContent()];
        } else {
            $body = $request->isJson() ? (array) $request->json()->all() : $request->only(['query', 'variables', 'operationName']);
        }

        [$result, $status] = GraphQLServer::forRequest($request)->handle($body, $request->isMethod('GET'));

        return response()->json($result, $status, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
