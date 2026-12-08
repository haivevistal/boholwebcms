<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Shortcodes;

/**
 * Shortcode parser (original implementation — a small hand-written scanner,
 * no third-party code):
 *
 *   [tag]   [tag /]   [tag a="1" b='2' c=3 flag]   [tag]content[/tag]   [[tag]] (escaped)
 *
 *   Shortcode::add('button', function (array $atts, ?string $content, string $tag) {
 *       $atts = Shortcode::attributes(['url' => '#', 'color' => 'blue'], $atts, $tag);
 *       return '<a class="btn btn-'.e($atts['color']).'" href="'.e($atts['url']).'">'.Shortcode::render($content ?? '').'</a>';
 *   });
 *
 * Enclosing shortcodes end at the first matching [/tag]; nest *different*
 * shortcodes freely and call Shortcode::render($content) to process inner ones.
 */
class ShortcodeManager
{
    /** Characters that may not appear in a tag name. */
    protected const NAME_STOP = " \t\r\n\0\x0B[]/<>&=\"'";

    /** @var array<string, callable> */
    protected array $tags = [];

    /** @var callable|null  (hook, value, ...args) => value — wired to Hook::process */
    protected $filter;

    public function __construct(?callable $filter = null)
    {
        $this->filter = $filter;
    }

    public function add(string $tag, callable $callback): void
    {
        $tag = trim($tag);
        if ($tag === '' || strpbrk($tag, self::NAME_STOP) !== false || preg_match('/[\x00-\x1F]/', $tag)) {
            throw new \InvalidArgumentException("Invalid shortcode name: [{$tag}]");
        }
        $this->tags[$tag] = $callback;
    }

    public function remove(string $tag): void
    {
        unset($this->tags[$tag]);
    }

    public function removeAll(): void
    {
        $this->tags = [];
    }

    public function exists(string $tag): bool
    {
        return isset($this->tags[$tag]);
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return array_keys($this->tags);
    }

    /**
     * Whether the content contains the given (or any registered) shortcode.
     */
    public function has(string $content, ?string $tag = null): bool
    {
        if (! str_contains($content, '[')) {
            return false;
        }

        $only = $tag !== null ? [$tag] : $this->tags();
        $found = false;
        $this->scan($content, function () use (&$found) {
            $found = true;

            return '';
        }, $only, stopAfterFirst: true);

        return $found;
    }

