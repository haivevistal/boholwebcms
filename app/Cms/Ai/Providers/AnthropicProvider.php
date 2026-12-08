<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Providers;

/** Claude — Messages API with tool use and prompt caching. */
final class AnthropicProvider extends Provider
{
    private const BASE = 'https://api.anthropic.com/v1';

    public function id(): string
    {
        return 'anthropic';
    }

    private function headers(): array
    {
        return [
            'x-api-key' => $this->apiKey,
            'anthropic-version' => '2023-06-01',
            'content-type' => 'application/json',
        ];
    }

    public function buildRequest(string $system, array $messages, array $tools, int $maxTokens): array
    {
        $out = [];
        foreach ($messages as $m) {
            $blocks = [];
            foreach ($m['content'] as $b) {
                $blocks[] = match ($b['type']) {
                    'text' => ['type' => 'text', 'text' => $b['text'] !== '' ? $b['text'] : '…'],
                    'tool_use' => ['type' => 'tool_use', 'id' => $b['id'], 'name' => $b['name'], 'input' => self::obj($b['input'] ?? [])],
                    'tool_result' => [
                        'type' => 'tool_result', 'tool_use_id' => $b['tool_use_id'],
                        'content' => (string) $b['content'], 'is_error' => (bool) ($b['is_error'] ?? false),
                    ],
                    default => null,
                };
            }
            $blocks = array_values(array_filter($blocks));
            if ($blocks === []) {
                continue;
            }
            // Roles must alternate: merge consecutive messages of the same role.
            if ($out && end($out)['role'] === $m['role']) {
                $out[array_key_last($out)]['content'] = [...end($out)['content'], ...$blocks];
            } else {
                $out[] = ['role' => $m['role'], 'content' => $blocks];
            }
        }

        // Cache the conversation so far (system + tools + history) — each step re-sends it.
        if ($out) {
            $li = array_key_last($out);
            $bi = array_key_last($out[$li]['content']);
            $out[$li]['content'][$bi]['cache_control'] = ['type' => 'ephemeral'];
        }

        $toolDefs = array_map(fn ($t) => [
            'name' => $t['name'],
            'description' => $t['description'],
            'input_schema' => $t['input_schema'],
        ], $tools);
        if ($toolDefs) {
            $toolDefs[array_key_last($toolDefs)]['cache_control'] = ['type' => 'ephemeral'];
        }

        return [
            'method' => 'POST',
            'url' => self::BASE.'/messages',
            'headers' => $this->headers(),
            'body' => array_filter([
                'model' => $this->model,
                'max_tokens' => $maxTokens,
                'system' => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]],
                'messages' => $out,
                'tools' => $toolDefs ?: null,
            ], fn ($v) => $v !== null),
        ];
    }

    public function parseResponse(array $json): ProviderReply
    {
        $content = [];
        foreach ($json['content'] ?? [] as $b) {
            if (($b['type'] ?? '') === 'text' && trim($b['text'] ?? '') !== '') {
                $content[] = ['type' => 'text', 'text' => $b['text']];
            } elseif (($b['type'] ?? '') === 'tool_use') {
                $content[] = ['type' => 'tool_use', 'id' => $b['id'], 'name' => $b['name'], 'input' => (array) ($b['input'] ?? [])];
            }
        }
        $u = $json['usage'] ?? [];

        return new ProviderReply(
            $content,
            null,
            (string) ($json['stop_reason'] ?? ''),
            (int) (($u['input_tokens'] ?? 0) + ($u['cache_read_input_tokens'] ?? 0) + ($u['cache_creation_input_tokens'] ?? 0)),
            (int) ($u['output_tokens'] ?? 0),
        );
    }

    public function modelsRequest(): array
    {
        return ['method' => 'GET', 'url' => self::BASE.'/models?limit=100', 'headers' => $this->headers(), 'body' => []];
    }

    public function parseModels(array $json): array
    {
        return array_map(
            fn ($m) => ['id' => $m['id'], 'label' => $m['display_name'] ?? $m['id']],
            $json['data'] ?? []
        );
    }
}
