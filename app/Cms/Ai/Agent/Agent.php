<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Agent;

use App\Cms\Ai\AiSettings;
use App\Cms\Ai\Bridge\CoreBridge;
use App\Cms\Ai\Providers\Provider;
use App\Cms\Ai\Providers\ProviderFactory;
use App\Cms\Ai\Template\TemplateBuilder;
use App\Cms\Ai\Template\TemplateFiles;
use App\Cms\Ai\Tools\ToolContext;
use App\Cms\Ai\Tools\ToolRegistry;
use App\Sdk\Hook;

/**
 * The agent loop, run in short slices so it works on shared hosting:
 * each admin request calls the AI, runs its server tools and repeats until the time budget is used,
 * the AI needs the browser (preview, approval) or it is done. The browser then calls step() again.
 *
 * step() returns:
 *   status: done | continue | client_action | paused | error
 *   actions: browser work for client tools (preview_test, activation_request)
 *   transcript: new visible items since `after`
 */
final class Agent
{
    public function __construct(
        private Store $store,
        private ToolRegistry $tools,
        private CoreBridge $bridge,
        private TemplateFiles $files,
        private TemplateBuilder $builder,
        private ?Provider $provider = null,
    ) {
    }

    public function context(array $conv): ToolContext
    {
        return new ToolContext((int) $conv['build_id'], (int) $conv['id'], (int) $conv['user_id'], (string) ($conv['source'] ?? 'chat'),
            $this->store, $this->bridge, $this->files, $this->builder);
    }