    public function process(string $content, bool $ignoreHtml = false): string
    {
        if (! str_contains($content, '[') || empty($this->tags)) {
            return $content;
        }

        $content = $this->unwrapParagraphs($content);

        // Shortcodes written inside <code>, <pre>, <kbd> or <samp> are examples to show, not to run (2.17.3).
        // [[tag]] also shows "[tag]" anywhere. Change the list with the shortcodes:literal_tags modifier.
        $literal = array_values(array_filter(array_map(fn ($t) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $t)),
            (array) ($this->filter ? ($this->filter)('shortcodes:literal_tags', ['code', 'pre', 'kbd', 'samp']) : ['code', 'pre', 'kbd', 'samp']))));
        if ($literal && preg_match('/<(?:'.implode('|', $literal).')[\s>]/i', $content)) {
            $content = preg_replace_callback('#<('.implode('|', $literal).')(\s[^>]*)?>.*?</\1>#is',
                fn ($m) => str_replace(['[', ']'], ['&#91;', '&#93;'], $m[0]), $content) ?? $content;
            if (! str_contains($content, '[')) {
                return $content;
            }
        }

        if ($ignoreHtml) {
            // Don't run shortcodes that appear inside HTML tags/attributes.
            $content = preg_replace_callback('/<[^>]*>/', fn ($m) => str_replace(['[', ']'], ['&#91;', '&#93;'], $m[0]), $content) ?? $content;
        }

        return $this->scan($content, fn (array $sc) => $this->run($sc), $this->tags());
    }

    /**
     * Remove all registered shortcodes (and their enclosed content), e.g. for excerpts.
     */
    public function strip(string $content): string
    {
        if (! str_contains($content, '[') || empty($this->tags)) {
            return $content;
        }

        return $this->scan($content, fn () => '', $this->tags());
    }

    /**
     * Combine user attributes with known defaults (like Shortcode::attributes()).
     */
    public function atts(array $defaults, array|string|null $atts, string $shortcode = ''): array
    {
        $atts = (array) $atts;
        $out = [];
        foreach ($defaults as $name => $default) {
            $out[$name] = array_key_exists($name, $atts) ? $atts[$name] : $default;
        }

        if ($shortcode !== '' && $this->filter) {
            $out = ($this->filter)("shortcode_atts_{$shortcode}", $out, $defaults, $atts, $shortcode);
        }

        return $out;
    }

    /**
     * Parse an attribute string:  a="1" b='two' c=3 flag "quoted"
     * Named attributes are lower-cased keys; bare words become numeric keys.
     */
    public function parseAtts(string $text): array
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\u{00A0}", "\u{200B}"], ' ', $text);
        // Rich text editors sometimes turn quotes into "smart" quotes.
        $text = str_replace(['“', '”', '„', '″'], '"', $text);
        $text = str_replace(['‘', '’', '′'], "'", $text);

        $atts = [];
        $len = strlen($text);
        $i = 0;

        while ($i < $len) {
            // Skip whitespace.
            while ($i < $len && ctype_space($text[$i])) {
                $i++;
            }
            if ($i >= $len) {
                break;
            }

            // Quoted positional value: "x" or 'x'
            if ($text[$i] === '"' || $text[$i] === "'") {
                [$value, $i] = $this->readQuoted($text, $i);
                $atts[] = $value;

                continue;
            }

            // A word (attribute name or bare positional value)
            $start = $i;
            while ($i < $len && ! ctype_space($text[$i]) && $text[$i] !== '=') {
                $i++;
            }
            $word = substr($text, $start, $i - $start);

            // Look ahead for "=" (allowing spaces around it).
            $j = $i;
            while ($j < $len && ctype_space($text[$j])) {
                $j++;
            }

            if ($j < $len && $text[$j] === '=' && preg_match('/^[\w-]+$/', $word)) {
                $j++;
                while ($j < $len && ctype_space($text[$j])) {
                    $j++;
                }
                if ($j < $len && ($text[$j] === '"' || $text[$j] === "'")) {
                    [$value, $i] = $this->readQuoted($text, $j);
                } else {
                    $vs = $j;
                    while ($j < $len && ! ctype_space($text[$j])) {
                        $j++;
                    }
                    $value = substr($text, $vs, $j - $vs);
                    $i = $j;
                }
                $atts[strtolower($word)] = $value;

                continue;
            }

            if ($word !== '') {
                $atts[] = $word;
            } else {
                $i++; // stray "="
            }
        }

        // Drop values containing unbalanced HTML tags.
        foreach ($atts as $key => $value) {
            if (is_string($value) && str_contains($value, '<') && substr_count($value, '<') !== substr_count($value, '>')) {
                $atts[$key] = '';
            }
        }

        return $atts;
    }

    /* ------------------------------------------------------------------ */

    /**
     * Walk the content and hand every registered shortcode to $replace.
     *
     * @param  callable(array{tag:string, atts_text:string, content:?string, raw:string}): string  $replace
     * @param  array<int, string>  $only  tag names to consider
     */
    protected function scan(string $content, callable $replace, array $only, bool $stopAfterFirst = false): string
    {
        $known = array_flip($only);
        $out = '';
        $len = strlen($content);
        $pos = 0;

        while ($pos < $len) {
            $open = strpos($content, '[', $pos);
            if ($open === false) {
                $out .= substr($content, $pos);
                break;
            }
            $out .= substr($content, $pos, $open - $pos);

            $escaped = isset($content[$open + 1]) && $content[$open + 1] === '[';
            $start = $escaped ? $open + 1 : $open;
            $parsed = $this->parseAt($content, $start, $known);

            if ($parsed === null) {
                // Not a shortcode we handle — keep the bracket and move on.
                $out .= '[';
                $pos = $open + 1;

                continue;
            }

            [$sc, $end] = $parsed;

            // [[tag]] → literal "[tag]"
            if ($escaped && isset($content[$end]) && $content[$end] === ']') {
                $out .= substr($content, $start, $end - $start);
                $pos = $end + 1;

                continue;
            }

            if ($escaped) {
                $out .= '[';
            }
            $out .= $replace($sc);
            $pos = $end;

            if ($stopAfterFirst) {
                return $out;
            }
        }

        return $out;
    }

    /**
     * Try to read a shortcode starting at $content[$at] === '['.
     *
     * @return array{0: array{tag:string, atts_text:string, content:?string, raw:string}, 1: int}|null  [shortcode, end offset]
     */
    protected function parseAt(string $content, int $at, array $known): ?array
    {
        $len = strlen($content);
        $i = $at + 1;

        // Tag name
        $nameLen = strcspn($content, self::NAME_STOP, $i);
        if ($nameLen === 0) {
            return null;
        }
        $tag = substr($content, $i, $nameLen);
        if (! isset($known[$tag])) {
            return null;
        }
        $i += $nameLen;

        // The name must end at whitespace, "/" or "]".
        if ($i >= $len || ! (ctype_space($content[$i]) || $content[$i] === ']' || $content[$i] === '/')) {
            return null;
        }

        // Find the closing "]" of the opening tag, skipping quoted values.
        $quote = null;
        $j = $i;
        for (; $j < $len; $j++) {
            $c = $content[$j];
            if ($quote !== null) {
                if ($c === $quote) {
                    $quote = null;
                }

                continue;
            }
            if ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '[') {
                return null; // a new "[" before "]" — not a shortcode
            } elseif ($c === ']') {
                break;
            }
        }
        if ($j >= $len) {
            return null;
        }

        $attsText = substr($content, $i, $j - $i);
        $afterOpen = $j + 1;

        // Self-closing: [tag ... /]
        if (str_ends_with(rtrim($attsText), '/')) {
            $attsText = substr(rtrim($attsText), 0, -1);

            return [['tag' => $tag, 'atts_text' => $attsText, 'content' => null, 'raw' => substr($content, $at, $afterOpen - $at)], $afterOpen];
        }

        // Enclosing: up to the first [/tag]
        $closing = '[/'.$tag.']';
        $close = strpos($content, $closing, $afterOpen);
        if ($close !== false) {
            $end = $close + strlen($closing);

            return [[
                'tag' => $tag,
                'atts_text' => $attsText,
                'content' => substr($content, $afterOpen, $close - $afterOpen),
                'raw' => substr($content, $at, $end - $at),
            ], $end];
        }

        return [['tag' => $tag, 'atts_text' => $attsText, 'content' => null, 'raw' => substr($content, $at, $afterOpen - $at)], $afterOpen];
    }

    protected function run(array $sc): string
    {
        $tag = $sc['tag'];
        $atts = $this->parseAtts($sc['atts_text']);
        $content = $sc['content'] === '' ? null : $sc['content'];

        if ($this->filter) {
            $pre = ($this->filter)('pre_do_shortcode_tag', false, $tag, $atts, $sc);
            if ($pre !== false) {
                return (string) $pre;
            }
        }

        $callback = $this->tags[$tag] ?? null;
        if (! $callback) {
            return $sc['raw'];
        }

        $output = (string) call_user_func($callback, $atts, $content, $tag);

        if ($this->filter) {
            $output = (string) ($this->filter)('do_shortcode_tag', $output, $tag, $atts, $sc);
        }

        return $output;
    }

    /**
     * @return array{0: string, 1: int}  [value, offset after the closing quote]
     */
    protected function readQuoted(string $text, int $i): array
    {
        $quote = $text[$i];
        $end = strpos($text, $quote, $i + 1);
        if ($end === false) {
            return [stripcslashes(substr($text, $i + 1)), strlen($text)];
        }

        return [stripcslashes(substr($text, $i + 1, $end - $i - 1)), $end + 1];
    }

    /**
     * Rich text editors wrap a lone shortcode in <p>…</p>. Shortcodes usually
     * output block HTML, so unwrap paragraphs that contain only a shortcode.
     */
    protected function unwrapParagraphs(string $content): string
    {
        return preg_replace_callback('#<p>((?:\s|&nbsp;|<br\s*/?>)*)(\[[^\[\]]+\](?:.*?\[/[^\]]+\])?)((?:\s|&nbsp;|<br\s*/?>)*)</p>#is', function ($m) {
            $inner = $m[2];
            if (! preg_match('#^\[([^\s\]/]+)#', $inner, $name) || ! isset($this->tags[$name[1]])) {
                return $m[0];
            }
            // Only unwrap when the paragraph holds exactly one shortcode.
            if (str_contains(substr($inner, 1), '[') && ! str_ends_with($inner, '[/'.$name[1].']')) {
                return $m[0];
            }

            return $inner;
        }, $content) ?? $content;
    }
}
