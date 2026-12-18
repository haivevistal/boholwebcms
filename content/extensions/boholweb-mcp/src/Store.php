<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use Illuminate\Support\Facades\DB;

/** Connected apps, their tokens (hashes only) and what they did. */
final class Store
{
    public const CODE_SECONDS = 120;
    public const ACCESS_SECONDS = 3600;
    public const REFRESH_SECONDS = 60 * 86400;

    /** A refresh token used twice within this time is a retry after a lost answer; later it is treated as stolen. */
    public const RETRY_SECONDS = 60;

    public const PREFIX = ['code' => 'bwmcpc_', 'access' => 'bwmcpa_', 'refresh' => 'bwmcpr_'];

    public static function hash(string $token): string
    {
        return hash_hmac('sha256', $token, 'bwmcp|'.config('app.key'));
    }

    public static function connect(int $userId, string $clientName, string $redirectHost, string $access): int
    {
        return (int) DB::table('bwmcp_connections')->insertGetId([
            'user_id' => $userId, 'client_name' => mb_substr($clientName, 0, 120), 'redirect_host' => mb_substr($redirectHost, 0, 190),
            'access' => $access, 'created_at' => now(),
        ]);
    }

    public static function issue(int $connectionId, string $kind, array $data = []): string
    {
        $token = self::PREFIX[$kind].rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        DB::table('bwmcp_tokens')->insert([
            'connection_id' => $connectionId, 'kind' => $kind, 'hash' => self::hash($token), 'data' => $data ? json_encode($data) : null,
            'expires_at' => time() + ['code' => self::CODE_SECONDS, 'access' => self::ACCESS_SECONDS, 'refresh' => self::REFRESH_SECONDS][$kind],
        ]);

        return $token;
    }

    public static function find(string $kind, string $token): ?object
    {
        if (! str_starts_with($token, self::PREFIX[$kind]) || strlen($token) > 100) {
            return null;
        }
        $row = DB::table('bwmcp_tokens')->where('hash', self::hash($token))->where('kind', $kind)->first();

        return $row && (int) $row->expires_at > time() ? $row : null;
    }

    /** Mark a token used. False when another request was first. */
    public static function spend(object $row): bool
    {
        return DB::table('bwmcp_tokens')->where('id', $row->id)->whereNull('used_at')->update(['used_at' => time()]) === 1;
    }

    public static function byAccessToken(string $token): ?object
    {
        $row = $token !== '' ? self::find('access', $token) : null;

        return $row ? self::connection((int) $row->connection_id) : null;
    }

    public static function connection(int $id): ?object
    {
        return DB::table('bwmcp_connections')->where('id', $id)->first();
    }

    public static function connections(?int $userId = null): array
    {
        return DB::table('bwmcp_connections')->when($userId !== null, fn ($q) => $q->where('user_id', $userId))->orderByDesc('id')->limit(200)->get()->all();
    }

    public static function touch(object $c, ?string $ip): void
    {
        if (! $c->last_used_at || strtotime((string) $c->last_used_at) < time() - 60) {
            DB::table('bwmcp_connections')->where('id', $c->id)->update(['last_used_at' => now(), 'last_ip' => mb_substr((string) $ip, 0, 45)]);
        }
    }

    public static function disconnect(int $id): void
    {
        DB::table('bwmcp_tokens')->where('connection_id', $id)->delete();
        DB::table('bwmcp_connections')->where('id', $id)->delete();
    }

    public static function record(object $c, string $tool, string $summary, bool $changes, bool $ok): void
    {
        DB::table('bwmcp_activity')->insert([
            'connection_id' => $c->id, 'user_id' => $c->user_id, 'tool' => mb_substr($tool, 0, 60), 'summary' => mb_substr($summary, 0, 300),
            'changes' => $changes, 'ok' => $ok, 'created_at' => now(),
        ]);
    }

    public static function activity(int $limit = 50, bool $changesOnly = false): array
    {
        return DB::table('bwmcp_activity')->when($changesOnly, fn ($q) => $q->where('changes', true))->orderByDesc('id')->limit($limit)->get()->all();
    }

    public static function cleanup(): void
    {
        DB::table('bwmcp_tokens')->where('expires_at', '<', time())->delete();
        DB::table('bwmcp_activity')->where('created_at', '<', now()->subDays(90))->delete();
        // Approved but never finished, or not used for as long as its sign-in lasts.
        $live = DB::table('bwmcp_tokens')->distinct()->pluck('connection_id')->all();
        DB::table('bwmcp_connections')->whereNotIn('id', $live ?: [0])->where('created_at', '<', now()->subHour())->delete();
    }
}
