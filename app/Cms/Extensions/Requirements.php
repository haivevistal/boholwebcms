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
 * Checks a package's manifest against this site: CMS version range, PHP, and the extensions it depends on.
 * Used before installing, activating and updating, and to stop deactivating an extension others need.
 *
 * A problem: ['code' => cms|php|missing|version|inactive|manifest, 'message' => …, 'slug' => dependency, 'constraint' => …,
 *             'installed' => version, 'blocking' => bool]
 * `inactive` is not blocking for install (the dependency is there), but it is for activation.
 */
final class Requirements
{
    /**
     * @param array $m manifest (Manifest::normalize shape)
     * @param array<string, array{slug:string, name:string, version:string, active:bool}> $installed extensions by slug
     * @param 'install'|'activate'|'update' $for
     * @return list<array>
     */
    public static function check(array $m, array $installed, string $cmsVersion, string $phpVersion = PHP_VERSION, string $for = 'activate'): array
    {
        $name = $m['name'] !== '' ? $m['name'] : $m['slug'];
        $cmsName = function_exists('config') ? (string) (config('cms.name') ?: 'BoholwebCMS') : 'BoholwebCMS';
        $problems = [];

        foreach ($m['errors'] ?? [] as $error) {
            $problems[] = ['code' => 'manifest', 'message' => "{$name}: {$error}", 'blocking' => true];
        }
        if (($m['cms'] ?? '') !== '' && ! VersionConstraint::satisfies($cmsVersion, $m['cms'])) {
            $range = Manifest::cmsRange($m) ?: $m['cms'];
            $problems[] = ['code' => 'cms', 'blocking' => true, 'constraint' => $m['cms'],
                'message' => "{$name} works with {$cmsName} {$range}; this site runs {$cmsVersion}."];
        }
        if (($m['php'] ?? '') !== '' && ! VersionConstraint::satisfies($phpVersion, $m['php'])) {
            $problems[] = ['code' => 'php', 'blocking' => true, 'constraint' => $m['php'],
                'message' => "{$name} needs PHP ".VersionConstraint::describe($m['php'])."; this server has {$phpVersion}."];
        }
        foreach ($m['dependencies'] ?? [] as $slug => $constraint) {
            $dep = $installed[$slug] ?? null;
            $wanted = $constraint === '*' ? '' : ' '.VersionConstraint::describe($constraint);
            if (! $dep) {
                $problems[] = ['code' => 'missing', 'slug' => $slug, 'constraint' => $constraint, 'blocking' => true,
                    'message' => "{$name} requires the extension \"{$slug}\"{$wanted}, which is not installed."];
            } elseif ($dep['version'] !== '' && ! VersionConstraint::satisfies($dep['version'], $constraint)) {
                $problems[] = ['code' => 'version', 'slug' => $slug, 'constraint' => $constraint, 'installed' => $dep['version'], 'blocking' => true,
                    'message' => "{$name} requires {$dep['name']}{$wanted}; version {$dep['version']} is installed."];
            } elseif (! $dep['active'] && $for === 'activate') {
                $problems[] = ['code' => 'inactive', 'slug' => $slug, 'blocking' => true,
                    'message' => "{$name} requires {$dep['name']}. Activate {$dep['name']} first."];
            }
        }

        return $problems;
    }

    /** Only the problems that stop the action. */
    public static function blocking(array $problems): array
    {
        return array_values(array_filter($problems, fn ($p) => $p['blocking'] ?? true));
    }

    public static function messages(array $problems): array
    {
        return array_values(array_unique(array_column($problems, 'message')));
    }

    /**
     * Active extensions that would break if `$slug` were deactivated, deleted or changed to `$newVersion`.
     *
     * @param array<string, array> $all extensions by slug, each with 'manifest', 'name', 'active'
     * @return list<array{slug:string, name:string, constraint:string}>
     */
    public static function dependents(string $slug, array $all, ?string $newVersion = null): array
    {
        $out = [];
        foreach ($all as $other) {
            if (($other['slug'] ?? '') === $slug || empty($other['active'])) {
                continue;
            }
            $constraint = $other['manifest']['dependencies'][$slug] ?? null;
            if ($constraint === null) {
                continue;
            }
            if ($newVersion !== null && VersionConstraint::satisfies($newVersion, $constraint)) {
                continue;
            }
            $out[] = ['slug' => $other['slug'], 'name' => $other['name'], 'constraint' => $constraint];
        }

        return $out;
    }
}
