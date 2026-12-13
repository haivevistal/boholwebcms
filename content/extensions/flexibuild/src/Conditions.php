<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Display conditions — where headers, footers, layouts and popups apply, and whether an
 * element is shown. Add your own with the `flexibuild:conditions:types` modifier and the
 * `flexibuild:condition:{type}` modifier.
 */

namespace FlexiBuild;

final class Conditions
{
    public static function types(): array
    {
        $types = [
            'everywhere' => ['label' => 'Entire site', 'group' => 'General', 'value' => 'none'],
            'front_page' => ['label' => 'Front page', 'group' => 'General', 'value' => 'none'],
            'blog' => ['label' => 'Blog / entries index', 'group' => 'General', 'value' => 'none'],
            'singular' => ['label' => 'All singular (entries & pages)', 'group' => 'Singular', 'value' => 'none'],
            'entry_type' => ['label' => 'Single of type', 'group' => 'Singular', 'value' => 'entry_type'],
            'entry' => ['label' => 'Specific entries / pages (IDs)', 'group' => 'Singular', 'value' => 'entry'],
            'entry_children' => ['label' => 'Children of page (ID)', 'group' => 'Singular', 'value' => 'text'],
            'entry_meta' => ['label' => 'Entry has meta (key=value)', 'group' => 'Singular', 'value' => 'text'],
            'archive' => ['label' => 'Archive of type', 'group' => 'Archives', 'value' => 'entry_type_any'],
            'taxonomy_term' => ['label' => 'Term archive (taxonomy:slug)', 'group' => 'Archives', 'value' => 'text'],
            'search' => ['label' => 'Search results', 'group' => 'Archives', 'value' => 'none'],
            '404' => ['label' => '404 page', 'group' => 'Archives', 'value' => 'none'],
            'logged_in' => ['label' => 'User is logged in', 'group' => 'User', 'value' => 'none'],
            'logged_out' => ['label' => 'User is logged out', 'group' => 'User', 'value' => 'none'],
            'user_role' => ['label' => 'User role', 'group' => 'User', 'value' => 'text'],
            'url_path' => ['label' => 'URL path matches (wildcards *)', 'group' => 'Request', 'value' => 'text'],
            'query_param' => ['label' => 'Query parameter (key or key=value)', 'group' => 'Request', 'value' => 'text'],
            'referrer' => ['label' => 'Referrer contains', 'group' => 'Request', 'value' => 'text'],
            'day_of_week' => ['label' => 'Day of week (1=Mon … 7=Sun, comma list)', 'group' => 'Date & time', 'value' => 'text'],
            'time_range' => ['label' => 'Time of day (09:00-17:00)', 'group' => 'Date & time', 'value' => 'text'],
            'date_range' => ['label' => 'Date range (2026-10-01..2026-10-31)', 'group' => 'Date & time', 'value' => 'text'],
        ];

        return (array) Compat::process('flexibuild:conditions:types', $types);
    }

    /**
     * Template-style conditions: {include: [...], exclude: [...]}.
     *
     * A page is included when it matches ANY "is" rule in Include AND ALL its "is not" rules (an Include
     * list with only "is not" rules means "everywhere except …"). It is then dropped if it matches any
     * Exclude rule. ("is not" rules used to be OR-ed with the rest, so one of them matching almost every
     * page — e.g. "not Search results" — pulled the template onto pages it should skip.)
     */
    public static function templateMatches(array $conditions, array $ctx): bool
    {
        $include = array_values(array_filter((array) ($conditions['include'] ?? []), 'is_array'));
        $exclude = (array) ($conditions['exclude'] ?? []);
        if (! $include) {
            return false;
        }
        $positive = array_filter($include, fn ($r) => ($r['op'] ?? 'is') !== 'not');
        $negative = array_filter($include, fn ($r) => ($r['op'] ?? 'is') === 'not');
        $in = ! $positive;
        foreach ($positive as $rule) {
            if (self::rule($rule, $ctx)) {
                $in = true;
                break;
            }
        }
        if (! $in) {
            return false;
        }
        foreach ($negative as $rule) {
            if (! self::rule($rule, $ctx)) {
                return false;
            }
        }
        foreach ($exclude as $rule) {
            if (self::rule((array) $rule, $ctx)) {
                return false;
            }
        }

        return true;
    }

    /** Element display conditions: {match: all|any, rules: [...]} */
    public static function elementMatches(array $conditions, array $ctx): bool
    {
        $rules = (array) ($conditions['rules'] ?? []);
        if (! $rules) {
            return true;
        }
        $any = ($conditions['match'] ?? 'all') === 'any';
        foreach ($rules as $rule) {
            $ok = self::rule((array) $rule, $ctx);
            if ($any && $ok) {
                return true;
            }
            if (! $any && ! $ok) {
                return false;
            }
        }

        return ! $any;
    }

    /** Score used to pick the most specific template when several match. */
    public static function specificity(array $conditions): int
    {
        $score = 0;
        $weights = ['everywhere' => 1, 'singular' => 5, 'blog' => 8, 'archive' => 8, 'search' => 9, '404' => 9, 'entry_type' => 10, 'taxonomy_term' => 15, 'front_page' => 20, 'entry_children' => 20, 'entry' => 30];
        foreach ((array) ($conditions['include'] ?? []) as $r) {
            if (($r['op'] ?? 'is') === 'not') {
                continue; // "is not" narrows a rule, it doesn't make it more specific
            }
            $score = max($score, $weights[$r['type'] ?? ''] ?? 12);
        }
        $score = max($score, 1);

        return $score;
    }

