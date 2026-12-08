<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Content;

/**
 * Line diff of two texts, with the changed words marked inside lines that were edited.
 * HTML is broken into one block per line (paragraphs, headings, list items …) so a change shows where it happened.
 *
 * Rows: ['op' => 'same'|'add'|'del', 'text' => string, 'parts' => list<['op' => 'same'|'add'|'del', 'text']>|null].
 */
final class RevisionDiff
{
    /** Lines beyond which only a summary is given. */
    public const MAX_LINES = 5000;

    /** More changed lines (or words) than this are shown as one removed block and one added block. */
    public const MAX_EDITS = 600;

    /**
     * @param bool $code source code: every line as written (blank ones too), HTML not re-flowed
     * @return list<string>
     */
    public static function lines(string $text, bool $code = false): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if ($code) {
            return $text === '' ? [] : explode("\n", rtrim($text, "\n"));
        }
        if (preg_match('/<[a-z][^>]*>/i', $text)) {
            $text = (string) preg_replace('#(</(?:p|h[1-6]|li|ul|ol|div|section|blockquote|figure|table|tr|pre|header|footer|article|aside|nav)>|<br\s*/?>|<hr\s*/?>)#i', "$1\n", $text);
            $text = (string) preg_replace('#(<(?:ul|ol|table|section|div|blockquote|figure)\b[^>]*>)#i', "$1\n", $text);
        }
        $lines = array_map('rtrim', explode("\n", $text));

