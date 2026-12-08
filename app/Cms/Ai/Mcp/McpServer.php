<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Mcp;

use App\Cms\Ai\Agent\Store;
use App\Cms\Ai\Bridge\CoreBridge;
use App\Cms\Ai\Template\TemplateBuilder;
use App\Cms\Ai\Template\TemplateFiles;
use App\Cms\Ai\Tools\ToolContext;
use App\Cms\Ai\Tools\ToolRegistry;
use App\Sdk\Account;
use App\Sdk\Site;

/**
 * The site as an MCP server (Streamable HTTP transport, JSON responses, stateless).
 * Endpoint: POST /api/boholwebai/v1/mcp — authenticate with a BoholwebCMS API key (Profile → API Keys).
 *
 * Exposes the same tools the built-in chat uses, so Claude Desktop, Claude Code, Codex CLI, Gemini CLI or any
 * MCP client can build the template. Activation still needs the owner's click in the admin.
 */
final class McpServer
{
    public const SERVER_NAME = 'boholwebai';

    public function __construct(
        private ToolRegistry $tools,
        private Store $store,
        private CoreBridge $bridge,
        private TemplateFiles $files,
        private TemplateBuilder $builder,
        private int $userId,
    ) {
    }

    /**
     * @return array|list<array>|null  the JSON-RPC response(s); null when the message was only notifications
     */
    public function handle(mixed $payload): array|null
    {
        if (is_array($payload) && array_is_list($payload) && $payload !== []) {
            $out = array_values(array_filter(array_map(fn ($m) => $this->one($m), $payload)));

            return $out ?: null;
        }

        return $this->one($payload);
    }

    private function one(mixed $msg): ?array
    {
        if (! is_array($msg) || ($msg['jsonrpc'] ?? null) !== '2.0' || ! isset($msg['method']) || ! is_string($msg['method'])) {
            return self::error($msg['id'] ?? null, -32600, 'Invalid Request');
        }
        $isNotification = ! array_key_exists('id', $msg);
        $id = $msg['id'] ?? null;
        $params = (array) ($msg['params'] ?? []);

        try {
            $result = match ($msg['method']) {
                'initialize' => $this->initialize($params),
                'ping' => new \stdClass(),
                'tools/list' => ['tools' => $this->toolList()],
                'tools/call' => $this->call($params),
                'resources/list' => ['resources' => []],
                'prompts/list' => ['prompts' => $this->prompts()],
                'prompts/get' => $this->prompt($params),
                default => $isNotification ? null : throw new McpMethodNotFound($msg['method']),
            };
        } catch (McpMethodNotFound $e) {
            return self::error($id, -32601, 'Method not found: '.$e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return self::error($id, -32602, $e->getMessage());
        } catch (\Throwable $e) {
            return self::error($id, -32603, 'Internal error: '.$e->getMessage());
        }

        return $isNotification ? null : ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    private static function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    private function initialize(array $params): array
    {
        $supported = (array) config('boholwebai.mcp.protocol_versions', ['2025-06-18']);
        $asked = (string) ($params['protocolVersion'] ?? '');

        return [
            'protocolVersion' => in_array($asked, $supported, true) ? $asked : $supported[0],
            'capabilities' => ['tools' => ['listChanged' => false], 'prompts' => ['listChanged' => false]],
            'serverInfo' => ['name' => self::SERVER_NAME, 'title' => 'BoholwebAI — '.Site::url(), 'version' => Site::version()],
            'instructions' => 'Tools to build a new template, pages, menus and widgets for this BoholwebCMS site. Start with get_site_overview and '
                .'get_template_kit_reference. Everything stays a draft until the site owner approves activation in the admin. '
                .'Use the "build_site" prompt for the full workflow.',
        ];
    }

    private function toolList(): array
    {
        $out = [];
        foreach ($this->tools->all() as $tool) {
            $out[] = [
                'name' => $tool->name,
                'title' => $tool->label ?: null,
                'description' => $tool->description,
                'inputSchema' => $tool->schema,
                'annotations' => [
                    'readOnlyHint' => ! $tool->writes && $tool->runs === 'server',
                    'destructiveHint' => false,
                    'openWorldHint' => in_array($tool->name, ['fetch_reference_site', 'get_reference_css'], true),
                ],
            ];
        }

        return array_map(fn ($t) => array_filter($t, fn ($v) => $v !== null), $out);
    }

    private function call(array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        if (! $this->tools->get($name)) {
            throw new \InvalidArgumentException("Unknown tool: {$name}");
        }
        $args = $params['arguments'] ?? [];
        if (! is_array($args)) {
            throw new \InvalidArgumentException('arguments must be an object.');
        }

        $result = $this->tools->execute($name, $args, $this->context());

        return [
            'content' => [['type' => 'text', 'text' => $result['client'] !== null ? 'This step needs the admin chat.' : $result['content']]],
            'isError' => $result['is_error'],
        ];
    }

    /** One open build per user for MCP work; a finished one starts a fresh build. */
    private function context(): ToolContext
    {
        $buildId = (int) Account::meta($this->userId, 'boholwebai_mcp_build', 0);
        $build = $buildId ? $this->store->build($buildId) : null;
        if (! $build || ! in_array($build['status'], ['draft', 'awaiting_approval'], true)) {
            $buildId = $this->store->createBuild($this->userId, null);
            Account::setMeta($this->userId, 'boholwebai_mcp_build', $buildId);
        }

        return new ToolContext($buildId, null, $this->userId, 'mcp', $this->store, $this->bridge, $this->files, $this->builder);
    }

    private function prompts(): array
    {
        return [[
            'name' => 'build_site',
            'title' => 'Build a template for this site',
            'description' => 'The full BoholwebAI workflow, optionally modelled on a reference site.',
            'arguments' => [
                ['name' => 'brief', 'description' => 'What the site is about and how it should look.', 'required' => true],
                ['name' => 'reference_url', 'description' => 'A site whose layout and style to follow.', 'required' => false],
            ],
        ]];
    }

    private function prompt(array $params): array
    {
        if (($params['name'] ?? '') !== 'build_site') {
            throw new \InvalidArgumentException('Unknown prompt.');
        }
        $a = (array) ($params['arguments'] ?? []);
        $ref = ! empty($a['reference_url']) ? "\nReference site to mimic (layout and style only — write original text, use placeholder images): {$a['reference_url']}" : '';
        $text = "Build a new BoholwebCMS template for this site.\nBrief: ".($a['brief'] ?? '').$ref
            ."\n\nSteps: get_site_overview → (fetch_reference_site) → get_template_kit_reference and study the aurora template → create_template → "
            .'write_template_files → build_template until ok → create_page for every page → plan_menu / plan_widgets / set_front_page → '
            .'preview_template (gives preview links) → request_activation. The owner approves in the admin.';

        return ['description' => 'Build a template', 'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $text]]]];
    }
}
