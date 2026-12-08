<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Providers;

/**
 * Gemini — generateContent with function declarations.
 * The model's own parts are replayed unchanged so thought signatures survive between turns.
 */
final class GeminiProvider extends Provider
{
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta';

    /** Schema keys Gemini's OpenAPI subset accepts. */
    private const SCHEMA_KEYS = ['type', 'format', 'description', 'nullable', 'enum', 'properties', 'required', 'items', 'minItems', 'maxItems', 'minimum', 'maximum'];

    public function id(): string
    {
        return 'gemini';
    }

    private function headers(): array
    {
        return ['x-goog-api-key' => $this->apiKey, 'Content-Type' => 'application/json'];
    }

    public static function cleanSchema(array $schema): array
    {
        $out = [];
        foreach ($schema as $k => $v) {
            if ($v instanceof \stdClass) {
                $v = (array) $v;
            }
            if (! in_array($k, self::SCHEMA_KEYS, true)) {
                continue;
            }
            if ($k === 'properties' && is_array($v)) {
                $out[$k] = [];
                foreach ($v as $name => $prop) {
                    $out[$k][$name] = self::cleanSchema((array) $prop);
                }
                if ($out[$k] === []) {
                    unset($out[$k]);
                }
            } elseif ($k === 'items' && is_array($v)) {
                $out[$k] = self::cleanSchema($v);
            } elseif ($k === 'type' && is_array($v)) {
                // ["string","null"] → string + nullable
                $types = array_values(array_diff($v, ['null']));
                $out['type'] = $types[0] ?? 'string';
                if (count($types) !== count($v)) {
                    $out['nullable'] = true;
                }
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    public function buildRequest(string $system, array $messages, array $tools, int $maxTokens): array
    {
        $contents = [];
        foreach ($messages as $m) {
            $role = $m['role'] === 'assistant' ? 'model' : 'user';
            $raw = $m['raw'] ?? null;
            if ($role === 'model' && is_array($raw) && ($raw['provider'] ?? '') === 'gemini' && is_array($raw['data'] ?? null) && $raw['data']) {
                $parts = $raw['data'];
            } else {
                $parts = [];
                foreach ($m['content'] as $b) {
                    if ($b['type'] === 'text') {
                        $parts[] = ['text' => $b['text']];
                    } elseif ($b['type'] === 'tool_use') {
                        $parts[] = ['functionCall' => ['name' => $b['name'], 'args' => self::obj($b['input'] ?? [])]];
                    } elseif ($b['type'] === 'tool_result') {
                        $parts[] = ['functionResponse' => [
                            'name' => $b['name'] ?? 'tool',
                            'response' => ($b['is_error'] ?? false) ? ['error' => $b['content']] : ['result' => $b['content']],
                        ]];
                    }
                }
            }
            if ($parts === []) {
                continue;
            }
            if ($contents && end($contents)['role'] === $role) {
                $contents[array_key_last($contents)]['parts'] = [...end($contents)['parts'], ...$parts];
            } else {
                $contents[] = ['role' => $role, 'parts' => $parts];
            }
        }

        $decls = array_map(function ($t) {
            $d = ['name' => $t['name'], 'description' => $t['description']];
            $params = self::cleanSchema($t['input_schema']);
            if (! empty($params['properties'])) {
                $d['parameters'] = $params;
            }

            return $d;
        }, $tools);

        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => $contents,
            'generationConfig' => ['maxOutputTokens' => $maxTokens],
        ];
        if ($decls) {
            $body['tools'] = [['functionDeclarations' => $decls]];
        }

        return [
            'method' => 'POST',
            'url' => self::BASE.'/models/'.rawurlencode($this->model).':generateContent',
            'headers' => $this->headers(),
            'body' => $body,
        ];
    }

    public function parseResponse(array $json): ProviderReply
    {
        $cand = $json['candidates'][0] ?? [];
        $parts = $cand['content']['parts'] ?? [];
        $content = [];
        foreach ($parts as $i => $p) {
            if (isset($p['functionCall'])) {
                $id = (string) ($p['functionCall']['id'] ?? ('gem_'.bin2hex(random_bytes(6)).'_'.$i));
                $content[] = ['type' => 'tool_use', 'id' => $id, 'name' => $p['functionCall']['name'], 'input' => (array) ($p['functionCall']['args'] ?? [])];
            } elseif (isset($p['text']) && empty($p['thought']) && trim($p['text']) !== '') {
                $content[] = ['type' => 'text', 'text' => $p['text']];
            }
        }
        if ($cand === [] && isset($json['promptFeedback']['blockReason'])) {
            throw new ProviderException('gemini: '.__('the request was blocked (:reason).', ['reason' => $json['promptFeedback']['blockReason']]));
        }
        $u = $json['usageMetadata'] ?? [];

        return new ProviderReply(
            $content,
            ['provider' => 'gemini', 'data' => $parts],
            (string) ($cand['finishReason'] ?? ''),
            (int) ($u['promptTokenCount'] ?? 0),
            (int) (($u['candidatesTokenCount'] ?? 0) + ($u['thoughtsTokenCount'] ?? 0)),
        );
    }

    public function modelsRequest(): array
    {
        return ['method' => 'GET', 'url' => self::BASE.'/models?pageSize=200', 'headers' => $this->headers(), 'body' => []];
    }

    public function parseModels(array $json): array
    {
        $out = [];
        foreach ($json['models'] ?? [] as $m) {
            if (in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true) && str_contains($m['name'] ?? '', 'gemini')) {
                $id = preg_replace('#^models/#', '', $m['name']);
                $out[] = ['id' => $id, 'label' => $m['displayName'] ?? $id];
            }
        }

        return $out;
    }
}
