<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * A small Markdown → HTML converter for the Documentation screen (the docs ship with the extension,
 * so only trusted text goes through it). Headings (with ids), paragraphs, lists, tables, fenced code,
 * blockquotes, rules, and inline code / bold / italic / links.
 */

namespace FlexiBuild;

final class Markdown
{
    /** @var array<int, array{level:int, id:string, text:string}> */
    public array $toc = [];

    private array $ids = [];

    public function render(string $md): string
    {
        $lines = preg_split('/\R/', str_replace("\t", '    ', $md)) ?: [];
        $out = '';
        $i = 0;
        $n = count($lines);
        while ($i < $n) {
            $line = $lines[$i];
            if (trim($line) === '') {
                $i++;
                continue;
            }
            // fenced code
            if (preg_match('/^```\s*([\w-]*)/', $line, $m)) {
                $code = [];
                $i++;
                while ($i < $n && ! preg_match('/^```/', $lines[$i])) {
                    $code[] = $lines[$i++];
                }
                $i++;
                $out .= '<pre class="flx-doc-code"'.($m[1] ? ' data-lang="'.self::e($m[1]).'"' : '').'><code>'.self::e(implode("\n", $code)).'</code></pre>';
                continue;
            }
            // heading
            if (preg_match('/^(#{1,4})\s+(.+?)\s*#*$/', $line, $m)) {
                $level = strlen($m[1]);
                $text = $m[2];
                $id = $this->id($text);
                if ($level >= 2 && $level <= 3) {
                    $this->toc[] = ['level' => $level, 'id' => $id, 'text' => strip_tags($this->inline($text))];
                }
                $out .= '<h'.$level.' id="'.$id.'">'.$this->inline($text).'</h'.$level.'>';
                $i++;
                continue;
            }
            // rule
            if (preg_match('/^\s*(-{3,}|\*{3,})\s*$/', $line)) {
                $out .= '<hr>';
                $i++;
                continue;
            }
            // table
            if (str_starts_with(trim($line), '|') && $i + 1 < $n && preg_match('/^\s*\|?\s*:?-{2,}/', $lines[$i + 1])) {
                $head = self::cells($line);
                $i += 2;
                $rows = [];
                while ($i < $n && str_starts_with(trim($lines[$i]), '|')) {
                    $rows[] = self::cells($lines[$i++]);
                }
                $out .= '<div class="flx-doc-table"><table><thead><tr>';
                foreach ($head as $c) {
                    $out .= '<th>'.$this->inline($c).'</th>';
                }
                $out .= '</tr></thead><tbody>';
                foreach ($rows as $r) {
                    $out .= '<tr>';
                    foreach ($r as $c) {
                        $out .= '<td>'.$this->inline($c).'</td>';
                    }
                    $out .= '</tr>';
                }
                $out .= '</tbody></table></div>';
                continue;
            }
            // blockquote
            if (str_starts_with($line, '>')) {
                $q = [];
                while ($i < $n && str_starts_with($lines[$i], '>')) {
                    $q[] = ltrim(substr($lines[$i++], 1));
                }
                $out .= '<blockquote>'.$this->render(implode("\n", $q)).'</blockquote>';
                continue;
            }
            // lists
            if (preg_match('/^(\s*)([-*]|\d+\.)\s+/', $line, $m)) {
                $ordered = ctype_digit(rtrim($m[2], '.'));
                $items = [];
                while ($i < $n && trim($lines[$i]) !== '') {
                    if (preg_match('/^\s*([-*]|\d+\.)\s+(.*)$/', $lines[$i], $mm)) {
                        $items[] = $mm[2];
                    } elseif ($items) {
                        $items[count($items) - 1] .= ' '.trim($lines[$i]); // continuation line
                    }
                    $i++;
                }
                $tag = $ordered ? 'ol' : 'ul';
                $out .= '<'.$tag.'>';
                foreach ($items as $it) {
                    $out .= '<li>'.$this->inline($it).'</li>';
                }
                $out .= '</'.$tag.'>';
                continue;
            }
            // paragraph
            $p = [];
            while ($i < $n && trim($lines[$i]) !== '' && ! preg_match('/^(#{1,4}\s|```|>|\s*([-*]|\d+\.)\s|\s*\|)/', $lines[$i])) {
                $p[] = trim($lines[$i++]);
            }
            if (! $p) { // a line no rule above took (e.g. a lone "|")
                $p[] = trim($lines[$i++]);
            }
            $out .= '<p>'.$this->inline(implode(' ', $p)).'</p>';
        }

        return $out;
    }

    private static function cells(string $row): array
    {
        $row = trim($row);
        $row = preg_replace('/^\||\|$/', '', $row) ?? $row;
        $cells = preg_split('/(?<!\\\\)\|/', $row) ?: [];

        return array_map(fn ($c) => str_replace('\|', '|', trim($c)), $cells);
    }

    private function inline(string $t): string
    {
        $codes = [];
        $t = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$codes) {
            $codes[] = '<code>'.self::e($m[1]).'</code>';

            return "\x01".(count($codes) - 1)."\x01";
        }, $t) ?? $t;
        $t = self::e($t);
        $t = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $t) ?? $t;
        $t = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/', '<em>$1</em>', $t) ?? $t;
        $t = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
            $url = html_entity_decode($m[2]);
            if (! preg_match('~^(https?://|/|#|mailto:)~i', $url)) {
                return $m[1];
            }
            $ext = preg_match('~^https?://~i', $url) ? ' target="_blank" rel="noopener"' : '';

            return '<a href="'.self::e($url).'"'.$ext.'>'.$m[1].'</a>';
        }, $t) ?? $t;

        return preg_replace_callback("/\x01(\d+)\x01/", fn ($m) => $codes[(int) $m[1]] ?? '', $t) ?? $t;
    }

    private function id(string $text): string
    {
        $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(strip_tags($text))) ?? '', '-') ?: 'section';
        $id = $base;
        $k = 2;
        while (isset($this->ids[$id])) {
            $id = $base.'-'.$k++;
        }
        $this->ids[$id] = true;

        return $id;
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
