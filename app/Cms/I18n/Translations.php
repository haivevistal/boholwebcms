<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\I18n;

use Throwable;

/**
 * Interface translations: every string goes through __('Text', 'domain'),
 * and each translation domain loads its translations for the
 * current language from .json or .po files.
 *
 *   core ("default")   lang/{locale}.json or lang/default-{locale}.po
 *   extensions         {extension}/languages/{domain}-{locale}.json|.po  (automatic, or I18n::addPath)
 *   templates          {template}/languages/{domain}-{locale}.json|.po   (automatic, or I18n::addPath)
 *   overrides          storage/app/languages/{domain}-{locale}.json|.po   (uploaded language packs win)
 *
 * JSON format (a superset of Laravel's lang/{locale}.json):
 *   { "": {"plural-forms": "nplurals=2; plural=(n > 1);"},
 *     "Save Draft": "I-save ang Draft",
 *     "%d comment": ["%d komento", "%d mga komento"],      // plural forms
 *     "Post\u0004Publish": "Ilathala" }                       // context + U+0004 + text
 *
 * Plain PHP apart from the optional base path; tested in tests/standalone/i18n.php.
 */
class Translations
{
    public const CONTEXT_GLUE = "\u{4}";

    /** Native names of common languages (for language pickers). */
    public const NAMES = [
        'en' => 'English (United States)', 'en_GB' => 'English (UK)', 'en_AU' => 'English (Australia)', 'fil' => 'Filipino', 'tl' => 'Tagalog',
        'ceb' => 'Cebuano', 'es' => 'Español', 'es_MX' => 'Español de México', 'fr' => 'Français', 'de' => 'Deutsch', 'it' => 'Italiano',
        'pt' => 'Português', 'pt_BR' => 'Português do Brasil', 'nl' => 'Nederlands', 'sv' => 'Svenska', 'da' => 'Dansk', 'nb' => 'Norsk bokmål',
        'fi' => 'Suomi', 'pl' => 'Polski', 'cs' => 'Čeština', 'ru' => 'Русский', 'uk' => 'Українська', 'tr' => 'Türkçe', 'el' => 'Ελληνικά',
        'ar' => 'العربية', 'he' => 'עברית', 'fa' => 'فارسی', 'hi' => 'हिन्दी', 'id' => 'Bahasa Indonesia', 'ms' => 'Bahasa Melayu',
        'th' => 'ไทย', 'vi' => 'Tiếng Việt', 'ja' => '日本語', 'ko' => '한국어', 'zh_CN' => '简体中文', 'zh_TW' => '繁體中文',
    ];

    public static function name(string $locale): string
    {
        return self::NAMES[$locale] ?? self::NAMES[strtolower(explode('_', $locale)[0])] ?? $locale;
    }

    /** Right-to-left languages. */
    public const RTL = ['ar', 'he', 'fa', 'ur', 'ps', 'yi', 'ckb', 'ug', 'dv', 'sd'];

    protected string $locale = 'en';

    /** @var array<string, array<int, string>> domain => directories to look in */
    protected array $paths = [];

    /** @var array<string, array<string, array<string, string|array>>> locale => domain => messages */
    protected array $loaded = [];

    /** @var array<string, string> locale => Plural-Forms header found in a file */
    protected array $pluralHeaders = [];

    /** @var array<string, PluralForms> */
    protected array $plurals = [];

    /** @var array<int, string> extra directories searched for every domain (overrides first) */
    protected array $overrideDirs = [];

    /** @var (callable(string $filter, mixed $value, mixed ...$args): mixed)|null */
    protected $filter = null;

    public function __construct(?string $coreDir = null, array $overrideDirs = [])
    {
        if ($coreDir) {
            $this->paths['default'][] = $coreDir;
        }
        $this->overrideDirs = $overrideDirs;
    }

    public function setFilter(?callable $filter): void
    {
        $this->filter = $filter;
    }

