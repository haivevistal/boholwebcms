<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Template;

use App\Sdk\Hook;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Validates a template and builds it with the real template kit
 * (`node template-kit/build-all.mjs <slug>`, the same as `npm run build:templates -- <slug>`).
 */
final class TemplateBuilder
{
    public function __construct(
        private TemplateFiles $files,
        private TemplateValidator $validator,
        private string $basePath,
    ) {
    }

    public function nodeBinary(): ?string
    {
        $configured = (string) config('boholwebai.node_binary', 'node');
        if (str_contains($configured, '/') || str_contains($configured, '\\')) {
            return is_executable($configured) ? $configured : null;
        }
        if (! function_exists('proc_open')) {
            return null;
        }

        return (new ExecutableFinder())->find($configured, null, ['/usr/local/bin', '/usr/bin', '/opt/homebrew/bin']);
    }

    /**
     * Can templates be built, and where?
     *
     * @return array{ok:bool, mode:string, server:bool, node:?string, version:?string, kit:bool, message:string, server_message:string}
     */
    public function requirements(): array
    {
        $server = $this->serverRequirements();
        $setting = (string) config('boholwebai.build_mode', 'auto');
        $mode = match ($setting) {
            'server' => 'server',
            'browser' => 'browser',
            default => $server['ok'] ? 'server' : 'browser',
        };
        $ok = $mode === 'browser' || $server['ok'];
        $message = match (true) {
            $mode === 'server' && $server['ok'] => $server['message'],
            $mode === 'server' => $server['message'],
            $setting === 'browser' => __('Templates are built in your browser (CMS_AI_BUILD_MODE=browser).'),
            default => __('Templates are built in your browser — nothing to install. (The server can\'t build them: :why)', ['why' => $server['message']]),
        };

        return [
            'ok' => $ok,
            'mode' => $mode,
            'server' => $server['ok'],
            'node' => $server['node'],
            'version' => $server['version'],
            'kit' => $server['kit'],
            'message' => $message,
            'server_message' => $server['message'],
        ];
    }

    /** "server" or "browser": where build_template runs right now. */
    public function mode(): string
    {
        return $this->requirements()['mode'];
    }

    /** @return array{ok:bool, node:?string, version:?string, kit:bool, message:string} */
    public function serverRequirements(): array
    {
        $node = $this->nodeBinary();
        $version = null;
        if ($node) {
            try {
                $p = new Process([$node, '--version']);
                $p->setTimeout(10)->run();
                $version = trim($p->getOutput()) ?: null;
            } catch (\Throwable) {
                $node = null;
            }
        }
        $kit = is_file($this->basePath.'/template-kit/build-all.mjs');
        $deps = is_dir($this->basePath.'/node_modules/vite') && is_dir($this->basePath.'/node_modules/@vitejs/plugin-react');
        $major = $version ? (int) ltrim(explode('.', $version)[0], 'v') : 0;
        $ok = $node && $kit && $deps && $major >= 20;
        $message = match (true) {
            ! function_exists('proc_open') => __('PHP\'s proc_open() is disabled, so templates can\'t be built on this server.'),
            ! $node => __('Node.js 20+ was not found. Install it or set CMS_AI_NODE_BINARY to its full path.'),
            $major < 20 => __('Node.js :v is too old; templates need Node 20 or newer.', ['v' => $version]),
            ! $kit => __('template-kit/build-all.mjs is missing from this installation.'),
            ! $deps => __('The template kit\'s packages are not installed: run "npm ci" in the site folder once.'),
            default => __('Ready: Node :v and the template kit.', ['v' => $version]),
        };

        return ['ok' => (bool) $ok, 'node' => $node, 'version' => $version, 'kit' => $kit, 'message' => $message];
    }

    /**
     * The template's text files for a build in the browser: template.json, src/**, and the css/js/svg/json assets.
     *
     * @return array<string,string>
     */
    public function sources(string $slug): array
    {
        $dir = $this->files->dir($slug);
        $out = [];
        $total = 0;
        foreach ($this->files->list($slug) as $f) {
            $p = $f['path'];
            if (str_starts_with($p, 'dist/') || ! preg_match('#^(template\.json|src/.+\.(jsx|js|mjs|tsx|ts|css|json|svg)|assets/.+\.(css|js|json|svg))$#', $p)) {
                continue;
            }
            $content = (string) @file_get_contents($dir.'/'.$p);
            $total += strlen($content);
            if ($total > 4 * 1024 * 1024) {
                break;
            }
            $out[$p] = $content;
        }

        return $out;
    }

