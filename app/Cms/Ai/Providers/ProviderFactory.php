<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Providers;

use App\Cms\Ai\AiSettings;
use App\Sdk\Hook;

final class ProviderFactory
{
    /**
     * @param string|null $key   use this key instead of the saved one (Configuration → "Test key")
     */
    public static function make(?string $provider = null, ?string $model = null, ?string $key = null, ?string $endpoint = null): Provider
    {
        $provider ??= AiSettings::provider();
        $model = $model !== null && $model !== '' ? $model : AiSettings::model($provider);
        $key = $key !== null && $key !== '' ? $key : AiSettings::key($provider);

        if ($key === '' && AiSettings::needsKey($provider)) {
            throw new ProviderException(__('No API key is set for :provider. Add one in Configuration → BoholwebAI.', ['provider' => $provider]));
        }

        // Extensions can add providers: return a Provider instance for your id.
        $custom = Hook::process('boholwebai:provider:make', null, $provider, $model, $key);
        if ($custom instanceof Provider) {
            return $custom;
        }

        return match ($provider) {
            'anthropic' => new AnthropicProvider($key, $model),
            'openai', 'codex' => new OpenAiProvider($key, $model, $provider),
            'gemini' => new GeminiProvider($key, $model),
            'openrouter' => new OpenRouterProvider($key, $model),
            'ollama' => new OllamaProvider($key, $model, AiSettings::baseUrl('ollama') ?: 'http://localhost:11434', AiSettings::contextTokens()),
            default => self::compatible($provider, $model, $key, $endpoint),
        };
    }

    /** Providers configured with 'api' => 'chat' (OpenAI-compatible). */
    private static function compatible(string $provider, string $model, string $key, ?string $endpoint): Provider
    {
        $p = AiSettings::providers()[$provider] ?? null;
        if (! $p || ($p['api'] ?? '') !== 'chat') {
            throw new ProviderException(__('Unknown AI provider: :p', ['p' => $provider]));
        }
        $url = AiSettings::endpoint($provider, $endpoint);
        if ($url === '') {
            throw new ProviderException(__(':p has no API address configured.', ['p' => $p['label'] ?? $provider]));
        }

        return new CompatibleProvider($key, $model, $provider, $url, [
            'max_tokens' => (int) ($p['max_tokens'] ?? 0),
            'tokens_param' => (string) ($p['tokens_param'] ?? 'max_tokens'),
            'tool_then_user' => (bool) ($p['tool_then_user'] ?? false),
            'headers' => (array) ($p['headers'] ?? []),
        ]);
    }
}
