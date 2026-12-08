<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai;

use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Configuration → BoholwebAI. API keys are encrypted with APP_KEY and are never sent back to the browser.
 */
final class AiSettings
{
    public const PREFIX = 'boholwebai_';

    public static function providers(): array
    {
        return Hook::process('boholwebai:providers', config('boholwebai.providers', []));
    }

    public static function provider(): string
    {
        $p = (string) Setting::get(self::PREFIX.'provider', 'anthropic');

        return array_key_exists($p, self::providers()) ? $p : 'anthropic';
    }

    public static function model(?string $provider = null): string
    {
        $provider ??= self::provider();
        $saved = trim((string) Setting::get(self::PREFIX.'model_'.$provider, ''));

        return $saved !== '' ? $saved : (string) (self::providers()[$provider]['default_model'] ?? '');
    }

    /** The decrypted key; .env wins over the saved one. Never send this to the browser. */
    public static function key(?string $provider = null): string
    {
        $provider ??= self::provider();
        $env = (string) (config('boholwebai.keys.'.$provider) ?? '');
        if ($env !== '') {
            return $env;
        }
        $stored = (string) Setting::get(self::PREFIX.'key_'.$provider, '');
        if ($stored === '') {
            return '';
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return ''; // APP_KEY changed — the owner has to enter the key again
        }
    }

    public static function keySource(string $provider): string
    {
        if ((string) (config('boholwebai.keys.'.$provider) ?? '') !== '') {
            return 'env';
        }

        return Setting::get(self::PREFIX.'key_'.$provider, '') !== '' ? 'saved' : 'none';
    }

    public static function needsKey(?string $provider = null): bool
    {
        $provider ??= self::provider();

        return (bool) (self::providers()[$provider]['needs_key'] ?? true);
    }

    /** Server address for providers you host yourself (Ollama). */
    public static function baseUrl(?string $provider = null): string
    {
        $provider ??= self::provider();
        if ($provider === 'ollama' && ($env = (string) config('boholwebai.ollama_url', '')) !== '') {
            return $env;
        }
        $saved = trim((string) Setting::get(self::PREFIX.'base_url_'.$provider, ''));

        return $saved !== '' ? $saved : (string) (self::providers()[$provider]['base_url'] ?? '');
    }

    /**
     * API address of an OpenAI-compatible provider ('api' => 'chat'): the region chosen in Settings, else its endpoint.
     * Only addresses listed in the provider's `regions` can be chosen, so a key is never sent somewhere unexpected.
     */
    public static function endpoint(string $provider, ?string $candidate = null): string
    {
        $p = self::providers()[$provider] ?? [];
        $regions = array_values((array) ($p['regions'] ?? []));
        $choice = $candidate ?? (string) Setting::get(self::PREFIX.'region_'.$provider, '');
        if ($choice !== '' && in_array($choice, $regions, true)) {
            return $choice;
        }

        return (string) ($p['endpoint'] ?? ($regions[0] ?? ''));
    }

    public static function contextTokens(): int
    {
        return (int) Setting::get(self::PREFIX.'ollama_context', config('boholwebai.ollama_context', 32768));
    }

    public static function configured(): bool
    {
        return (! self::needsKey() || self::key() !== '') && self::model() !== '';
    }

    public static function mcpEnabled(): bool
    {
        return (bool) Setting::get(self::PREFIX.'mcp_enabled', false);
    }

    public static function chatEnabled(): bool
    {
        return (bool) Setting::get(self::PREFIX.'chat_enabled', true);
    }

    public static function referenceFetchEnabled(): bool
    {
        return (bool) Setting::get(self::PREFIX.'reference_fetch', true);
    }

    public static function extraInstructions(): string
    {
        return trim((string) Setting::get(self::PREFIX.'instructions', ''));
    }

