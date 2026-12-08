<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Support\Permalinks;
use Illuminate\Support\Carbon;

/**
 * Facts about the site and BoholwebCMS itself.
 */
final class Site
{
    public static function installed(): bool
    {
        static $installed = false;

        return $installed = $installed || is_file((string) config('cms.installed_marker'));
    }

    /** BoholwebCMS version. */
    public static function version(): string
    {
        return (string) config('cms.version');
    }

    /**
     * title | tagline | url | owner_email | language | version | charset,
     * or the name of any other setting.
     */
    public static function info(string $key = 'title'): string
    {
        return (string) match ($key) {
            'title' => Setting::get('site_title', config('app.name')),
            'tagline' => Setting::get('site_tagline', ''),
            'url' => static::url(),
            'owner_email' => Setting::get('owner_email', ''),
            'language' => str_replace('_', '-', (string) Setting::get('site_language', 'en')),
            'version' => static::version(),
            'charset' => 'UTF-8',
            default => Setting::get($key, ''),
        };
    }

    /** Front-end URL: Site::url('about') → https://example.com/about */
    public static function url(string $path = ''): string
    {
        return app(Permalinks::class)->home($path);
    }

    /** Public URL of a file under content/ (extensions, templates, uploads). */
    public static function contentUrl(string $path = ''): string
    {
        // Static files are mirrored into public/ so any web server can serve them.
        \App\Cms\Support\AssetPublisher::ensure($path);

        return url('/'.trim((string) config('cms.content_url_prefix', 'content'), '/').'/'.ltrim($path, '/'));
    }

    /** A date in the site's timezone and date format (Configuration → General). */
    public static function date(mixed $date, ?string $format = null): string
    {
        if (! $date) {
            return '';
        }
        $carbon = $date instanceof \DateTimeInterface ? Carbon::instance($date) : Carbon::parse($date);

        return $carbon->timezone((string) Setting::get('timezone', config('app.timezone')) ?: 'UTC')
            ->format($format ?? (string) Setting::get('date_format', 'F j, Y'));
    }

    /**
     * Name, version and copyright details of BoholwebCMS, shared with the
     * admin, login and installer screens.
     *
     * @return array{name:string,version:string,author:string,company:string,company_url:string,website:string,license:string,year:string,copyright:string}
     */
    public static function credits(): array
    {
        $start = (int) config('cms.copyright_year', 2026);
        $now = (int) date('Y');
        $year = $now > $start ? $start.'–'.$now : (string) $start;
        $company = (string) config('cms.company', 'BoholwebWP');

        return [
            'name' => (string) config('cms.name'),
            'version' => static::version(),
            'author' => $company,
            'company' => $company,
            'company_url' => (string) config('cms.company_url', 'https://boholwebwp.com'),
            'website' => (string) config('cms.website', 'https://boholwebcms.com'),
            'license' => (string) config('cms.license', 'MIT'),
            'year' => $year,
            'copyright' => "© {$year} {$company}",
        ];
    }
}
