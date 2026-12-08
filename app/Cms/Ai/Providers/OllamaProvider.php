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
 * Ollama — free, open models on your own machine or server (https://ollama.com), through its native /api/chat
 * so the context window can be set (Ollama's default is too small for building a template).
 * The model must support tool calling (e.g. qwen3, qwen2.5-coder, llama3.1, mistral-small, gpt-oss).
 * No key is needed; one is sent as a Bearer token when the server sits behind an authenticating proxy.
 */
final class OllamaProvider extends Provider
{
    public function __construct(
        string $apiKey,
        string $model,
        private string $baseUrl = 'http://localhost:11434',
        private int $contextTokens = 32768,
        ?Closure $transport = null,
    ) {
        parent::__construct($apiKey, $model, $transport);
        $this->baseUrl = rtrim(preg_replace('#/(api|v1)/?$#', '', trim($baseUrl)), '/');
    }

    public function id(): string
    {
        return 'ollama';
    }

    private function headers(): array
    {
        $h = ['Content-Type' => 'application/json'];
        if ($this->apiKey !== '') {
            $h['Authorization'] = 'Bearer '.$this->apiKey;
        }

        return $h;
    }

    public function buildRequest(string $system, array $messages, array $tools, int $maxTokens): array
    {
        $out = [];
        foreach (ChatCompletionsProvider::toMessages($system, $messages) as $m) {
            // Native API: tool call arguments are objects and tool results carry no id.
            if (! empty($m['tool_calls'])) {
                $m['tool_calls'] = array_map(fn ($c) => ['function' => [
                    'name' => $c['function']['name'],
                    'arguments' => json_decode($c['function']['arguments'], true) ?: new \stdClass(),
                ]], $m['tool_calls']);
            }
            if ($m['role'] === 'tool') {
                unset($m['tool_call_id']);
            }
            $m['content'] ??= '';
            $out[] = $m;
        }

        $body = [
            'model' => $this->model,
            'messages' => $out,
            'stream' => false,
            'options' => ['num_ctx' => max(4096, $this->contextTokens), 'num_predict' => $maxTokens],
        ];
        if ($tools) {
            $body['tools'] = ChatCompletionsProvider::toTools($tools);
        }

        return ['method' => 'POST', 'url' => $this->baseUrl.'/api/chat', 'headers' => $this->headers(), 'body' => $body];
    }

    public function parseResponse(array $json): ProviderReply
    {
        if (isset($json['error'])) {
            $msg = (string) $json['error'];
            if (str_contains($msg, 'does not support tools')) {
                $msg .= ' — pick a model with tool support (e.g. qwen3, qwen2.5-coder, llama3.1) in Configuration → BoholwebAI.';
            }
            throw new ProviderException('ollama: '.$msg);
        }
        $msg = $json['message'] ?? [];
        $content = [];
        $text = trim(preg_replace('#<think>.*?</think>#s', '', (string) ($msg['content'] ?? '')));
        if ($text !== '') {
            $content[] = ['type' => 'text', 'text' => $text];
        }
        foreach ((array) ($msg['tool_calls'] ?? []) as $i => $call) {
            $fn = $call['function'] ?? [];
            if (! empty($fn['name'])) {
                $args = $fn['arguments'] ?? [];
                $content[] = [
                    'type' => 'tool_use',
                    'id' => (string) ($call['id'] ?? ('ollama_'.bin2hex(random_bytes(6)).'_'.$i)),
                    'name' => (string) $fn['name'],
                    'input' => is_array($args) ? $args : (json_decode((string) $args, true) ?: []),
                ];
            }
        }
        $reason = (string) ($json['done_reason'] ?? '');

        return new ProviderReply($content, null, $reason === 'length' ? 'max_tokens' : $reason, (int) ($json['prompt_eval_count'] ?? 0), (int) ($json['eval_count'] ?? 0));
    }

    public function modelsRequest(): array
    {
        return ['method' => 'GET', 'url' => $this->baseUrl.'/api/tags', 'headers' => $this->headers(), 'body' => []];
    }

    public function parseModels(array $json): array
    {
        $out = [];
        foreach ($json['models'] ?? [] as $m) {
            $name = (string) ($m['name'] ?? $m['model'] ?? '');
            if ($name === '' || str_contains($name, 'embed')) {
                continue;
            }
            $size = (string) ($m['details']['parameter_size'] ?? '');
            $out[] = ['id' => $name, 'label' => $name.($size !== '' ? ' · '.$size : ''), 'free' => true];
        }
        usort($out, fn ($a, $b) => strcmp($a['id'], $b['id']));

        return $out;
    }
}