    public function setLocale(string $locale): void
    {
        $this->locale = static::normalize($locale) ?: 'en';
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    /** "en-US" / "en_us" → "en_US"; "FIL" → "fil". */
    public static function normalize(string $locale): string
    {
        $locale = str_replace('-', '_', trim($locale));
        if (! preg_match('/^[A-Za-z]{2,3}(_[A-Za-z0-9]{2,8})?$/', $locale)) {
            return '';
        }
        $parts = explode('_', $locale);

        return strtolower($parts[0]).(isset($parts[1]) ? '_'.(strlen($parts[1]) === 2 ? strtoupper($parts[1]) : $parts[1]) : '');
    }

    public function isRtl(?string $locale = null): bool
    {
        return in_array(strtolower(explode('_', $locale ?? $this->locale)[0]), self::RTL, true);
    }

    /** Register a folder holding {domain}-{locale}.json|.po files. */
    public function addPath(string $domain, string $dir): void
    {
        $dir = rtrim($dir, '/\\');
        if (! in_array($dir, $this->paths[$domain] ?? [], true)) {
            $this->paths[$domain][] = $dir;
            unset($this->loaded[$this->locale][$domain]);
        }
    }

    /** Load one file into a domain for a locale (I18n::load). */
    public function loadFile(string $domain, string $file, ?string $locale = null): bool
    {
        $locale ??= $this->locale;
        $messages = static::readFile($file, $header);
        if ($messages === null) {
            return false;
        }
        if ($header && ! isset($this->pluralHeaders[$locale])) {
            $this->pluralHeaders[$locale] = $header;
            unset($this->plurals[$locale]);
        }
        $this->loaded[$locale][$domain] = $messages + ($this->loaded[$locale][$domain] ?? []);

        return true;
    }

    public function unload(string $domain): void
    {
        foreach ($this->loaded as $locale => $domains) {
            unset($this->loaded[$locale][$domain]);
        }
        unset($this->paths[$domain]);
    }

    /* ---------------------------------------------------------- lookups */

    public function translate(string $text, string $domain = 'default', ?string $context = null): string
    {
        $key = $context !== null && $context !== '' ? $context.self::CONTEXT_GLUE.$text : $text;
        $found = $this->messages($domain)[$key] ?? null;
        $translation = is_array($found) ? (string) ($found[0] ?? $text) : (is_string($found) && $found !== '' ? $found : $text);

        if ($this->filter) {
            $translation = $context !== null
                ? ($this->filter)('gettext_with_context', $translation, $text, $context, $domain)
                : ($this->filter)('gettext', $translation, $text, $domain);
        }

        return (string) $translation;
    }

    public function plural(string $single, string $plural, int $n, string $domain = 'default', ?string $context = null): string
    {
        $key = $context !== null && $context !== '' ? $context.self::CONTEXT_GLUE.$single : $single;
        $found = $this->messages($domain)[$key] ?? null;
        $index = $this->pluralForms()->index($n);
        if (is_array($found) && isset($found[$index]) && $found[$index] !== '') {
            $translation = (string) $found[$index];
        } elseif (is_string($found) && $found !== '' && $index === 0) {
            $translation = $found;
        } else {
            $translation = $n === 1 ? $single : $plural;
        }

        if ($this->filter) {
            $translation = $context !== null
                ? ($this->filter)('ngettext_with_context', $translation, $single, $plural, $n, $context, $domain)
                : ($this->filter)('ngettext', $translation, $single, $plural, $n, $domain);
        }

        return (string) $translation;
    }

    public function has(string $text, string $domain = 'default', ?string $context = null): bool
    {
        $key = $context !== null && $context !== '' ? $context.self::CONTEXT_GLUE.$text : $text;

        return isset($this->messages($domain)[$key]);
    }

    public function pluralForms(?string $locale = null): PluralForms
    {
        $locale ??= $this->locale;

        return $this->plurals[$locale] ??= PluralForms::forLocale($locale, $this->pluralHeaders[$locale] ?? null);
    }

    /** All messages of a domain for the current locale (loads lazily). */
    public function messages(string $domain = 'default'): array
    {
        $locale = $this->locale;
        if (! isset($this->loaded[$locale][$domain])) {
            $this->loaded[$locale][$domain] = [];
            if ($locale !== 'en') {
                $dirs = array_merge($this->paths[$domain] ?? [], $this->overrideDirs); // later files win
                foreach ($dirs as $dir) {
                    foreach (static::candidates($domain, $locale) as $name) {
                        if (is_file($dir.'/'.$name)) {
                            $this->loadFile($domain, $dir.'/'.$name, $locale);
                        }
                    }
                }
            }
        }

        return $this->loaded[$locale][$domain];
    }

    /** Messages for the browser: {locale, plural, rtl, domains: {domain: {key: string|array}}}. */
    public function jsData(array $domains): array
    {
        $out = [];
        foreach (array_unique($domains) as $domain) {
            if ($messages = $this->messages($domain)) {
                $out[$domain] = $messages;
            }
        }

        return [
            'locale' => $this->locale,
            'plural' => $this->pluralForms()->expression(),
            'nplurals' => $this->pluralForms()->count,
            'rtl' => $this->isRtl(),
            'domains' => (object) $out,
        ];
    }

    /** Text domains that have a folder registered. */
    public function domains(): array
    {
        return array_keys($this->paths);
    }

    /**
     * Languages that have core translations installed: locale => file.
     *
     * @return array<string, string>
     */
    public function installed(): array
    {
        $found = [];
        foreach (array_merge($this->paths['default'] ?? [], $this->overrideDirs) as $dir) {
            foreach (glob($dir.'/*.{json,po}', GLOB_BRACE) ?: [] as $file) {
                $name = pathinfo($file, PATHINFO_FILENAME);
                $locale = static::normalize(str_starts_with($name, 'default-') ? substr($name, 8) : $name);
                if ($locale !== '' && $locale !== 'en') {
                    $found[$locale] = $file;
                }
            }
        }
        ksort($found);

        return $found;
    }

    /* ------------------------------------------------------------ files */

    /** File names tried for a domain + locale, in order ("fil_PH" also tries "fil"). */
    public static function candidates(string $domain, string $locale): array
    {
        $locales = [$locale];
        if (str_contains($locale, '_')) {
            array_unshift($locales, explode('_', $locale)[0]); // the specific variant loads last and wins
        }
        $names = [];
        foreach ($locales as $l) {
            if ($domain === 'default') {
                $names[] = "{$l}.json";
            }
            $names[] = "{$domain}-{$l}.json";
            $names[] = "{$domain}-{$l}.po";
        }

        return $names;
    }

    /** Parse a .json or .po file into messages; null when unreadable. */
    public static function readFile(string $file, ?string &$pluralHeader = null): ?array
    {
        if (! is_file($file) || ! is_readable($file) || filesize($file) > 10 * 1024 * 1024) {
            return null;
        }
        try {
            $raw = (string) file_get_contents($file);

            return str_ends_with(strtolower($file), '.po') ? static::parsePo($raw, $pluralHeader) : static::parseJson($raw, $pluralHeader);
        } catch (Throwable) {
            return null;
        }
    }

    public static function parseJson(string $raw, ?string &$pluralHeader = null): array
    {
        $data = json_decode($raw, true);
        if (! is_array($data)) {
            return [];
        }
        // Jed JSON: {"locale_data": {"messages": {"": {...}, "Text": ["Translation"]}}}
        if (isset($data['locale_data']) && is_array($data['locale_data'])) {
            $data = (array) (reset($data['locale_data']) ?: []);
        }
        $meta = $data[''] ?? null;
        unset($data['']);
        if (is_array($meta)) {
            $pluralHeader = $meta['plural-forms'] ?? $meta['plural_forms'] ?? $meta['Plural-Forms'] ?? null;
        }
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($value) && $value !== '') {
                $out[(string) $key] = $value;
            } elseif (is_array($value) && array_filter($value, fn ($v) => is_string($v) && $v !== '')) {
                $values = array_values(array_map('strval', $value));
                $out[(string) $key] = count($values) === 1 ? $values[0] : $values;
            }
        }

