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
 * Any OpenAI-compatible Chat Completions API with function calling — used for OpenRouter
 * (https://openrouter.ai/api/v1), and usable for other compatible servers through the
 * boholwebai:provider:make modifier.
 */
class ChatCompletionsProvider extends Provider
{
    public function __construct(
        string $apiKey,
        string $model,
        protected string $providerId,
        protected string $baseUrl,
        protected array $extraHeaders = [],
        ?Closure $transport = null,
    ) {
        parent::__construct($apiKey, $model, $transport);
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function id(): string
    {
        return $this->providerId;
    }

    protected function headers(): array
    {
        $h = ['Content-Type' => 'application/json'] + $this->extraHeaders;
        if ($this->apiKey !== '') {
            $h['Authorization'] = 'Bearer '.$this->apiKey;
        }

        return $h;
    }

    /** Neutral conversation → Chat Completions messages. */
    public static function toMessages(string $system, array $messages): array
    {
        $out = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $m) {
            if ($m['role'] === 'assistant') {
                $text = '';
                $calls = [];
                foreach ($m['content'] as $b) {
                    if ($b['type'] === 'text') {
                        $text .= ($text === '' ? '' : "\n\n").$b['text'];
                    } elseif ($b['type'] === 'tool_use') {
                        $calls[] = ['id' => $b['id'], 'type' => 'function', 'function' => [
                            'name' => $b['name'],
                            'arguments' => json_encode(self::obj($b['input'] ?? []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        ]];
                    }
                }
                $msg = ['role' => 'assistant', 'content' => $text !== '' ? $text : null];
                if ($calls) {
                    $msg['tool_calls'] = $calls;
                }
                $out[] = $msg;
                continue;
            }
            $texts = [];
            foreach ($m['content'] as $b) {
                if ($b['type'] === 'tool_result') {
                    $out[] = ['role' => 'tool', 'tool_call_id' => $b['tool_use_id'], 'content' => (($b['is_error'] ?? false) ? 'ERROR: ' : '').$b['content']];
                } elseif ($b['type'] === 'text') {
                    $texts[] = $b['text'];
                }
            }
            if ($texts) {
                $out[] = ['role' => 'user', 'content' => implode("\n\n", $texts)];
            }
        }

        return $out;
    }

    public static function toTools(array $tools): array
    {
        return array_map(fn ($t) => ['type' => 'function', 'function' => [
            'name' => $t['name'],
            'description' => $t['description'],
            'parameters' => $t['input_schema'],
        ]], $tools);
    }

    public function buildRequest(string $system, array $messages, array $tools, int $maxTokens): array
    {
        $body = [
            'model' => $this->model,
            'messages' => self::toMessages($system, $messages),
            'max_tokens' => $maxTokens,
        ];
        if ($tools) {
            $body['tools'] = self::toTools($tools);
            $body['tool_choice'] = 'auto';
        }

        return ['method' => 'POST', 'url' => $this->baseUrl.'/chat/completions', 'headers' => $this->headers(), 'body' => $body];
    }

    /** Tool call arguments arrive as a JSON string (OpenAI) or an object (some servers). */
    protected static function args(mixed $args): array
    {
        if (is_array($args)) {
            return $args;
        }
        $decoded = json_decode((string) $args, true);

        return is_array($decoded) ? $decoded : [];
    }

    public function parseResponse(array $json): ProviderReply
    {
        if (isset($json['error'])) {
            throw new ProviderException($this->id().': '.(is_array($json['error']) ? ($json['error']['message'] ?? 'error') : (string) $json['error']));
        }
        $choice = $json['choices'][0] ?? [];
        $msg = $choice['message'] ?? [];
        $content = [];
        $text = is_string($msg['content'] ?? null) ? $msg['content'] : '';
        if (trim($text) !== '') {
            $content[] = ['type' => 'text', 'text' => $text];
        }
        foreach ((array) ($msg['tool_calls'] ?? []) as $i => $call) {
            $fn = $call['function'] ?? [];
            if (empty($fn['name'])) {
                continue;
            }
            $content[] = [
                'type' => 'tool_use',
                'id' => (string) ($call['id'] ?? ('call_'.bin2hex(random_bytes(6)).'_'.$i)),
                'name' => (string) $fn['name'],
                'input' => self::args($fn['arguments'] ?? []),
            ];
        }
        $finish = (string) ($choice['finish_reason'] ?? '');
        $u = $json['usage'] ?? [];

        return new ProviderReply($content, null, $finish === 'length' ? 'max_tokens' : $finish, (int) ($u['prompt_tokens'] ?? 0), (int) ($u['completion_tokens'] ?? 0));
    }

    public function modelsRequest(): array
    {
        return ['method' => 'GET', 'url' => $this->baseUrl.'/models', 'headers' => $this->headers(), 'body' => []];
    }

    public function parseModels(array $json): array
    {
        $out = [];
        foreach ($json['data'] ?? [] as $m) {
            if (! empty($m['id'])) {
                $out[] = ['id' => (string) $m['id'], 'label' => (string) ($m['name'] ?? $m['id'])];
            }
        }

        return $out;
    }
}
