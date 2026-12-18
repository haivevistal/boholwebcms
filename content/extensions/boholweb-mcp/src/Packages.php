<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use App\Cms\Extensions\ExtensionManager;
use App\Cms\Extensions\FileEditor;
use App\Cms\Extensions\PackageHistory;
use App\Cms\Extensions\TemplateManager;
use App\Cms\Support\AssetPublisher;
use App\Sdk\Hook;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** The files of one installed extension or template. Every path stays inside its folder. */
final class Packages
{
    public const MAX_FILE = 1024 * 1024;

    private const SKIP = ['node_modules', 'vendor', '.git'];

    public static function locate(string $kind, string $slug): array
    {
        $p = preg_match('/^[A-Za-z0-9_.-]{1,100}$/', $slug) ? app(PackageHistory::class)->locate($kind, $slug) : null;
        if (! $p) {
            throw new ToolError("There is no installed {$kind} \"{$slug}\". See list_packages.");
        }
        $p['root'] = rtrim(str_replace('\\', '/', realpath($p['root']) ?: $p['root']), '/');
        $p['active'] = $kind === 'extension' ? app(ExtensionManager::class)->isActive($p['key']) : in_array($slug, array_column(app(TemplateManager::class)->stack(), 'slug'), true);

        return $p;
    }

