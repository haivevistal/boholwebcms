<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use Closure;

/**
 * One thing a connected app can do. Extensions add their own:
 *
 *   Hook::modify('boholweb-mcp:tools', fn (array $tools) => [...$tools, new \BoholwebMcp\Tool(
 *       'list_bookings', 'List bookings', 'Latest bookings with guest, date and status.',
 *       ['limit' => ['type' => 'integer', 'default' => 20]],
 *       fn (array $in) => Bookings::latest($in['limit']),
 *   )]);
 */
final class Tool
{
    /**
     * @param array<string, array> $props  JSON Schema properties; 'required' => true and 'default' are read here
     * @param Closure(array, Server): (array|string) $handler
     */
    public function __construct(
        public readonly string $name,
        public readonly string $title,
        public readonly string $description,
        public readonly array $props,
        public readonly Closure $handler,
        public readonly string $level = 'read',
        public readonly bool $changes = false,
        public readonly bool $destructive = false,
        public readonly bool $outside = false,
        public readonly ?array $rawSchema = null,
    ) {
    }

    public function definition(): array
    {
        $required = [];
        $props = [];
        foreach ($this->props as $name => $p) {
            if (! empty($p['required'])) {
                $required[] = $name;
            }
            unset($p['required']);
            $props[$name] = $p;
        }
        $schema = $this->rawSchema ?? array_filter(['type' => 'object', 'properties' => $props ?: new \stdClass, 'required' => $required], fn ($v) => $v !== []);

        return [
            'name' => $this->name, 'title' => $this->title, 'description' => $this->description, 'inputSchema' => $schema,
            'annotations' => ['title' => $this->title, 'readOnlyHint' => ! $this->changes, 'destructiveHint' => $this->destructive, 'openWorldHint' => $this->outside],
        ];
    }

    /** Check and tidy the arguments: required ones, types, choices, defaults. Unknown ones are refused, so a typo is noticed. */
    public function clean(array $in): array
    {
        if ($this->rawSchema !== null) {
            return $in;
        }
        if ($unknown = array_diff(array_keys($in), array_keys($this->props))) {
            throw new ToolError('Unknown argument: '.implode(', ', $unknown).'. This tool takes: '.(implode(', ', array_keys($this->props)) ?: 'nothing').'.');
        }
        $out = [];
        foreach ($this->props as $name => $p) {
            $v = $in[$name] ?? null;
            if ($v === null) {
                if (! empty($p['required'])) {
                    throw new ToolError("The argument \"{$name}\" is missing.");
                }
                if (array_key_exists('default', $p)) {
                    $out[$name] = $p['default'];
                }
                continue;
            }
            $type = $p['type'] ?? null;
            if (in_array($type, ['array', 'object'], true) && is_string($v) && is_array($j = json_decode($v, true))) {
                $v = $j; // some models send lists as a JSON string
            }
            $ok = match ($type) {
                'integer' => filter_var($v, FILTER_VALIDATE_INT) !== false,
                'boolean' => filter_var($v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== null,
                'string' => is_scalar($v),
                'array' => is_array($v) && array_is_list($v),
                'object' => is_array($v),
                default => true,
            };
            if (! $ok) {
                throw new ToolError("The argument \"{$name}\" must be of type {$type}.");
            }
            $v = match ($type) {
                'integer' => max($p['minimum'] ?? PHP_INT_MIN, min($p['maximum'] ?? PHP_INT_MAX, (int) $v)),
                'boolean' => filter_var($v, FILTER_VALIDATE_BOOLEAN),
                'string' => (string) $v,
                default => $v,
            };
            if (isset($p['enum']) && ! in_array($v, $p['enum'], true)) {
                throw new ToolError("The argument \"{$name}\" must be one of: ".implode(', ', $p['enum']).'.');
            }
            $out[$name] = $v;
        }

        return $out;
    }

    /** A short line for the activity list: what was touched, never the content. */
    public function summary(array $in): string
    {
        $bits = [];
        foreach (['kind', 'type', 'slug', 'id', 'path', 'title', 'name', 'search', 'query', 'action', 'location', 'status'] as $k) {
            if (isset($in[$k]) && is_scalar($in[$k]) && $in[$k] !== '') {
                $bits[] = mb_substr((string) $in[$k], 0, 80);
            }
        }
        if (is_array($in['changes'] ?? null)) {
            $bits[] = implode(', ', array_slice(array_map(fn ($c) => is_array($c) && is_string($c['path'] ?? null) ? $c['path'] : '?', $in['changes']), 0, 5));
        }
        if (is_array($in['settings'] ?? null)) {
            $bits[] = implode(', ', array_slice(array_keys($in['settings']), 0, 8));
        }

        return implode(' · ', $bits);
    }
}
