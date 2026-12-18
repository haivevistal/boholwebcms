<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use App\Sdk\Setting;
use App\Sdk\Site;

/** The two small JSON documents an app reads to find out how to sign in (RFC 9728 and RFC 8414). */
final class Discovery
{
    public function resource()
    {
        return response()->json(self::resourceDocument(), 200, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function resourceDocument(): array
    {
        return [
            'resource' => Plugin::mcpUrl(),
            'authorization_servers' => [Plugin::base()],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => ['site'],
            'resource_name' => Site::info('title') ?: Plugin::base(),
        ];
    }

    /** The files "Make the file" writes under public/.well-known (1.1.0: the resource documents too, for apps that look there first). */
    private const FILES = ['oauth-authorization-server', 'oauth-protected-resource/mcp'];

    public function server()
    {
        return response()->json(self::serverDocument(), 200, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_SLASHES);
    }

    public static function serverDocument(): array
    {
        $base = Plugin::base();

        return [
            'issuer' => $base,
            'authorization_endpoint' => $base.'/boholweb-mcp/authorize',
            'token_endpoint' => $base.'/boholweb-mcp/token',
            'registration_endpoint' => $base.'/boholweb-mcp/register',
            'revocation_endpoint' => $base.'/boholweb-mcp/revoke',
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'revocation_endpoint_auth_methods_supported' => ['none'],
            'code_challenge_methods_supported' => ['S256'],
            'scopes_supported' => ['site'],
        ];
    }

    /**
     * Some servers (CloudPanel's nginx, for one) answer /.well-known/ from disk and never ask BoholwebCMS.
     * A real file with the same document works there.
     */
    public static function writeFile(): void
    {
        $dir = public_path('.well-known');
        if (is_file($dir.'/oauth-authorization-server') && ! Setting::get('bwmcp_discovery_file')) {
            throw new \RuntimeException('public/.well-known/oauth-authorization-server already exists and was not made by this extension.');
        }
        foreach (self::FILES as $name) {
            $file = $dir.'/'.$name;
            if (is_dir($file)) {
                continue; // a folder of that name (another app's); the route still answers
            }
            if (! is_dir(dirname($file)) && ! @mkdir(dirname($file), 0755, true)) {
                throw new \RuntimeException('The public/.well-known folder could not be created.');
            }
            $doc = $name === 'oauth-authorization-server' ? self::serverDocument() : self::resourceDocument();
            if (@file_put_contents($file, json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
                throw new \RuntimeException('The file could not be written. Check the permissions of the public folder.');
            }
        }
        Setting::set('bwmcp_discovery_file', true);
    }

    public static function removeFile(): void
    {
        if (Setting::get('bwmcp_discovery_file')) {
            foreach (array_reverse(self::FILES) as $name) {
                @unlink(public_path('.well-known/'.$name));
            }
            @rmdir(public_path('.well-known/oauth-protected-resource'));
            Setting::forget('bwmcp_discovery_file');
        }
    }
}
