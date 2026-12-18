<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use App\Cms\GraphQL\LaravelRestCaller;
use App\Cms\GraphQL\RestResult;

/** The site's own REST API, called inside this request: the same permissions, checks, revisions and hooks. */
final class Rest
{
    public static function get(string $path, array $query = []): RestResult
    {
        return (new LaravelRestCaller(app('router'), request()))->call('GET', 'v1/'.$path, array_filter($query, fn ($v) => $v !== null && $v !== ''));
    }

    public static function send(string $method, string $path, array $body = [], array $query = []): RestResult
    {
        return (new LaravelRestCaller(app('router'), request()))->call($method, 'v1/'.$path, $query, $body);
    }

    /** "page", "pages" or a custom type's name → its API path. */
    public static function typePath(string $type): string
    {
        static $map = null;
        if ($map === null) {
            foreach ((array) self::get('types')->data as $name => $t) {
                $map[$name] = $map[$t['api_path']] = $t['api_path'];
            }
        }

        return $map[$type] ?? throw new ToolError("There is no content type \"{$type}\". Types here: ".implode(', ', array_unique(array_keys((array) self::get('types')->data))).'.');
    }

    public static function taxonomyPath(string $taxonomy): string
    {
        foreach ((array) self::get('taxonomies')->data as $name => $t) {
            if ($taxonomy === $name || $taxonomy === $t['api_path']) {
                return $t['api_path'];
            }
        }
        throw new ToolError("There is no taxonomy \"{$taxonomy}\".");
    }
}