    /**
     * Save a bundle built in the admin's browser as dist/template.js (+ dist/template.css).
     *
     * @return array{ok:bool, errors:list<string>, warnings:list<string>, output:string, bundle_bytes:int}
     */
    public function storeBrowserBuild(string $slug, string $js, string $css = ''): array
    {
        $fail = fn (string $m) => ['ok' => false, 'errors' => [$m], 'warnings' => [], 'output' => '', 'bundle_bytes' => 0];
        $max = (int) config('boholwebai.browser_bundle_max_bytes', 3 * 1024 * 1024);
        if (! $this->files->isAiTemplate($slug)) {
            return $fail('Only templates made by BoholwebAI can be built here.');
        }
        if (strlen($js) < 200 || strlen($js) > $max || strlen($css) > $max) {
            return $fail('The browser build is empty or too large.');
        }
        if (! str_contains($js, 'registerTemplate('.json_encode($slug).',')) {
            return $fail('The browser build does not register the template "'.$slug.'".');
        }
        if (str_contains($js, '<?php') || str_contains($css, '<?php')) {
            return $fail('The bundle must not contain PHP.');
        }
        $check = $this->check($slug);
        if ($check['errors']) {
            return ['ok' => false, 'errors' => $check['errors'], 'warnings' => $check['warnings'], 'output' => '', 'bundle_bytes' => 0];
        }

        $dist = $this->files->dir($slug).'/dist';
        if (! is_dir($dist) && ! @mkdir($dist, 0755, true) && ! is_dir($dist)) {
            return $fail('Could not create the dist folder: check that content/templates is writable.');
        }
        foreach (glob($dist.'/*') ?: [] as $old) {
            if (is_file($old)) {
                @unlink($old);
            }
        }
        if (@file_put_contents($dist.'/template.js', $js, LOCK_EX) === false) {
            return $fail('Could not write dist/template.js: check that content/templates is writable.');
        }
        if ($css !== '') {
            @file_put_contents($dist.'/template.css', $css, LOCK_EX);
        }
        clearstatcache();
        Hook::trigger('boholwebai:template:built', $slug, $dist.'/template.js');

        return ['ok' => true, 'errors' => [], 'warnings' => $check['warnings'], 'output' => 'Built in the browser.', 'bundle_bytes' => strlen($js)];
    }

    /** Static checks on every file. @return array{errors:list<string>, warnings:list<string>} */
    public function check(string $slug): array
    {
        $errors = [];
        $warnings = [];
        $dir = $this->files->dir($slug);
        $merge = function (array $r) use (&$errors, &$warnings) {
            array_push($errors, ...$r['errors']);
            array_push($warnings, ...$r['warnings']);
        };

        if (! is_file($dir.'/template.json')) {
            $errors[] = 'template.json is missing.';
        } else {
            $merge($this->validator->validateManifest((string) file_get_contents($dir.'/template.json'), $slug));
        }
        if (is_file($dir.'/functions.php')) {
            $merge($this->validator->validatePhp((string) file_get_contents($dir.'/functions.php')));
        }

        $entry = null;
        foreach (['src/index.jsx', 'src/index.js'] as $candidate) {
            if (is_file($dir.'/'.$candidate)) {
                $entry = $candidate;
                break;
            }
        }
        if (! $entry) {
            $errors[] = 'src/index.jsx is missing.';
        } else {
            $src = (string) file_get_contents($dir.'/'.$entry);
            if (! preg_match('/export\s+default\b/', $src)) {
                $errors[] = "{$entry}: must `export default { Layout, views: { … } }`.";
            }
            if (! preg_match('/\bviews\b/', $src)) {
                $errors[] = "{$entry}: the default export needs a `views` map (index, single, page, archive, search, 404).";
            }
            if (! preg_match('/\bindex\s*[:,}]/', $src)) {
                $errors[] = "{$entry}: the views map needs an `index` view (the final fallback).";
            }
        }

        foreach ($this->files->list($slug) as $f) {
            $p = $f['path'];
            if (str_starts_with($p, 'dist/')) {
                continue;
            }
            $ext = strtolower(pathinfo($p, PATHINFO_EXTENSION));
            if (in_array($ext, ['js', 'jsx'], true)) {
                $merge($this->validator->validateScript((string) file_get_contents($dir.'/'.$p), $p));
            } elseif ($ext === 'css') {
                $merge($this->validator->validateCss((string) file_get_contents($dir.'/'.$p), $p));
            } elseif ($ext === 'php' && $p !== 'functions.php') {
                $errors[] = "{$p}: only functions.php may contain PHP.";
            } elseif ($ext === 'svg' && preg_match('/<script|on\w+\s*=|javascript:/i', (string) file_get_contents($dir.'/'.$p))) {
                $errors[] = "{$p}: SVG files must not contain scripts or event handlers.";
            }
        }

        $r = Hook::process('boholwebai:template:check', ['errors' => $errors, 'warnings' => $warnings], $slug, $dir);

        return ['errors' => array_values($r['errors']), 'warnings' => array_values($r['warnings'])];
    }

