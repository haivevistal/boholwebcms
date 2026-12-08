<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Api;

use App\Sdk\Account;
use App\Sdk\Hook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;
use Throwable;

/**
 * The REST API at /api/v1 (core) and /api/{namespace} (extensions).
 *
 * Extensions add endpoints in the "api:routes" event with App\Sdk\Rest:
 *
 *   Hook::on('api:routes', function () {
 *       Rest::get('simple-shop/v1/orders/{id:\d+}', fn (Request $request, array $params) => ['id' => (int) $params['id']], [
 *           'can' => 'shop.manage',
 *           'params' => ['status' => ['type' => 'string', 'choices' => ['pending', 'paid']]],
 *       ]);
 *   });
 *   → GET /api/simple-shop/v1/orders/12
 *
 * Handlers return an array (sent as JSON), a Laravel response, or a
 * RestError (→ {"error": {"code", "message", "status"}}).
 */
class RestServer
{
    public const NAMESPACE = 'v1';

    /** @var array<string, array> "METHODS path" => definition */
    protected array $routes = [];

    /** @var array<string, array<string, array>> entry type => meta key => options */
    protected array $meta = [];

    /**
     * Register an endpoint. $path is "{namespace}/{version}/route", e.g.
     * "simple-shop/v1/orders/{id:\d+}". Options: can (permission name,
     * callable($request, $params) → bool|RestError, or true for public — required),
     * params (rules), description.
     */
    public function add(string|array $methods, string $path, callable|array|string $handler, array $options = []): void
    {
        [$namespace, $route] = static::splitPath($path);
        if (! is_callable($handler)) {
            throw new InvalidArgumentException("Rest::route({$path}): the handler is not callable.");
        }
        if (! array_key_exists('can', $options)) {
            throw new InvalidArgumentException("Rest::route({$path}): add a \"can\" option (a permission, a callable, or true for a public endpoint).");
        }
        $methods = array_values(array_unique(array_map('strtoupper', (array) $methods)));
        $this->routes[implode(',', $methods).' '.$namespace.$route] = [
            'namespace' => $namespace,
            'route' => $route,
            'methods' => $methods,
            'handler' => $handler,
            'can' => $options['can'],
            'params' => (array) ($options['params'] ?? []),
            'description' => (string) ($options['description'] ?? ''),
        ];
    }

    /**
     * "shop/v1/orders/{id}" → ["shop/v1", "/orders/{id}"]. The namespace runs
     * up to and including the first version segment (v1, v2 …).
     */
    public static function splitPath(string $path): array
    {
        $segments = explode('/', trim($path, '/'));
        foreach ($segments as $i => $segment) {
            if ($i > 0 && preg_match('/^v\d+$/', $segment)) {
                $namespace = implode('/', array_slice($segments, 0, $i + 1));
                $route = '/'.implode('/', array_slice($segments, $i + 1));

                return [$namespace, $route === '/' ? '' : $route];
            }
        }
        throw new InvalidArgumentException("REST path \"{$path}\" must start with a namespace and a version, like \"my-extension/v1/things\".");
    }

    /** @return array<string, array> */
    public function routes(): array
    {
        return $this->routes;
    }

