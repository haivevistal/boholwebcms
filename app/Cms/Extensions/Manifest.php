<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Extensions;

use App\Cms\Support\VersionConstraint;

/**
 * The package manifest: `extension.json` in an extension folder (or the same keys in a template's template.json).
 *
 *   {
 *     "name": "FlexiBuild",
 *     "slug": "flexibuild",
 *     "version": "2.2.4",
 *     "description": "Visual page builder.",
 *     "author": "BoholWeb",
 *     "homepage": "https://boholwebcms.com/extensions/flexibuild/",
 *     "license": "MIT",
 *     "main": "flexibuild.php",
 *     "cms": { "min": "2.2.0", "max": "3.x" },
 *     "php": ">=8.2",
 *     "dependencies": { "entry-fields": "^1.5" }
 *   }
 *
 * "cms" may also be a constraint string (">=2.2 <4"); "max" is inclusive ("3.x" = any 3.* version, "3.2" = any 3.2.*).
 * Extensions without extension.json keep working: the file header (Requires CMS, Requires PHP, Requires Extensions)
 * is read into the same shape, and "Requires Extensions: entry-fields:^1.5, seo" may carry constraints.
 */
final class Manifest
{
    public const FILE = 'extension.json';

    /**
     * Read and normalise extension.json from a folder. Null when there is none.
     *
     * @return array{name:string,slug:string,version:string,description:string,author:string,author_uri:string,homepage:string,license:string,main:string,
     *               cms_min:string,cms_max:string,cms:string,php:string,dependencies:array<string,string>,update_feed:string,text_domain:string,errors:list<string>,source:string}|null
     */
    public static function fromFolder(string $dir, ?string $fallbackSlug = null): ?array
    {
        $file = rtrim($dir, '/').'/'.self::FILE;
        if (! is_file($file)) {
            return null;
        }
        $json = json_decode((string) @file_get_contents($file, false, null, 0, 65536), true);
        if (! is_array($json)) {
            $m = self::normalize([], $fallbackSlug ?? basename($dir));
            $m['errors'][] = 'extension.json is not valid JSON: '.json_last_error_msg().'.';

            return $m;
        }

        return self::normalize($json, $fallbackSlug ?? basename($dir));
    }

    public static function normalize(array $j, string $slug): array
    {
        $str = fn ($v) => is_scalar($v) ? trim((string) $v) : '';
        $errors = [];

        $cmsMin = '';
        $cmsMax = '';
        $cms = '';
        if (is_array($j['cms'] ?? null)) {
            $cmsMin = $str($j['cms']['min'] ?? '');
            $cmsMax = $str($j['cms']['max'] ?? '');
        } elseif (is_string($j['cms'] ?? null) && trim($j['cms']) !== '') {
            $cms = trim($j['cms']);
        } elseif ($str($j['requires'] ?? '') !== '') {
            $cmsMin = $str($j['requires']);
        }
        if ($cms === '') {
            $cms = self::cmsConstraint($cmsMin, $cmsMax);
        }
        if (! VersionConstraint::valid($cms)) {
            $errors[] = "The \"cms\" requirement \"{$cms}\" is not a valid version constraint.";
            $cms = '';
        }

        $php = is_array($j['php'] ?? null) ? $str($j['php']['min'] ?? '') : $str($j['php'] ?? $j['requires_php'] ?? '');
        if ($php !== '' && preg_match('/^\d/', $php)) {
            $php = '>='.$php;
        }
        if ($php !== '' && ! VersionConstraint::valid($php)) {
            $errors[] = "The \"php\" requirement \"{$php}\" is not a valid version constraint.";
            $php = '';
        }

        $deps = [];
        foreach ((array) ($j['dependencies'] ?? $j['requires_extensions'] ?? []) as $k => $v) {
            [$depSlug, $constraint] = is_int($k) ? self::splitDependency((string) $v) : [strtolower(trim((string) $k)), $str($v)];
            if (! preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $depSlug)) {
                $errors[] = "\"{$depSlug}\" is not a valid extension slug in dependencies.";
                continue;
            }
            if (! VersionConstraint::valid($constraint)) {
                $errors[] = "The version constraint \"{$constraint}\" for \"{$depSlug}\" is not valid.";
                $constraint = '*';
            }
            if ($depSlug !== $slug) {
                $deps[$depSlug] = $constraint === '' ? '*' : $constraint;
            }
        }

        $declaredSlug = strtolower($str($j['slug'] ?? ''));
        if ($declaredSlug !== '' && $declaredSlug !== $slug) {
            $errors[] = "extension.json says the slug is \"{$declaredSlug}\", but the folder is \"{$slug}\". Rename the folder or fix the slug.";
        }
        $version = $str($j['version'] ?? '');
        if ($version !== '' && VersionConstraint::normalize($version) === null) {
            $errors[] = "\"{$version}\" is not a valid version number (use 1.2.3).";
        }

