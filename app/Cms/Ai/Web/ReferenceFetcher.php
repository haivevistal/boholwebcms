<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Web;

use App\Sdk\Hook;
use App\Sdk\Site;
use Illuminate\Support\Facades\Http;

/**
 * Reads a reference site the owner pasted into the chat and boils it down to what a designer needs:
 * structure, navigation, section layout, colours, fonts and spacing — not the site's text or images to copy.
 *
 * Safe against SSRF: http(s) only, every hop's IPs must be public, the connection is pinned to the checked IP
 * (no DNS rebinding), redirects are followed by hand and size/time are capped.
 */
final class ReferenceFetcher
{
    public function __construct(private array $config = [])
    {
        $this->config += ['timeout' => 20, 'max_bytes' => 2_000_000, 'max_css_files' => 4, 'max_redirects' => 3, 'allow_private_hosts' => false];
    }

    /** @return array{url:string, status:int, type:string, body:string} */
    public function fetch(string $url, string $accept = 'text/html,*/*;q=0.8'): array
    {
        for ($hop = 0; $hop <= $this->config['max_redirects']; $hop++) {
            [$scheme, $host, $port, $ip] = $this->checkUrl($url);

            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; BoholwebAI/1.0; +'.(class_exists(Site::class) ? Site::url() : 'https://boholwebcms.com').')',
                'Accept' => $accept,
                'Accept-Language' => 'en;q=0.9,*;q=0.5',
            ])->withOptions([
                'allow_redirects' => false,
                'stream' => true,
                'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]],
                'verify' => true,
            ])->timeout($this->config['timeout'])->connectTimeout(10)->get($url);

            $status = $response->status();
            if ($status >= 300 && $status < 400 && $response->header('Location')) {
                $url = self::absolute($response->header('Location'), $url);
                continue;
            }

            $body = '';
            $stream = $response->toPsrResponse()->getBody();
            while (! $stream->eof()) {
                $body .= $stream->read(65536);
                if (strlen($body) > $this->config['max_bytes']) {
                    $body = substr($body, 0, $this->config['max_bytes']);
                    break;
                }
            }

