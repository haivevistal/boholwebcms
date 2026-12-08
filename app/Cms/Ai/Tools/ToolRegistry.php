<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Tools;

use App\Sdk\Hook;
use Illuminate\Support\Facades\Log;

/**
 * Every tool the AI (chat or MCP client) can use. Extensions add their own with the
 * `boholwebai:tools` modifier: `Hook::modify('boholwebai:tools', fn (array $tools) => [...$tools, new Tool(…)])`.
 */
final class ToolRegistry
{
    /** @var array<string,Tool>|null */
    private ?array $tools = null;

    /** @return array<string,Tool> */
    public function all(): array
    {
        if ($this->tools === null) {
            $list = [...SiteTools::tools(), ...TemplateTools::tools(), ...ContentTools::tools(), ...AuditTools::tools()];
            $list = (array) Hook::process('boholwebai:tools', $list);
            $this->tools = [];
            foreach ($list as $tool) {
                if ($tool instanceof Tool) {
                    $this->tools[$tool->name] = $tool;
                }
            }
        }

        return $this->tools;
    }

    public function get(string $name): ?Tool
    {
        return $this->all()[$name] ?? null;
    }

    /**
     * Bring a model's tool input in line with the tool's schema. Some models send an array or object argument as a
     * JSON string ("files": "[{\"path\": …}]"), an object where a list is expected, or a whole input that is a
     * string. Those are decoded here, so tools and the stored history always see real arrays.
     */
    public function coerce(string $name, mixed $input): array
    {
        $schema = $this->get($name)?->schema ?? ['type' => 'object'];
        $value = self::coerceValue($schema + ['type' => 'object'], $input);

        return is_array($value) ? $value : [];
    }

    private static function coerceValue(array $schema, mixed $value): mixed
    {
        $type = $schema['type'] ?? null;
        if (! in_array($type, ['array', 'object'], true)) {
            return $value;
        }
        if (is_string($value)) {
            $decoded = json_decode(trim($value), true);
            if (! is_array($decoded)) {
                return $type === 'array' && trim($value) !== '' ? [$value] : [];
            }
            $value = $decoded;
        } elseif (is_object($value)) {
            $value = json_decode(json_encode($value), true);
        }
        if (! is_array($value)) {
            return [];
        }
        if ($type === 'array') {
            if (! array_is_list($value)) {
                // {"0": {...}, "1": {...}} or a single item object
                $value = isset($value['path']) || isset($value['title']) || isset($value['type']) ? [$value] : array_values($value);
            }
            $items = is_array($schema['items'] ?? null) ? $schema['items'] : [];

            return array_map(fn ($v) => self::coerceValue($items, $v), $value);
        }
        $props = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        foreach ($props as $key => $prop) {
            if (array_key_exists($key, $value) && is_array($prop)) {
                $value[$key] = self::coerceValue($prop, $value[$key]);
            }
        }

        return $value;
    }

    /** @return list<array{name:string,description:string,input_schema:array}> */
    public function definitions(): array
    {
        return array_values(array_map(fn (Tool $t) => $t->definition(), $this->all()));
    }

    public function isClient(string $name): bool
    {
        return ($this->get($name)?->runs ?? 'server') === 'client';
    }

    /**
     * Run a server tool (or a client tool's MCP handler).
     *
     * @return array{content:string, is_error:bool, client:?array}
     *   `client` is set when a chat tool must finish in the browser; content is then empty.
     */
    /**
     * The permission the assistant's user needs for each tool that changes the site (2.21.1). BoholwebAI acts as its
     * user, so it can never do what they couldn't do themselves — even if a web page it reads tells it to. Writing and
     * previewing template code counts as installing a template: that PHP runs on the server.
     */
    public const PERMISSIONS = [
        'create_template' => 'templates.install', 'write_template_files' => 'templates.install', 'delete_template_file' => 'templates.install',
        'build_template' => 'templates.install', 'preview_template' => 'templates.install', 'request_activation' => 'templates.install',
        'create_page' => 'pages.edit', 'update_page' => 'pages.edit', 'remove_page' => 'pages.edit',
        'plan_menu' => 'templates.customize', 'plan_widgets' => 'templates.customize',
        'set_front_page' => 'settings.reading', 'create_placeholder_image' => 'media.upload',
    ];

    public function execute(string $name, array $input, ToolContext $ctx): array
    {
        $tool = $this->get($name);
        if (! $tool) {
            return ['content' => "Unknown tool \"{$name}\".", 'is_error' => true, 'client' => null];
        }
        $need = (string) Hook::process('boholwebai:tool:permission', self::PERMISSIONS[$name] ?? '', $name);
        if ($need !== '' && ! \App\Sdk\Account::can($need)) {
            return ['content' => "Not allowed: your user account doesn't have the {$need} permission, so {$name} can't be used. Ask an administrator.", 'is_error' => true, 'client' => null];
        }
        $handler = $ctx->source === 'mcp' && $tool->mcpHandler ? $tool->mcpHandler : $tool->handler;

        try {
            $input = $this->coerce($name, $input);
            $input = (array) Hook::process('boholwebai:tool:input', $input, $name, $ctx);
            $result = $handler($input, $ctx);
            if (is_array($result) && isset($result['__client'])) {
                return ['content' => '', 'is_error' => false, 'client' => $result['__client']];
            }
            $result = Hook::process('boholwebai:tool:result', $result, $name, $input, $ctx);
            Hook::trigger('boholwebai:tool:ran', $name, $input, $ctx);
            if ($tool->writes) {
                $ctx->log($tool->label ?: $name);
            }

            return ['content' => self::stringify($result), 'is_error' => false, 'client' => null];
        } catch (ToolException|\InvalidArgumentException|\App\Cms\Ai\Template\TemplateFileException|\App\Cms\Ai\Bridge\BridgeException $e) {
            return ['content' => $e->getMessage(), 'is_error' => true, 'client' => null];
        } catch (\Throwable $e) {
            Log::error('BoholwebAI tool '.$name.' failed: '.$e->getMessage(), ['exception' => $e]);

            return ['content' => 'Internal error in '.$name.': '.$e->getMessage(), 'is_error' => true, 'client' => null];
        }
    }

    public static function stringify(mixed $result): string
    {
        $max = (int) config('boholwebai.tool_result_max_chars', 40000);
        $s = is_string($result) ? $result : json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (mb_strlen((string) $s) > $max) {
            $s = mb_substr((string) $s, 0, $max)."\n… (truncated at {$max} characters)";
        }

        return (string) $s;
    }
}