        return array_values(array_filter($lines, fn ($l) => trim($l) !== ''));
    }

    /**
     * @return array{rows: list<array>, added: int, removed: int, truncated: bool}
     */
    public static function compare(string $old, string $new, bool $code = false): array
    {
        if ($old === $new) {
            return ['rows' => array_map(fn ($l) => ['op' => 'same', 'text' => $l, 'parts' => null], self::lines($new, $code)), 'added' => 0, 'removed' => 0, 'truncated' => false];
        }
        $a = self::lines($old, $code);
        $b = self::lines($new, $code);
        if (count($a) > self::MAX_LINES || count($b) > self::MAX_LINES) {
            return ['rows' => [], 'added' => count($b), 'removed' => count($a), 'truncated' => true];
        }
        $ops = self::diff($a, $b);

        // Pair runs of removed and added lines, and mark the words that changed.
        $rows = [];
        $added = $removed = 0;
        $n = count($ops);
        for ($i = 0; $i < $n;) {
            if ($ops[$i][0] === 'same') {
                $rows[] = ['op' => 'same', 'text' => $ops[$i][1], 'parts' => null];
                $i++;
                continue;
            }
            $dels = $adds = [];
            while ($i < $n && $ops[$i][0] !== 'same') {
                $ops[$i][0] === 'del' ? $dels[] = $ops[$i][1] : $adds[] = $ops[$i][1];
                $i++;
            }
            $removed += count($dels);
            $added += count($adds);
            $pairs = min(count($dels), count($adds));
            for ($k = 0; $k < $pairs; $k++) {
                [$delParts, $addParts] = self::words($dels[$k], $adds[$k]);
                $rows[] = ['op' => 'del', 'text' => $dels[$k], 'parts' => $delParts];
                $rows[] = ['op' => 'add', 'text' => $adds[$k], 'parts' => $addParts];
            }
            foreach (array_slice($dels, $pairs) as $line) {
                $rows[] = ['op' => 'del', 'text' => $line, 'parts' => null];
            }
            foreach (array_slice($adds, $pairs) as $line) {
                $rows[] = ['op' => 'add', 'text' => $line, 'parts' => null];
            }
        }

        return ['rows' => $rows, 'added' => $added, 'removed' => $removed, 'truncated' => false];
    }

    /** Keep only changed rows plus $context unchanged rows around them; gaps become ['op' => 'skip', 'count' => n]. */
    public static function collapse(array $rows, int $context = 2): array
    {
        $keep = [];
        foreach ($rows as $i => $row) {
            if ($row['op'] !== 'same') {
                for ($j = max(0, $i - $context); $j <= min(count($rows) - 1, $i + $context); $j++) {
                    $keep[$j] = true;
                }
            }
        }
        $out = [];
        $skipped = 0;
        foreach ($rows as $i => $row) {
            if (isset($keep[$i])) {
                if ($skipped) {
                    $out[] = ['op' => 'skip', 'count' => $skipped];
                    $skipped = 0;
                }
                $out[] = $row;
            } else {
                $skipped++;
            }
        }
        if ($skipped && $out) {
            $out[] = ['op' => 'skip', 'count' => $skipped];
        }

        return $out;
    }

    /**
     * Line (or word) diff: the common start and end are trimmed, the middle aligned with Myers' algorithm.
     *
     * @param list<string> $a
     * @param list<string> $b
     * @return list<array{0: 'same'|'add'|'del', 1: string}>
     */
    private static function diff(array $a, array $b): array
    {
        // Trim the common start and end first: most edits touch a small part of a page.
        $start = 0;
        while ($start < count($a) && $start < count($b) && $a[$start] === $b[$start]) {
            $start++;
        }
        $endA = count($a);
        $endB = count($b);
        while ($endA > $start && $endB > $start && $a[$endA - 1] === $b[$endB - 1]) {
            $endA--;
            $endB--;
        }
        $head = array_map(fn ($l) => ['same', $l], array_slice($a, 0, $start));
        $tail = array_map(fn ($l) => ['same', $l], array_slice($a, $endA));
        $x = array_slice($a, $start, $endA - $start);
        $y = array_slice($b, $start, $endB - $start);

        $mid = self::myers($x, $y) ?? array_merge(
            // Rewritten almost entirely: show the changed middle as removed, then added.
            array_map(fn ($l) => ['del', $l], $x),
            array_map(fn ($l) => ['add', $l], $y),
        );

        return array_merge($head, $mid, $tail);
    }

    /**
     * Myers' O(ND) diff: fast and small when few lines changed. Null when more than MAX_EDITS lines differ.
     *
     * @return list<array{0: string, 1: string}>|null
     */
    private static function myers(array $a, array $b): ?array
    {
        $n = count($a);
        $m = count($b);
        $v = [1 => 0];
        $trace = [];
        for ($d = 0, $limit = min($n + $m, self::MAX_EDITS); $d <= $limit; $d++) {
            $trace[] = $v;
            for ($k = -$d; $k <= $d; $k += 2) {
                $x = ($k === -$d || ($k !== $d && ($v[$k - 1] ?? -1) < ($v[$k + 1] ?? -1))) ? ($v[$k + 1] ?? 0) : ($v[$k - 1] ?? 0) + 1;
                $y = $x - $k;
                while ($x < $n && $y < $m && $a[$x] === $b[$y]) {
                    $x++;
                    $y++;
                }
                $v[$k] = $x;
                if ($x >= $n && $y >= $m) {
                    return self::backtrack($trace, $a, $b);
                }
            }
        }

        return null;
    }

    private static function backtrack(array $trace, array $a, array $b): array
    {
        $x = count($a);
        $y = count($b);
        $ops = [];
        for ($d = count($trace) - 1; $d >= 0; $d--) {
            $v = $trace[$d];
            $k = $x - $y;
            $prevK = ($k === -$d || ($k !== $d && ($v[$k - 1] ?? -1) < ($v[$k + 1] ?? -1))) ? $k + 1 : $k - 1;
            $prevX = $v[$prevK] ?? 0;
            $prevY = $prevX - $prevK;
            while ($x > $prevX && $y > $prevY) {
                $ops[] = ['same', $a[--$x]];
                $y--;
            }
            if ($d > 0) {
                if ($x === $prevX) {
                    $ops[] = ['add', $b[--$y]];
                } else {
                    $ops[] = ['del', $a[--$x]];
                }
            }
        }

        return array_reverse($ops);
    }

    /** Word-level parts for a removed line and the added line that replaced it. */
    private static function words(string $old, string $new): array
    {
        $split = fn (string $s) => preg_split('/(\s+|<[^>]+>|[.,;:!?()"“”])/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $a = $split($old);
        $b = $split($new);
        $delParts = $addParts = [];
        foreach (self::diff($a, $b) as [$op, $tok]) {
            if ($op !== 'add') {
                self::push($delParts, $op === 'same' ? 'same' : 'del', $tok);
            }
            if ($op !== 'del') {
                self::push($addParts, $op === 'same' ? 'same' : 'add', $tok);
            }
        }

        return [$delParts, $addParts];
    }

    private static function push(array &$parts, string $op, string $text): void
    {
        $last = count($parts) - 1;
        if ($last >= 0 && $parts[$last]['op'] === $op) {
            $parts[$last]['text'] .= $text;
        } else {
            $parts[] = ['op' => $op, 'text' => $text];
        }
    }
}
