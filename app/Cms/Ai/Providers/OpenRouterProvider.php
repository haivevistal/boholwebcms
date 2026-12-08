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
 * OpenRouter — hundreds of models behind one key, including free ones (model ids ending in ":free").
 * Only models that support tool calling are listed, because BoholwebAI works through tools.
 */
final class OpenRouterProvider extends ChatCompletionsProvider
{
    public function __construct(string $apiKey, string $model, ?Closure $transport = null)
    {
        $site = function_exists('url') ? (string) url('/') : 'https://boholwebcms.com';
        parent::__construct($apiKey, $model, 'openrouter', 'https://openrouter.ai/api/v1', [
            'HTTP-Referer' => $site,   // shown in the owner's OpenRouter activity
            'X-Title' => 'BoholwebAI',
        ], $transport);
    }

    public function parseModels(array $json): array
    {
        $out = [];
        foreach ($json['data'] ?? [] as $m) {
            if (empty($m['id'])) {
                continue;
            }
            $params = (array) ($m['supported_parameters'] ?? []);
            if ($params && ! in_array('tools', $params, true)) {
                continue; // can't call tools → can't build templates
            }
            $p = (array) ($m['pricing'] ?? []);
            $free = str_ends_with((string) $m['id'], ':free') || ((float) ($p['prompt'] ?? 1) == 0.0 && (float) ($p['completion'] ?? 1) == 0.0);
            $ctx = (int) ($m['context_length'] ?? 0);
            $out[] = [
                'id' => (string) $m['id'],
                'label' => (string) ($m['name'] ?? $m['id']).($ctx ? ' · '.round($ctx / 1000).'k' : ''),
                'free' => $free,
                'context' => $ctx,
            ];
        }
        // Free first, then by name.
        usort($out, fn ($a, $b) => [$b['free'], $a['label']] <=> [$a['free'], $b['label']]);

        return $out;
    }
}
