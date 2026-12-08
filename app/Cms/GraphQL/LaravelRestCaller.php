<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\GraphQL;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Runs a REST route in-process: matches /api/{path} in the route table and calls its controller action directly.
 * The /graphql request was already authenticated (API key or login cookie) and rate limited, so the REST
 * middleware is not run again; the signed-in user, CORS and limits are those of the GraphQL request.
 */
final class LaravelRestCaller implements RestCaller
{
    public function __construct(private Router $router, private Request $outer)
    {
    }

    public function call(string $method, string $path, array $query = [], array $body = []): RestResult
    {
        $method = strtoupper($method);
        $uri = '/api/'.ltrim($path, '/');
        $sub = Request::create($uri, $method, $method === 'GET' ? $query : [], [], [], $this->server(), $method === 'GET' ? null : json_encode((object) $body));
        if ($method !== 'GET') {
            $sub->query->replace($query);
            $sub->headers->set('Content-Type', 'application/json');
            $sub->setJson(new \Symfony\Component\HttpFoundation\InputBag($body));
        }
        $sub->headers->set('Accept', 'application/json');
        $sub->setUserResolver($this->outer->getUserResolver());
        if ($this->outer->hasSession()) {
            $sub->setLaravelSession($this->outer->session());
        }

        $previous = app('request');
        app()->instance('request', $sub);
        try {
            $route = $this->router->getRoutes()->match($sub);
            $route->bind($sub);
            $sub->setRouteResolver(fn () => $route);
            $response = $this->router->prepareResponse($sub, $route->run());
        } catch (ValidationException $e) {
            throw new RestCallException($e->validator->errors()->first(), 'invalid_params', 400, ['params' => $e->errors()]);
        } catch (HttpExceptionInterface $e) {
            throw new RestCallException($e->getMessage() ?: Response::$statusTexts[$e->getStatusCode()] ?? 'Error', $e->getStatusCode() === 404 ? 'not_found' : 'http_error', $e->getStatusCode());
        } catch (RestCallException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw new RestCallException(config('app.debug') ? $e->getMessage() : 'Internal error.', 'internal_error', 500);
        } finally {
            app()->instance('request', $previous);
        }

        return self::toResult($response);
    }

    /** JSON response → RestResult, or a RestCallException for an error status. */
    public static function toResult(Response $response): RestResult
    {
        $data = $response instanceof JsonResponse ? $response->getData(true) : json_decode((string) $response->getContent(), true);
        $status = $response->getStatusCode();
        if ($status >= 400) {
            $error = is_array($data['error'] ?? null) ? $data['error'] : ['message' => is_string($data['message'] ?? null) ? $data['message'] : 'Error'];
            throw new RestCallException((string) ($error['message'] ?? 'Error'), (string) ($error['code'] ?? 'error'), $status, (array) $error);
        }
        $total = $response->headers->get('X-Total-Count');
        $pages = $response->headers->get('X-Total-Pages');

        return new RestResult($data, $status, $total !== null ? (int) $total : null, $pages !== null ? (int) $pages : null);
    }

    private function server(): array
    {
        return array_intersect_key($this->outer->server->all(), array_flip(['HTTP_HOST', 'SERVER_NAME', 'SERVER_PORT', 'HTTPS', 'REMOTE_ADDR', 'HTTP_USER_AGENT', 'SCRIPT_NAME', 'SCRIPT_FILENAME', 'PHP_SELF']));
    }
}
