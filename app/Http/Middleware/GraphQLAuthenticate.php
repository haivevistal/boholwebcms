<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Middleware;

use App\Cms\Api\RestError;
use App\Cms\GraphQL\GraphQLServer;
use App\Sdk\Site;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /graphql: the REST API's authentication (API keys, or the login cookie + CSRF header for writes) and CORS.
 * Queries arrive as POST too, so a read-only key is not refused here: mutations check it themselves.
 */
class GraphQLAuthenticate extends ApiAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Site::installed() || ! GraphQLServer::switchedOn()) {
            return (new RestError('graphql_disabled', __('GraphQL is not enabled on this site (Configuration → API).'), 404))->toResponse();
        }
        if (! GraphQLServer::available()) {
            return (new RestError('graphql_unavailable', __('GraphQL is enabled, but its library is missing: run "composer install" in the site folder.'), 503))->toResponse();
        }
        app()->instance('cms.rest_request', true);
        if ($request->isMethod('OPTIONS')) {
            return $this->cors($request, response('', 204));
        }
        $error = $this->authenticate($request);
        $response = $error ? $error->toResponse() : $next($request);

        return $this->cors($request, $response);
    }

    protected function isWrite(Request $request): bool
    {
        return false;
    }
}
