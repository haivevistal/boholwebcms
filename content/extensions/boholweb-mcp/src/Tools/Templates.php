<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp\Tools;

use App\Cms\Ai\Ai;
use App\Cms\Ai\Mcp\McpServer;
use App\Cms\Ai\Tools\ToolRegistry;
use App\Sdk\Account;
use App\Sdk\Hook;
use BoholwebMcp\Tool;
use BoholwebMcp\ToolError;

/**
 * BoholwebAI's tools, offered to the connected app as well (1.1.0: all of them, not only the template ones), so Claude
 * through the connector and the BoholwebAI chat in the admin do the same things the same way — with BoholwebAI's
 * rules: it only writes in the template it made, code is checked, pages it makes are its own, and the owner approves
 * a new template before it goes live. Tools that extensions add with the `boholwebai:tools` modifier come along too.
 *
 * Where this extension has a tool of the same name, its own one is used. Modifier `boholweb-mcp:ai_tool_level`
 * ($level, $name) changes the access a BoholwebAI tool needs (read, build or code).
 */
final class Templates
{
    /** These write template PHP that runs on the server: "fix code" access. */
    private const CODE = ['list_template_files', 'read_template_file', 'get_template_kit_reference', 'write_template_files', 'create_template',
        'delete_template_file', 'build_template', 'preview_template', 'request_activation'];

    private const OUTSIDE = ['fetch_reference_site', 'get_reference_css'];

    public static function available(): bool
    {
        return class_exists(Ai::class) && class_exists(ToolRegistry::class) && Ai::enabled() && Ai::canUse();
    }

    /** @param list<string> $taken names this extension already uses */
    public static function tools(object $connection, array $taken = []): array
    {
        if (! self::available()) {
            return [];
        }
        $out = [];
        foreach (app(ToolRegistry::class)->all() as $name => $t) {
            if (in_array($name, $taken, true) || ($t->runs === 'client' && $t->mcpHandler === null)) {
                continue; // ours wins; a step that only works in the admin chat is left out
            }
            $read = ! $t->writes && $t->runs === 'server';
            $level = in_array($name, self::CODE, true) ? 'code' : ($read ? 'read' : 'build');
            $level = (string) Hook::process('boholweb-mcp:ai_tool_level', $level, $name);
            $schema = json_decode((string) json_encode($t->schema), true);
            if (! is_array($schema) || ($schema['properties'] ?? []) === []) {
                $schema = ['type' => 'object', 'properties' => new \stdClass] + (is_array($schema) ? array_diff_key($schema, ['properties' => 1, 'type' => 1]) : []);
            }
            $out[] = new Tool($name, $t->label ?: $name, $t->description.' (BoholwebAI)', [], function (array $in) use ($name) {
                @set_time_limit(280);
                $r = app(McpServer::class, ['userId' => Account::id()])->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $in]]);
                $text = (string) ($r['result']['content'][0]['text'] ?? ($r['error']['message'] ?? 'No answer.'));
                if (isset($r['error']) || ! empty($r['result']['isError'])) {
                    throw new ToolError($text);
                }

                return $text;
            }, $level, ! $read, in_array($name, ['delete_template_file', 'remove_page'], true), in_array($name, self::OUTSIDE, true), $schema);
        }

        return $out;
    }
}
