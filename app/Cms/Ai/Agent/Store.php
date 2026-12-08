<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Agent;

use Illuminate\Support\Facades\DB;

/** Conversations, messages and builds. */
final class Store
{
    private const C = 'boholwebai_conversations';
    private const M = 'boholwebai_messages';
    private const B = 'boholwebai_builds';

    private static function j(mixed $v): string
    {
        return json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private static function d(?string $v): array
    {
        $x = $v ? json_decode($v, true) : null;

        return is_array($x) ? $x : [];
    }

    /* conversations */

    public function createConversation(int $userId, string $provider, string $model, string $source = 'chat'): int
    {
        $now = now();
        $id = (int) DB::table(self::C)->insertGetId([
            'user_id' => $userId, 'title' => '', 'provider' => $provider, 'model' => $model, 'source' => $source,
            'state' => self::j([]), 'tokens_in' => 0, 'tokens_out' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $buildId = $this->createBuild($userId, $id);
        DB::table(self::C)->where('id', $id)->update(['build_id' => $buildId]);

        return $id;
    }

    public function conversation(int $id): ?array
    {
        $row = DB::table(self::C)->where('id', $id)->first();
        if (! $row) {
            return null;
        }
        $c = (array) $row;
        $c['state'] = self::d($row->state);

        return $c;
    }

    public function conversations(int $userId, int $limit = 30): array
    {
        return DB::table(self::C)->where('user_id', $userId)->orderByDesc('updated_at')->limit($limit)
            ->get(['id', 'title', 'provider', 'model', 'build_id', 'updated_at'])->map(fn ($r) => (array) $r)->all();
    }

    public function updateConversation(int $id, array $fields): void
    {
        if (isset($fields['state'])) {
            $fields['state'] = self::j($fields['state']);
        }
        $fields['updated_at'] = now();
        DB::table(self::C)->where('id', $id)->update($fields);
    }

    public function addTokens(int $id, int $in, int $out): void
    {
        DB::table(self::C)->where('id', $id)->update([
            'tokens_in' => DB::raw('tokens_in + '.max(0, $in)),
            'tokens_out' => DB::raw('tokens_out + '.max(0, $out)),
            'updated_at' => now(),
        ]);
    }

    public function deleteConversation(int $id): void
    {
        DB::table(self::M)->where('conversation_id', $id)->delete();
        DB::table(self::C)->where('id', $id)->delete();
    }

    /* messages */

    public function addMessage(int $conversationId, string $role, array $content, mixed $raw = null): int
    {
        return (int) DB::table(self::M)->insertGetId([
            'conversation_id' => $conversationId, 'role' => $role, 'content' => self::j($content),
            'raw' => $raw === null ? null : self::j($raw), 'created_at' => now(),
        ]);
    }

    /** @return list<array{id:int,role:string,content:array,raw:?array,created_at:string}> */
    public function messages(int $conversationId): array
    {
        return DB::table(self::M)->where('conversation_id', $conversationId)->orderBy('id')->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id, 'role' => $r->role, 'content' => self::d($r->content),
                'raw' => $r->raw ? self::d($r->raw) : null, 'created_at' => (string) $r->created_at,
            ])->all();
    }

    public function replaceMessageContent(int $id, array $content): void
    {
        DB::table(self::M)->where('id', $id)->update(['content' => self::j($content)]);
    }

    /* builds */

    public function createBuild(int $userId, ?int $conversationId): int
    {
        $now = now();

        return (int) DB::table(self::B)->insertGetId([
            'conversation_id' => $conversationId, 'user_id' => $userId, 'status' => 'draft',
            'template_slug' => null, 'snapshot' => null, 'activated_at' => null,
            'plan' => self::j(['pages' => [], 'menus' => [], 'widgets' => [], 'reading' => null]),
            'log' => self::j([]), 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function build(int $id): ?array
    {
        $row = DB::table(self::B)->where('id', $id)->first();
        if (! $row) {
            return null;
        }
        $b = (array) $row;
        $b['plan'] = self::d($row->plan) + ['pages' => [], 'menus' => [], 'widgets' => [], 'reading' => null];
        $b['snapshot'] = ($row->snapshot ?? null) ? self::d($row->snapshot) : null;
        $b['log'] = self::d($row->log);

        return $b;
    }

    public function builds(int $limit = 50): array
    {
        return DB::table(self::B)->orderByDesc('id')->limit($limit)->get()->map(fn ($r) => (array) $r)->all();
    }

    public function updateBuild(int $id, array $fields): void
    {
        foreach (['plan', 'snapshot', 'log'] as $k) {
            if (array_key_exists($k, $fields) && $fields[$k] !== null) {
                $fields[$k] = self::j($fields[$k]);
            }
        }
        $fields['updated_at'] = now();
        DB::table(self::B)->where('id', $id)->update($fields);
    }

    public function logBuild(int $id, string $message, string $level = 'info'): void
    {
        $b = $this->build($id);
        if (! $b) {
            return;
        }
        $log = $b['log'];
        $log[] = ['at' => now()->toIso8601String(), 'level' => $level, 'message' => mb_substr($message, 0, 2000)];
        $this->updateBuild($id, ['log' => array_slice($log, -200)]);
    }

    /** The build currently live (for "roll back" from any conversation). */
    public function activeBuild(): ?array
    {
        $row = DB::table(self::B)->where('status', 'active')->orderByDesc('activated_at')->first();

        return $row ? $this->build((int) $row->id) : null;
    }
}
