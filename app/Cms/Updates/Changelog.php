<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Updates;

/**
 * Reads CHANGELOG.md into release sections for the About screen.
 *
 *   ## 2.1.0 — 2026-10-06
 *
 *   **Lead paragraph.** More text.
 *
 *   - New: **Feature title.** What it does.
 *   - Fixed: Something that was broken.
 *   - Security: A hardening fix.
 *
 * Each "- Kind: text" line becomes an item with a kind (new, improved,
 * changed, fixed, security, removed, developers or other). A bold opening phrase is
 * used as the item's title on the What's New tab.
 */
class Changelog
{
    public const KINDS = ['new', 'improved', 'changed', 'fixed', 'security', 'removed', 'deprecated', 'developers'];

    /** @var array<int, array>|null */
    protected ?array $sections = null;

    public function __construct(protected string $markdown) {}

    public static function fromFile(string $file): static
    {
        return new static(is_file($file) ? (string) file_get_contents($file) : '');
    }

    /** A changelog from already-parsed sections (e.g. after the admin:about:releases modifier). */
    public static function fromSections(array $sections): static
    {
        $changelog = new static('');
        usort($sections, fn ($a, $b) => version_compare($b['version'], $a['version']));
        $changelog->sections = $sections;

        return $changelog;
    }

    /**
     * Every release, newest first.
     *
     * @return array<int, array{version:string,date:?string,line:string,patch:bool,intro:string,items:array<int,array{kind:string,title:?string,html:string,text:string}>}>
     */
    public function sections(): array
    {
        if ($this->sections !== null) {
            return $this->sections;
        }

        $text = str_replace(["\r\n", "\r"], "\n", $this->markdown);
        preg_match_all('/^##\s+\[?v?(\d+\.\d+(?:\.\d+)?(?:-[0-9A-Za-z.]+)?)\]?([^\n]*)\n(.*?)(?=^##\s|\z)/ms', $text, $matches, PREG_SET_ORDER);

        $sections = [];
        foreach ($matches as [, $version, $rest, $body]) {
            $date = preg_match('/(\d{4}-\d{2}-\d{2})/', $rest, $d) ? $d[1] : null;
            [$intro, $items] = $this->parseBody($body);
            $sections[] = [
                'version' => $version,
                'date' => $date,
                'line' => static::line($version),
                'patch' => static::isPatch($version),
                'intro' => $intro,
                'items' => $items,
            ];
        }
        usort($sections, fn ($a, $b) => version_compare($b['version'], $a['version']));

        return $this->sections = $sections;
    }

    public function section(string $version): ?array
    {
        foreach ($this->sections() as $section) {
            if ($section['version'] === $version || static::normalize($section['version']) === static::normalize($version)) {
                return $section;
            }
        }

        return null;
    }

    /**
     * The "x.y.0" release of a line (or the oldest one found), which holds
     * the features of that line.
     */
    public function lineRelease(string $line): ?array
    {
        $inLine = array_values(array_filter($this->sections(), fn ($s) => $s['line'] === $line));

        return $inLine ? end($inLine) : null;
    }

    /**
     * Maintenance and security releases of a line up to $upTo, newest first.
     *
     * @return array<int, array>
     */
    public function patchReleases(string $line, string $upTo): array
    {
        return array_values(array_filter(
            $this->sections(),
            fn ($s) => $s['line'] === $line && $s['patch'] && version_compare($s['version'], $upTo, '<='),
        ));
    }

    /**
     * Releases after $from up to and including $to, newest first — what a
     * site that skipped versions has received.
     *
     * @return array<int, array>
     */
    public function between(string $from, string $to): array
    {
        return array_values(array_filter(
            $this->sections(),
            fn ($s) => version_compare($s['version'], $from, '>') && version_compare($s['version'], $to, '<='),
        ));
    }

    /**
     * Counts per kind, e.g. ['security' => 1, 'fixed' => 3].
     *
     * @return array<string, int>
     */
    public static function counts(array $section): array
    {
        $counts = [];
        foreach ($section['items'] as $item) {
            $counts[$item['kind']] = ($counts[$item['kind']] ?? 0) + 1;
        }

        return $counts;
    }

