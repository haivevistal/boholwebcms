<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Seo;

use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Content\TaxonomyRegistry;
use App\Cms\Support\Permalinks;
use App\Models\Entry;
use App\Models\Term;
use App\Sdk\Hook;
use App\Sdk\Setting;

/**
 * The XML sitemap: /sitemap.xml lists one sitemap per provider and page (/sitemap-type-page-1.xml,
 * /sitemap-taxonomy-category-1.xml …), each with up to 1,000 URLs.
 *
 * Core providers: every entry type registered with 'sitemap' => true (default: public types) and every public
 * taxonomy. Published entries only — not private, scheduled, password-protected or "hidden from search engines".
 *
 * Add your own:
 *   Hook::modify('sitemap:providers', fn (array $p) => $p + ['shop-brands' => [
 *       'count' => fn () => Brand::count(),
 *       'urls'  => fn (int $page, int $perPage) => Brand::forPage($page, $perPage)->get()
 *                      ->map(fn ($b) => ['loc' => url('/brands/'.$b->slug), 'lastmod' => $b->updated_at])->all(),
 *   ]]);
 */
class Sitemap
{
    public function __construct(
        private EntryTypeRegistry $types,
        private TaxonomyRegistry $taxonomies,
        private Permalinks $permalinks,
    ) {
    }

    /** Off when the setting is unticked or the site discourages search engines. */
    public static function enabled(): bool
    {
        $on = (bool) Setting::get('sitemap_enabled', true) && ! Setting::get('discourage_search_engines');

        return (bool) Hook::process('sitemap:enabled', $on);
    }

    public static function perPage(): int
    {
        return max(1, min(50_000, (int) Hook::process('sitemap:per_page', 1000)));
    }

    /** @return array<string, array{count: callable, urls: callable, label?: string}> */
    public function providers(): array
    {
        $providers = [];
        foreach ($this->types->all() as $name => $type) {
            if (! ($type['sitemap'] ?? $type['public'] ?? false)) {
                continue;
            }
            $providers['type-'.$name] = [
                'label' => $type['label'] ?? $name,
                'count' => fn () => $this->entryQuery($name)->count() + ($this->addsHome($name) ? 1 : 0),
                'urls' => fn (int $page, int $per) => $this->entryUrls($name, $page, $per),
            ];
        }
        foreach ($this->taxonomies->all() as $name => $tax) {
            if (! ($tax['sitemap'] ?? $tax['public'] ?? false)) {
                continue;
            }
            $providers['taxonomy-'.$name] = [
                'label' => $tax['label'] ?? $name,
                'count' => fn () => $this->termQuery($name)->count(),
                'urls' => fn (int $page, int $per) => $this->termQuery($name)->orderBy('id')->forPage($page, $per)->get()
                    ->map(fn (Term $t) => ['loc' => $this->permalinks->term($t)])->all(),
            ];
        }

        return (array) Hook::process('sitemap:providers', $providers);
    }

    /** @return list<array{loc: string, lastmod?: mixed}> the sitemaps listed in /sitemap.xml */
    public function index(): array
    {
        $per = self::perPage();
        $out = [];
        foreach ($this->providers() as $name => $provider) {
            $count = (int) call_user_func($provider['count']);
            for ($page = 1; $page <= (int) ceil($count / $per); $page++) {
                $out[] = ['loc' => self::url($name, $page)];
            }
        }

        return (array) Hook::process('sitemap:index', $out);
    }

    /** @return list<array{loc: string, lastmod?: mixed}>|null null when there is no such sitemap */
    public function urls(string $provider, int $page): ?array
    {
        $providers = $this->providers();
        if (! isset($providers[$provider]) || $page < 1) {
            return null;
        }
        $pages = (int) ceil((int) call_user_func($providers[$provider]['count']) / self::perPage());
        if ($page > max(1, $pages)) {
            return null;
        }
        $urls = (array) call_user_func($providers[$provider]['urls'], $page, self::perPage());

        return (array) Hook::process('sitemap:urls', $urls, $provider, $page);
    }

    public static function url(string $provider, int $page = 1): string
    {
        return url('/sitemap-'.$provider.'-'.$page.'.xml');
    }

    /* ------------------------------------------------------------------ */

    protected function entryQuery(string $type)
    {
        $query = Entry::query()->ofType($type)->published()
            ->where(fn ($q) => $q->whereNull('password')->orWhere('password', ''))
            ->whereDoesntHave('meta', fn ($q) => $q->where('meta_key', Seo::NOINDEX)->where('meta_value', '1'));

        return Hook::process('sitemap:entries_query', $query, $type);
    }

