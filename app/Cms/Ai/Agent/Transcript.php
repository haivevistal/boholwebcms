<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Agent;

use App\Cms\Ai\Tools\ToolRegistry;

/** Turns stored messages into what the chat shows: owner messages, AI messages and one line per tool call. */
final class Transcript
{
    public static function items(array $messages, ToolRegistry $tools, int $after = 0): array
    {
        $results = [];
        foreach ($messages as $m) {
            foreach ($m['content'] as $b) {
                if (($b['type'] ?? '') === 'tool_result') {
                    $results[$b['tool_use_id']] = $b;
                }
            }
        }

        $items = [];
        foreach ($messages as $m) {
            foreach ($m['content'] as $i => $b) {
                $type = $b['type'] ?? '';
                if ($type === 'text' && trim($b['text']) !== '' && $b['text'] !== '…') {
                    $items[] = ['key' => $m['id'].'-'.$i, 'id' => $m['id'], 'role' => $m['role'], 'type' => 'text', 'text' => $b['text'], 'at' => $m['created_at']];
                } elseif ($type === 'tool_use') {
                    $r = $results[$b['id']] ?? null;
                    $tool = $tools->get($b['name']);
                    $items[] = [
                        'key' => $b['id'], 'id' => $m['id'], 'role' => 'assistant', 'type' => 'tool',
                        'name' => $b['name'],
                        'label' => $tool?->label ?: $b['name'],
                        'detail' => self::inputSummary($b['name'], (array) ($b['input'] ?? [])),
                        'status' => $r === null ? 'running' : (($r['is_error'] ?? false) ? 'error' : 'ok'),
                        'result' => $r === null ? null : self::resultSummary($b['name'], (string) $r['content']),
                    ];
                    // The owner's answer to the name question reads as their own message.
                    if ($b['name'] === 'ask_template_name' && $r !== null && ! ($r['is_error'] ?? false)) {
                        $answer = json_decode((string) $r['content'], true);
                        if (is_array($answer) && in_array($answer['chosen_by'] ?? '', ['owner', 'ai'], true)) {
                            $items[] = ['key' => $b['id'].'-answer', 'id' => $m['id'], 'role' => 'user', 'type' => 'text',
                                'text' => ($answer['chosen_by'] === 'owner' ? \App\Cms\Ai\Tools\TemplateTools::cleanName((string) ($answer['name'] ?? '')) : __('You choose')), 'at' => $m['created_at']];
                        }
                    }
                }
            }
        }

        return $items;
    }

    private static function inputSummary(string $name, array $in): string
    {
        return match ($name) {
            'write_template_files' => implode(', ', array_map(fn ($f) => (string) ($f['path'] ?? '?'), (array) ($in['files'] ?? []))),
            'create_page', 'update_page' => (string) ($in['title'] ?? ('#'.($in['id'] ?? ''))),
            'fetch_reference_site', 'get_reference_css' => (string) ($in['url'] ?? ''),
            'create_template' => (string) ($in['name'] ?? $in['slug'] ?? ''),
            'ask_template_name' => implode(' · ', array_map('strval', array_slice((array) ($in['suggestions'] ?? []), 0, 4))),
            'plan_menu' => (string) ($in['location'] ?? '').' · '.count((array) ($in['items'] ?? [])).' items',
            'plan_widgets' => (string) ($in['area'] ?? '').' · '.count((array) ($in['widgets'] ?? [])).' widgets',
            'read_template_file', 'list_template_files' => trim(($in['slug'] ?? '').'/'.($in['path'] ?? ''), '/'),
            default => mb_substr(json_encode($in, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '', 0, 100),
        };
    }

    private static function resultSummary(string $name, string $content): string
    {
        $json = json_decode($content, true);
        if ($name === 'ask_template_name' && is_array($json)) {
            return ($json['chosen_by'] ?? '') === 'owner' ? 'Named “'.\App\Cms\Ai\Tools\TemplateTools::cleanName((string) ($json['name'] ?? '')).'”' : 'Left to BoholwebAI';
        }
        if ($name === 'create_template' && is_array($json) && isset($json['name'])) {
            return '“'.$json['name'].'” in content/templates/'.($json['slug'] ?? '');
        }
        if ($name === 'build_template' && is_array($json)) {
            return ($json['ok'] ?? false)
                ? 'Built ('.round(($json['bundle_bytes'] ?? 0) / 1024).' KB)'.(! empty($json['warnings']) ? ' · '.count($json['warnings']).' warning(s)' : '')
                : count($json['errors'] ?? []).' error(s): '.mb_substr(implode(' · ', $json['errors'] ?? []), 0, 300);
        }

        return mb_substr(trim(preg_replace('/\s+/', ' ', $content)), 0, 220);
    }

    public static function build(?array $b): ?array
    {
        if (! $b) {
            return null;
        }

        return [
            'id' => (int) $b['id'],
            'status' => $b['status'],
            'template' => $b['template_slug'],
            'template_name' => $b['plan']['template_name'] ?? null,
            'pages' => array_map(fn ($p) => ['id' => $p['id'], 'title' => $p['title'], 'path' => $p['path'] ?? '', 'editor' => $p['builder'] ?? 'standard'], $b['plan']['pages'] ?? []),
            'menus' => array_keys($b['plan']['menus'] ?? []),
            'widget_areas' => array_keys($b['plan']['widgets'] ?? []),
            'last_build_ok' => (bool) ($b['plan']['last_build']['ok'] ?? false),
            'last_preview_ok' => (bool) ($b['plan']['last_preview']['ok'] ?? false),
            'live_test' => $b['plan']['live_test'] ?? null,
            'summary' => $b['plan']['activation_summary'] ?? null,
            'log' => array_slice($b['log'] ?? [], -15),
        ];
    }
}