    /** "2.0.3" → "2.0" */
    public static function line(string $version): string
    {
        $parts = explode('.', preg_replace('/-.*$/', '', $version));

        return ($parts[0] ?? '0').'.'.($parts[1] ?? '0');
    }

    public static function isPatch(string $version): bool
    {
        $parts = explode('.', preg_replace('/-.*$/', '', $version));

        return (int) ($parts[2] ?? 0) > 0;
    }

    /** "2.1" → "2.1.0" for comparisons. */
    public static function normalize(string $version): string
    {
        return substr_count($version, '.') === 1 ? $version.'.0' : $version;
    }

    /* ------------------------------------------------------------ parsing */

    /** @return array{0:string,1:array} */
    protected function parseBody(string $body): array
    {
        $intro = [];
        $items = [];
        $current = null;

        foreach (explode("\n", $body) as $raw) {
            $line = rtrim($raw);
            if (preg_match('/^\s*[-*]\s+(.*)$/', $line, $m)) {
                if ($current !== null) {
                    $items[] = $current;
                }
                $current = $m[1];

                continue;
            }
            if ($current !== null && $line !== '' && preg_match('/^\s{2,}\S/', $line)) {
                $current .= ' '.trim($line); // continuation of a list item

                continue;
            }
            if ($current !== null) {
                $items[] = $current;
                $current = null;
            }
            $intro[] = $line;
        }
        if ($current !== null) {
            $items[] = $current;
        }

        $paragraphs = array_filter(array_map('trim', preg_split('/\n\s*\n/', trim(implode("\n", $intro)))));
        $introHtml = implode('', array_map(fn ($p) => '<p>'.static::inline(preg_replace('/\s*\n\s*/', ' ', $p)).'</p>', $paragraphs));

        return [$introHtml, array_map(fn ($item) => $this->parseItem($item), $items)];
    }

    protected function parseItem(string $text): array
    {
        $kind = 'other';
        if (preg_match('/^(\w[\w ]*?):\s+(.*)$/s', $text, $m) && in_array($k = strtolower(trim($m[1])), array_merge(static::KINDS, ['improvement', 'fix', 'added', 'feature', 'removal', 'new for developers', 'developer', 'for developers']), true)) {
            $kind = ['improvement' => 'improved', 'fix' => 'fixed', 'added' => 'new', 'feature' => 'new', 'removal' => 'removed', 'new for developers' => 'developers', 'developer' => 'developers', 'for developers' => 'developers'][$k] ?? $k;
            $text = $m[2];
            if (preg_match('/^\p{Ll}/u', $text)) {
                $text = mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
            }
        }

        $title = null;
        $body = $text;
        if (preg_match('/^\*\*(.+?)\*\*\s*(.*)$/s', $text, $m)) {
            $title = rtrim(trim($m[1]), '.:');
            $title = mb_strtoupper(mb_substr($title, 0, 1)).mb_substr($title, 1);
            $body = $m[2];
        }

        return [
            'kind' => $kind,
            'title' => $title !== null ? static::inline($title) : null,
            'html' => static::inline($body),
            'text' => trim(strip_tags(static::inline($text))),
        ];
    }

    /**
     * The small Markdown subset used in the changelog, as safe HTML:
     * **bold**, *italic*, `code` and [links](https://…).
     */
    public static function inline(string $text): string
    {
        $codes = [];
        $text = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$codes) {
            $codes[] = '<code>'.htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8').'</code>';

            return "\x01".(count($codes) - 1)."\x01";
        }, $text);

        $html = htmlspecialchars($text, ENT_QUOTES, 'UTF-8', false);
        $html = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html);
        $html = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/s', '<em>$1</em>', $html);
        $html = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s)]+|\/[^\s)]*)\)/', function ($m) {
            $external = str_starts_with($m[2], 'http');

            return '<a href="'.$m[2].'"'.($external ? ' target="_blank" rel="noopener noreferrer"' : '').'>'.$m[1].'</a>';
        }, $html);

        return preg_replace_callback("/\x01(\d+)\x01/", fn ($m) => $codes[(int) $m[1]], $html);
    }
}