    /**
     * Check, then build. Never throws; the result goes straight back to the AI.
     *
     * @return array{ok:bool, errors:list<string>, warnings:list<string>, output:string, bundle_bytes:int}
     */
    public function build(string $slug): array
    {
        $check = $this->check($slug);
        if ($check['errors']) {
            return ['ok' => false, 'errors' => $check['errors'], 'warnings' => $check['warnings'], 'output' => '', 'bundle_bytes' => 0];
        }

        $req = $this->serverRequirements();
        if (! $req['ok']) {
            return ['ok' => false, 'errors' => [$req['message']], 'warnings' => $check['warnings'], 'output' => '', 'bundle_bytes' => 0, 'setup_problem' => true];
        }

        $bundle = $this->files->dir($slug).'/dist/template.js';
        $before = is_file($bundle) ? filemtime($bundle) : 0;
        clearstatcache();

        $process = new Process([$req['node'], 'template-kit/build-all.mjs', $slug], $this->basePath, [
            'NODE_ENV' => 'production',
            'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
        ]);
        $process->setTimeout((int) config('boholwebai.build_timeout', 240));
        try {
            $process->run();
        } catch (\Throwable $e) {
            return ['ok' => false, 'errors' => ['Build could not run: '.$e->getMessage()], 'warnings' => $check['warnings'], 'output' => '', 'bundle_bytes' => 0];
        }
        $output = self::tail($process->getOutput()."\n".$process->getErrorOutput(), 6000);

        clearstatcache();
        if (! $process->isSuccessful()) {
            return ['ok' => false, 'errors' => ['The template kit build failed (exit '.$process->getExitCode().'). See output.'], 'warnings' => $check['warnings'], 'output' => $output, 'bundle_bytes' => 0];
        }
        if (! is_file($bundle) || filemtime($bundle) < $before || filesize($bundle) < 200) {
            return ['ok' => false, 'errors' => ['The build finished but dist/template.js was not written.'], 'warnings' => $check['warnings'], 'output' => $output, 'bundle_bytes' => 0];
        }

        // The bundle must at least parse.
        $syntax = new Process([$req['node'], '--check', $bundle]);
        $syntax->setTimeout(30)->run();
        if (! $syntax->isSuccessful()) {
            return ['ok' => false, 'errors' => ['dist/template.js has a syntax error: '.self::tail($syntax->getErrorOutput(), 1500)], 'warnings' => $check['warnings'], 'output' => $output, 'bundle_bytes' => 0];
        }

        Hook::trigger('boholwebai:template:built', $slug, $bundle);

        return ['ok' => true, 'errors' => [], 'warnings' => $check['warnings'], 'output' => self::tail($output, 1500), 'bundle_bytes' => (int) filesize($bundle)];
    }

    private static function tail(string $s, int $max): string
    {
        $s = trim(preg_replace('/\e\[[\d;]*m/', '', $s));

        return strlen($s) > $max ? '…'.substr($s, -$max) : $s;
    }
}