        return [
            'name' => $str($j['name'] ?? ''),
            'slug' => $slug,
            'version' => $version,
            'description' => $str($j['description'] ?? ''),
            'author' => is_array($j['author'] ?? null) ? $str($j['author']['name'] ?? '') : $str($j['author'] ?? ''),
            'author_uri' => is_array($j['author'] ?? null) ? $str($j['author']['url'] ?? '') : $str($j['author_uri'] ?? ''),
            'homepage' => $str($j['homepage'] ?? $j['uri'] ?? ''),
            'license' => $str($j['license'] ?? ''),
            'main' => ltrim($str($j['main'] ?? ''), '/'),
            'cms_min' => $cmsMin,
            'cms_max' => $cmsMax,
            'cms' => $cms,
            'php' => $php,
            'dependencies' => $deps,
            'update_feed' => $str($j['update_feed'] ?? $j['update_uri'] ?? ''),
            'text_domain' => $str($j['text_domain'] ?? ''),
            'errors' => $errors,
            'source' => self::FILE,
        ];
    }

    /** The same shape from an extension file header (older extensions without extension.json). */
    public static function fromHeader(array $h, string $slug): array
    {
        $m = self::normalize([
            'name' => $h['name'] ?? '',
            'version' => $h['version'] ?? '',
            'description' => $h['description'] ?? '',
            'author' => $h['author'] ?? '',
            'author_uri' => $h['author_uri'] ?? '',
            'homepage' => $h['uri'] ?? '',
            'license' => $h['license'] ?? '',
            'requires' => $h['requires'] ?? '',
            'cms' => ($h['requires_cms_max'] ?? '') !== '' ? ['min' => $h['requires'] ?? '', 'max' => $h['requires_cms_max']] : null,
            'requires_php' => $h['requires_php'] ?? '',
            'requires_extensions' => array_values(array_filter(array_map('trim', is_array($h['requires_extensions'] ?? null) ? $h['requires_extensions'] : explode(',', (string) ($h['requires_extensions'] ?? ''))))),
            'update_uri' => $h['update_uri'] ?? '',
            'text_domain' => $h['text_domain'] ?? '',
        ], $slug);
        $m['source'] = 'header';

        return $m;
    }

    /** "entry-fields:^1.5", "entry-fields (^1.5)", "entry-fields ^1.5" or "entry-fields" → [slug, constraint]. */
    public static function splitDependency(string $spec): array
    {
        $spec = trim($spec);
        if (preg_match('/^([A-Za-z0-9_-]+)\s*(?::|\(|\s)\s*([^)]*)\)?$/', $spec, $m)) {
            return [strtolower($m[1]), trim($m[2]) ?: '*'];
        }

        return [strtolower($spec), '*'];
    }

    /** min "2.2.0" + max "3.x" → ">=2.2.0 <4.0.0". Max is inclusive. */
    public static function cmsConstraint(string $min, string $max): string
    {
        $parts = [];
        if ($min !== '') {
            $parts[] = '>='.$min;
        }
        if ($max !== '') {
            if (preg_match('/^(\d+)(?:\.(\d+|x|\*))?(?:\.(\d+|x|\*))?$/i', $max, $m)) {
                $nums = [];
                foreach ([1, 2, 3] as $i) {
                    if (! isset($m[$i]) || ! ctype_digit($m[$i])) {
                        break;
                    }
                    $nums[] = (int) $m[$i];
                }
                if (count($nums) === 3) {
                    $parts[] = '<='.implode('.', $nums);
                } else {
                    $nums[count($nums) - 1]++;
                    $parts[] = '<'.implode('.', array_pad($nums, 3, 0));
                }
            } else {
                $parts[] = '<='.$max;
            }
        }

        return implode(' ', $parts);
    }

    /** "2.2.0 – 3.x" style text for screens. */
    public static function cmsRange(array $m): string
    {
        if (($m['cms_min'] ?? '') !== '' && ($m['cms_max'] ?? '') !== '') {
            return $m['cms_min'].' – '.$m['cms_max'];
        }
        if (($m['cms_min'] ?? '') !== '') {
            return $m['cms_min'].' or newer';
        }
        if (($m['cms_max'] ?? '') !== '') {
            return 'up to '.$m['cms_max'];
        }

        return (string) ($m['cms'] ?? '');
    }

    /** What `php tools/release.php manifest` writes for a folder that has only a header. */
    public static function toJson(array $m): string
    {
        $out = array_filter([
            'name' => $m['name'],
            'slug' => $m['slug'],
            'version' => $m['version'],
            'description' => $m['description'],
            'author' => $m['author'],
            'homepage' => $m['homepage'],
            'license' => $m['license'],
            'main' => $m['main'] ?? '',
            'cms' => array_filter(['min' => $m['cms_min'], 'max' => $m['cms_max']]) ?: null,
            'php' => $m['php'],
            'dependencies' => $m['dependencies'] ?: null,
            'update_feed' => $m['update_feed'],
            'text_domain' => $m['text_domain'],
        ], fn ($v) => $v !== '' && $v !== null);

        return json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }
}