            return ['url' => $url, 'status' => $status, 'type' => (string) $response->header('Content-Type'), 'body' => $body];
        }

        throw new \RuntimeException('Too many redirects.');
    }

    /** @return array{0:string,1:string,2:int,3:string} scheme, host, port, a checked public IP */
    public function checkUrl(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new \InvalidArgumentException('Only http(s) URLs can be fetched.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('URLs with a username or password are not fetched.');
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (! in_array($port, [80, 443, 8080, 8443], true)) {
            throw new \InvalidArgumentException('Only ports 80, 443, 8080 and 8443 are allowed.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);
        if (! $ips) {
            throw new \InvalidArgumentException("Could not resolve {$host}.");
        }
        foreach ($ips as $ip) {
            if (! $this->config['allow_private_hosts'] && ! self::publicIp($ip)) {
                throw new \InvalidArgumentException("{$host} points to a private or reserved address; it can't be fetched.");
            }
        }

        return [$scheme, $host, $port, $ips[0]];
    }

    public static function publicIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        // Ranges PHP's flags miss: CGNAT, IPv4-mapped IPv6, unique-local and link-local IPv6, NAT64.
        foreach (['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15', '::ffff:0:0/96', 'fc00::/7', 'fe80::/10', '64:ff9b::/96'] as $cidr) {
            if (self::inCidr($ip, $cidr)) {
                return false;
            }
        }

        return true;
    }

    private static function inCidr(string $ip, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $a = @inet_pton($ip);
        $b = @inet_pton($net);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
            return false;
        }
        $rem = $bits % 8;
        if ($rem === 0) {
            return true;
        }
        $mask = chr((0xFF << (8 - $rem)) & 0xFF);

        return (($a[$bytes] & $mask) === ($b[$bytes] & $mask));
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $ips = [];
        foreach ((array) @dns_get_record($host, DNS_A | DNS_AAAA) as $r) {
            if (! empty($r['ip'])) {
                $ips[] = $r['ip'];
            } elseif (! empty($r['ipv6'])) {
                $ips[] = $r['ipv6'];
            }
        }
        if (! $ips) {
            $v4 = gethostbynamel($host);
            $ips = $v4 ?: [];
        }

        return array_values(array_unique($ips));
    }

    public static function absolute(string $href, string $base): string
    {
        $href = trim($href);
        if ($href === '' || preg_match('#^(data|javascript|mailto|tel):#i', $href)) {
            return $href;
        }
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        $b = parse_url($base);
        $origin = ($b['scheme'] ?? 'https').'://'.($b['host'] ?? '').(isset($b['port']) ? ':'.$b['port'] : '');
        if (str_starts_with($href, '//')) {
            return ($b['scheme'] ?? 'https').':'.$href;
        }
        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/');

        return $origin.$dir.$href;
    }

    /**
     * Fetch a page and its stylesheets and summarise them.
     */
    public function analyze(string $url): array
    {
        $page = $this->fetch($url);
        if (! str_contains(strtolower($page['type']), 'html') && ! preg_match('/<html|<body/i', substr($page['body'], 0, 2000))) {
            throw new \RuntimeException("{$url} did not return an HTML page (got {$page['type']}).");
        }

        $summary = self::extract($page['body'], $page['url']);
        $summary['http_status'] = $page['status'];

        $css = $summary['_inline_css'];
        $loaded = [];
        foreach (array_slice($summary['stylesheets'], 0, $this->config['max_css_files']) as $href) {
            try {
                $res = $this->fetch($href, 'text/css,*/*;q=0.1');
                if ($res['status'] < 400) {
                    $css .= "\n".$res['body'];
                    $loaded[] = $href;
                }
            } catch (\Throwable) {
                // Unreachable stylesheet: the summary still works without it.
            }
        }
        unset($summary['_inline_css']);
        $summary['stylesheets_read'] = $loaded;
        $summary['design'] = self::cssDesign($css);

        return Hook::process('boholwebai:reference:summary', $summary, $url);
    }

    /** Raw CSS (truncated) for details the summary leaves out. */
    public function css(string $url, int $max = 40000): string
    {
        $page = $this->fetch($url);
        $s = self::extract($page['body'], $page['url']);
        $css = $s['_inline_css'];
        foreach (array_slice($s['stylesheets'], 0, $this->config['max_css_files']) as $href) {
            try {
                $css .= "\n/* {$href} */\n".$this->fetch($href, 'text/css')['body'];
            } catch (\Throwable) {
            }
            if (strlen($css) > $max) {
                break;
            }
        }
        $css = preg_replace('#/\*.*?\*/#s', '', $css);
        $css = preg_replace('/\s+/', ' ', $css);

        return mb_substr($css, 0, $max);
    }

    /** Pure HTML → summary. */
    public static function extract(string $html, string $baseUrl): array
    {
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        $xp = new \DOMXPath($doc);
        $text = fn (?\DOMNode $n, int $max = 160) => $n ? mb_substr(trim(preg_replace('/\s+/u', ' ', $n->textContent)), 0, $max) : '';
        $attr = fn (\DOMNode $n, string $a) => $n instanceof \DOMElement ? trim($n->getAttribute($a)) : '';

        $meta = [];
        foreach ($xp->query('//meta[@name or @property]') as $m) {
            $k = strtolower($attr($m, 'name') ?: $attr($m, 'property'));
            if (in_array($k, ['description', 'og:site_name', 'og:title', 'og:description', 'theme-color', 'viewport'], true)) {
                $meta[$k] = mb_substr($attr($m, 'content'), 0, 200);
            }
        }

        $stylesheets = [];
        $fonts = [];
        foreach ($xp->query('//link[@href]') as $l) {
            $rel = strtolower($attr($l, 'rel'));
            $href = self::absolute($attr($l, 'href'), $baseUrl);
            if (str_contains($rel, 'stylesheet')) {
                if (preg_match('#fonts\.(googleapis|bunny)\.|use\.typekit#', $href)) {
                    $fonts[] = $href;
                } else {
                    $stylesheets[] = $href;
                }
            }
        }
        $inlineCss = '';
        foreach ($xp->query('//style') as $s) {
            $inlineCss .= "\n".$s->textContent;
        }
        foreach ($xp->query('//*[@style]') as $el) {
            $inlineCss .= "\n.x{".$attr($el, 'style').'}';
        }

        $outline = [];
        foreach ($xp->query('//h1|//h2|//h3') as $h) {
            $t = $text($h, 100);
            if ($t !== '') {
                $outline[] = $h->nodeName.': '.$t;
            }
            if (count($outline) >= 50) {
                break;
            }
        }

        $navs = [];
        foreach ($xp->query('//nav|//*[@role="navigation"]|//header//ul[a or li/a]') as $nav) {
            $items = [];
            foreach ($xp->query('.//a[@href]', $nav) as $a) {
                $label = $text($a, 40);
                if ($label !== '') {
                    $items[] = ['label' => $label, 'href' => self::absolute($attr($a, 'href'), $baseUrl), 'depth' => $xp->query('ancestor::ul', $a)->length];
                }
                if (count($items) >= 40) {
                    break;
                }
            }
            if ($items) {
                $navs[] = ['where' => $xp->query('ancestor::footer', $nav)->length ? 'footer' : ($xp->query('ancestor::header', $nav)->length ? 'header' : 'body'), 'items' => $items];
            }
            if (count($navs) >= 5) {
                break;
            }
        }

        $describe = function (\DOMElement $el) use ($xp, $text, $attr): array {
            $heading = $xp->query('.//h1|.//h2|.//h3', $el)->item(0);
            $cols = 0;
            foreach ($el->childNodes as $c) {
                if ($c instanceof \DOMElement) {
                    $cols = max($cols, $c->childElementCount);
                }
            }

            return array_filter([
                'tag' => $el->nodeName,
                'id' => $attr($el, 'id'),
                'classes' => mb_substr($attr($el, 'class'), 0, 120),
                'heading' => $text($heading, 90),
                'text_sample' => $text($el, 180),
                'images' => $xp->query('.//img|.//picture|.//svg', $el)->length,
                'links' => $xp->query('.//a', $el)->length,
                'buttons' => $xp->query('.//button|.//a[contains(@class,"btn") or contains(@class,"button")]', $el)->length,
                'forms' => $xp->query('.//form', $el)->length,
                'columns_hint' => $cols,
                'background_image' => (bool) preg_match('/background(-image)?\s*:[^;]*url\(/i', $attr($el, 'style')),
            ], fn ($v) => $v !== '' && $v !== 0 && $v !== false);
        };

        $sections = [];
        $roots = $xp->query('//body/header|//body/*//header[not(ancestor::article)][1]|//main/*|//body/section|//body/div/section|//body/div/div/section|//footer[not(ancestor::article)]');
        $seen = [];
        foreach ($roots as $el) {
            if (! $el instanceof \DOMElement) {
                continue;
            }
            $key = spl_object_id($el);
            if (isset($seen[$key]) || trim($el->textContent) === '' && ! $xp->query('.//img', $el)->length) {
                continue;
            }
            $seen[$key] = true;
            $sections[] = $describe($el);
            if (count($sections) >= 30) {
                break;
            }
        }
        if (count($sections) < 3) { // div-soup sites: fall back to the body's big blocks
            foreach ($xp->query('//body/*/*[self::div or self::section][string-length(normalize-space(.)) > 40]') as $el) {
                $sections[] = $describe($el);
                if (count($sections) >= 30) {
                    break;
                }
            }
        }

        $images = [];
        foreach ($xp->query('//img[@src or @data-src]') as $img) {
            $images[] = array_filter([
                'alt' => mb_substr($attr($img, 'alt'), 0, 80),
                'size' => trim($attr($img, 'width').'x'.$attr($img, 'height'), 'x'),
                'in' => $xp->query('ancestor::header', $img)->length ? 'header' : ($xp->query('ancestor::footer', $img)->length ? 'footer' : 'body'),
                'logo_like' => (bool) preg_match('/logo/i', $attr($img, 'class').$attr($img, 'alt').$attr($img, 'src')),
            ]);
            if (count($images) >= 25) {
                break;
            }
        }

        $origin = parse_url($baseUrl, PHP_URL_HOST);
        $internal = [];
        foreach ($xp->query('//a[@href]') as $a) {
            $href = self::absolute($attr($a, 'href'), $baseUrl);
            if (parse_url($href, PHP_URL_HOST) === $origin && ! preg_match('~\.(jpg|jpeg|png|gif|pdf|zip|webp|svg)$|#$~i', $href)) {
                $internal[strtok($href, '#')] = $text($a, 40);
            }
            if (count($internal) >= 40) {
                break;
            }
        }

        $title = $xp->query('//title')->item(0);
        $body = $xp->query('//body')->item(0);

        return [
            'url' => $baseUrl,
            'title' => $text($title, 150),
            'lang' => $attr($doc->documentElement ?? new \DOMElement('html'), 'lang'),
            'meta' => $meta,
            'outline' => $outline,
            'navigation' => $navs,
            'sections' => $sections,
            'images' => $images,
            'forms' => $xp->query('//form')->length,
            'has_sticky_header_hint' => (bool) preg_match('/position\s*:\s*(sticky|fixed)/i', $inlineCss) || (bool) $xp->query('//header[contains(@class,"sticky") or contains(@class,"fixed")]')->length,
            'internal_pages' => array_map(fn ($u, $t) => ['url' => $u, 'label' => $t], array_keys($internal), array_values($internal)),
            'font_links' => $fonts,
            'stylesheets' => array_values(array_unique($stylesheets)),
            'text_sample' => $text($body, 1500),
            '_inline_css' => $inlineCss,
        ];
    }

    /** Pull the design language out of CSS: colours, custom properties, fonts, sizes, radius, shadows, breakpoints. */
    public static function cssDesign(string $css): array
    {
        $css = preg_replace('#/\*.*?\*/#s', '', $css);
        $count = function (string $re, int $limit, ?callable $norm = null) use ($css) {
            preg_match_all($re, $css, $m);
            $vals = array_map(fn ($v) => $norm ? $norm(trim($v)) : trim($v), $m[1] ?? []);
            $vals = array_filter($vals, fn ($v) => $v !== '' && $v !== null);
            $freq = array_count_values($vals);
            arsort($freq);

            return array_slice($freq, 0, $limit, true);
        };
        $hex = function (string $c) {
            $c = strtolower($c);
            if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $c, $m)) {
                return "#{$m[1]}{$m[1]}{$m[2]}{$m[2]}{$m[3]}{$m[3]}";
            }

            return $c;
        };

        preg_match_all('/(--[\w-]+)\s*:\s*([^;}{]+)/', $css, $vars, PREG_SET_ORDER);
        $custom = [];
        foreach ($vars as $v) {
            if (count($custom) >= 60) {
                break;
            }
            if (preg_match('/color|bg|background|primary|secondary|accent|text|font|radius|space|gap|shadow|border|heading|body|brand/i', $v[1])) {
                $custom[$v[1]] = mb_substr(trim($v[2]), 0, 80);
            }
        }

        return [
            'colors' => $count('/(#[0-9a-fA-F]{3,8}\b|rgba?\([^)]+\)|hsla?\([^)]+\))/', 20, $hex),
            'background_colors' => $count('/background(?:-color)?\s*:\s*(#[0-9a-fA-F]{3,8}\b|rgba?\([^)]+\))/', 10, $hex),
            'text_colors' => $count('/[^-]color\s*:\s*(#[0-9a-fA-F]{3,8}\b|rgba?\([^)]+\))/', 10, $hex),
            'custom_properties' => $custom,
            'font_families' => $count('/font-family\s*:\s*([^;}{]+)/', 8),
            'font_sizes' => $count('/font-size\s*:\s*([^;}{!]+)/', 14),
            'font_weights' => $count('/font-weight\s*:\s*([^;}{!]+)/', 6),
            'line_heights' => $count('/line-height\s*:\s*([^;}{!]+)/', 6),
            'border_radius' => $count('/border-radius\s*:\s*([^;}{!]+)/', 6),
            'box_shadows' => $count('/box-shadow\s*:\s*([^;}{!]+)/', 5),
            'max_widths' => $count('/max-width\s*:\s*(\d{3,4}px|\d+(?:\.\d+)?rem)/', 6),
            'breakpoints' => $count('/@media[^{]*\((?:min|max)-width\s*:\s*([\d.]+(?:px|em|rem))/', 8),
            'uses_grid' => substr_count($css, 'display:grid') + substr_count($css, 'display: grid'),
            'uses_flex' => substr_count($css, 'display:flex') + substr_count($css, 'display: flex'),
        ];
    }
}
