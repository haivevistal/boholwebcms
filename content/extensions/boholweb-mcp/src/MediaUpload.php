<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** Puts a file in the Media Library through the API's own upload (same type, size and content checks). */
final class MediaUpload
{
    private const MAX = 20 * 1024 * 1024;

    public static function run(array $in): array
    {
        Server::need('media.upload');
        $name = basename(str_replace('\\', '/', $in['filename']));
        if (! preg_match('/^[\p{L}\p{N} ._()\-]{1,150}\.[A-Za-z0-9]{2,5}$/u', $name)) {
            throw new ToolError('Give a plain file name with its extension, such as team-photo.jpg.');
        }
        if (($in['url'] ?? '') !== '') {
            $data = self::download($in['url']);
        } elseif (($in['base64'] ?? '') !== '') {
            $data = base64_decode(preg_replace('#^data:[^,]*,#', '', $in['base64']), true);
            if ($data === false || $data === '') {
                throw new ToolError('The base64 data is not valid.');
            }
        } else {
            throw new ToolError('Give a url or base64 data.');
        }

        $sub = Request::create('/api/v1/media', 'POST', [], [], [], array_intersect_key(request()->server->all(), array_flip(['HTTP_HOST', 'SERVER_NAME', 'SERVER_PORT', 'HTTPS', 'REMOTE_ADDR'])), $data);
        $sub->headers->set('Content-Type', 'application/octet-stream');
        $sub->headers->set('Content-Disposition', "attachment; filename*=UTF-8''".rawurlencode($name));
        $sub->headers->set('Accept', 'application/json');
        $sub->setUserResolver(request()->getUserResolver());
        $previous = app('request');
        app()->instance('request', $sub);
        try {
            $route = app('router')->getRoutes()->match($sub);
            $route->bind($sub);
            $sub->setRouteResolver(fn () => $route);
            $m = (array) \App\Cms\GraphQL\LaravelRestCaller::toResult(app('router')->prepareResponse($sub, $route->run()))->data;
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw new ToolError($e->validator->errors()->first());
        } finally {
            app()->instance('request', $previous);
        }
        $extra = array_filter(['alt' => $in['alt'] ?? '', 'title' => $in['title'] ?? ''], fn ($v) => $v !== '');

        return $extra ? (array) Rest::send('PATCH', 'media/'.$m['id'], $extra)->data : $m;
    }

    /** From public web addresses only; every redirect is checked again and the connection is pinned to the checked IP. */
    private static function download(string $url): string
    {
        for ($i = 0; $i < 4; $i++) {
            $p = parse_url($url);
            if (! is_array($p) || ! in_array($p['scheme'] ?? '', ['http', 'https'], true) || empty($p['host']) || isset($p['user'])) {
                throw new ToolError('Give a public http(s) address.');
            }
            $port = $p['port'] ?? ($p['scheme'] === 'https' ? 443 : 80);
            $host = trim($p['host'], '[]');
            $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: array_filter(array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6')));
            foreach ($ips as $ip) {
                if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE)) {
                    throw new ToolError('That address is not on the public internet.');
                }
            }
            if (! $ips || ! in_array($port, [80, 443], true)) {
                throw new ToolError('That address can\'t be reached.');
            }
            $size = 0;
            $ip = reset($ips);
            try {
                $res = Http::timeout(30)->connectTimeout(6)->withHeaders(['User-Agent' => 'BoholwebMCP/'.BWMCP_VERSION])->withOptions([
                    'allow_redirects' => false,
                    'curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.(str_contains($ip, ':') ? "[{$ip}]" : $ip)], CURLOPT_PROXY => ''],
                    'progress' => function ($total, $now) use (&$size) {
                        if ($now > self::MAX || $total > self::MAX) {
                            throw new ToolError('The file is larger than 20 MB.');
                        }
                    },
                ])->get($url);
            } catch (ToolError $e) {
                throw $e;
            } catch (\Throwable $e) {
                throw new ToolError($e->getPrevious() instanceof ToolError ? $e->getPrevious()->getMessage() : 'The file could not be downloaded.');
            }
            if ($res->redirect()) {
                $to = (string) $res->header('Location');
                $url = preg_match('#^https?://#i', $to) ? $to : $p['scheme'].'://'.$p['host'].'/'.ltrim($to, '/');
                continue;
            }
            if (! $res->successful()) {
                throw new ToolError("The address answered HTTP {$res->status()}.");
            }

            return (string) $res->body();
        }
        throw new ToolError('Too many redirects.');
    }
}
