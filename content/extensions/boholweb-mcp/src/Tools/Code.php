<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp\Tools;

use App\Cms\Extensions\ExtensionManager;
use App\Cms\Extensions\PackageHistory;
use App\Cms\Extensions\Recovery;
use App\Cms\Extensions\TemplateManager;
use App\Cms\Updates\PackageDirectory;
use App\Cms\Updates\PackageUpdater;
use App\Models\PackageRevision;
use App\Sdk\Account;
use BoholwebMcp\Logs;
use BoholwebMcp\Packages;
use BoholwebMcp\Plugin;
use BoholwebMcp\Probe;
use BoholwebMcp\Redact;
use BoholwebMcp\Server;
use BoholwebMcp\Tool;
use BoholwebMcp\ToolError;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Finding and fixing problems in extensions and templates. */
final class Code
{
    public static function tools(): array
    {
        $kind = ['type' => 'string', 'enum' => ['extension', 'template'], 'default' => 'extension'];
        $slug = ['type' => 'string', 'required' => true, 'description' => 'Folder name, from list_packages.'];

        return [
            new Tool('list_packages', 'List extensions and templates', 'Installed extensions or templates with version, whether they are active, what stops them, and waiting updates.', ['kind' => $kind], fn (array $in) => self::packages($in['kind'])),
            new Tool('read_errors', 'Read errors', 'The newest errors from the site\'s log (with the file and line, and the steps through extension code) and extensions that were switched off because of an error. Passwords and keys are hidden.', [
                'search' => ['type' => 'string', 'description' => 'Only entries containing this, e.g. an extension\'s folder name.'], 'level' => ['type' => 'string', 'enum' => ['warning', 'error'], 'default' => 'error'],
                'minutes' => ['type' => 'integer', 'description' => 'Only the last so many minutes.', 'minimum' => 1], 'limit' => ['type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 40],
            ], fn (array $in) => ['switched_off' => array_map(fn ($m) => Redact::text((string) $m), app(ExtensionManager::class)->errors()), 'log' => Logs::recent($in) ?: 'No matching errors in the log.'], 'code'),
            new Tool('check_package', 'Check an extension or template', 'Look for problems without changing anything: PHP syntax of every file, manifest, requirements, missing files, missing database tables, recorded errors.', ['kind' => $kind, 'slug' => $slug], fn (array $in) => self::check(Packages::locate($in['kind'], $in['slug'])), 'code'),
            new Tool('list_files', 'List files', 'The files of an extension or template.', ['kind' => $kind, 'slug' => $slug, 'search' => ['type' => 'string', 'description' => 'Only paths containing this.']], function (array $in) {
                $files = Packages::files(Packages::locate($in['kind'], $in['slug']));
                if (($in['search'] ?? '') !== '') {
                    $files = array_values(array_filter($files, fn ($f) => stripos($f['path'], $in['search']) !== false));
                }

                return count($files)." files\n".implode("\n", array_map(fn ($f) => $f['path'].'  '.$f['size'], array_slice($files, 0, 800))).(count($files) > 800 ? "\n… use search to see the rest" : '');
            }, 'code'),
            new Tool('read_file', 'Read a file', 'A file of an extension or template with line numbers (the numbers and the tab after them are not part of the file).', [
                'kind' => $kind, 'slug' => $slug, 'path' => ['type' => 'string', 'required' => true], 'from_line' => ['type' => 'integer', 'default' => 1, 'minimum' => 1], 'lines' => ['type' => 'integer', 'default' => 600, 'minimum' => 1, 'maximum' => 1500],
            ], function (array $in) {
                $lines = preg_split('/\r\n|\n|\r/', Packages::read(Packages::locate($in['kind'], $in['slug']), $in['path'])) ?: [];
                $out = '';
                foreach (array_slice($lines, $in['from_line'] - 1, $in['lines'], true) as $i => $l) {
                    $out .= ($i + 1)."\t".mb_strimwidth($l, 0, 2000, ' …(long line)')."\n";
                }

                return "{$in['path']}: ".count($lines)." lines\n".$out;
            }, 'code'),
            new Tool('search_code', 'Search code', 'Find text (or a regular expression) in the files of one extension or template, or of all of them when slug is left out.', [
                'kind' => $kind, 'slug' => ['type' => 'string'], 'query' => ['type' => 'string', 'required' => true], 'regex' => ['type' => 'boolean', 'default' => false], 'files' => ['type' => 'string', 'description' => 'Only paths containing this, e.g. .php or src/'],
            ], fn (array $in) => self::search($in), 'code'),
            new Tool('change_files', 'Change files', 'Edit, create or delete files of an extension or template as one change. PHP and JSON are checked first. If the package is active, the site is opened afterwards and everything is put back when the change broke it. Old versions stay in the history.', [
                'kind' => $kind, 'slug' => $slug,
                'changes' => ['type' => 'array', 'required' => true, 'items' => ['type' => 'object', 'properties' => [
                    'path' => ['type' => 'string'], 'action' => ['type' => 'string', 'enum' => ['edit', 'write', 'delete'], 'description' => 'edit: replace "find" with "replace"; write: the whole file is "content" (new or replaced).'],
                    'find' => ['type' => 'string', 'description' => 'Exact text, once in the file.'], 'replace' => ['type' => 'string'], 'all' => ['type' => 'boolean', 'description' => 'Replace every place.'], 'content' => ['type' => 'string'],
                ], 'required' => ['path', 'action']]],
                'also_open' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'string'], 'description' => 'Pages that use this code, to test as well, e.g. ["/shop", "/admin/page/my-extension"].'],
            ], fn (array $in) => Packages::change(Packages::locate($in['kind'], $in['slug']), $in['changes'], array_slice(array_filter($in['also_open'], 'is_string'), 0, 5)), 'code', true, true),
            new Tool('package_history', 'Read history', 'Saved versions of an extension or template, or the revisions of one file.', ['kind' => $kind, 'slug' => $slug, 'path' => ['type' => 'string']], fn (array $in) => self::history($in), 'code'),
            new Tool('restore_package', 'Restore a version', 'Put a saved version of a whole extension or template back, or one file revision (ids from package_history). The current files are kept in the history first.', ['revision_id' => ['type' => 'integer', 'required' => true]], fn (array $in) => self::restore($in['revision_id']), 'code', true, true),
            new Tool('package_zip', 'Make a zip', 'Zip an extension or template (one folder named like the package, ready for the Marketplace) and get the link where the owner downloads it in the admin.', ['kind' => $kind, 'slug' => $slug], fn (array $in) => self::zip($in), 'code', true),
            new Tool('create_extension', 'Create an extension', 'Make a new, inactive extension with its manifest and main file; then write its code with change_files and switch it on.', ['name' => ['type' => 'string', 'required' => true], 'description' => ['type' => 'string', 'default' => ''], 'author' => ['type' => 'string', 'default' => '']], function (array $in) {
                Server::need('extensions.install');
                Server::need('extensions.edit_files');
                self::installsAllowed();
                foreach ($in as $v) {
                    if (preg_match('#[\r\n]|\*/|[\'"\\\\$]#', $v)) {
                        throw new ToolError('Use plain text without quotes, backslashes or $ for the name, description and author.');
                    }
                }
                $key = app(ExtensionManager::class)->scaffold($in['name'], $in['description'], $in['author'] ?: (string) (Account::user()->name ?? ''));

                return ['slug' => explode('/', $key)[0], 'main_file' => explode('/', $key)[1], 'active' => false];
            }, 'code', true),
            new Tool('switch_extension', 'Switch an extension on or off', 'Activate or deactivate an extension. Activating opens the site once and switches it off again if the site fails.', ['slug' => $slug, 'action' => ['type' => 'string', 'enum' => ['activate', 'deactivate'], 'required' => true]], fn (array $in) => self::switch($in), 'code', true),
            new Tool('search_directory', 'Search the directory', 'Find extensions or templates at boholwebcms.com that can be installed here.', ['kind' => $kind, 'search' => ['type' => 'string', 'required' => true]], fn (array $in) => app(PackageDirectory::class)->search($in['kind'], ['q' => $in['search']]), 'code', false, false, true),
            new Tool('install_package', 'Install from the directory', 'Install an extension or template from boholwebcms.com (inactive). Paid ones need their license key entered by the owner in the admin.', ['kind' => $kind, 'slug' => $slug], function (array $in) {
                Server::need($in['kind'].'s.install');
                self::installsAllowed();
                $key = self::friendly(fn () => app(PackageDirectory::class)->install($in['kind'], $in['slug']));

                return ['installed' => $key, 'active' => false];
            }, 'code', true, false, true),
            new Tool('update_package', 'Update an extension or template', 'Install the waiting update of an extension or template. The old version is kept in the history.', ['kind' => $kind, 'slug' => $slug], function (array $in) {
                Server::need($in['kind'].'s.update');
                self::installsAllowed();
                self::notSelf($in['slug']);

                return self::friendly(fn () => app(PackageUpdater::class)->install($in['kind'].':'.$in['slug']));
            }, 'code', true, false, true),
            new Tool('database_structure', 'Read the database structure', 'Tables with their columns (never any data), to check what an extension\'s code expects.', ['search' => ['type' => 'string', 'description' => 'Only tables containing this.']], function (array $in) {
                $out = [];
                $prefix = DB::getTablePrefix();
                foreach (Schema::getTables() as $t) {
                    $name = str_starts_with($t['name'], $prefix) ? substr($t['name'], strlen($prefix)) : $t['name'];
                    if (($in['search'] ?? '') === '' || stripos($name, $in['search']) !== false) {
                        $out[$name] = ($in['search'] ?? '') === '' ? implode(', ', Schema::getColumnListing($name)) : array_map(fn ($c) => $c['name'].' '.$c['type'].($c['nullable'] ? ' null' : ''), Schema::getColumns($name));
                    }
                }

                return ['prefix' => $prefix, 'driver' => DB::getDriverName(), 'tables' => $out];
            }, 'code'),
            new Tool('sdk_reference', 'Read the SDK', 'The exact methods of the developer API on this site (Hook, Panel, Content, Setting, Rest, Cron …). Without a class: the list of classes.', ['class' => ['type' => 'string']], fn (array $in) => self::sdk($in['class'] ?? ''), 'code'),
            new Tool('developer_guide', 'Read the developer guide', 'BoholwebCMS\'s guide for writing extensions and templates. Without arguments: its headings. Give a heading, or a search word to get the parts that mention it.', ['heading' => ['type' => 'string'], 'search' => ['type' => 'string']], fn (array $in) => self::guide($in), 'code'),
        ];
    }

    private static function installsAllowed(): void
    {
        if (config('cms.disallow_file_mods')) {
            throw new ToolError('Installing and updating is switched off on this site (CMS_DISALLOW_FILE_MODS).');
        }
    }

    private static function notSelf(string $slug): void
    {
        if ($slug === 'boholweb-mcp') {
            throw new ToolError('The connector can\'t do this to itself: it would cut the connection. The owner can, in the admin.');
        }
    }

    /** The CMS explains its refusals in plain sentences: pass them on as they are. */
    private static function friendly(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (\RuntimeException $e) {
            throw new ToolError(Redact::text($e->getMessage()));
        }
    }

    private static function packages(string $kind): array
    {
        Server::need($kind === 'extension' ? 'extensions.activate' : 'templates.switch');
        $updates = [];
        foreach (app(PackageUpdater::class)->available() as $id => $u) {
            $updates[is_string($id) ? $id : ''] = $u['version'] ?? ($u['new_version'] ?? '');
        }
        $out = [];
        if ($kind === 'template') {
            $tm = app(TemplateManager::class);
            foreach ($tm->all(true) as $slug => $t) {
                $out[] = array_filter(['slug' => $slug, 'name' => $t['name'], 'version' => $t['version'] ?? '', 'author' => $t['author'] ?? '', 'active' => $slug === $tm->activeSlug(), 'parent' => $t['parent'] ?? null, 'update' => $updates['template:'.$slug] ?? null], fn ($v) => $v !== null);
            }

            return $out;
        }
        $em = app(ExtensionManager::class);
        $errors = $em->errors();
        foreach ($em->all(true) as $key => $e) {
            $out[] = array_filter([
                'slug' => $e['slug'], 'name' => $e['name'], 'version' => $e['version'], 'author' => $e['author'], 'active' => $em->isActive($key),
                'needs' => $e['dependencies'] ?: null, 'problems' => array_column($em->requirementProblems($key, $em->isActive($key) ? 'update' : 'activate'), 'message') ?: null,
                'error' => isset($errors[$key]) ? Redact::text((string) $errors[$key]) : null, 'update' => $updates['extension:'.$e['slug']] ?? null,
            ], fn ($v) => $v !== null);
        }

        return $out;
    }

    private static function check(array $p): array
    {
        $found = [];
        $files = Packages::files($p);
        $paths = array_column($files, 'path');
        foreach ($paths as $f) {
            if (str_ends_with($f, '.php') && ($e = Recovery::syntaxErrorInFile($p['root'].'/'.$f))) {
                $found[] = 'PHP syntax: '.Redact::text($e);
            }
            if (str_ends_with($f, '.json') && json_decode((string) file_get_contents($p['root'].'/'.$f)) === null) {
                $found[] = "{$f} is not valid JSON.";
            }
        }
        if ($p['type'] === 'extension') {
            $em = app(ExtensionManager::class);
            array_push($found, ...array_column($em->requirementProblems($p['key'], $p['active'] ? 'update' : 'activate'), 'message'));
            isset($em->errors()[$p['key']]) && $found[] = 'Recorded: '.Redact::text((string) $em->errors()[$p['key']]);
            if ($p['folder']) {
                $m = in_array('extension.json', $paths, true) ? (array) json_decode((string) file_get_contents($p['root'].'/extension.json'), true) : null;
                $m === null && $found[] = 'extension.json is missing.';
                $head = substr((string) file_get_contents($em->get($p['key'])['file']), 0, 8192);
                if ($m && preg_match('/^[ \t\/*#@]*Version:\s*(\S+)/mi', $head, $v) && isset($m['version']) && $v[1] !== $m['version']) {
                    $found[] = "The version differs: {$m['version']} in extension.json, {$v[1]} in the main file.";
                }
            }
        } else {
            $t = app(TemplateManager::class)->get($p['slug']);
            foreach (['script', 'style'] as $k) {
                if (! empty($t[$k]) && ! is_file($p['root'].'/'.$t[$k])) {
                    $found[] = "{$t[$k]} is missing: the template has not been built.";
                }
            }
        }
        // Tables its own migrations create that aren't in the database.
        foreach (preg_grep('#^(migrations|database/migrations)/.+\.php$#', $paths) ?: [] as $f) {
            preg_match_all('/Schema::create\(\s*[\'"]([A-Za-z0-9_]+)[\'"]/', (string) file_get_contents($p['root'].'/'.$f), $m);
            foreach ($m[1] as $table) {
                if ($p['active'] && ! Schema::hasTable($table)) {
                    $found[] = "The database table {$table} is missing (made by {$f}). Deactivate and activate the extension to create it.";
                }
            }
        }

        return ['package' => $p['name'].' '.$p['version'], 'active' => $p['active'], 'files' => count($files), 'problems' => $found ?: 'None found.', 'recent_errors' => Logs::recent(['search' => '/'.$p['slug'].'/', 'level' => 'error', 'limit' => 5])];
    }

    private static function search(array $in): array
    {
        $q = $in['query'];
        if (trim($q) === '' || strlen($q) > 500) {
            throw new ToolError('Give a search text of up to 500 characters.');
        }
        $re = $in['regex'] ? '~'.str_replace('~', '\~', $q).'~iu' : '~'.preg_quote($q, '~').'~iu';
        if (@preg_match($re, '') === false) {
            throw new ToolError('That regular expression is not valid.');
        }
        $slugs = ($in['slug'] ?? '') !== '' ? [$in['slug']] : ($in['kind'] === 'extension' ? array_column(app(ExtensionManager::class)->all(), 'slug') : array_keys(app(TemplateManager::class)->all()));
        $hits = [];
        $more = false;
        $stop = microtime(true) + 20;
        foreach ($slugs as $slug) {
            $p = Packages::locate($in['kind'], $slug);
            foreach (Packages::files($p) as $f) {
                if ($f['size'] > Packages::MAX_FILE || ! app(\App\Cms\Extensions\FileEditor::class)->editable($f['path']) || str_contains($f['path'], '.min.')
                    || (($in['files'] ?? '') !== '' && stripos($f['path'], $in['files']) === false)) {
                    continue;
                }
                $n = 0;
                foreach (preg_split('/\r\n|\n|\r/', (string) file_get_contents($p['root'].'/'.$f['path'])) ?: [] as $i => $line) {
                    if (strlen($line) < 5000 && @preg_match($re, $line) === 1) {
                        $hits[] = (count($slugs) > 1 ? $slug.'/' : '').$f['path'].':'.($i + 1).': '.mb_strimwidth(trim($line), 0, 240, '…');
                        if (++$n >= 20) {
                            break;
                        }
                    }
                }
                if (count($hits) >= 150 || microtime(true) > $stop) {
                    $more = true;
                    break 2;
                }
            }
        }

        return ['matches' => $hits ?: 'Nothing found.'] + ($more ? ['note' => 'There is more: narrow the search with slug or files.'] : []);
    }

    private static function history(array $in): array
    {
        $p = Packages::locate($in['kind'], $in['slug']);
        Server::need($in['kind'].'s.'.(isset($in['path']) ? 'edit_files' : 'update'));
        $h = app(PackageHistory::class);
        $rows = isset($in['path']) ? $h->fileRevisions($p['type'], $p['slug'], $in['path']) : $h->snapshots($p['type'], $p['slug']);

        return ['now' => $p['version'], 'revisions' => $rows->take(30)->map(fn ($r) => array_filter(['id' => $r->id, 'saved' => (string) $r->created_at, 'version' => $r->version, 'size' => $r->size, 'note' => $r->note]))->values()->all()];
    }

    private static function restore(int $id): array
    {
        $r = PackageRevision::find($id) ?? throw new ToolError('There is no such revision. See package_history.');
        self::notSelf($r->slug);
        $p = Packages::locate($r->type, $r->slug);
        if ($r->kind === 'file') {
            $now = is_file(Packages::path($p, (string) $r->path)) ? Packages::read($p, (string) $r->path) : null;
            if ($now === $r->content) {
                return ['note' => 'The file already has this text.'];
            }

            return Packages::change($p, [['path' => $r->path, 'action' => 'write', 'content' => (string) $r->content]], []);
        }
        Server::need($r->type.'s.update');
        self::installsAllowed();
        $active = Probe::activeExtensions();
        $before = $p['active'] ? Probe::health() : null;
        $done = self::friendly(fn () => app(PackageHistory::class)->restoreSnapshot($r));
        $out = ['restored' => $done['name'], 'from' => $done['from'], 'to' => $done['to']];
        if ($p['active']) {
            $after = Probe::health();
            $new = $before['checked'] && ! $after['checked'] ? ['the site stopped answering'] : array_diff($after['problems'], $before['problems']);
            if ($new) {
                // The version from before this restore is now the newest one in the history.
                $undo = app(PackageHistory::class)->snapshots($r->type, $r->slug)->first();
                $undo && $undo->id !== $r->id && self::friendly(fn () => app(PackageHistory::class)->restoreSnapshot($undo));
                Probe::restoreActive($active);
                throw new ToolError('That version breaks the site ('.implode('; ', $new).'), so the current one was put back.');
            }
            $out['check'] = $after['checked'] ? ($after['problems'] ? 'Still failing: '.implode('; ', $after['problems']) : 'The site was opened and works.') : 'The server can\'t open its own address, so this was not tested.';
        }

        return $out;
    }

    private static function zip(array $in): array
    {
        $p = Packages::locate($in['kind'], $in['slug']);
        Server::need($in['kind'].'s.update');
        $h = app(PackageHistory::class);
        $s = $h->snapshot($p['type'], $p['slug'], 'Zip made by a connected app') ?? $h->snapshots($p['type'], $p['slug'])->first();
        if (! $s || ! is_file(storage_path('app/'.$s->archive))) {
            throw new ToolError('The zip could not be made. Saved versions may be switched off in Configuration → Writing.');
        }

        return ['package' => $p['name'].' '.$p['version'], 'size' => $s->size, 'download' => Plugin::base().'/admin/package-history/snapshots/'.$s->id.'/download', 'note' => 'The owner opens this link while signed in to the admin.'];
    }

    private static function switch(array $in): array
    {
        Server::need('extensions.activate');
        $p = Packages::locate('extension', $in['slug']);
        $em = app(ExtensionManager::class);
        if ($in['action'] === 'deactivate') {
            self::notSelf($p['slug']);
            self::friendly(fn () => $em->deactivate($p['key']));
        } else {
            self::friendly(fn () => $em->activateWithDependencies($p['key']));
        }

        return ['extension' => $p['name'], 'active' => in_array($p['key'], Probe::activeExtensions(), true)];
    }

    private static function sdk(string $class): array|string
    {
        $classes = [];
        foreach (glob(app_path('Sdk/*.php')) ?: [] as $f) {
            $classes[] = basename($f, '.php');
        }
        if ($class === '') {
            return ['namespace' => 'App\\Sdk', 'classes' => $classes];
        }
        $name = ltrim(strrchr('\\'.$class, '\\'), '\\');
        if (! in_array($name, $classes, true)) {
            throw new ToolError('No such class. There are: '.implode(', ', $classes).'.');
        }
        $r = new \ReflectionClass('App\\Sdk\\'.$name);
        $tidy = fn ($d) => trim(preg_replace(['#^\s*/\*\*|\*/\s*$#', '/^[ \t]*\* ?/m'], '', (string) $d) ?? '');
        $out = 'App\\Sdk\\'.$name."\n".$tidy($r->getDocComment())."\n";
        $src = file((string) $r->getFileName()) ?: [];
        foreach ($r->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
            if ($m->class !== $r->getName() || str_starts_with($m->name, '__') || str_contains((string) $m->getDocComment(), '@internal')) {
                continue;
            }
            $sig = '';
            for ($i = $m->getStartLine() - 1; $i < $m->getEndLine() && ! str_contains($sig, '{'); $i++) {
                $sig .= trim($src[$i]).' ';
            }
            $out .= "\n".($m->getDocComment() ? '// '.str_replace("\n", "\n// ", $tidy($m->getDocComment()))."\n" : '').trim(explode('{', $sig)[0])."\n";
        }

        return $out;
    }

    private static function guide(array $in): array|string
    {
        $text = (string) @file_get_contents(base_path('README.md'));
        if ($text === '') {
            throw new ToolError('The guide (README.md) is not on this server. Use sdk_reference.');
        }
        $parts = preg_split('/^(?=#{2,4} )/m', $text) ?: [];
        $title = fn ($p) => trim(strtok($p, "\n"), "# \t");
        if (($in['heading'] ?? '') !== '') {
            foreach ($parts as $i => $p) {
                if (strcasecmp($title($p), trim($in['heading'], "# \t")) === 0) {
                    $level = strspn($p, '#');
                    for ($j = $i + 1; $j < count($parts) && strspn($parts[$j], '#') > $level; $j++) {
                        $p .= $parts[$j];
                    }

                    return $p;
                }
            }
            throw new ToolError('No such heading. Call developer_guide without arguments to see them.');
        }
        if (($in['search'] ?? '') !== '') {
            $hits = array_values(array_filter($parts, fn ($p) => stripos($p, $in['search']) !== false));

            return $hits ? implode("\n", array_map(fn ($p) => mb_strimwidth($p, 0, 6000, "\n… (read the heading for the rest)\n"), array_slice($hits, 0, 6))) : 'Nothing in the guide mentions that.';
        }

        return ['headings' => array_values(array_map(fn ($p) => str_repeat('  ', max(0, strspn($p, '#') - 2)).$title($p), array_filter($parts, fn ($p) => str_starts_with($p, '##'))))];
    }
}
