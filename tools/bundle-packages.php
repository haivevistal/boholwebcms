<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/*
|--------------------------------------------------------------------------
| php tools/bundle-packages.php [--root=/path/to/project]
|--------------------------------------------------------------------------
| Packs the official extensions and templates in content/ (author
| BoholwebWP) into resources/bundled/*.zip with a bundled.json index.
|
| Core updates replace resources/ but never touch content/, so these copies
| are how an updated site gets matching versions of Aurora, Minimal Journal,
| Simple Shop … (see App\Cms\Extensions\BundledPackages). `php tools/release.php
| build` runs this automatically; run it yourself after changing a bundled
| package and building it (npm run build:all).
*/

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (! class_exists(ZipArchive::class)) {
    fwrite(STDERR, "The PHP zip extension is required.\n");
    exit(1);
}

$root = dirname(__DIR__);
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--root=')) {
        $root = rtrim(substr($arg, 7), '/\\');
    }
}
$out = $root.'/resources/bundled';
$author = 'BoholwebWP';

@mkdir($out, 0755, true);
foreach (glob($out.'/*.zip') ?: [] as $old) {
    unlink($old);
}

function bundleHeader(string $file, string $name): string
{
    $head = (string) file_get_contents($file, false, null, 0, 8192);

    return preg_match('/^[ \t\/*#@]*'.preg_quote($name, '/').':(.*)$/mi', $head, $m) ? trim(preg_replace('/\s*(?:\*\/|\?>).*/', '', $m[1])) : '';
}

$packages = [];

foreach (glob($root.'/content/templates/*/template.json') ?: [] as $manifest) {
    $data = json_decode((string) file_get_contents($manifest), true);
    if (! is_array($data) || ($data['author'] ?? '') !== $author) {
        continue;
    }
    $dir = dirname($manifest);
    if (is_dir($dir.'/src') && ! is_file($dir.'/dist/template.js')) {
        fwrite(STDERR, '  ! '.basename($dir)." is not built (npm run build:all) — skipped.\n");

        continue;
    }
    $packages[] = ['type' => 'template', 'slug' => basename($dir), 'name' => (string) $data['name'], 'version' => (string) ($data['version'] ?? ''), 'requires' => (string) ($data['requires'] ?? ''), 'dir' => $dir];
}

foreach (glob($root.'/content/extensions/*', GLOB_ONLYDIR) ?: [] as $dir) {
    $main = $dir.'/'.basename($dir).'.php';
    if (! is_file($main) || bundleHeader($main, 'Author') !== $author) {
        continue;
    }
    $packages[] = ['type' => 'extension', 'slug' => basename($dir), 'name' => bundleHeader($main, 'Extension Name') ?: basename($dir), 'version' => bundleHeader($main, 'Version'), 'requires' => bundleHeader($main, 'Requires CMS'), 'dir' => $dir];
}

$index = [];
foreach ($packages as $pkg) {
    $file = $pkg['type'].'-'.$pkg['slug'].'.zip';
    $zip = new ZipArchive;
    if ($zip->open($out.'/'.$file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fwrite(STDERR, "Could not write {$file}\n");
        exit(1);
    }
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($pkg['dir'], FilesystemIterator::SKIP_DOTS),
        fn (SplFileInfo $f) => ! $f->isLink() && ! in_array($f->getFilename(), ['node_modules', '.DS_Store', 'Thumbs.db', '.git', '.github', '.gitlab', '.gitlab-ci.yml', '.gitattributes', '.gitmodules', '.circleci', '.husky', '.idea', '.vscode', '.editorconfig'], true),
    ), RecursiveIteratorIterator::SELF_FIRST);
    $zip->addEmptyDir($pkg['slug']);
    foreach ($it as $f) {
        $rel = $pkg['slug'].'/'.str_replace('\\', '/', substr($f->getPathname(), strlen($pkg['dir']) + 1));
        $f->isDir() ? $zip->addEmptyDir($rel) : $zip->addFile($f->getPathname(), $rel);
    }
    $zip->close();

    $index[] = [
        'type' => $pkg['type'],
        'slug' => $pkg['slug'],
        'name' => $pkg['name'],
        'version' => $pkg['version'],
        'requires' => $pkg['requires'],
        'file' => $file,
        'sha256' => hash_file('sha256', $out.'/'.$file),
    ];
    echo "  ✓ {$pkg['type']} {$pkg['slug']} {$pkg['version']}\n";
}

file_put_contents($out.'/bundled.json', json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
echo '  '.count($index)." bundled package(s) → resources/bundled/\n";