    /** @return list<array{path: string, size: int}> */
    public static function files(array $p): array
    {
        if (! $p['folder']) {
            return [['path' => basename($p['base']), 'size' => (int) filesize($p['base'])]];
        }
        $out = [];
        $walk = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($p['root'], \FilesystemIterator::SKIP_DOTS),
            fn ($f) => ! $f->isLink() && $f->getFilename()[0] !== '.' && ! ($f->isDir() && in_array($f->getFilename(), self::SKIP, true))
        ));
        foreach ($walk as $f) {
            $out[] = ['path' => substr(str_replace('\\', '/', $f->getPathname()), strlen($p['root']) + 1), 'size' => $f->getSize()];
            if (count($out) >= 20000) {
                break;
            }
        }
        sort($out);

        return $out;
    }

    /** A relative path inside the package → the real one. The file may not exist yet. */
    public static function path(array $p, string $relative): string
    {
        $r = str_replace('\\', '/', $relative);
        $parts = explode('/', $r);
        if ($r === '' || strlen($r) > 250 || preg_match('/[\x00-\x1f:*?"<>|]/', $r) || array_filter($parts, fn ($s) => $s === '' || $s[0] === '.' || in_array($s, self::SKIP, true))) {
            throw new ToolError("\"{$relative}\" is not a usable path. Give it relative to the package folder, such as src/Admin.php.");
        }
        if (! $p['folder'] && $r !== basename($p['base'])) {
            throw new ToolError('This extension is a single file: '.basename($p['base']).'.');
        }
        if (! app(FileEditor::class)->editable($r)) {
            throw new ToolError("\"{$relative}\" is not a text file this site lets people edit.");
        }
        // Walk up to the deepest folder that exists and make sure no link leads out of the package.
        $full = $dir = $p['root'].'/'.$r;
        while (! file_exists($dir) && ! is_link($dir)) {
            $dir = dirname($dir);
        }
        $real = str_replace('\\', '/', (string) realpath($dir));
        if ($real !== $p['root'] && ! str_starts_with($real, $p['root'].'/')) {
            throw new ToolError("\"{$relative}\" leads outside the package.");
        }

        return $full;
    }

    public static function read(array $p, string $relative): string
    {
        $full = self::path($p, $relative);
        if (! is_file($full)) {
            throw new ToolError("There is no file \"{$relative}\" in {$p['slug']}. See list_files.");
        }
        if (filesize($full) > self::MAX_FILE) {
            throw new ToolError("\"{$relative}\" is larger than 1 MB.");
        }

        return (string) file_get_contents($full);
    }

    /**
     * Apply a set of edits as one change: check everything first, then write, then open the site; if the change broke
     * it, put every file back.
     *
     * @param list<array> $changes
     */
    public static function change(array $p, array $changes, array $alsoOpen): array
    {
        Server::need($p['type'].'s.edit_files');
        if (config('cms.disallow_file_edit')) {
            throw new ToolError('File editing is switched off on this site (CMS_DISALLOW_FILE_EDIT).');
        }
        if ($p['slug'] === 'boholweb-mcp') {
            throw new ToolError('The connector can\'t change itself: a mistake would cut the connection.');
        }
        $plan = self::plan($p, $changes);
        foreach ($alsoOpen as $path) {
            Probe::url((string) $path);
        }

        $runs = array_filter(array_keys($plan), fn ($f) => preg_match('/\.(php|json)$/', $f));
        $check = $p['active'] && $runs;
        $before = $check ? Probe::health($alsoOpen) : null;
        $active = Probe::activeExtensions();

        $history = app(PackageHistory::class);
        try {
            // One full copy per extension and day; every single file also keeps its own revisions.
            if (Cache::add('bwmcp:snapshot:'.$p['type'].':'.$p['slug'], 1, 86400)) {
                $history->snapshot($p['type'], $p['slug'], 'Before changes by a connected app');
            }
            foreach ($plan as $file => $c) {
                $c['old'] !== null && $history->beforeEdit($p['type'], $p['slug'], $file, $c['old']);
            }
        } catch (Throwable $e) {
            report($e);
        }

        $done = [];
        $finished = false;
        // If this very process dies half-way (memory, time limit), put the files back on the way out.
        register_shutdown_function(static function () use (&$done, &$finished, $p, $active) {
            if (! $finished && $done) {
                foreach ($done as $file => $old) {
                    try {
                        self::put($p, $file, $old);
                    } catch (Throwable) {
                    }
                }
                Probe::restoreActive($active);
            }
        });
        try {
            foreach ($plan as $file => $c) {
                $done[$file] = $c['old'];
                self::put($p, $file, $c['new']);
            }
        } catch (Throwable $e) {
            foreach ($done as $file => $old) {
                self::put($p, $file, $old);
            }
            $finished = true;
            throw $e instanceof ToolError ? $e : new ToolError('The files could not be written: '.$e->getMessage());
        }
        self::refresh($p);

        $note = 'Not opened: this '.$p['type'].' is not active.';
        if ($p['active']) {
            $note = 'Only styles, scripts or text changed, so the site was not opened. Look with view_page.';
        }
        $after = null;
        if ($check) {
            $after = Probe::health($alsoOpen);
            $new = array_values(array_diff($after['problems'], $before['problems']));
            if ($before['checked'] && ! $after['checked']) {
                $new = ['the site stopped answering'];
            }
            if ($new) {
                foreach ($done as $file => $old) {
                    self::put($p, $file, $old);
                }
                self::refresh($p);
                Probe::restoreActive($active);
                $finished = true;
                throw new ToolError("The change broke the site, so every file was put back.\nWhat happened: ".implode('; ', $new).".\n"
                    .($after['errors'] ? 'Logged: '.json_encode($after['errors'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : 'Nothing was logged.'));
            }
            $note = ! $after['checked'] ? 'The server can\'t open its own address, so this was NOT tested. Ask the person to check the site now; restore_package undoes it.'
                : ($after['problems'] ? 'The site had this problem before and still has it: '.implode('; ', $after['problems']) : 'The site was opened and still works.');
        }
        $finished = true;
        foreach ($plan as $file => $c) {
            try {
                $c['new'] !== null && $history->recordFile($p['type'], $p['slug'], $file, $c['new'], 'By a connected app');
                Hook::trigger('file_editor:saved:'.$p['type'], $p['key'], $file);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $out = ['changed' => array_map(fn ($c) => $c['new'] === null ? 'deleted' : ($c['old'] === null ? 'created' : 'changed'), $plan), 'check' => $note];
        if ($after && $after['errors']) {
            $out['logged_errors'] = $after['errors'];
        }
        if ($p['type'] === 'template' && array_filter(array_keys($plan), fn ($f) => str_starts_with($f, 'src/'))) {
            $out['note'] = 'Files in src/ show only after the template is built (npm run build:templates -- '.$p['slug'].' on a computer with the CMS source).';
        }

        return $out;
    }

    /** @return array<string, array{old: ?string, new: ?string}> */
    private static function plan(array $p, array $changes): array
    {
        if (! $changes || count($changes) > 60) {
            throw new ToolError('Send 1 to 60 changes.');
        }
        $plan = [];
        foreach ($changes as $i => $c) {
            $c = is_array($c) ? $c : [];
            $file = is_string($c['path'] ?? null) ? ltrim(str_replace('\\', '/', $c['path']), '/') : '';
            $full = self::path($p, $file);
            $plan[$file] ??= ['old' => is_file($full) ? self::read($p, $file) : null, 'new' => is_file($full) ? self::read($p, $file) : null];
            $now = $plan[$file]['new'];
            switch ($c['action'] ?? '') {
                case 'edit':
                    $find = is_string($c['find'] ?? null) ? $c['find'] : '';
                    if ($now === null || $find === '' || ! is_string($c['replace'] ?? null)) {
                        throw new ToolError("Change {$i} ({$file}): an edit needs an existing file, \"find\" and \"replace\". Nothing was changed.");
                    }
                    // Files with Windows line ends: match what read_file showed.
                    if (str_contains($now, "\r\n") && ! str_contains($find, "\r\n")) {
                        $find = str_replace("\n", "\r\n", $find);
                        $c['replace'] = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $c['replace']));
                    }
                    $n = substr_count($now, $find);
                    if ($n === 0 || ($n > 1 && empty($c['all']))) {
                        throw new ToolError("Change {$i} ({$file}): the text to find ".($n ? "is there {$n} times. Include more lines around it, or set all to true." : 'is not in the file. Read it again and copy the text exactly.').' Nothing was changed.');
                    }
                    $plan[$file]['new'] = str_replace($find, $c['replace'], $now);
                    break;
                case 'write':
                    if (! is_string($c['content'] ?? null)) {
                        throw new ToolError("Change {$i} ({$file}): \"write\" needs \"content\". Nothing was changed.");
                    }
                    $plan[$file]['new'] = $c['content'];
                    break;
                case 'delete':
                    if ($now === null) {
                        throw new ToolError("Change {$i}: there is no file \"{$file}\" to delete. Nothing was changed.");
                    }
                    if (in_array($p['root'].'/'.$file, [str_replace('\\', '/', (string) (app(ExtensionManager::class)->get($p['key'])['file'] ?? ''))], true) || in_array($file, ['extension.json', 'template.json'], true)) {
                        throw new ToolError("\"{$file}\" is what makes this a package and can't be deleted.");
                    }
                    $plan[$file]['new'] = null;
                    break;
                default:
                    throw new ToolError("Change {$i} ({$file}): action must be edit, write or delete.");
            }
        }
        $editor = app(FileEditor::class);
        foreach ($plan as $file => $c) {
            if ($c['new'] === $c['old']) {
                unset($plan[$file]);
                continue;
            }
            if ($c['new'] === null) {
                continue;
            }
            if (strlen($c['new']) > self::MAX_FILE) {
                throw new ToolError("\"{$file}\" would be larger than 1 MB. Nothing was changed.");
            }
            if (str_ends_with($file, '.php')) {
                try {
                    $editor->lint($c['new']);
                } catch (Throwable $e) {
                    throw new ToolError("{$file}: ".preg_replace('/ — file was not saved\.$/', '', $e->getMessage()).'. Nothing was changed.');
                }
            }
            if (str_ends_with($file, '.json') && json_decode($c['new']) === null && strtolower(trim($c['new'])) !== 'null') {
                throw new ToolError("{$file} is not valid JSON (".json_last_error_msg().'). Nothing was changed.');
            }
        }
        if (! $plan) {
            throw new ToolError('These changes leave every file as it is.');
        }

        return $plan;
    }

    private static function put(array $p, string $file, ?string $contents): void
    {
        $full = self::path($p, $file);
        if ($contents === null) {
            if (is_file($full) && ! @unlink($full)) {
                throw new ToolError("{$file} could not be deleted. Check the file permissions.");
            }
        } else {
            if (! is_dir(dirname($full)) && ! @mkdir(dirname($full), 0755, true) && ! is_dir(dirname($full))) {
                throw new ToolError('The folder for '.$file.' could not be created. Check the file permissions.');
            }
            $mode = is_file($full) ? fileperms($full) & 0777 : 0644;
            $tmp = dirname($full).'/.bwmcp-'.bin2hex(random_bytes(6));
            if (@file_put_contents($tmp, $contents) !== strlen($contents) || ! @chmod($tmp, $mode) || ! @rename($tmp, $full)) {
                @unlink($tmp);
                throw new ToolError("{$file} could not be written. Check the file permissions.");
            }
        }
        clearstatcache(true, $full);
        function_exists('opcache_invalidate') && @opcache_invalidate($full, true);
    }

    private static function refresh(array $p): void
    {
        app($p['type'] === 'extension' ? ExtensionManager::class : TemplateManager::class)->all(true);
        try {
            AssetPublisher::flush();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
