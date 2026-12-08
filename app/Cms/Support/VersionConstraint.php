<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Support;

/**
 * Version constraints for extension and template manifests — the npm/Composer subset people expect:
 *
 *   2.2.0      exactly 2.2.0 (missing parts are zero: "2.2" = 2.2.0)
 *   ^1.5       >=1.5.0 <2.0.0      (^0.3 → >=0.3.0 <0.4.0)
 *   ~2.1       >=2.1.0 <2.2.0      (~2 → >=2.0.0 <3.0.0)
 *   3.x  3.*   >=3.0.0 <4.0.0      (2.1.x → >=2.1.0 <2.2.0; "*" or "" = anything)
 *   >=2.2 <3   both must hold (space or comma = AND)
 *   ^1 || ^2   either (OR)
 *   >, >=, <, <=, =, !=
 *
 * Pre-release suffixes (2.3.0-beta.1) compare lower than the release, as in version_compare().
 */
final class VersionConstraint
{
    public static function satisfies(string $version, string $constraint): bool
    {
        $version = self::normalize($version);
        if ($version === null) {
            return false;
        }
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') {
            return true;
        }
        foreach (preg_split('/\s*\|\|\s*/', $constraint) as $alternative) {
            $ok = true;
            foreach (self::terms($alternative) as $term) {
                if (! self::term($version, $term)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                return true;
            }
        }

        return false;
    }