    public static function rule(array $rule, array $ctx): bool
    {
        $type = (string) ($rule['type'] ?? '');
        $value = trim((string) ($rule['value'] ?? ''));
        $negate = ($rule['op'] ?? 'is') === 'not';
        $result = self::evaluate($type, $value, $ctx, $rule);
        $result = (bool) Compat::process('flexibuild:condition:'.$type, $result, $rule, $ctx);
        $result = (bool) Compat::process('flexibuild:condition', $result, $rule, $ctx);

        return $negate ? ! $result : $result;
    }

    private static function evaluate(string $type, string $value, array $ctx, array $rule): bool
    {
        $entry = $ctx['entry'] ?? null;
        $view = $ctx['view'] ?? 'unknown';
        $list = fn () => array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));

        switch ($type) {
            case 'everywhere':
                return true;
            case 'front_page':
                return ! empty($ctx['is_front']);
            case 'blog':
                return ! empty($ctx['is_blog']);
            case 'singular':
                return $view === 'singular' && $entry;
            case 'entry_type':
                return $view === 'singular' && $entry && ($value === '' || in_array($entry['type'], $list(), true));
            case 'entry':
                return $entry && in_array((string) $entry['id'], $list(), true);
            case 'entry_children':
                return $entry && in_array((string) $entry['parent_id'], $list(), true);
            case 'entry_meta':
                if (! $entry) {
                    return false;
                }
                [$k, $v] = array_pad(explode('=', $value, 2), 2, null);
                $m = Compat::getMeta((int) $entry['id'], trim((string) $k));
                if ($v === null) {
                    return ! empty($m);
                }
                if (is_array($m) || is_object($m)) { // list values (checkboxes, multi-selects): match any item
                    return in_array(trim($v), array_map(fn ($x) => is_scalar($x) ? (string) $x : '', (array) $m), true);
                }

                return (string) $m === trim($v);
            case 'archive':
                // The blog index (entries page) counts as the archive of entries.
                $isArchive = $view === 'archive' || ! empty($ctx['is_blog']);
                $archType = (string) ($ctx['archive']['entry_type'] ?? (! empty($ctx['is_blog']) ? 'entry' : ''));

                return $isArchive && ($value === '' || $archType === $value);
            case 'taxonomy_term':
                if ($view !== 'archive') {
                    return false;
                }
                [$tax, $slug] = array_pad(explode(':', $value, 2), 2, '');

                return ($ctx['archive']['taxonomy'] ?? '') === $tax && ($slug === '' || ($ctx['archive']['term'] ?? '') === $slug);
            case 'search':
                return $view === 'search';
            case '404':
                return $view === '404';
            case 'logged_in':
                return Compat::loggedIn();
            case 'logged_out':
                return ! Compat::loggedIn();
            case 'user_role':
                $u = Compat::user();

                return (bool) array_intersect($list(), $u['roles']) || ($value !== '' && Compat::can($value));
            case 'url_path':
                $path = $ctx['path'] ?? '/';
                foreach ($list() as $pattern) {
                    $re = '#^'.str_replace('\*', '.*', preg_quote('/'.ltrim($pattern, '/'), '#')).'/?$#i';
                    if (preg_match($re, $path)) {
                        return true;
                    }
                }

                return false;
            case 'query_param':
                if (! function_exists('request')) {
                    return false;
                }
                [$k, $v] = array_pad(explode('=', $value, 2), 2, null);
                $q = request()->query(trim((string) $k));

                return $v === null ? $q !== null : (string) $q === trim($v);
            case 'referrer':
                $ref = function_exists('request') ? (string) request()->headers->get('referer', '') : '';

                return $value !== '' && stripos($ref, $value) !== false;
            case 'day_of_week':
                return in_array((string) self::now()->format('N'), $list(), true);
            case 'time_range':
                if (! preg_match('/^(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})$/', $value, $m)) {
                    return false;
                }
                $now = self::now()->format('H:i');
                $a = str_pad($m[1], 5, '0', STR_PAD_LEFT);
                $b = str_pad($m[2], 5, '0', STR_PAD_LEFT);

                return $a <= $b ? ($now >= $a && $now <= $b) : ($now >= $a || $now <= $b);
            case 'date_range':
                [$a, $b] = array_pad(array_map('trim', explode('..', $value, 2)), 2, '');
                $today = self::now()->format('Y-m-d');

                return ($a === '' || $today >= $a) && ($b === '' || $today <= $b);
        }

        return false;
    }

    private static function now(): \DateTimeImmutable
    {
        $tz = Compat::timezone();
        try {
            return new \DateTimeImmutable('now', new \DateTimeZone($tz));
        } catch (\Throwable) {
            return new \DateTimeImmutable('now');
        }
    }

    /** Pick the best published template of a kind for the context. */
    public static function pick(string $kind, array $ctx): ?array
    {
        if (Pro::isProKind($kind) && ! Pro::active()) {
            return null;
        }
        $best = null;
        $bestScore = -1;
        foreach (Cache::published($kind) as $doc) {
            if (! self::templateMatches($doc['conditions'], $ctx)) {
                continue;
            }
            $score = self::specificity($doc['conditions']) * 1000 + (1000 - min(999, (int) $doc['priority']));
            if ($score > $bestScore) {
                $best = $doc;
                $bestScore = $score;
            }
        }

        return Compat::process('flexibuild:pick:'.$kind, $best, $ctx);
    }

    /** All published templates of a kind matching (popups). */
    public static function all(string $kind, array $ctx): array
    {
        if (Pro::isProKind($kind) && ! Pro::active()) {
            return [];
        }
        return array_values(array_filter(Cache::published($kind), fn ($d) => self::templateMatches($d['conditions'], $ctx)));
    }
}