    /** What the settings screen may show — never a key, only whether one is set and its last 4 characters. */
    public static function forBrowser(): array
    {
        $providers = [];
        foreach (self::providers() as $id => $p) {
            $key = self::key($id);
            $providers[$id] = [
                'id' => $id,
                'label' => $p['label'] ?? $id,
                'key_url' => $p['key_url'] ?? null,
                'default_model' => $p['default_model'] ?? '',
                'model' => self::model($id),
                'key_set' => $key !== '',
                'key_hint' => $key !== '' ? '••••'.substr($key, -4) : '',
                'key_source' => self::keySource($id),
                'needs_key' => self::needsKey($id),
                'note' => (string) ($p['note'] ?? ''),
                'base_url' => array_key_exists('base_url', $p) ? self::baseUrl($id) : null,
                'base_url_from_env' => $id === 'ollama' && (string) config('boholwebai.ollama_url', '') !== '',
                'group' => (string) ($p['group'] ?? 'more'),
                'regions' => ! empty($p['regions']) ? array_map(fn ($label, $url) => ['label' => (string) $label, 'url' => (string) $url], array_keys($p['regions']), array_values($p['regions'])) : null,
                'region' => ! empty($p['regions']) ? self::endpoint($id) : null,
            ];
        }

        $provider = self::provider();

        return [
            'provider' => $provider,
            'ready' => (($providers[$provider]['key_set'] ?? false) || ! ($providers[$provider]['needs_key'] ?? true)) && ($providers[$provider]['model'] ?? '') !== '',
            'ollama_context' => self::contextTokens(),
            'providers' => $providers,
            'chat_enabled' => self::chatEnabled(),
            'mcp_enabled' => self::mcpEnabled(),
            'reference_fetch' => self::referenceFetchEnabled(),
            'instructions' => self::extraInstructions(),
            'max_output_tokens' => (int) Setting::get(self::PREFIX.'max_output_tokens', config('boholwebai.max_output_tokens')),
        ];
    }

    /**
     * @param array{provider?:string, models?:array<string,string>, keys?:array<string,string>, clear_keys?:array<int,string>,
     *              chat_enabled?:bool, mcp_enabled?:bool, reference_fetch?:bool, instructions?:string, max_output_tokens?:int} $in
     */
    public static function save(array $in): void
    {
        $providers = self::providers();

        if (isset($in['provider']) && array_key_exists($in['provider'], $providers)) {
            Setting::set(self::PREFIX.'provider', $in['provider']);
        }
        foreach ((array) ($in['models'] ?? []) as $id => $model) {
            if (array_key_exists($id, $providers)) {
                Setting::set(self::PREFIX.'model_'.$id, mb_substr(trim(strip_tags((string) $model)), 0, 120));
            }
        }
        foreach ((array) ($in['keys'] ?? []) as $id => $key) {
            $key = trim((string) $key);
            if ($key !== '' && array_key_exists($id, $providers)) {
                Setting::set(self::PREFIX.'key_'.$id, Crypt::encryptString($key));
            }
        }
        foreach ((array) ($in['base_urls'] ?? []) as $id => $url) {
            $url = rtrim(trim((string) $url), '/');
            if (array_key_exists($id, $providers) && array_key_exists('base_url', $providers[$id])) {
                if ($url !== '' && ! preg_match('#^https?://[^\s/$.?\#][^\s]*$#i', $url)) {
                    throw new \InvalidArgumentException(__('The server address must start with http:// or https://'));
                }
                Setting::set(self::PREFIX.'base_url_'.$id, $url);
            }
        }
        foreach ((array) ($in['regions'] ?? []) as $id => $url) {
            if (array_key_exists($id, $providers) && in_array((string) $url, array_values((array) ($providers[$id]['regions'] ?? [])), true)) {
                Setting::set(self::PREFIX.'region_'.$id, (string) $url);
            }
        }
        if (array_key_exists('ollama_context', $in)) {
            Setting::set(self::PREFIX.'ollama_context', max(4096, min(262144, (int) $in['ollama_context'])));
        }
        foreach ((array) ($in['clear_keys'] ?? []) as $id) {
            if (array_key_exists($id, $providers)) {
                Setting::set(self::PREFIX.'key_'.$id, '');
            }
        }
        foreach (['chat_enabled', 'mcp_enabled', 'reference_fetch'] as $flag) {
            if (array_key_exists($flag, $in)) {
                Setting::set(self::PREFIX.$flag, (bool) $in[$flag]);
            }
        }
        if (array_key_exists('instructions', $in)) {
            Setting::set(self::PREFIX.'instructions', mb_substr(trim((string) $in['instructions']), 0, 4000));
        }
        if (array_key_exists('max_output_tokens', $in)) {
            Setting::set(self::PREFIX.'max_output_tokens', max(2000, min(128000, (int) $in['max_output_tokens'])));
        }

        Hook::trigger('boholwebai:settings:saved', self::forBrowser());
    }

    public static function maxOutputTokens(): int
    {
        return (int) Setting::get(self::PREFIX.'max_output_tokens', config('boholwebai.max_output_tokens', 16000));
    }
}