    /** "/orders/{id:\d+}" → "/orders/{id}" (for documentation). */
    public static function displayRoute(string $route): string
    {
        return (string) preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*):[^}]+\}/', '{$1}', $route);
    }

    protected bool $initialized = false;

    /** Fire "api:routes" once (extensions register their endpoints there). */
    public function init(): static
    {
        if (! $this->initialized) {
            $this->initialized = true;
            Hook::trigger('api:routes', $this);
        }

        return $this;
    }

    /**
     * Run the extension endpoint matching /api/{path}. Matching happens per
     * request (not in Laravel's route table), so `php artisan route:cache`
     * keeps working and endpoints can depend on runtime settings.
     */
    public function dispatch(Request $request, string $path)
    {
        $this->init();
        $path = '/'.trim($path, '/');
        $methodMismatch = false;
        foreach ($this->routes as $def) {
            if (! preg_match(static::pattern($def['namespace'], $def['route']), $path, $m)) {
                continue;
            }
            if (! in_array($request->method(), $def['methods'], true) && ! ($request->isMethod('HEAD') && in_array('GET', $def['methods'], true))) {
                $methodMismatch = true;

                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);

            return $this->run($def, $request, $params);
        }

        return $methodMismatch
            ? static::error('method_not_allowed', __('The method is not allowed for this route.'), 405)
            : static::error('route_not_found', __('There is no API route for this address and method.'), 404);
    }

    /** Regex for "/namespace/route" with {name} or {name:regex} placeholders. */
    public static function pattern(string $namespace, string $route): string
    {
        $parts = preg_split('/(\{[a-zA-Z_][a-zA-Z0-9_]*(?::[^}]+)?\})/', $route, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $regex = '';
        foreach ($parts ?: [] as $part) {
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^}]+))?\}$/', $part, $m)) {
                $regex .= '(?P<'.$m[1].'>'.(($m[2] ?? '') !== '' ? $m[2] : '[^/]+').')';
            } else {
                $regex .= preg_quote($part, '#');
            }
        }

        return '#^/'.preg_quote(trim($namespace, '/'), '#').$regex.'/?$#';
    }

    protected function run(array $def, Request $request, array $urlParams = [])
    {
        $params = array_merge($request->query(), $request->post(), $request->isJson() ? (array) $request->json()->all() : [], $urlParams);

        try {
            $can = $def['can'];
            $allowed = match (true) {
                $can === true => true,
                is_string($can) && ! is_callable($can) => Account::can($can),
                is_callable($can) => call_user_func($can, $request, $params),
                default => false,
            };
            if ($allowed instanceof RestError) {
                return $allowed->toResponse();
            }
            if (! $allowed) {
                return RestError::forbidden()->toResponse();
            }
            $params = $this->validateParams($def['params'], $params);
            if ($params instanceof RestError) {
                return $params->toResponse();
            }
            $result = call_user_func($def['handler'], $request, $params);
        } catch (Throwable $e) {
            report($e);

            return (new RestError('server_error', config('app.debug') ? $e->getMessage() : 'Something went wrong.', 500))->toResponse();
        }

        if ($result instanceof RestError) {
            return $result->toResponse();
        }
        if ($result instanceof \Symfony\Component\HttpFoundation\Response) {
            return $result;
        }

        return response()->json($result);
    }

    /** Check and cast params against their rules (type, required, default, choices, check, clean). */
    public function validateParams(array $rules, array $params): array|RestError
    {
        $errors = [];
        foreach ($rules as $name => $rule) {
            $rule = (array) $rule;
            if (! array_key_exists($name, $params)) {
                if (! empty($rule['required'])) {
                    $errors[$name] = 'Required.';
                } elseif (array_key_exists('default', $rule)) {
                    $params[$name] = $rule['default'];
                }

                continue;
            }
            $value = $params[$name];
            $type = $rule['type'] ?? null;
            $ok = match ($type) {
                'integer' => filter_var($value, FILTER_VALIDATE_INT) !== false,
                'number' => is_numeric($value),
                'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== null,
                'array' => is_array($value),
                'object' => is_array($value),
                'string' => is_scalar($value),
                default => true,
            };
            if (! $ok) {
                $errors[$name] = "Must be of type {$type}.";

                continue;
            }
            $value = match ($type) {
                'integer' => (int) $value,
                'number' => $value + 0,
                'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'string' => (string) $value,
                default => $value,
            };
            if (isset($rule['choices']) && ! in_array($value, (array) $rule['choices'], true)) {
                $errors[$name] = 'Must be one of: '.implode(', ', (array) $rule['choices']).'.';

                continue;
            }
            if (isset($rule['check']) && is_callable($rule['check']) && ! call_user_func($rule['check'], $value)) {
                $errors[$name] = 'Invalid value.';

                continue;
            }
            if (isset($rule['clean']) && is_callable($rule['clean'])) {
                $value = call_user_func($rule['clean'], $value);
            }
            $params[$name] = $value;
        }

        return $errors ? new RestError('invalid_params', 'Invalid parameter(s): '.implode(', ', array_keys($errors)), 400, ['params' => $errors]) : $params;
    }

    /* --------------------------------------------------------------- meta */

    /** Entry meta fields the API reads and writes (Rest::meta()). Options: type, single, description, clean, can. */
    public function registerMeta(string $type, string $key, array $options = []): void
    {
        $this->meta[$type][$key] = array_merge(['type' => 'string', 'single' => true, 'clean' => null, 'can' => null, 'description' => ''], $options);
    }

    /** @return array<string, array> */
    public function meta(string $type): array
    {
        return ($this->meta[$type] ?? []) + ($this->meta['*'] ?? []);
    }

    /* ---------------------------------------------------------- responses */

    /** A paginated list. Totals are in the X-Total-Count and X-Total-Pages headers; pages are linked in Link. */
    public static function paginated(LengthAwarePaginator $page, array $items, Request $request): JsonResponse
    {
        $response = response()->json(static::fields($items, $request));
        $response->headers->set('X-Total-Count', (string) $page->total());
        $response->headers->set('X-Total-Pages', (string) $page->lastPage());
        $links = [];
        $base = $request->url();
        $query = $request->query();
        if ($page->currentPage() > 1) {
            $links[] = '<'.$base.'?'.http_build_query(['page' => $page->currentPage() - 1] + $query).'>; rel="prev"';
        }
        if ($page->currentPage() < $page->lastPage()) {
            $links[] = '<'.$base.'?'.http_build_query(['page' => $page->currentPage() + 1] + $query).'>; rel="next"';
        }
        if ($links) {
            $response->headers->set('Link', implode(', ', $links));
        }

        return $response;
    }

    /** Keep only the fields asked for with ?fields=id,title,content.html */
    public static function fields(array $data, Request $request): array
    {
        $fields = array_filter(array_map('trim', explode(',', (string) $request->query('fields', ''))));
        if (! $fields) {
            return $data;
        }
        $pick = function (array $item) use ($fields) {
            $out = [];
            foreach ($fields as $path) {
                $parts = explode('.', $path);
                $value = $item;
                foreach ($parts as $p) {
                    if (! is_array($value) || ! array_key_exists($p, $value)) {
                        continue 2;
                    }
                    $value = $value[$p];
                }
                $ref = &$out;
                foreach ($parts as $i => $p) {
                    if ($i === count($parts) - 1) {
                        $ref[$p] = $value;
                    } else {
                        $ref[$p] ??= [];
                        $ref = &$ref[$p];
                    }
                }
                unset($ref);
            }

            return $out;
        };

        return array_is_list($data) ? array_map(fn ($i) => is_array($i) ? $pick($i) : $i, $data) : $pick($data);
    }

    public static function perPage(Request $request, int $default = 10): int
    {
        return max(1, min(100, (int) $request->query('per_page', $default)));
    }

    public static function error(string $code, string $message, int $status = 400, array $details = []): JsonResponse
    {
        return (new RestError($code, $message, $status, $details))->toResponse();
    }
}
