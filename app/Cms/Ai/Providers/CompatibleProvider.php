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
 * The OpenAI-compatible providers listed in config/boholwebai.php with 'api' => 'chat'
 * (DeepSeek, Mistral, xAI, Groq, Cerebras, Together AI, Qwen, Kimi — and any an extension adds the same way).
 *
 * Differences between them are options, not subclasses:
 *   max_tokens        cap on the output tokens asked for (the request is retried once with the provider's own
 *                     limit when it says the number is too high)
 *   tokens_param      'max_tokens' (default) or 'max_completion_tokens'
 *   tool_then_user    true → put a short assistant turn between a tool result and a new owner message
 *                     (APIs that reject role "user" right after role "tool")
 *   headers           extra request headers
 *
 * Thinking models (DeepSeek reasoner, Kimi thinking …) return `reasoning_content`; it is kept with the reply and sent
 * back with that assistant turn, which these APIs require while the model is still calling tools.
 */
final class CompatibleProvider extends ChatCompletionsProvider
{
    private const NOT_CHAT = '/(embed|whisper|tts|speech|transcri|audio|moderation|guard|rerank|dall-?e|flux|stable-diffusion|sdxl|imagen|image-gen|-ocr|ocr-|text-to-|playai|orpheus)/i';

    public function __construct(
        string $apiKey,
        string $model,
        string $providerId,
        string $baseUrl,
        private array $options = [],
        ?Closure $transport = null,
    ) {
        parent::__construct($apiKey, $model, $providerId, $baseUrl, (array) ($options['headers'] ?? []), $transport);
    }

    public function buildRequest(string $system, array $messages, array $tools, int $maxTokens): array
    {
        $req = parent::buildRequest($system, $messages, $tools, $this->cap($maxTokens));
        $body = &$req['body'];

        $param = (string) ($this->options['tokens_param'] ?? 'max_tokens');
        if ($param !== 'max_tokens' && isset($body['max_tokens'])) {
            $body[$param] = $body['max_tokens'];
            unset($body['max_tokens']);
        }

        // Thinking models: send each assistant turn's reasoning back with it.
        $reasoning = [];
        foreach ($messages as $m) {
            if (($m['role'] ?? '') === 'assistant') {
                $raw = is_array($m['raw'] ?? null) ? $m['raw'] : [];
                $reasoning[] = ($raw['provider'] ?? null) === $this->providerId ? ($raw['reasoning_content'] ?? null) : null;
            }
        }
        $i = 0;
        foreach ($body['messages'] as $k => $msg) {
            if (($msg['role'] ?? '') === 'assistant') {
                $r = $reasoning[$i++] ?? null;
                if (is_string($r) && $r !== '') {
                    $body['messages'][$k]['reasoning_content'] = $r;
                }
                if (($body['messages'][$k]['content'] ?? null) === null && ! empty($this->options['tool_then_user'])) {
                    $body['messages'][$k]['content'] = '';
                }
            }
        }

        if (! empty($this->options['tool_then_user'])) {
            $fixed = [];
            foreach ($body['messages'] as $msg) {
                $prev = end($fixed);
                if (($msg['role'] ?? '') === 'user' && is_array($prev) && ($prev['role'] ?? '') === 'tool') {
                    $fixed[] = ['role' => 'assistant', 'content' => 'OK.'];
                }
                $fixed[] = $msg;
            }
            $body['messages'] = $fixed;
        }
        unset($body);

        return $req;
    }

    public function send(string $system, array $messages, array $tools, int $maxTokens): ProviderReply
    {
        try {
            return parent::send($system, $messages, $tools, $maxTokens);
        } catch (ProviderException $e) {
            // "max_tokens must be less than or equal to 8192" and similar: retry once with the provider's own limit.
            $limit = self::limitFrom($e->getMessage());
            if ($e->getCode() === 400 && $limit && $limit < $this->cap($maxTokens)) {
                $this->options['max_tokens'] = $limit;

                return parent::send($system, $messages, $tools, $limit);
            }
            throw $e;
        }
    }

    public function parseResponse(array $json): ProviderReply
    {
        $reply = parent::parseResponse($json);
        $reasoning = $json['choices'][0]['message']['reasoning_content'] ?? null;
        if (! is_string($reasoning) || $reasoning === '') {
            return $reply;
        }

        return new ProviderReply($reply->content, ['provider' => $this->providerId, 'reasoning_content' => $reasoning],
            $reply->stopReason, $reply->inputTokens, $reply->outputTokens);
    }

    /** Model lists come as {data: […]} or a bare list; only chat models that can use tools are kept. */
    public function parseModels(array $json): array
    {
        $items = array_is_list($json) ? $json : (array) ($json['data'] ?? $json['models'] ?? []);
        $out = [];
        foreach ($items as $m) {
            if (! is_array($m) || empty($m['id'])) {
                continue;
            }
            $id = (string) $m['id'];
            $type = strtolower((string) ($m['type'] ?? ''));
            if (preg_match(self::NOT_CHAT, $id) || ($type !== '' && ! in_array($type, ['chat', 'language', 'model', 'llm', 'text'], true))
                || (array_key_exists('active', $m) && $m['active'] === false)
                || (($m['capabilities']['function_calling'] ?? null) === false)
                || (($m['capabilities']['completion_chat'] ?? null) === false)) {
                continue;
            }
            $ctx = (int) ($m['context_length'] ?? $m['context_window'] ?? $m['max_context_length'] ?? 0);
            $name = (string) ($m['display_name'] ?? $m['name'] ?? $id);
            $out[] = ['id' => $id, 'label' => ($name !== $id ? "{$name} ({$id})" : $id).($ctx ? ' · '.round($ctx / 1000).'k' : '')];
        }
        usort($out, fn ($a, $b) => strcasecmp($a['id'], $b['id']));

        return $out;
    }

    private function cap(int $maxTokens): int
    {
        $cap = (int) ($this->options['max_tokens'] ?? 0);

        return $cap > 0 ? min($maxTokens, $cap) : $maxTokens;
    }

    /** The highest number the error says is allowed, e.g. "… must be less than or equal to `8192`" → 8192. */
    public static function limitFrom(string $message): ?int
    {
        if (! preg_match('/max_(completion_)?tokens|max tokens|output tokens|maximum/i', $message)) {
            return null;
        }
        if (preg_match('/(?:<=|less than or equal to|at most|maximum(?: value)? (?:is|of)|cannot exceed|exceeds?(?: the)?(?: maximum)?(?: of)?|limit(?: is| of)?|range[^0-9]*\d+\s*(?:,|-|to)\s*)\D{0,4}(\d{3,7})/i', $message, $mm)) {
            return (int) $mm[1];
        }

        return null;
    }
}
