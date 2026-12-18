<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/** POST /mcp — the connector address (MCP Streamable HTTP, JSON answers, no server-side session). */
final class Endpoint
{
    public const MAX_BODY = 12 * 1024 * 1024;

    public function handle(Request $request)
    {
        $connection = Store::byAccessToken((string) $request->bearerToken());
        $user = $connection ? OAuth::stillAllowed($connection) : null;
        if (! $user) {
            // The 401 and this header are what make Claude open the sign-in.
            $header = 'Bearer resource_metadata="'.Plugin::base().'/boholweb-mcp/resource.json", scope="site"'.($request->bearerToken() ? ', error="invalid_token"' : '');

            return response()->json(['error' => 'unauthorized', 'error_description' => 'Sign in to use this site.'], 401, ['WWW-Authenticate' => $header, 'Cache-Control' => 'no-store']);
        }
        if (Plugin::paused()) {
            return self::rpcError(null, -32000, 'The site owner paused connections.', 503);
        }
        if (! $request->isMethod('POST')) {
            return response('', 405, ['Allow' => 'POST']);
        }
        if (RateLimiter::tooManyAttempts('bwmcp:'.$connection->id, 180)) {
            return self::rpcError(null, -32000, 'Too many requests. Wait a minute.', 429);
        }
        RateLimiter::hit('bwmcp:'.$connection->id, 60);

        $body = (string) $request->getContent();
        if (strlen($body) > self::MAX_BODY) {
            return self::rpcError(null, -32600, 'The request is too large.', 413);
        }
        $payload = json_decode($body, true);
        if (! is_array($payload)) {
            return self::rpcError(null, -32700, 'Parse error', 400);
        }

        Auth::guard('web')->setUser($user);
        Store::touch($connection, $request->ip());
        @set_time_limit(240);

        $server = new Server($connection, $request);
        $batch = array_is_list($payload) && $payload !== [];
        if ($batch && count($payload) > 20) {
            return self::rpcError(null, -32600, 'Too many messages in one request.', 400);
        }
        $answers = array_values(array_filter(array_map(fn ($m) => $server->message($m), $batch ? $payload : [$payload])));

        return $answers === []
            ? response('', 202)
            : response()->json($batch ? $answers : $answers[0], 200, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private static function rpcError(mixed $id, int $code, string $message, int $status)
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]], $status);
    }
}
