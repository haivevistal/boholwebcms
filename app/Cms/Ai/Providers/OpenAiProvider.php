<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Providers;

use Closure;

/**
 * ChatGPT and Codex — OpenAI Responses API with function calling.
 * Runs stateless (`store: false`); reasoning items come back encrypted and are replayed on the next turn.
 */
final class OpenAiProvider extends Provider
{
    private const BASE = 'https://api.openai.com/v1';

    public function __construct(string $apiKey, string $model, private string $providerId = 'openai', ?Closure $transport = null)
    {
        parent::__construct($apiKey, $model, $transport);
    }

    public function id(): string
    {
        return $this->providerId;
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.$this->apiKey, 'Content-Type' => 'application/json'];
    }

    private function reasoningModel(): bool
    {
        return (bool) preg_match('/^(gpt-5|o\d|codex)/i', $this->model);
    }

    public function buildRequest(string $system, array $messages, array $tools, int $maxTokens): array
    {
        $input = [];
        foreach ($messages as $m) {
            if ($m['role'] === 'assistant') {
                $raw = $m['raw'] ?? null;
                if (is_array($raw) && in_array($raw['provider'] ?? '', ['openai', 'codex'], true) && is_array($raw['data'] ?? null)) {
                    foreach ($raw['data'] as $item) {
                        $input[] = $item;
                    }
                    continue;
                }
                foreach ($m['content'] as $b) {
                    if ($b['type'] === 'text') {
                        $input[] = ['role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $b['text']]]];
                    } elseif ($b['type'] === 'tool_use') {
                        $input[] = [
                            'type' => 'function_call', 'call_id' => $b['id'], 'name' => $b['name'],
                            'arguments' => json_encode(self::obj($b['input'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        ];
                    }
                }
                continue;
            }
            $texts = [];
            foreach ($m['content'] as $b) {
                if ($b['type'] === 'tool_result') {
                    $input[] = ['type' => 'function_call_output', 'call_id' => $b['tool_use_id'], 'output' => ($b['is_error'] ?? false ? 'ERROR: ' : '').$b['content']];
                } elseif ($b['type'] === 'text') {
                    $texts[] = ['type' => 'input_text', 'text' => $b['text']];
                }
            }
            if ($texts) {
                $input[] = ['role' => 'user', 'content' => $texts];
            }
        }

        $body = [
            'model' => $this->model,
            'instructions' => $system,
            'input' => $input,
            'tools' => array_map(fn ($t) => [
                'type' => 'function',
                'name' => $t['name'],
                'description' => $t['description'],
                'parameters' => $t['input_schema'],
                'strict' => false,
            ], $tools),
            'max_output_tokens' => $maxTokens,
            'store' => false,
        ];
        if ($this->reasoningModel()) {
            $body['include'] = ['reasoning.encrypted_content'];
        }

        return ['method' => 'POST', 'url' => self::BASE.'/responses', 'headers' => $this->headers(), 'body' => $body];
    }

    public function parseResponse(array $json): ProviderReply
    {
        $content = [];
        $raw = [];
        foreach ($json['output'] ?? [] as $item) {
            $type = $item['type'] ?? '';
            if ($type === 'message') {
                $text = '';
                foreach ($item['content'] ?? [] as $part) {
                    if (($part['type'] ?? '') === 'output_text') {
                        $text .= $part['text'];
                    }
                }
                if (trim($text) !== '') {
                    $content[] = ['type' => 'text', 'text' => $text];
                }
                $raw[] = ['role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $text]]];
            } elseif ($type === 'function_call') {
                $args = json_decode((string) ($item['arguments'] ?? '{}'), true);
                $content[] = ['type' => 'tool_use', 'id' => $item['call_id'], 'name' => $item['name'], 'input' => is_array($args) ? $args : []];
                $raw[] = ['type' => 'function_call', 'call_id' => $item['call_id'], 'name' => $item['name'], 'arguments' => $item['arguments'] ?? '{}'];
            } elseif ($type === 'reasoning') {
                unset($item['id'], $item['status']); // not valid on stateless replay
                $raw[] = $item;
            }
        }

        $status = (string) ($json['status'] ?? '');
        $stop = $status === 'incomplete' ? ($json['incomplete_details']['reason'] ?? 'incomplete') : ($content && end($content)['type'] === 'tool_use' ? 'tool_use' : 'end_turn');
        $u = $json['usage'] ?? [];

        return new ProviderReply($content, ['provider' => $this->providerId, 'data' => $raw], $stop, (int) ($u['input_tokens'] ?? 0), (int) ($u['output_tokens'] ?? 0));
    }

    public function modelsRequest(): array
    {
        return ['method' => 'GET', 'url' => self::BASE.'/models', 'headers' => $this->headers(), 'body' => []];
    }

    public function parseModels(array $json): array
    {
        $models = array_values(array_filter(
            array_map(fn ($m) => $m['id'] ?? '', $json['data'] ?? []),
            fn ($id) => (bool) preg_match($this->providerId === 'codex' ? '/codex/i' : '/^(gpt-|o\d|chatgpt)/i', $id)
                && ! preg_match('/(audio|realtime|tts|transcribe|image|embedding|search|moderation|instruct)/i', $id)
        ));
        rsort($models);

        return array_map(fn ($id) => ['id' => $id, 'label' => $id], $models);
    }
}
