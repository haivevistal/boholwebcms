<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\GraphQL\RestCallException;
use App\Cms\GraphQL\SchemaBuilder;
use Closure;
use GraphQL\Type\Definition\Type;

/**
 * Add to the GraphQL API (/graphql, Configuration → API → Enable GraphQL) from an extension:
 *
 *   GraphQL::field('Entry', 'price', [
 *       'type' => 'Float',
 *       'resolve' => fn (array $entry) => (float) ($entry['meta']['_price'] ?? 0),
 *   ]);
 *
 *   GraphQL::type('Order', fn (SchemaBuilder $s) => new ObjectType(['name' => 'Order', 'fields' => [
 *       'id' => Type::id(), 'total' => Type::float(), 'customer' => $s->type('User'),
 *   ]]));
 *   GraphQL::query('orders', fn (SchemaBuilder $s) => [
 *       'type' => Type::listOf($s->type('Order')),
 *       'resolve' => fn () => GraphQL::rest('simple-shop/v1/orders'),
 *   ]);
 *   GraphQL::mutation('refundOrder', fn (SchemaBuilder $s) => [ … 'resolve' => fn ($root, $args) => GraphQL::restWrite('POST', 'simple-shop/v1/orders/'.$args['id'].'/refund') ]);
 *
 * Register from your extension file (or the "graphql:register" event); the schema is built on the first GraphQL request.
 * Field configs may be arrays or closures receiving the SchemaBuilder ($s->type('Entry'), 'JSON', 'User' …);
 * 'type' may be a Type or the name of a core/registered type ('String', 'Int', 'Float', 'Boolean', 'ID', 'JSON', 'Entry', '[Entry]', 'Entry!').
 */
final class GraphQL
{
    /** @var array<string, array<string, array|Closure>> scope (query|mutation|TypeName) → field → config */
    private static array $fields = [];

    /** @var array<string, Closure> */
    private static array $types = [];

    private static ?SchemaBuilder $current = null;

    public static function query(string $name, array|Closure $config): void
    {
        self::$fields['query'][$name] = $config;
    }

    public static function mutation(string $name, array|Closure $config): void
    {
        self::$fields['mutation'][$name] = $config;
    }

    /** Add a field to a core type: Entry, Term, MediaItem, Comment, User, Site (or one you registered). */
    public static function field(string $type, string $name, array|Closure $config): void
    {
        self::$fields[$type][$name] = $config;
    }

    /** @param Closure(SchemaBuilder): Type $factory */
    public static function type(string $name, Closure $factory): void
    {
        self::$types[$name] = $factory;
    }

    /** Read a REST endpoint from a resolver (same permissions as the GraphQL request). */
    public static function rest(string $path, array $query = []): mixed
    {
        return self::builder()->get(ltrim(preg_replace('#^/?api/#', '', $path), '/'), $query)->data;
    }

    /** Change something through a REST endpoint from a mutation resolver (checks read-only keys). */
    public static function restWrite(string $method, string $path, array $body = [], array $query = []): mixed
    {
        return self::builder()->write(strtoupper($method), ltrim(preg_replace('#^/?api/#', '', $path), '/'), $body, $query);
    }

    /* -------------------------------------------------------------- internal */

    /** @internal */
    public static function registeredFields(string $scope, SchemaBuilder $builder): array
    {
        self::$current = $builder;
        $out = [];
        foreach (self::$fields[$scope] ?? [] as $name => $config) {
            $config = $config instanceof Closure ? $config($builder) : $config;
            if (isset($config['type']) && is_string($config['type'])) {
                $config['type'] = self::resolveType($config['type'], $builder);
            }
            foreach ((array) ($config['args'] ?? []) as $arg => $spec) {
                if (is_string($spec)) {
                    $config['args'][$arg] = ['type' => self::resolveType($spec, $builder)];
                } elseif (is_array($spec) && is_string($spec['type'] ?? null)) {
                    $config['args'][$arg]['type'] = self::resolveType($spec['type'], $builder);
                }
            }
            $out[$name] = $config;
        }

        return $out;
    }

    /** @internal */
    public static function registeredTypes(SchemaBuilder $builder): array
    {
        static $made = [];
        self::$current = $builder;
        $key = spl_object_id($builder);
        foreach (self::$types as $name => $factory) {
            $made[$key][$name] ??= $factory($builder);
        }

        return $made[$key] ?? [];
    }

    /** 'String', '[Entry]', 'Entry!', '[ID!]!' → a Type. */
    public static function resolveType(string $spec, SchemaBuilder $builder): Type
    {
        $spec = trim($spec);
        if (str_ends_with($spec, '!')) {
            return Type::nonNull(self::resolveType(substr($spec, 0, -1), $builder));
        }
        if (str_starts_with($spec, '[') && str_ends_with($spec, ']')) {
            return Type::listOf(self::resolveType(substr($spec, 1, -1), $builder));
        }

        return match ($spec) {
            'String' => Type::string(), 'Int' => Type::int(), 'Float' => Type::float(), 'Boolean' => Type::boolean(), 'ID' => Type::id(),
            default => $builder->type($spec),
        };
    }

    /** @internal */
    public static function builder(): SchemaBuilder
    {
        return self::$current ?? throw new \LogicException('GraphQL::rest() can only be used inside a GraphQL resolver.');
    }

    /** @internal Read-only API keys and anonymous visitors (rate-limited) on mutations. */
    public static function assertCanWrite(): void
    {
        if (function_exists('app') && app()->bound('cms.api_key')) {
            $key = app('cms.api_key');
            if ($key && app(\App\Cms\Api\ApiKeys::class)->isReadOnly($key)) {
                throw new RestCallException(__('This API key is read-only.'), 'read_only_key', 403);
            }
        }
        if (class_exists(\Illuminate\Support\Facades\RateLimiter::class) && function_exists('request') && function_exists('app') && app()->bound('request') && ! Account::loggedIn()) {
            $limiter = 'graphql-guest-write:'.request()->ip();
            if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($limiter, 20)) {
                throw new RestCallException(__('Too many changes from this address. Try again in a minute.'), 'rate_limited', 429);
            }
            \Illuminate\Support\Facades\RateLimiter::hit($limiter, 60);
        }
    }

    /** @internal */
    public static function siteInfo(): array
    {
        return [
            'title' => (string) Setting::get('site_title', ''),
            'tagline' => (string) Setting::get('site_tagline', ''),
            'url' => Site::url(),
            'language' => (string) Setting::get('site_language', 'en'),
            'timezone' => (string) Setting::get('timezone', 'UTC'),
            'cmsVersion' => Site::version(),
            'homeShows' => (string) Setting::get('home_shows', 'entries'),
            'homePageId' => ((int) Setting::get('home_page', 0)) ?: null,
            'entriesPageId' => ((int) Setting::get('entries_page', 0)) ?: null,
        ];
    }

    /** @internal */
    public static function entryTypeOf(int $id): ?string
    {
        $type = \App\Models\Entry::query()->whereKey($id)->value('type');

        return $type !== null ? (string) $type : null;
    }

    /** @internal tests */
    public static function reset(): void
    {
        self::$fields = [];
        self::$types = [];
        self::$current = null;
    }
}
