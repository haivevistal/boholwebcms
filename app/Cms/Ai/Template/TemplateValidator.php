<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Template;

/**
 * Static checks that run before a template is built or previewed: template.json, PHP syntax and a
 * blocklist for functions.php (a template has no business running shell commands or writing files),
 * and a light scan of the JavaScript sources.
 */
final class TemplateValidator
{
    /** Functions a template's functions.php may never call. */
    public const PHP_BLOCKLIST = [
        'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec', 'assert', 'create_function',
        'call_user_func', 'call_user_func_array', 'eval',
        'file_put_contents', 'fopen', 'fwrite', 'fputs', 'unlink', 'rename', 'copy', 'mkdir', 'rmdir', 'touch',
        'chmod', 'chown', 'symlink', 'link', 'tempnam', 'move_uploaded_file', 'file_get_contents', 'readfile', 'file',
        'curl_init', 'curl_exec', 'fsockopen', 'pfsockopen', 'stream_socket_client', 'socket_create',
        'ini_set', 'set_include_path', 'putenv', 'dl', 'extract', 'parse_str', 'unserialize', 'mail', 'header',
        'setcookie', 'session_start', 'base64_decode', 'gzinflate', 'str_rot13', 'phpinfo', 'getenv',
    ];

    /** Class names that give a template powers it should not have. */
    public const PHP_CLASS_BLOCKLIST = ['DB', 'Artisan', 'Schema', 'Storage', 'File', 'Http', 'Process', 'Crypt', 'Hash', 'Auth', 'Config', 'Env'];