    /**
     * @param list<array{tool_use_id:string, ok?:bool, content:mixed}> $clientResults
     */
    public function step(int $conversationId, ?string $text, array $clientResults = [], int $after = 0): array
    {
        $conv = $this->store->conversation($conversationId) ?? throw new \RuntimeException('Conversation not found.');
        $state = $conv['state'];
        $ctx = $this->context($conv);
        $text = $text !== null ? trim($text) : null;
        if ($text === '') {
            $text = null;
        }

        // 1. Close any open tool calls, then add the owner's message.
        if (! empty($state['pending'])) {
            $pending = $state['pending'];
            if (! $clientResults && $text === null) {
                return $this->respond($conversationId, 'client_action', $after, array_column($pending['client_calls'], 'action'));
            }
            $blocks = $pending['server_results'];
            $byId = [];
            foreach ($clientResults as $r) {
                $byId[(string) ($r['tool_use_id'] ?? '')] = $r;
            }
            foreach ($pending['client_calls'] as $call) {
                $r = $byId[$call['id']] ?? null;
                if ($r === null) {
                    $blocks[] = ['type' => 'tool_result', 'tool_use_id' => $call['id'], 'name' => $call['name'], 'content' => 'Not run: the owner sent a new message instead.', 'is_error' => true];
                    continue;
                }
                $content = is_string($r['content'] ?? null) ? $r['content'] : json_encode($r['content'] ?? null, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $blocks[] = ['type' => 'tool_result', 'tool_use_id' => $call['id'], 'name' => $call['name'], 'content' => mb_substr((string) $content, 0, 30000), 'is_error' => false];
                $this->recordClientResult($call['name'], (bool) ($r['ok'] ?? false), $ctx, $r);
            }
            if ($text !== null) {
                $blocks[] = ['type' => 'text', 'text' => $text];
                $state['turns'] = 0;
            }
            $this->store->addMessage($conversationId, 'user', $blocks);
            $state['pending'] = null;
            $this->store->updateConversation($conversationId, ['state' => $state]);
        } elseif ($text !== null) {
            $this->store->addMessage($conversationId, 'user', [['type' => 'text', 'text' => $text]]);
            $state['turns'] = 0;
            $fields = ['state' => $state];
            if (($conv['title'] ?? '') === '') {
                $fields['title'] = mb_substr(preg_replace('/\s+/', ' ', $text), 0, 80);
            }
            $this->store->updateConversation($conversationId, $fields);
        } else {
            $last = $this->lastMessage($conversationId);
            if (! $last || $last['role'] === 'assistant') {
                return $this->respond($conversationId, 'done', $after);
            }
        }

        // 2. Run the loop for this slice.
        $provider = $this->provider ?? ProviderFactory::make($conv['provider'], $conv['model']);
        $deadline = microtime(true) + (int) config('boholwebai.request_time_budget', 100);
        $maxTurns = (int) config('boholwebai.max_turns_per_message', 80);
        $toolDefs = $this->tools->definitions();

        while (true) {
            if (($state['turns'] ?? 0) >= $maxTurns) {
                $this->store->addMessage($conversationId, 'assistant', [['type' => 'text', 'text' => __('I\'ve taken :n steps on this request. Reply "continue" to let me keep going, or tell me what to change.', ['n' => $maxTurns])]]);
                $this->store->updateConversation($conversationId, ['state' => $state]);

                return $this->respond($conversationId, 'paused', $after);
            }
            if (microtime(true) > $deadline) {
                return $this->respond($conversationId, 'continue', $after);
            }

            $build = $ctx->build();
            $system = SystemPrompt::build($build, $this->bridge->flexibuild()['state']);
            $messages = self::compact($this->store->messages($conversationId));
            $reply = $provider->send($system, $messages, $toolDefs, AiSettings::maxOutputTokens());

            $content = array_map(fn ($b) => ($b['type'] ?? '') === 'tool_use'
                ? ['input' => $this->tools->coerce((string) ($b['name'] ?? ''), $b['input'] ?? [])] + $b
                : $b, array_values(array_filter($reply->content, 'is_array')));
            $calls = array_values(array_filter($content, fn ($b) => ($b['type'] ?? '') === 'tool_use'));
            $this->store->addMessage($conversationId, 'assistant', $content ?: [['type' => 'text', 'text' => '…']], $reply->raw);
            $this->store->addTokens($conversationId, $reply->inputTokens, $reply->outputTokens);
            $state['turns'] = ($state['turns'] ?? 0) + 1;
            $this->store->updateConversation($conversationId, ['state' => $state]);
            Hook::trigger('boholwebai:turn', $conversationId, $reply);

            if (! $calls) {
                return $this->respond($conversationId, 'done', $after);
            }

            $serverResults = [];
            $clientCalls = [];
            foreach ($calls as $call) {
                if ($reply->truncated()) {
                    $serverResults[] = ['type' => 'tool_result', 'tool_use_id' => $call['id'], 'name' => $call['name'], 'is_error' => true,
                        'content' => 'Your reply hit the output token limit, so this call was cut off and not run. Write fewer or smaller files per call.'];
                    continue;
                }
                $result = $this->tools->execute($call['name'], (array) $call['input'], $ctx);
                if ($result['client'] !== null) {
                    $clientCalls[] = ['id' => $call['id'], 'name' => $call['name'], 'action' => $result['client'] + ['tool_use_id' => $call['id']]];
                } else {
                    $serverResults[] = ['type' => 'tool_result', 'tool_use_id' => $call['id'], 'name' => $call['name'], 'content' => $result['content'], 'is_error' => $result['is_error']];
                }
            }

            if ($clientCalls) {
                $state['pending'] = ['server_results' => $serverResults, 'client_calls' => $clientCalls];
                $this->store->updateConversation($conversationId, ['state' => $state]);

                return $this->respond($conversationId, 'client_action', $after, array_column($clientCalls, 'action'));
            }
            $this->store->addMessage($conversationId, 'user', $serverResults);
        }
    }

    private function recordClientResult(string $tool, bool $ok, ToolContext $ctx, array $result = []): void
    {
        if ($tool === 'ask_template_name') {
            \App\Cms\Ai\Tools\TemplateTools::recordName($result, $ctx);

            return;
        }
        if ($tool === 'preview_template') {
            $plan = $ctx->plan();
            $plan['last_preview'] = ['ok' => $ok, 'at' => time()];
            $ctx->savePlan($plan);
        }
    }

    private function lastMessage(int $conversationId): ?array
    {
        $all = $this->store->messages($conversationId);

        return $all ? end($all) : null;
    }

    private function respond(int $conversationId, string $status, int $after, array $actions = []): array
    {
        $conv = $this->store->conversation($conversationId);

        return [
            'status' => $status,
            'conversation_id' => $conversationId,
            'actions' => $actions,
            'transcript' => Transcript::items($this->store->messages($conversationId), $this->tools, $after),
            'build' => Transcript::build($this->store->build((int) $conv['build_id'])),
            'tokens' => ['in' => (int) $conv['tokens_in'], 'out' => (int) $conv['tokens_out']],
        ];
    }

    /**
     * Keep the conversation inside the context budget: old file contents in write calls and old tool output are
     * replaced with short notes (the files are still on disk and can be read again).
     */
    private static function text(mixed $v): string
    {
        return is_string($v) ? $v : (string) json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function compact(array $messages): array
    {
        // History saved before inputs were cleaned: make every tool input an array again.
        foreach ($messages as $i => $m) {
            if (! is_array($m['content'] ?? null)) {
                $messages[$i]['content'] = [['type' => 'text', 'text' => is_string($m['content'] ?? null) ? $m['content'] : '…']];
                continue;
            }
            foreach ($m['content'] as $b => $block) {
                if (is_array($block) && ($block['type'] ?? '') === 'tool_use' && ! is_array($block['input'] ?? null)) {
                    $decoded = is_string($block['input'] ?? null) ? json_decode($block['input'], true) : null;
                    $messages[$i]['content'][$b]['input'] = is_array($decoded) ? $decoded : [];
                }
                if (is_array($block) && ($block['type'] ?? '') === 'tool_use' && isset($block['input']['files']) && is_string($block['input']['files'])) {
                    $files = json_decode($block['input']['files'], true);
                    $messages[$i]['content'][$b]['input']['files'] = is_array($files) ? $files : [];
                }
            }
        }
        $budget = (int) (function_exists('config') ? config('boholwebai.context_char_budget', 450000) : 450000);
        $keepRecent = 6;
        $n = count($messages);
        $size = fn () => array_sum(array_map(fn ($m) => strlen(json_encode($m['content'])), $messages));

        // Pass 1: file contents in older write_template_files calls.
        for ($i = 0; $i < $n - $keepRecent; $i++) {
            foreach ((array) ($messages[$i]['content'] ?? []) as $b => $block) {
                if (is_array($block) && ($block['type'] ?? '') === 'tool_use' && ($block['name'] ?? '') === 'write_template_files' && ! empty($block['input']['files'])) {
                    if (! is_array($block['input']['files'])) {
                        $messages[$i]['content'][$b]['input']['files'] = [['path' => '(earlier files)', 'content' => '[omitted]']];
                        $messages[$i]['raw'] = null;
                        continue;
                    }
                    foreach ($block['input']['files'] as $f => $file) {
                        if (is_array($file) && strlen((string) ($file['content'] ?? '')) > 400) {
                            $messages[$i]['content'][$b]['input']['files'][$f]['content'] = '[earlier version omitted — read_template_file shows the current file]';
                        }
                    }
                    if (isset($messages[$i]['raw'])) {
                        $messages[$i]['raw'] = null; // provider replay would re-send the full text
                    }
                }
            }
        }
        if ($size() <= $budget) {
            return $messages;
        }
        // Pass 2: old tool results, oldest first.
        for ($i = 0; $i < $n - $keepRecent && $size() > $budget; $i++) {
            foreach ((array) ($messages[$i]['content'] ?? []) as $b => $block) {
                if (is_array($block) && ($block['type'] ?? '') === 'tool_result' && strlen(self::text($block['content'] ?? '')) > 600) {
                    $messages[$i]['content'][$b]['content'] = mb_substr(self::text($block['content']), 0, 300).' … [older output trimmed to save context]';
                }
            }
        }

        return $messages;
    }
}
