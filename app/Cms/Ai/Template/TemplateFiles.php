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
 * The only place BoholwebAI writes files. It can write inside content/templates/{slug} of templates it created
 * itself (marked with .boholwebai.json), only to an allow-list of text file types, never into dist/ (the build
 * writes that) and never PHP other than functions.php. Other templates are read-only.
 */
final class TemplateFiles
{
    public const MARKER = '.boholwebai.json';

    /** Paths the AI may write (relative to the template folder). */
    private const WRITE_PATTERNS = [
        '#^template\.json$#',
        '#^functions\.php$#',
        '#^(README|CHANGELOG)\.md$#',
        '#^screenshot\.svg$#',
        '#^src(/[a-z0-9_-]+){0,3}/[A-Za-z0-9_.-]+\.(jsx|js|css|json)$#',
        '#^assets(/[a-z0-9_-]+){0,3}/[A-Za-z0-9_.-]+\.(css|js|svg|json)$#',
        '#^languages/[A-Za-z0-9_.-]+\.json$#',
    ];

    /** Extra paths that may be read from any template (for learning the format). */
    private const READ_PATTERNS = [
        '#^(src|assets|languages)(/[A-Za-z0-9_.-]+){1,5}$#',
    ];

    private const TEXT_EXT = ['json', 'php', 'md', 'svg', 'jsx', 'js', 'css', 'txt', 'mjs', 'ts', 'tsx'];

    public function __construct(
        private string $root,
        private int $maxFileBytes = 400_000,
        private int $maxFiles = 120,
    ) {
        $this->root = rtrim($root, '/\\');
    }