    /** The home page is listed with the pages when it shows the latest entries (a static front page is a page anyway). */
    protected function addsHome(string $type): bool
    {
        return $type === 'page' && Setting::get('home_shows', 'entries') !== 'page';
    }

    protected function entryUrls(string $type, int $page, int $per): array
    {
        $urls = [];
        $offset = ($page - 1) * $per;
        if ($this->addsHome($type)) {
            if ($page === 1) {
                $latest = Entry::query()->ofType('entry')->published()->max('updated_at');
                $urls[] = ['loc' => $this->permalinks->home(), 'lastmod' => $latest];
                $per--;
            } else {
                $offset--;
            }
        }
        $entries = $this->entryQuery($type)->with($type === 'entry' ? ['author', 'terms'] : [])
            ->orderBy('id')->skip($offset)->take($per)->get();
        foreach ($entries as $entry) {
            $urls[] = ['loc' => $entry->permalink, 'lastmod' => $entry->updated_at ?? $entry->published_at];
        }

        return $urls;
    }

    protected function termQuery(string $taxonomy)
    {
        return Hook::process('sitemap:terms_query', Term::query()->where('taxonomy', $taxonomy)->where('count', '>', 0), $taxonomy);
    }

    /* ------------------------------------------------------------------ */

    /** @param list<array{loc: string, lastmod?: mixed}> $sitemaps */
    public static function renderIndex(array $sitemaps, ?string $stylesheet = null): string
    {
        return self::render('sitemapindex', 'sitemap', $sitemaps, $stylesheet);
    }

    /** @param list<array{loc: string, lastmod?: mixed}> $urls */
    public static function renderUrlset(array $urls, ?string $stylesheet = null): string
    {
        return self::render('urlset', 'url', $urls, $stylesheet);
    }

    private static function render(string $root, string $item, array $rows, ?string $stylesheet): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        if ($stylesheet) {
            $xml .= '<?xml-stylesheet type="text/xsl" href="'.self::esc($stylesheet).'"?>'."\n";
        }
        $xml .= '<'.$root.' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($rows as $row) {
            $loc = trim((string) ($row['loc'] ?? ''));
            if ($loc === '' || ! preg_match('#^https?://#i', $loc)) {
                continue;
            }
            $xml .= "\t<{$item}><loc>".self::esc($loc).'</loc>';
            if ($lastmod = self::date($row['lastmod'] ?? null)) {
                $xml .= '<lastmod>'.$lastmod.'</lastmod>';
            }
            $xml .= "</{$item}>\n";
        }

        return $xml.'</'.$root.'>'."\n";
    }

    /** The XSL that shows the sitemap as a table in a browser (search engines ignore it). */
    public static function stylesheet(string $title, string $intro, string $urlLabel, string $modifiedLabel): string
    {
        $esc = fn (string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $title = $esc($title);
        $intro = $esc($intro);
        $col = $esc($urlLabel);
        $mod = $esc($modifiedLabel);

        return <<<XSL
<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform" xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9" exclude-result-prefixes="s">
<xsl:output method="html" encoding="UTF-8" indent="yes"/>
<xsl:template match="/">
<html lang="en"><head><meta charset="utf-8"/><meta name="robots" content="noindex"/><title>{$title}</title>
<style>body{font:14px/1.5 system-ui,sans-serif;color:#1e293b;margin:2rem auto;max-width:960px;padding:0 1rem}h1{font-size:1.5rem}p{color:#64748b}table{border-collapse:collapse;width:100%}th,td{text-align:left;padding:.45rem .6rem;border-bottom:1px solid #e2e8f0}th{background:#f8fafc}a{color:#1d4ed8;word-break:break-all}td.d{white-space:nowrap;color:#64748b}</style></head>
<body><h1>{$title}</h1><p>{$intro} <xsl:value-of select="count(s:sitemapindex/s:sitemap|s:urlset/s:url)"/></p>
<table><thead><tr><th>{$col}</th><th>{$mod}</th></tr></thead><tbody>
<xsl:for-each select="s:sitemapindex/s:sitemap|s:urlset/s:url"><tr><td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td class="d"><xsl:value-of select="substring(s:lastmod,1,10)"/></td></tr></xsl:for-each>
</tbody></table></body></html>
</xsl:template>
</xsl:stylesheet>
XSL;
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** W3C datetime, or null. */
    private static function date(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }
        if (is_string($value) && $value !== '' && ($t = strtotime($value)) !== false) {
            return gmdate('Y-m-d\TH:i:s+00:00', $t);
        }

        return null;
    }
}
