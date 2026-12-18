<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

/** Reads the end of the newest Laravel log. */
final class Logs
{
    private const TAIL = 1024 * 1024;

    public static function file(): ?string
    {
        $files = glob(storage_path('logs/*.log')) ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));

        return $files[0] ?? null;
    }

    /** Where the log ends now. */
    public static function mark(): array
    {
        clearstatcache();
        $f = self::file();

        return [$f, $f ? (int) filesize($f) : 0];
    }

    /** Errors written after mark(). */
    public static function since(array $mark): array
    {
        clearstatcache();
        $f = self::file();
        if (! $f) {
            return [];
        }

        return self::parse(self::read($f, $f === $mark[0] ? $mark[1] : 0), ['level' => 'warning', 'limit' => 5]);
    }

    public static function recent(array $filter): array
    {
        $f = self::file();

        return $f ? self::parse(self::read($f, 0), $filter) : [];
    }

    private static function read(string $file, int $from): string
    {
        $size = (int) filesize($file);
        $from = max($from, $size - self::TAIL);
        $h = @fopen($file, 'rb');
        if (! $h || $size <= $from) {
            return '';
        }
        fseek($h, $from);
        $s = (string) stream_get_contents($h, self::TAIL);
        fclose($h);

        return $s;
    }

    /** Newest first; the same message is listed once with a count. */
    private static function parse(string $text, array $filter): array
    {
        $levels = ['debug' => 0, 'info' => 1, 'notice' => 2, 'warning' => 3, 'error' => 4, 'critical' => 5, 'alert' => 6, 'emergency' => 7];
        $min = $levels[$filter['level'] ?? 'error'] ?? 4;
        $since = isset($filter['minutes']) ? time() - 60 * $filter['minutes'] : 0;
        $parts = preg_split('/^(?=\[\d{4}-\d\d-\d\d[T ]\d\d:\d\d:\d\d[^\]]*\] \S+\.[A-Z]+: )/m', $text) ?: [];
        $out = [];
        foreach (array_reverse($parts) as $p) {
            if (! preg_match('/^\[([^\]]+)\] \S+\.([A-Z]+): (.*)$/s', $p, $m) || ($levels[strtolower($m[2])] ?? 0) < $min) {
                continue;
            }
            if ($since && strtotime($m[1].' '.config('app.timezone')) < $since) {
                break;
            }
            if (($filter['search'] ?? '') !== '' && stripos($p, $filter['search']) === false) {
                continue;
            }
            [$message, $rest] = array_pad(preg_split('/ \{"|\n/', $m[3], 2), 2, '');
            $message = mb_substr(Redact::text($message), 0, 1200);
            $key = preg_replace('/\d+/', '#', $message);
            if (isset($out[$key])) {
                $out[$key]['times']++;
                continue;
            }
            if (count($out) >= ($filter['limit'] ?? 10)) {
                break;
            }
            // Where it was thrown, then the steps that lead through content/ (extensions and templates) or app/.
            $at = preg_match('/ at ((?:\/|[A-Z]:)[^\s)]+?):(\d+)\)/', $m[3], $a) ? Redact::path($a[1]).':'.$a[2] : '';
            preg_match_all('/^#\d+ (.+?)\((\d+)\): (.+)$/m', $m[3], $steps, PREG_SET_ORDER);
            $trace = [];
            foreach ($steps as $s) {
                $file = Redact::path($s[1]);
                if (preg_match('#^(content|app)/#', $file) && count($trace) < 12) {
                    $trace[] = $file.':'.$s[2].' '.mb_substr(Redact::text(preg_replace('/\(.*$/s', '()', $s[3])), 0, 140);
                }
            }
            $out[$key] = array_filter(['time' => $m[1], 'level' => strtolower($m[2]), 'message' => $message, 'at' => $at, 'trace' => $trace, 'times' => 1]);
        }

        return array_values($out);
    }
}