    /** @return array{errors:list<string>, warnings:list<string>} */
    public function validateManifest(string $json, string $slug): array
    {
        $errors = [];
        $warnings = [];
        $data = json_decode($json, true);
        if (! is_array($data)) {
            return ['errors' => ['template.json is not valid JSON: '.json_last_error_msg()], 'warnings' => []];
        }
        foreach (['name', 'version'] as $k) {
            if (empty($data[$k]) || ! is_string($data[$k])) {
                $errors[] = "template.json: \"{$k}\" is required.";
            }
        }
        if (isset($data['version']) && is_string($data['version']) && ! preg_match('/^\d+\.\d+\.\d+/', $data['version'])) {
            $errors[] = 'template.json: "version" must look like 1.0.0.';
        }
        foreach (['regions', 'menus'] as $map) {
            if (isset($data[$map])) {
                if (! is_array($data[$map]) || array_is_list($data[$map]) && $data[$map] !== []) {
                    $errors[] = "template.json: \"{$map}\" must be an object like {\"sidebar\": \"Sidebar\"}.";
                    continue;
                }
                foreach ($data[$map] as $key => $label) {
                    if (! preg_match('/^[a-z0-9_-]{1,40}$/', (string) $key) || ! is_string($label)) {
                        $errors[] = "template.json: {$map}.{$key} needs a lowercase key and a text label.";
                    }
                }
            }
        }
        if (isset($data['page_layouts']) && ! is_array($data['page_layouts'])) {
            $errors[] = 'template.json: "page_layouts" must be an object or list.';
        }
        if (isset($data['parent'])) {
            $warnings[] = 'template.json: "parent" makes this a child template — the parent must stay installed.';
        }
        foreach (['text_domain', 'domain_path', 'update_uri', 'uri', 'author_uri'] as $old) {
            if (array_key_exists($old, $data)) {
                $errors[] = "template.json: \"{$old}\" is a 1.x key; 2.0 uses translation_domain, translations_folder, update_feed, website, author_website.";
            }
        }
        if (! empty($data['update_feed'])) {
            $errors[] = 'template.json: leave "update_feed" out — AI-built templates are updated by BoholwebAI, not a feed.';
        }
        if (($data['translation_domain'] ?? $slug) !== $slug) {
            $warnings[] = 'template.json: translation_domain normally equals the folder name.';
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /** @return array{errors:list<string>, warnings:list<string>} */
    public function validatePhp(string $code, string $file = 'functions.php'): array
    {
        $errors = [];
        $warnings = [];
        if (! str_starts_with(ltrim($code), '<?php')) {
            $errors[] = "{$file}: must start with <?php.";
        }
        if (preg_match('/\?>\s*\S/s', $code)) {
            $errors[] = "{$file}: don't close the PHP tag and print HTML; return HTML from hooks instead.";
        }
        try {
            $tokens = token_get_all($code, TOKEN_PARSE);
        } catch (\ParseError $e) {
            return ['errors' => ["{$file}: PHP syntax error on line {$e->getLine()}: {$e->getMessage()}"], 'warnings' => []];
        }
        if (! preg_match("/defined\(\s*['\"]CMS_LOADED['\"]\s*\)\s*\|\|\s*exit/", $code)) {
            $errors[] = "{$file}: add `defined('CMS_LOADED') || exit;` right after <?php.";
        }

        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $t = $tokens[$i];
            if (! is_array($t)) {
                if ($t === '`') {
                    $errors[] = "{$file}: backtick shell execution is not allowed.";
                }
                continue;
            }
            [$id, $text, $line] = $t;
            switch ($id) {
                case T_EVAL:
                    $errors[] = "{$file}:{$line}: eval() is not allowed.";
                    break;
                case T_INCLUDE: case T_INCLUDE_ONCE: case T_REQUIRE: case T_REQUIRE_ONCE:
                    $errors[] = "{$file}:{$line}: include/require is not allowed — keep the template's PHP in functions.php.";
                    break;
                case T_INLINE_HTML:
                    if (trim($text) !== '') {
                        $errors[] = "{$file}:{$line}: output outside PHP tags is not allowed.";
                    }
                    break;
                case T_STRING:
                case T_NAME_QUALIFIED:
                case T_NAME_FULLY_QUALIFIED:
                    $name = strtolower(ltrim($text, '\\'));
                    $short = substr($name, (int) strrpos('\\'.$name, '\\'));
                    $next = $this->nextSignificant($tokens, $i);
                    $prev = $this->prevSignificant($tokens, $i);
                    $isCall = $next === '(';
                    $isMethod = in_array($prev, ['->', '?->', '::'], true) || in_array($prev, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true);
                    if ($isCall && ! $isMethod && in_array($short, self::PHP_BLOCKLIST, true)) {
                        $errors[] = "{$file}:{$line}: {$short}() is not allowed in a template.";
                    }
                    // The site's data classes, the framework and reflection are off-limits too (2.21.1),
                    // e.g. App\Models\User::where(…)->update(['role' => 'administrator']).
                    if ((str_starts_with($name, 'app\\') && ! str_starts_with($name, 'app\\sdk\\')) || str_starts_with($name, 'illuminate\\') || str_starts_with($name, 'reflection')
                        || ($next === T_DOUBLE_COLON && in_array($short, ['user', 'role', 'option', 'apikey', 'entry', 'media', 'setting', 'account'], true))) {
                        $errors[] = "{$file}:{$line}: {$text} is not allowed in a template — use the template API instead.";
                    }
                    // Functions that call another function named in a string: array_map('system', …).
                    if ($isCall && ! $isMethod && in_array($short, ['array_map', 'array_filter', 'array_walk', 'array_walk_recursive', 'array_reduce', 'usort', 'uasort', 'uksort', 'register_shutdown_function', 'register_tick_function', 'iterator_apply', 'forward_static_call', 'forward_static_call_array', 'spl_autoload_register', 'set_error_handler', 'set_exception_handler', 'ob_start', 'preg_replace_callback', 'preg_replace_callback_array'], true)
                        && $this->hasStringCallable($tokens, $i)) {
                        $errors[] = "{$file}:{$line}: {$short}() with a function name in quotes is not allowed — pass a closure instead.";
                    }
                    if ($next === T_DOUBLE_COLON && in_array($short, array_map('strtolower', self::PHP_CLASS_BLOCKLIST), true)) {
                        $errors[] = "{$file}:{$line}: the {$text} class is not allowed in a template.";
                    }
                    break;
                case T_VARIABLE:
                    if (in_array($text, ['$_FILES', '$_SERVER', '$_ENV', '$GLOBALS'], true)) {
                        $warnings[] = "{$file}:{$line}: {$text} — templates rarely need this.";
                    }
                    break;
            }
        }
        // Variable functions like $f('…') hide what is called.
        if (preg_match('/\$[A-Za-z_]\w*\s*\(/', $code)) {
            $errors[] = "{$file}: calling a function through a variable (\$fn(...)) is not allowed; call it by name or use a closure assigned to a hook.";
        }

        return ['errors' => array_values(array_unique($errors)), 'warnings' => array_values(array_unique($warnings))];
    }

    /** @return array{errors:list<string>, warnings:list<string>} */
    public function validateScript(string $code, string $file): array
    {
        $errors = [];
        $warnings = [];
        if (preg_match('/\beval\s*\(|new\s+Function\s*\(/', $code)) {
            $errors[] = "{$file}: eval / new Function are not allowed.";
        }
        if (preg_match('/document\.cookie|localStorage\.setItem\([\'"](?:token|auth)/i', $code)) {
            $errors[] = "{$file}: templates must not read or write cookies or auth tokens.";
        }
        if (preg_match('#(fetch|XMLHttpRequest|axios\.\w+)\s*\(\s*[\'"`]https?://#i', $code)) {
            $warnings[] = "{$file}: calls an external URL — templates should only use the site's own data.";
        }
        if (preg_match('#<script[^>]+src=[\'"]https?://#i', $code)) {
            $errors[] = "{$file}: loading external scripts is not allowed.";
        }
        if (preg_match('#dangerouslySetInnerHTML#', $code) && ! preg_match('#<Content\b|HtmlContent#', $code)) {
            $warnings[] = "{$file}: dangerouslySetInnerHTML — use <Content /> from @boholwebcms/template for entry HTML.";
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /** @return array{errors:list<string>, warnings:list<string>} */
    public function validateCss(string $code, string $file): array
    {
        $errors = [];
        if (preg_match('/expression\s*\(|javascript:|behavior\s*:/i', $code)) {
            $errors[] = "{$file}: CSS expressions / javascript: URLs are not allowed.";
        }
        if (substr_count($code, '{') !== substr_count($code, '}')) {
            $errors[] = "{$file}: unbalanced { } braces.";
        }

        return ['errors' => $errors, 'warnings' => []];
    }

    /** Does the call starting at token $i get a quoted function name as an argument? */
    private function hasStringCallable(array $tokens, int $i): bool
    {
        $depth = 0;
        for ($j = $i + 1, $n = count($tokens); $j < $n; $j++) {
            $t = $tokens[$j];
            if ($t === '(') {
                $depth++;
            } elseif ($t === ')') {
                if (--$depth <= 0) {
                    return false;
                }
            } elseif ($depth === 1 && is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING && preg_match('/^[\'"][A-Za-z_\\\\][A-Za-z0-9_\\\\:]*[\'"]$/', $t[1])) {
                return true;
            }
        }

        return false;
    }

    private function nextSignificant(array $tokens, int $i): string|int|null
    {
        for ($j = $i + 1, $n = count($tokens); $j < $n; $j++) {
            $t = $tokens[$j];
            if (is_array($t)) {
                if (in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }

                return $t[0];
            }

            return $t;
        }

        return null;
    }

    private function prevSignificant(array $tokens, int $i): string|int|null
    {
        for ($j = $i - 1; $j >= 0; $j--) {
            $t = $tokens[$j];
            if (is_array($t)) {
                if (in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }

                return $t[0];
            }

            return $t;
        }

        return null;
    }
}