    public static function validSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9-]{1,47}$/', $slug);
    }

    public function dir(string $slug): string
    {
        if (! self::validSlug($slug)) {
            throw new TemplateFileException("Invalid template slug \"{$slug}\": use lowercase letters, digits and dashes (2–48 characters).");
        }

        return $this->root.DIRECTORY_SEPARATOR.$slug;
    }

    public function exists(string $slug): bool
    {
        return self::validSlug($slug) && is_dir($this->dir($slug));
    }

    public function isAiTemplate(string $slug): bool
    {
        return $this->exists($slug) && is_file($this->dir($slug).DIRECTORY_SEPARATOR.self::MARKER);
    }

    public function marker(string $slug): array
    {
        if (! $this->isAiTemplate($slug)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($this->dir($slug).DIRECTORY_SEPARATOR.self::MARKER), true);

        return is_array($data) ? $data : [];
    }

    /** Create an empty template folder owned by BoholwebAI. */
    public function create(string $slug, array $marker): void
    {
        $dir = $this->dir($slug);
        if (is_dir($dir) && ! $this->isAiTemplate($slug)) {
            throw new TemplateFileException("A template named \"{$slug}\" already exists and was not made by BoholwebAI. Choose another slug.");
        }
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new TemplateFileException("Could not create {$dir}. Is content/templates writable?");
        }
        $existing = $this->marker($slug);
        file_put_contents(
            $dir.DIRECTORY_SEPARATOR.self::MARKER,
            json_encode($marker + $existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    /** Normalise a relative path and reject anything that could leave the folder. */
    public static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = preg_replace('#^\./+#', '', $path);
        if ($path === '' || str_starts_with($path, '/') || preg_match('#(^|/)\.\.?(/|$)#', $path)
            || preg_match('#[\x00-\x1f:*?"<>|]#', $path) || str_contains($path, '//')) {
            throw new TemplateFileException("Invalid path \"{$path}\".");
        }

        return $path;
    }

    public static function writable(string $path): bool
    {
        foreach (self::WRITE_PATTERNS as $re) {
            if (preg_match($re, $path)) {
                return true;
            }
        }

        return false;
    }

    public static function readable(string $path): bool
    {
        if (self::writable($path)) {
            return true;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (! in_array($ext, self::TEXT_EXT, true)) {
            return false;
        }
        foreach (self::READ_PATTERNS as $re) {
            if (preg_match($re, $path)) {
                return true;
            }
        }

        return false;
    }

    public function write(string $slug, string $path, string $content): int
    {
        $path = self::normalize($path);
        if (! $this->isAiTemplate($slug)) {
            throw new TemplateFileException("Template \"{$slug}\" was not created by BoholwebAI, so its files can't be changed. Create a new template with create_template.");
        }
        if (! self::writable($path)) {
            throw new TemplateFileException("\"{$path}\" is not an allowed template file. Allowed: template.json, functions.php, README.md, screenshot.svg, src/**/*.{jsx,js,css,json}, assets/**/*.{css,js,svg,json}, languages/*.json. dist/ is written by build_template.");
        }
        if (strlen($content) > $this->maxFileBytes) {
            throw new TemplateFileException("\"{$path}\" is ".strlen($content)." bytes; the limit is {$this->maxFileBytes}. Split it into smaller files.");
        }
        if (! mb_check_encoding($content, 'UTF-8')) {
            throw new TemplateFileException("\"{$path}\" is not valid UTF-8 text.");
        }
        $full = $this->dir($slug).'/'.$path;
        if (! is_file($full) && count($this->list($slug)) >= $this->maxFiles) {
            throw new TemplateFileException("The template already has {$this->maxFiles} files.");
        }
        $parent = dirname($full);
        if (! is_dir($parent) && ! @mkdir($parent, 0755, true) && ! is_dir($parent)) {
            throw new TemplateFileException("Could not create folder for {$path}.");
        }
        // Resolve symlinks: the real parent must still be inside the template folder.
        $realDir = realpath($this->dir($slug));
        $realParent = realpath($parent);
        if ($realDir === false || $realParent === false || ! str_starts_with($realParent.'/', $realDir.'/')) {
            throw new TemplateFileException("\"{$path}\" points outside the template folder.");
        }
        if (is_link($full)) {
            throw new TemplateFileException("\"{$path}\" is a symlink.");
        }

        return (int) file_put_contents($full, $content, LOCK_EX);
    }

    public function read(string $slug, string $path, int $maxBytes = 200_000): string
    {
        $path = self::normalize($path);
        if (! $this->exists($slug)) {
            throw new TemplateFileException("Template \"{$slug}\" does not exist.");
        }
        if (! self::readable($path)) {
            throw new TemplateFileException("\"{$path}\" can't be read with this tool.");
        }
        $full = $this->dir($slug).'/'.$path;
        $real = realpath($full);
        $realDir = realpath($this->dir($slug));
        if ($real === false || ! is_file($real) || ! str_starts_with($real, $realDir.'/')) {
            throw new TemplateFileException("\"{$path}\" does not exist in \"{$slug}\".");
        }
        $data = (string) file_get_contents($real, false, null, 0, $maxBytes + 1);
        if (strlen($data) > $maxBytes) {
            $data = substr($data, 0, $maxBytes)."\n/* … truncated at {$maxBytes} bytes … */";
        }

        return $data;
    }

    /** @return list<array{path:string,bytes:int}> */
    public function list(string $slug): array
    {
        $dir = $this->dir($slug);
        if (! is_dir($dir)) {
            return [];
        }
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            /** @var \SplFileInfo $file */
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
            if (str_starts_with($rel, 'node_modules/') || $rel === self::MARKER) {
                continue;
            }
            $out[] = ['path' => $rel, 'bytes' => $file->getSize()];
            if (count($out) > 500) {
                break;
            }
        }
        usort($out, fn ($a, $b) => strcmp($a['path'], $b['path']));

        return $out;
    }

    public function delete(string $slug, string $path): void
    {
        $path = self::normalize($path);
        if (! $this->isAiTemplate($slug) || ! self::writable($path)) {
            throw new TemplateFileException("\"{$path}\" can't be deleted.");
        }
        $full = $this->dir($slug).'/'.$path;
        if (is_file($full) && ! is_link($full)) {
            unlink($full);
        }
    }

    /** Delete a whole BoholwebAI template folder (discarding a draft). */
    public function removeTemplate(string $slug): void
    {
        if (! $this->isAiTemplate($slug)) {
            throw new TemplateFileException("Only templates made by BoholwebAI can be removed here.");
        }
        $dir = $this->dir($slug);
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            $f->isDir() && ! $f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}
