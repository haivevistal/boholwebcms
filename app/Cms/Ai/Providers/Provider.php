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
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * One AI provider. Conversations are stored in one neutral format and converted per provider:
 *
 *   ['role' => 'user'|'assistant', 'content' => [blocks…], 'raw' => ['provider' => 'openai', 'data' => […]]?]
 *
 * Blocks: ['type' => 'text', 'text' => …]
 *         ['type' => 'tool_use', 'id' => …, 'name' => …, 'input' => […]]
 *         ['type' => 'tool_result', 'tool_use_id' => …, 'name' => …, 'content' => string, 'is_error' => bool]
 *
 * `raw` keeps the provider's own output (OpenAI reasoning items, Gemini thought signatures) so it can be sent back
 * unchanged when the same provider continues the conversation.
 */
abstract class Provider
{
    /** @param (Closure(array $request): array)|null $transport  for tests: receives ['method','url','headers','body'], returns decoded JSON */
    public function __construct(
        protected string $apiKey,
        protected string $model,
        protected ?Closure $transport = null,
    ) {
    }

    abstract public function id(): string;

    /** @return array{method:string,url:string,headers:array<string,string>,body:array} */
    abstract public function buildRequest(string $system, array $messages, array $tools, int $maxTokens): array;

    abstract public function parseResponse(array $json): ProviderReply;

    /** @return array{method:string,url:string,headers:array<string,string>,body:array} */
    abstract public function modelsRequest(): array;

    /** @return list<array{id:string,label:string}> */
    abstract public function parseModels(array $json): array;

    public function model(): string
    {
        return $this->model;
    }

    /**
     * @param list<array{name:string,description:string,input_schema:array}> $tools
     */
    public function send(string $system, array $messages, array $tools, int $maxTokens): ProviderReply
    {
        return $this->parseResponse($this->call($this->buildRequest($system, $messages, $tools, $maxTokens)));
    }

    /** @return list<array{id:string,label:string}> */
    public function listModels(): array
    {
        return $this->parseModels($this->call($this->modelsRequest()));
    }

    protected function call(array $request): array
    {
        if ($this->transport) {
            return ($this->transport)($request);
        }

        $attempt = 0;
        while (true) {
            $attempt++;
            try {
                $pending = Http::withHeaders($request['headers'])
                    ->acceptJson()
                    ->timeout((int) config('boholwebai.http_timeout', 240))
                    ->connectTimeout(15);
                $response = $request['method'] === 'GET'
                    ? $pending->get($request['url'])
                    : $pending->asJson()->post($request['url'], $request['body']);
            } catch (ConnectionException $e) {
                if ($attempt < 3) {
                    sleep(2 * $attempt);
                    continue;
                }
                throw new ProviderException(__('Could not reach the AI provider: :msg', ['msg' => $e->getMessage()]), 0, $e);
            }

            $status = $response->status();
            if (in_array($status, [429, 500, 502, 503, 504, 529], true) && $attempt < 3) {
                $wait = (int) ($response->header('retry-after') ?: 0);
                sleep(max(2 * $attempt, min($wait, 20)));
                continue;
            }
            $json = $response->json();
            if (! $response->successful()) {
                throw new ProviderException($this->errorMessage(is_array($json) ? $json : [], $status), $status);
            }

            return is_array($json) ? $json : [];
        }
    }

    protected function errorMessage(array $json, int $status): string
    {
        $msg = $json['error']['message'] ?? $json['message'] ?? ($json['error'] ?? null);
        if (! is_string($msg) || $msg === '') {
            $msg = 'HTTP '.$status;
        }
        $hint = match ($status) {
            401, 403 => ' '.__('Check the API key in Configuration → BoholwebAI.'),
            404 => ' '.__('Check the model name in Configuration → BoholwebAI.'),
            429 => ' '.__('The provider is rate-limiting this key; wait a minute and try again.'),
            default => '',
        };

        return $this->id().': '.$msg.$hint;
    }

    /** JSON objects must stay objects (`{}`), even when empty. */
    protected static function obj(mixed $value): array|object
    {
        return is_array($value) && $value !== [] ? $value : new \stdClass();
    }
}
