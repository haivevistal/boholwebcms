<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Tools;

use App\Cms\Ai\Preview;
use App\Cms\Ai\Template\TemplateFiles;
use App\Sdk\Content;

/** Writing, building, previewing and proposing the template. */
final class TemplateTools
{
    /** @return list<Tool> */
    public static function tools(): array
    {
        return [
            new Tool(
                'ask_template_name',
                'Ask the owner what to call the new template. Shows a name field with your suggestions in the chat and waits for their answer. '
                .'Call it once, before create_template, unless the owner already named the template in the chat. '
                .'The answer is the name to use, or that the owner wants you to choose.',
                Tool::schema([
                    'suggestions' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '2–4 short, original name ideas that fit the site and design, e.g. ["Harbor", "Coral Reef"].'],
                    'note' => ['type' => 'string', 'description' => 'Optional one-line question or context shown above the field.'],
                ], ['suggestions']),
                fn (array $in, ToolContext $ctx) => self::askName($in, $ctx),
                runs: 'client',
                label: 'Ask for the template name',
                mcpHandler: fn (array $in, ToolContext $ctx) => 'Ask the user in your chat what the new template should be called'
                    .(($in['suggestions'] ?? []) ? ' (suggest: '.implode(', ', array_slice(array_map('strval', (array) $in['suggestions']), 0, 4)).')' : '')
                    .'. Then call create_template with that name and owner_named: true.',
            ),
            new Tool(
                'create_template',
                'Start the new template folder content/templates/{slug}. One template per build; it stays inactive until the owner approves it. '
                .'The name must be the one the owner chose (ask_template_name). The folder slug is made from the name when you leave it out.',
                Tool::schema([
                    'name' => ['type' => 'string', 'description' => 'The template name the owner chose, e.g. "Harbor".'],
                    'slug' => ['type' => 'string', 'description' => 'Optional lowercase folder name, e.g. "harbor". Default: made from the name.'],
                    'description' => ['type' => 'string'],
                    'owner_named' => ['type' => 'boolean', 'description' => 'true only when the owner typed the name in the chat themselves (instead of answering ask_template_name).'],
                ], ['name']),
                fn (array $in, ToolContext $ctx) => self::create($in, $ctx),
                label: 'Create template',
                writes: true,
            ),
            new Tool(
                'write_template_files',
                'Create or overwrite one or more files of this build\'s template (always the complete file content). '
                .'Allowed: template.json, functions.php, README.md, screenshot.svg, src/**/*.{jsx,js,css,json}, assets/**/*.{css,js,svg,json}, languages/*.json.',
                Tool::schema([
                    'files' => ['type' => 'array', 'items' => Tool::schema([
                        'path' => ['type' => 'string'],
                        'content' => ['type' => 'string'],
                    ], ['path', 'content'])],
                ], ['files']),
                fn (array $in, ToolContext $ctx) => self::write($in, $ctx),
                label: 'Write template files',
                writes: true,
            ),
            new Tool(
                'delete_template_file',
                'Delete one file from this build\'s template.',
                Tool::schema(['path' => ['type' => 'string']], ['path']),
                function (array $in, ToolContext $ctx) {
                    $ctx->files->delete($ctx->requireTemplate(), (string) $in['path']);

                    return 'Deleted '.$in['path'];
                },
                label: 'Delete template file',
                writes: true,
            ),
            new Tool(
                'build_template',
                'Check every file (template.json, PHP safety and syntax, JS/CSS) and build dist/template.js with the template kit '
                .'(on the server, or in the owner\'s browser when the server has no Node.js). Fix every error it reports and run it again '
                .'until ok is true. If it reports a setup problem (setup_problem: true), changing files won\'t help: tell the owner and stop.',
                Tool::schema(),
                fn (array $in, ToolContext $ctx) => self::build($ctx),
                label: 'Build template',
                writes: true,
            ),
            new Tool(
                'preview_template',
                'Render the built (not yet active) template in the owner\'s browser — desktop and mobile — and report JavaScript errors, '
                .'HTTP status, missing landmarks, headings, broken images and horizontal overflow for each page. The live site is not affected. '
                .'Run it after a successful build_template and fix everything it reports.',
                Tool::schema([
                    'paths' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Site paths to test, e.g. ["/", "/about"]. Default: home, the planned pages, a search and a 404.'],
                ]),
                fn (array $in, ToolContext $ctx) => self::preview($in, $ctx),
                runs: 'client',
                label: 'Preview template',
                mcpHandler: fn (array $in, ToolContext $ctx) => self::previewLinks($in, $ctx),
            ),
            new Tool(
                'request_activation',
                'Ask the owner to approve going live. Shows an Activate button with your summary of what will change (template, pages, menus, widgets, '
                .'front page). On approval the template is activated, the pages published, menus and widgets assigned, and the live site is tested; '
                .'if that test fails everything is switched back automatically. Only call this after build_template and preview_template pass.',
                Tool::schema([
                    'summary' => ['type' => 'string', 'description' => 'Two to five sentences for the owner: what was built and what will change.'],
                ], ['summary']),
                fn (array $in, ToolContext $ctx) => self::requestActivation($in, $ctx),
                runs: 'client',
                label: 'Request activation',
                mcpHandler: function (array $in, ToolContext $ctx) {
                    self::requestActivation($in, $ctx);

                    return 'Waiting for the owner: approval appears in the BoholwebAI chat in the admin (Pending approvals). Nothing is live yet.';
                },
            ),
        ];
    }

    /** The name the owner gave (or the name chosen because the owner said "you choose"), once the template has one. */
    public static function chosenName(array $plan): ?string
    {
        $name = trim((string) ($plan['template_name'] ?? ''));

        return $name === '' ? null : $name;
    }

    public static function cleanName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags($name)) ?? '');

        return mb_substr(trim($name, " \t\n\r\0\x0B\"'"), 0, 60);
    }

    /** "Coral Reef" → "coral-reef" (always a valid template folder name). */
    public static function slugFromName(string $name): string
    {
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : $name;
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)) ?? '', '-');
        $slug = substr($slug, 0, 40);
        $slug = rtrim($slug, '-');
        if (strlen($slug) < 2) {
            $slug = 'template-'.substr(md5($name), 0, 6);
        }

        return $slug;
    }

    private static function askName(array $in, ToolContext $ctx): array
    {
        if ($ctx->templateSlug()) {
            $name = self::chosenName($ctx->plan()) ?? $ctx->templateSlug();
            throw new ToolException("The template is already named \"{$name}\". Keep working on it.");
        }
        $suggestions = [];
        foreach ((array) ($in['suggestions'] ?? []) as $s) {
            $s = self::cleanName((string) $s);
            if ($s !== '' && ! in_array($s, $suggestions, true)) {
                $suggestions[] = $s;
            }
        }
        $plan = $ctx->plan();
        $plan['name_asked'] = true;
        $ctx->savePlan($plan);

        return ['__client' => [
            'type' => 'name_request',
            'build_id' => $ctx->buildId,
            'suggestions' => array_slice($suggestions, 0, 4),
            'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 200),
            'taken' => array_values(array_filter(array_map(fn ($s) => self::slugFromName($s), $suggestions), fn ($slug) => $ctx->files->exists($slug))),
        ]];
    }

    /** Called with the owner's answer to ask_template_name (see Agent::recordClientResult). */
    public static function recordName(array $result, ToolContext $ctx): void
    {
        $content = is_array($result['content'] ?? null) ? $result['content'] : json_decode((string) ($result['content'] ?? ''), true);
        if (! is_array($content)) {
            return;
        }
        $plan = $ctx->plan();
        $name = self::cleanName((string) ($content['name'] ?? ''));
        if (($content['chosen_by'] ?? '') === 'owner' && $name !== '') {
            $plan['template_name'] = $name;
            $plan['template_name_by'] = 'owner';
        } elseif (($content['chosen_by'] ?? '') === 'ai') {
            $plan['template_name_by'] = 'ai';
        }
        $ctx->savePlan($plan);
    }

    private static function create(array $in, ToolContext $ctx): array
    {
        $plan = $ctx->plan();
        $chosen = self::chosenName($plan);
        $requested = self::cleanName((string) ($in['name'] ?? ''));
        $mayName = ($plan['template_name_by'] ?? null) === 'ai' || ! empty($in['owner_named']) || $ctx->source === 'mcp';

        if ($chosen !== null) {
            $name = $chosen; // the owner's choice wins over whatever the AI passes
        } elseif ($mayName && $requested !== '') {
            $name = $requested;
        } elseif (! empty($plan['name_asked']) && ! $mayName) {
            throw new ToolException('The owner hasn\'t chosen a name yet. If they named the template in their message, call create_template with that name and owner_named: true; if they asked you to choose, pass owner_named: true with your pick; otherwise call ask_template_name again.');
        } else {
            throw new ToolException('Ask the owner what to call the template first: call ask_template_name with 2–4 suggestions. (If the owner already gave the name in this chat, call create_template with that name and owner_named: true.)');
        }

        $current = $ctx->templateSlug();
        $explicit = trim((string) ($in['slug'] ?? '')) !== '';
        $slug = $current ?: ($explicit ? strtolower(trim((string) $in['slug'])) : self::slugFromName($name));
        if (! TemplateFiles::validSlug($slug)) {
            throw new ToolException('Slug must be 2–48 lowercase letters, digits or dashes.');
        }
        if ($current && $explicit && strtolower(trim((string) $in['slug'])) !== $current) {
            throw new ToolException("This build already uses the template \"{$current}\". Keep working on it (or the owner can start a new chat for a separate template).");
        }
        $taken = fn (string $s) => ($ctx->files->exists($s) && ! $ctx->files->isAiTemplate($s))
            || (($owner = $ctx->files->marker($s)['build_id'] ?? null) && (int) $owner !== $ctx->buildId);
        if (! $current && $taken($slug)) {
            if ($explicit) {
                throw new ToolException("The folder \"{$slug}\" is already used by another template. Leave slug out (a free one is made from the name) or pick a different slug.");
            }
            $base = substr($slug, 0, 44);
            for ($i = 2; $i < 100 && $taken($slug); $i++) {
                $slug = $base.'-'.$i;
            }
        }

        $ctx->files->create($slug, [
            'build_id' => $ctx->buildId,
            'conversation_id' => $ctx->conversationId,
            'name' => $name,
            'description' => mb_substr((string) ($in['description'] ?? ''), 0, 300),
            'created_by' => $ctx->userId,
            'created_at' => date('c'),
        ]);
        $plan['template_name'] = $name;
        $plan['template_name_by'] ??= $chosen !== null ? 'owner' : (! empty($in['owner_named']) ? 'owner' : 'ai');
        $ctx->savePlan($plan);
        $ctx->store->updateBuild($ctx->buildId, ['template_slug' => $slug]);

        return [
            'ok' => true,
            'name' => $name,
            'slug' => $slug,
            'folder' => 'content/templates/'.$slug,
            'next' => "Write template.json (\"name\": \"{$name}\") and src/index.jsx with write_template_files, then build_template.",
        ];
    }

    private static function write(array $in, ToolContext $ctx): array
    {
        $slug = $ctx->requireTemplate();
        $files = (array) ($in['files'] ?? []);
        if (! $files) {
            throw new ToolException('files is empty.');
        }
        if (count($files) > 25) {
            throw new ToolException('Write at most 25 files per call.');
        }
        $written = [];
        $errors = [];
        $chosenName = self::chosenName($ctx->plan());
        foreach ($files as $f) {
            try {
                $path = (string) ($f['path'] ?? '');
                $content = (string) ($f['content'] ?? '');
                if (TemplateFiles::normalize($path) === 'template.json') {
                    $content = self::withName($content, $chosenName);
                }
                $bytes = $ctx->files->write($slug, $path, $content);
                $written[] = ($f['path'] ?? '?')." ({$bytes} bytes)";
            } catch (\Throwable $e) {
                $errors[] = ($f['path'] ?? '?').': '.$e->getMessage();
            }
        }
        if (in_array($ctx->build()['status'], ['awaiting_approval'], true)) {
            $ctx->store->updateBuild($ctx->buildId, ['status' => 'draft']); // changed after asking — needs a fresh approval
        }
        if ($errors && ! $written) {
            throw new ToolException(implode("\n", $errors));
        }

        return ['written' => $written, 'errors' => $errors, 'reminder' => 'Run build_template after writing.'];
    }

    /** template.json always carries the name the owner chose (invalid JSON is left for build_template to report). */
    private static function withName(string $json, ?string $name): string
    {
        if ($name === null) {
            return $json;
        }
        $data = json_decode($json, true);
        if (! is_array($data) || ($data['name'] ?? null) === $name) {
            return $json;
        }
        $data = ['name' => $name] + $data;

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }

    private static function build(ToolContext $ctx): array
    {
        $slug = $ctx->requireTemplate();
        $plan = $ctx->plan();
        $plan['last_build'] = ['ok' => false, 'at' => time()];

        if ($ctx->builder->mode() === 'browser') {
            // The server has no Node / kit packages: the owner's browser bundles the template (esbuild in WebAssembly).
            $check = $ctx->builder->check($slug);
            if ($check['errors']) {
                $ctx->savePlan($plan);

                return ['ok' => false, 'errors' => $check['errors'], 'warnings' => $check['warnings'], 'output' => '', 'bundle_bytes' => 0, 'template' => $slug];
            }
            if ($ctx->source === 'mcp') {
                $ctx->savePlan($plan);

                return ['ok' => false, 'template' => $slug, 'setup_problem' => true, 'errors' => [
                    'This server can\'t build templates itself ('.$ctx->builder->serverRequirements()['message'].'). '
                    .'The files are saved and pass the checks. Tell the user to open the BoholwebAI chat in their site\'s admin and send '
                    .'"build the template" — their browser builds it — then continue here with preview_template. Don\'t retry build_template.',
                ]];
            }
            $ctx->savePlan($plan);

            return ['__client' => [
                'type' => 'template_build',
                'build_id' => $ctx->buildId,
                'conversation_id' => $ctx->conversationId,
                'slug' => $slug,
                'files' => $ctx->builder->sources($slug),
                'warnings' => $check['warnings'],
            ]];
        }

        $result = $ctx->builder->build($slug);
        $plan['last_build'] = ['ok' => $result['ok'], 'at' => time()];
        $ctx->savePlan($plan);
        if (! empty($result['setup_problem'])) {
            $result['errors'][] = 'This is a server setup problem that changing the template files cannot fix. Stop retrying build_template: tell the owner exactly what is missing and wait for them.';
        }

        return $result + ['template' => $slug];
    }

    /** Called by the chat after the owner's browser built the template (AdminAjax bwai_build_store). */
    public static function storeBrowserBuild(ToolContext $ctx, string $js, string $css): array
    {
        $slug = $ctx->requireTemplate();
        $result = $ctx->builder->storeBrowserBuild($slug, $js, $css);
        $plan = $ctx->plan();
        $plan['last_build'] = ['ok' => $result['ok'], 'at' => time(), 'where' => 'browser'];
        $ctx->savePlan($plan);
        if ($result['ok']) {
            $ctx->log('Built in the browser ('.round($result['bundle_bytes'] / 1024).' KB)');
        }

        return $result + ['template' => $slug];
    }

    private static function assertBuilt(ToolContext $ctx): string
    {
        $slug = $ctx->requireTemplate();
        $plan = $ctx->plan();
        if (empty($plan['last_build']['ok'])) {
            throw new ToolException('The template has not built successfully yet. Run build_template and fix its errors first.');
        }
        $dir = $ctx->files->dir($slug);
        $bundle = $dir.'/dist/template.js';
        $bundleTime = is_file($bundle) ? filemtime($bundle) : 0;
        foreach ($ctx->files->list($slug) as $f) {
            if (! str_starts_with($f['path'], 'dist/') && filemtime($dir.'/'.$f['path']) > $bundleTime + 1) {
                throw new ToolException("{$f['path']} changed after the last build. Run build_template again.");
            }
        }

        return $slug;
    }

    /** @return list<string> */
    private static function testPaths(array $in, ToolContext $ctx): array
    {
        $paths = array_values(array_filter(array_map('strval', (array) ($in['paths'] ?? []))));
        if (! $paths) {
            $paths = ['/'];
            // Pages are drafts until activation; ?preview=1 lets the admin see them.
            foreach (array_slice($ctx->plan()['pages'] ?? [], 0, 6) as $p) {
                if (! empty($p['path'])) {
                    $paths[] = $p['path'].(str_contains($p['path'], '?') ? '&' : '?').'preview=1';
                }
            }
            $paths[] = '/?s=welcome';
            $paths[] = '/bwai-not-found-'.substr(md5((string) $ctx->buildId), 0, 6);
            try {
                $latest = Content::entries(['type' => 'entry', 'status' => 'publish', 'limit' => 1]);
                foreach ($latest as $e) {
                    $url = (string) Content::url($e);
                    $q = parse_url($url, PHP_URL_QUERY);
                    $paths[] = (string) parse_url($url, PHP_URL_PATH).($q ? '?'.$q : '');
                }
            } catch (\Throwable) {
            }
        }

        return array_slice(array_values(array_unique($paths)), 0, 10);
    }

    private static function preview(array $in, ToolContext $ctx): array
    {
        $slug = self::assertBuilt($ctx);
        $pages = [];
        foreach (self::testPaths($in, $ctx) as $path) {
            $pages[] = ['path' => $path, 'url' => Preview::url($slug, $path, $ctx->userId)];
        }

        return ['__client' => [
            'type' => 'preview_test',
            'template' => $slug,
            'pages' => $pages,
            'viewports' => [['name' => 'desktop', 'width' => 1280, 'height' => 800], ['name' => 'mobile', 'width' => 390, 'height' => 844]],
            'draft_paths' => array_values(array_filter(array_map(fn ($p) => $p['path'] ?? null, $ctx->plan()['pages'] ?? []))),
        ]];
    }

    private static function previewLinks(array $in, ToolContext $ctx): array
    {
        $slug = self::assertBuilt($ctx);

        return [
            'note' => 'Automatic browser testing runs only in the admin chat. These links show the draft template to the owner (signed in) for 30 minutes.',
            'links' => array_map(fn ($p) => Preview::url($slug, $p, $ctx->userId, false), self::testPaths($in, $ctx)),
        ];
    }

    private static function requestActivation(array $in, ToolContext $ctx): array
    {
        $slug = self::assertBuilt($ctx);
        $plan = $ctx->plan();
        if (empty($plan['last_preview']['ok']) && $ctx->source === 'chat') {
            throw new ToolException('Run preview_template and fix what it reports before asking for activation.');
        }
        $plan['activation_summary'] = mb_substr(trim((string) $in['summary']), 0, 2000);
        $ctx->savePlan($plan);
        $ctx->store->updateBuild($ctx->buildId, ['status' => 'awaiting_approval']);

        return ['__client' => [
            'type' => 'activation_request',
            'build_id' => $ctx->buildId,
            'template' => $slug,
            'summary' => $plan['activation_summary'],
            'changes' => \App\Cms\Ai\Build\Activator::describe($ctx->build(), $ctx->bridge),
        ]];
    }
}