        return $out;
    }

    public static function parsePo(string $raw, ?string &$pluralHeader = null): array
    {
        $out = [];
        $entry = [];
        $last = null;
        $flush = function () use (&$entry, &$out, &$pluralHeader) {
            if (! isset($entry['msgid'])) {
                $entry = [];

                return;
            }
            if ($entry['msgid'] === '') {
                if (preg_match('/^Plural-Forms:\s*(.+)$/mi', $entry['msgstr'][0] ?? '', $m)) {
                    $pluralHeader = trim($m[1]);
                }
            } elseif (empty($entry['fuzzy'])) {
                $key = isset($entry['msgctxt']) ? $entry['msgctxt'].self::CONTEXT_GLUE.$entry['msgid'] : $entry['msgid'];
                $strings = $entry['msgstr'] ?? [];
                ksort($strings);
                $strings = array_values($strings);
                if (array_filter($strings, fn ($s) => $s !== '')) {
                    $out[$key] = isset($entry['msgid_plural']) ? $strings : $strings[0];
                }
            }
            $entry = [];
        };

        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                $flush();
                $last = null;

                continue;
            }
            if (str_starts_with($line, '#,') && str_contains($line, 'fuzzy')) {
                $entry['fuzzy'] = true;

                continue;
            }
            if ($line[0] === '#') {
                continue;
            }
            if (preg_match('/^(msgctxt|msgid|msgid_plural|msgstr)(?:\[(\d+)\])?\s+"(.*)"$/s', $line, $m)) {
                if ($m[1] === 'msgid' && isset($entry['msgid'])) {
                    $flush(); // entries without a blank line between them
                }
                $value = static::unquote($m[3]);
                if ($m[1] === 'msgstr') {
                    $entry['msgstr'][(int) ($m[2] !== '' ? $m[2] : 0)] = $value;
                    $last = ['msgstr', (int) ($m[2] !== '' ? $m[2] : 0)];
                } else {
                    $entry[$m[1]] = $value;
                    $last = [$m[1], null];
                }
            } elseif ($last && preg_match('/^"(.*)"$/s', $line, $m)) {
                $value = static::unquote($m[1]);
                if ($last[0] === 'msgstr') {
                    $entry['msgstr'][$last[1]] .= $value;
                } else {
                    $entry[$last[0]] .= $value;
                }
            }
        }
        $flush();

        return $out;
    }

    protected static function unquote(string $s): string
    {
        return strtr($s, ['\\n' => "\n", '\\t' => "\t", '\\r' => "\r", '\\"' => '"', '\\\\' => '\\']);
    }

    /** Messages → a .po file (for translators). */
    public static function toPo(array $entries, string $domain, string $locale = '', string $plural = PluralForms::DEFAULT): string
    {
        $q = fn (string $s) => '"'.strtr($s, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\t" => '\\t']).'"';
        $out = "# Translation of {$domain}.\nmsgid \"\"\nmsgstr \"\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n"
            .($locale !== '' ? "\"Language: {$locale}\\n\"\n" : '')."\"Plural-Forms: {$plural}\\n\"\n\"X-Domain: {$domain}\\n\"\n";
        foreach ($entries as $e) {
            $out .= "\n";
            foreach (array_slice($e['refs'] ?? [], 0, 5) as $ref) {
                $out .= "#: {$ref}\n";
            }
            if (! empty($e['context'])) {
                $out .= 'msgctxt '.$q($e['context'])."\n";
            }
            $out .= 'msgid '.$q($e['text'])."\n";
            if (! empty($e['plural'])) {
                $out .= 'msgid_plural '.$q($e['plural'])."\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n";
            } else {
                $out .= "msgstr \"\"\n";
            }
        }

        return $out;
    }
}
