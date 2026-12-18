<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use App\Models\User;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Site;
use Illuminate\Http\Request;

/**
 * Signing an app in: OAuth 2.1 authorization code with PKCE (S256) and rotating refresh tokens.
 *
 * Apps register themselves (RFC 7591). Nothing is stored for that: the client id *is* the signed registration, so
 * strangers can't fill the database, and only addresses on the allow-list can receive a sign-in code.
 */
final class OAuth
{
    /** Where a sign-in code may be sent. Loopback (an app on the person's own computer) is checked separately. */
    public static function allowedRedirects(): array
    {
        return (array) Hook::process('boholweb-mcp:redirects', ['https://claude.ai/api/mcp/auth_callback', 'https://claude.com/api/mcp/auth_callback']);
    }

    public static function isLoopback(string $uri): bool
    {
        $p = parse_url($uri);

        return is_array($p) && ($p['scheme'] ?? '') === 'http' && in_array($p['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)
            && ! isset($p['user']) && ! isset($p['pass']) && ! isset($p['fragment']) && ! isset($p['query']);
    }

    private static function redirectAllowed(string $uri): bool
    {
        return strlen($uri) <= 300 && ! preg_match('/[\s\x00-\x1f\\\\]/', $uri) && (in_array($uri, self::allowedRedirects(), true) || self::isLoopback($uri));
    }

    /** Same address; for loopback the port may differ (RFC 8252 §7.3). */
    private static function sameRedirect(string $a, string $b): bool
    {
        $noPort = fn (string $u) => preg_replace('#^(http://(?:localhost|127\.0\.0\.1|\[::1\]))(:\d+)?#', '$1', $u);

        return $a === $b || (self::isLoopback($a) && self::isLoopback($b) && $noPort($a) === $noPort($b));
    }

    /* ------------------------------------------------------------ registration */

    public function register(Request $request)
    {
        $in = json_decode((string) $request->getContent(), true);
        $uris = is_array($in) ? array_values(array_filter((array) ($in['redirect_uris'] ?? []), 'is_string')) : [];
        if (! $uris || count($uris) > 5) {
            return self::error('invalid_redirect_uri', 'Send 1 to 5 redirect_uris.');
        }
        foreach ($uris as $uri) {
            if (! self::redirectAllowed($uri)) {
                return self::error('invalid_redirect_uri', 'This site does not send sign-ins to that address.');
            }
        }
        $name = trim(preg_replace('/[^\p{L}\p{N} ._()\-]/u', '', is_string($in['client_name'] ?? null) ? $in['client_name'] : '') ?? '');
        $name = mb_substr($name ?: 'MCP app', 0, 60);

        return response()->json([
            'client_id' => self::clientId($name, $uris),
            'client_id_issued_at' => time(),
            'client_name' => $name,
            'redirect_uris' => $uris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ], 201, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_SLASHES);
    }

    private static function clientId(string $name, array $uris): string
    {
        $body = self::b64(json_encode([$name, $uris], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return 'bwmcp.'.$body.'.'.self::b64(hash_hmac('sha256', $body, 'bwmcp-client|'.config('app.key'), true));
    }

    /** @return array{name: string, uris: list<string>}|null */
    private static function client(string $id): ?array
    {
        $p = explode('.', $id);
        if (count($p) !== 3 || $p[0] !== 'bwmcp' || ! hash_equals(self::b64(hash_hmac('sha256', $p[1], 'bwmcp-client|'.config('app.key'), true)), $p[2])) {
            return null;
        }
        $d = json_decode((string) base64_decode(strtr($p[1], '-_', '+/')), true);

        return is_array($d) ? ['name' => (string) $d[0], 'uris' => (array) $d[1]] : null;
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    /* ---------------------------------------------------------------- approval */

    /** Check what the app sent. A string is an error for the person; an array is a valid request. */
    private function check(Request $request): array|string|\Symfony\Component\HttpFoundation\Response
    {
        $get = fn (string $k) => is_string($v = $request->input($k)) ? $v : '';
        $client = self::client($get('client_id'));
        $redirect = $get('redirect_uri');
        $registered = $client && self::redirectAllowed($redirect) && array_filter($client['uris'], fn ($u) => self::sameRedirect($u, $redirect));
        if (! $registered) {
            // Never redirect to an address that didn't check out.
            return __('This sign-in link isn’t valid for this site. Start again from the app: remove the connector and add it once more.', 'boholweb-mcp');
        }
        $fail = fn (string $code, string $text) => redirect()->away(self::withQuery($redirect, ['error' => $code, 'error_description' => $text, 'state' => $get('state')]));
        if ($get('response_type') !== 'code') {
            return $fail('unsupported_response_type', 'Use response_type=code.');
        }
        if ($get('code_challenge_method') !== 'S256' || ! preg_match('/^[A-Za-z0-9_-]{43}$/', $get('code_challenge'))) {
            return $fail('invalid_request', 'PKCE with S256 is required.');
        }
        if ($get('resource') !== '' && rtrim($get('resource'), '/') !== Plugin::mcpUrl()) {
            return $fail('invalid_target', 'This site’s MCP address is '.Plugin::mcpUrl());
        }

        return ['client' => $client, 'redirect_uri' => $redirect, 'state' => $get('state'), 'challenge' => $get('code_challenge'), 'fail' => $fail];
    }

    public function show(Request $request)
    {
        $problem = $this->personProblem();
        $r = $problem ?? $this->check($request);
        if ($r instanceof \Symfony\Component\HttpFoundation\Response) {
            return $r;
        }

        return is_string($r) ? self::page(Consent::message($r), 400) : self::page(Consent::ask($r, $request), 200, $r['redirect_uri']);
    }

    public function decide(Request $request)
    {
        $problem = $this->personProblem();
        $r = $problem ?? $this->check($request);
        if ($r instanceof \Symfony\Component\HttpFoundation\Response) {
            return $r;
        }
        if (is_string($r)) {
            return self::page(Consent::message($r), 400);
        }
        if ($request->input('decision') !== 'allow') {
            return ($r['fail'])('access_denied', 'The site owner said no.');
        }
        $access = (string) $request->input('access');
        if (! in_array($access, Plugin::levelsFor(), true)) {
            return self::page(Consent::message(__('Your account can’t give that access.', 'boholweb-mcp')), 403);
        }
        $host = (string) parse_url($r['redirect_uri'], PHP_URL_HOST);
        $id = Store::connect(Account::id(), $r['client']['name'], $host, $access);
        $code = Store::issue($id, 'code', ['challenge' => $r['challenge'], 'redirect_uri' => $r['redirect_uri'], 'client' => hash('sha256', (string) $request->input('client_id'))]);
        Hook::trigger('boholweb-mcp:approved', $id, $access, Account::user());

        return redirect()->away(self::withQuery($r['redirect_uri'], ['code' => $code, 'state' => $r['state']]));
    }

    private function personProblem(): ?string
    {
        if (Plugin::paused()) {
            return __('Connections are paused on this site. Turn them on in Configuration → Boholweb MCP.', 'boholweb-mcp');
        }

        return Account::can(Plugin::PERMISSION) ? null : __('Your account can’t connect apps to this site. Ask an administrator.', 'boholweb-mcp');
    }

    private static function page(string $html, int $status, string $redirect = '')
    {
        $p = parse_url($redirect);
        $to = isset($p['host']) ? ' '.$p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '') : '';

        return response($html, $status, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; base-uri 'none'; frame-ancestors 'none'; form-action 'self'".$to,
        ]);
    }

    private static function withQuery(string $uri, array $q): string
    {
        return $uri.(str_contains($uri, '?') ? '&' : '?').http_build_query(array_filter($q, fn ($v) => $v !== ''), '', '&', PHP_QUERY_RFC3986);
    }

    /* ------------------------------------------------------------------ tokens */

    public function token(Request $request)
    {
        $get = fn (string $k) => is_string($v = $request->post($k)) ? $v : '';
        if (Plugin::paused()) {
            return self::error('temporarily_unavailable', 'Connections are paused on this site.', 503);
        }

        return match ($get('grant_type')) {
            'authorization_code' => $this->fromCode($get),
            'refresh_token' => $this->fromRefresh($get),
            default => self::error('unsupported_grant_type', 'Use authorization_code or refresh_token.'),
        };
    }

    private function fromCode(\Closure $get)
    {
        $row = Store::find('code', $get('code'));
        if (! $row) {
            return self::error('invalid_grant', 'The sign-in code is not valid or has expired.');
        }
        if (! Store::spend($row)) {
            Store::disconnect((int) $row->connection_id); // used twice: whoever has the code may not be the app

            return self::error('invalid_grant', 'The sign-in code was already used.');
        }
        $d = (array) json_decode((string) $row->data, true);
        $verifier = $get('code_verifier');
        $ok = preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier)
            && hash_equals((string) $d['challenge'], self::b64(hash('sha256', $verifier, true)))
            && hash_equals((string) $d['redirect_uri'], $get('redirect_uri'))
            && hash_equals((string) $d['client'], hash('sha256', $get('client_id')));
        if (! $ok) {
            Store::disconnect((int) $row->connection_id);

            return self::error('invalid_grant', 'The sign-in could not be verified.');
        }

        return $this->grant((int) $row->connection_id, (string) $d['client']);
    }

    private function fromRefresh(\Closure $get)
    {
        $row = Store::find('refresh', $get('refresh_token'));
        $d = $row ? (array) json_decode((string) $row->data, true) : [];
        if (! $row || ! hash_equals((string) ($d['client'] ?? ''), hash('sha256', $get('client_id')))) {
            return self::error('invalid_grant', 'Sign in again.');
        }
        if (! Store::spend($row)) {
            $used = (int) \Illuminate\Support\Facades\DB::table('bwmcp_tokens')->where('id', $row->id)->value('used_at');
            if ($used < time() - Store::RETRY_SECONDS) {
                Store::disconnect((int) $row->connection_id);

                return self::error('invalid_grant', 'Sign in again.');
            }
        }

        return $this->grant((int) $row->connection_id, (string) $d['client']);
    }

    private function grant(int $connectionId, string $client)
    {
        $c = Store::connection($connectionId);
        if (! $c || ! self::stillAllowed($c)) {
            return self::error('invalid_grant', 'Sign in again.');
        }

        return response()->json([
            'access_token' => Store::issue($connectionId, 'access'),
            'token_type' => 'Bearer',
            'expires_in' => Store::ACCESS_SECONDS,
            'refresh_token' => Store::issue($connectionId, 'refresh', ['client' => $client]),
            'scope' => 'site',
        ], 200, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    /** The person behind a connection still exists and may still connect apps. */
    public static function stillAllowed(object $c): ?User
    {
        $user = User::find($c->user_id);

        return $user && Account::allows($user, Plugin::PERMISSION) ? $user : null;
    }

    public function revoke(Request $request)
    {
        $token = is_string($t = $request->post('token')) ? $t : '';
        $row = Store::find('refresh', $token) ?? Store::find('access', $token);
        if ($row) {
            Store::disconnect((int) $row->connection_id);
        }

        return response('', 200);
    }

    private static function error(string $code, string $text, int $status = 400)
    {
        return response()->json(['error' => $code, 'error_description' => $text], $status, ['Cache-Control' => 'no-store']);
    }
}