    /** Is the constraint well formed? */
    public static function valid(string $constraint): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') {
            return true;
        }
        foreach (preg_split('/\s*\|\|\s*/', $constraint) as $alternative) {
            $terms = self::terms($alternative);
            if (! $terms) {
                return false;
            }
            foreach ($terms as $term) {
                if (! preg_match('/^(\^|~|>=|<=|>|<|=|!=)?v?(\d+|x|\*)(\.(\d+|x|\*))?(\.(\d+|x|\*))?(-[0-9A-Za-z.-]+)?$/', $term)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** "2.2" → "2.2.0", "v3" → "3.0.0"; null when it isn't a version. */
    public static function normalize(string $version): ?string
    {
        $version = ltrim(trim($version), 'vV');
        if (! preg_match('/^(\d+)(?:\.(\d+))?(?:\.(\d+))?(-[0-9A-Za-z.-]+)?(?:\+.*)?$/', $version, $m)) {
            return null;
        }

        return ((int) $m[1]).'.'.((int) ($m[2] ?? 0)).'.'.((int) ($m[3] ?? 0)).($m[4] ?? '');
    }

    /** A readable version of the constraint for messages: "^1.5" → "1.5 or newer (below 2.0)". */
    public static function describe(string $constraint): string
    {
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') {
            return 'any version';
        }
        if (preg_match('/^\^?(\d+(?:\.\d+){0,2})$/', $constraint, $m) && str_starts_with($constraint, '^')) {
            [$min, $max] = self::caret($m[1]);

            return self::short($min).' or newer (below '.self::short($max).')';
        }
        if (preg_match('/^>=\s*(\S+)$/', $constraint, $m)) {
            return self::short((string) self::normalize($m[1])).' or newer';
        }
        if (preg_match('/^(\d+(?:\.\d+)?)\.[x*]$/i', $constraint, $m)) {
            return $m[1].'.x';
        }

        return $constraint;
    }

    /** @return list<string> */
    private static function terms(string $alternative): array
    {
        $alternative = trim(preg_replace('/(>=|<=|!=|>|<|=)\s+/', '$1', $alternative));
        // "1.0 - 2.0" (hyphen range)
        if (preg_match('/^(\S+)\s+-\s+(\S+)$/', $alternative, $m)) {
            return ['>='.$m[1], '<='.$m[2]];
        }

        return array_values(array_filter(preg_split('/[\s,]+/', $alternative), fn ($t) => $t !== ''));
    }

    private static function term(string $version, string $term): bool
    {
        if (! preg_match('/^(\^|~|>=|<=|>|<|=|!=)?v?(.+)$/', $term, $m)) {
            return false;
        }
        $op = $m[1] ?: '=';
        $target = $m[2];

        // Wildcards: 3.x, 2.1.*, *
        if (preg_match('/^(\d+|x|\*)(?:\.(\d+|x|\*))?(?:\.(\d+|x|\*))?$/i', $target, $w) && preg_match('/[x*]/i', $target)) {
            $parts = [$w[1], $w[2] ?? 'x', $w[3] ?? 'x'];
            $fixed = [];
            foreach ($parts as $p) {
                if (! ctype_digit((string) $p)) {
                    break;
                }
                $fixed[] = (int) $p;
            }
            if (! $fixed) {
                return true;
            }
            $min = implode('.', array_pad($fixed, 3, 0));
            $upper = $fixed;
            $upper[count($upper) - 1]++;
            $max = implode('.', array_pad($upper, 3, 0));

            return match ($op) {
                '=' => self::cmp($version, $min) >= 0 && self::cmp($version, $max) < 0,
                '!=' => ! (self::cmp($version, $min) >= 0 && self::cmp($version, $max) < 0),
                '>=' => self::cmp($version, $min) >= 0,
                '>' => self::cmp($version, $max) >= 0,
                '<' => self::cmp($version, $min) < 0,
                '<=' => self::cmp($version, $max) < 0,
                default => self::cmp($version, $min) >= 0 && self::cmp($version, $max) < 0,
            };
        }

        $given = preg_match('/^\d+(?:\.\d+){0,2}/', $target, $g) ? substr_count($g[0], '.') + 1 : 3;
        $target = self::normalize($target);
        if ($target === null) {
            return false;
        }

        switch ($op) {
            case '^':
                [$min, $max] = self::caret($target, $given);

                return self::cmp($version, $min) >= 0 && self::cmp($version, $max) < 0;
            case '~':
                [$a, $b] = array_map('intval', explode('.', preg_replace('/-.*/', '', $target)));
                $max = $given <= 1 ? ($a + 1).'.0.0' : $a.'.'.($b + 1).'.0';

                return self::cmp($version, $target) >= 0 && self::cmp($version, $max) < 0;
            case '>=':
                return self::cmp($version, $target) >= 0;
            case '>':
                return self::cmp($version, $target) > 0;
            case '<=':
                return self::cmp($version, $target) <= 0;
            case '<':
                return self::cmp($version, $target) < 0;
            case '!=':
                return self::cmp($version, $target) !== 0;
            default:
                // A bare "2.2" means 2.2.x; a full "2.2.0" means exactly that.
                if ($given < 3) {
                    $parts = array_map('intval', explode('.', preg_replace('/-.*/', '', $target)));
                    $parts[$given - 1]++;
                    for ($i = $given; $i < 3; $i++) {
                        $parts[$i] = 0;
                    }

                    return self::cmp($version, $target) >= 0 && self::cmp($version, implode('.', $parts)) < 0;
                }

                return self::cmp($version, $target) === 0;
        }
    }

    /** @return array{0:string,1:string} */
    private static function caret(string $target, int $given = 3): array
    {
        $min = (string) self::normalize($target);
        [$a, $b, $c] = array_map('intval', explode('.', preg_replace('/-.*/', '', $min)));
        $max = match (true) {
            $a > 0 || $given === 1 => ($a + 1).'.0.0',
            $b > 0 || $given === 2 => '0.'.($b + 1).'.0',
            default => '0.0.'.($c + 1),
        };

        return [$min, $max];
    }

    private static function cmp(string $a, string $b): int
    {
        return version_compare($a, $b);
    }

    private static function short(string $v): string
    {
        if (preg_match('/^(\d+)\.0\.0$/', $v, $m)) {
            return $m[1].'.0';
        }

        return preg_replace('/\.0$/', '', $v);
    }
}
