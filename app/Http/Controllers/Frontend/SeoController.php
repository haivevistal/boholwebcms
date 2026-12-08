<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Frontend;

use App\Cms\Seo\Seo;
use App\Cms\Seo\Sitemap;
use App\Http\Controllers\Controller;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Http\Response;

/**
 * /sitemap.xml, /sitemap-{provider}-{page}.xml, /sitemap.xsl and /robots.txt.
 * A real public/robots.txt file is served by the web server instead of this route.
 */
class SeoController extends Controller
{
    public function index(Sitemap $sitemap): Response
    {
        abort_unless(Sitemap::enabled(), 404);

        return $this->xml(Sitemap::renderIndex($sitemap->index(), url('/sitemap.xsl')));
    }

    public function show(Sitemap $sitemap, string $provider, int $page): Response
    {
        abort_unless(Sitemap::enabled(), 404);
        $urls = $sitemap->urls($provider, $page);
        abort_if($urls === null, 404);

        return $this->xml(Sitemap::renderUrlset($urls, url('/sitemap.xsl')));
    }

    public function stylesheet(): Response
    {
        $xsl = Sitemap::stylesheet(__('XML Sitemap'), __('This sitemap tells search engines about the pages on this site.'), __('URL'), __('Last modified'));

        return response($xsl, 200, ['Content-Type' => 'text/xsl; charset=UTF-8', 'Cache-Control' => 'public, max-age=86400']);
    }

    public function robots(): Response
    {
        $discouraged = (bool) Setting::get('discourage_search_engines');
        $text = Seo::robotsTxt(Sitemap::enabled() ? url('/sitemap.xml') : null, (string) Setting::get('robots_txt_extra', ''), $discouraged);

        return response((string) Hook::process('robots:txt', $text, $discouraged), 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    private function xml(string $xml): Response
    {
        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'X-Robots-Tag' => 'noindex, follow', 'Cache-Control' => 'public, max-age=3600']);
    }
}
