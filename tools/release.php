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
| Release tool — run on YOUR computer, not on the sites.
|--------------------------------------------------------------------------
|   php tools/release.php keygen
|       Creates your signing key pair (once). The secret key is saved to
|       ~/.boholwebcms/release.key — keep it private and backed up. Paste the
|       printed public key into config/cms.php → updates.public_keys.
|
|   php tools/release.php build [--key=PATH] [--out=DIR] [--base-url=URL]
|                               [--requires-from=X.Y.Z] [--allow-dev]
|       Packs the current folder into boholwebcms-<version>.zip (vendor/ and
|       built assets included), signs it and writes latest.json +
|       releases.json. Upload everything in the output folder (default
|       release/versions/) to https://boholwebcms.com/versions/.
|       Before building: bump 'version' in config/cms.php, add a CHANGELOG.md
|       entry, then run `composer install --no-dev -o` and `npm run build:all`.
|
|   php tools/release.php manifest <folder> [--force]
|       Writes extension.json for an extension that only has a file header
|       (name, version, cms min/max, php, dependencies). Check and edit it,
|       e.g. "cms": {"min": "2.2.0", "max": "3.x"},
|            "dependencies": {"entry-fields": "^1.5"}.
|       package and publish validate the manifest and put cms + dependencies
|       into the feed, so sites check compatibility before installing/updating.
|
|   php tools/release.php package <folder> [--key=PATH] [--out=DIR] [--changelog=TEXT]
|       Packs one extension or template folder, e.g.
|         php tools/release.php package content/extensions/my-extension
|       into packages/<slug>-<version>.zip, signs it and adds it to
|       packages.json. Sites update packages whose "Update Feed" points at
|       boholwebcms.com from that file (Dashboard → System Updates). Bump the
|       package's Version first; release notes come from a "## <version>"
|       section in the package's CHANGELOG.md, or --changelog.
|
|   php tools/release.php publish <folder> [--key=PATH] [--out=DIR] [--changelog=TEXT] [--force]
|       Adds an extension or template to the public directory, e.g.
|         php tools/release.php publish content/extensions/flexibuild
|         php tools/release.php publish content/templates/aurora
|       into release/extensions/ (or release/templates/): <slug>/<slug>-<version>.zip,
|       its icon (icon.svg|png in the extension folder) or screenshot, a signed
|       entry in packages.json, and static index.html pages to browse and
|       download. Upload the folder to https://boholwebcms.com/extensions/ (or
|       /templates/). Sites install from Extensions → Add New Extension and
|       Design and Branding → Templates → Add New Template, and sites that have the
|       package (same folder and Author) get its updates on the Extensions /
|       Templates screens. Optional extension headers: "Tags: a, b",
|       "Tested up to: 2.2".
|       Paid packages: add --paid [--price="$49"] [--buy-url=https://…] (or the
|       headers "License Type: Paid", "Price:", "Buy URL:"). The zip then goes
|       to release/private/ for the License Manager on boholwebcms.com, and the
|       directory shows a Buy button instead of a download.
|
|   php tools/release.php directory-key <public key>[,<another>] [--out=DIR]
|       Vouch for the directory signing key(s) of the Marketplace extension on
|       boholwebcms.com: writes release/versions/directory-keys.json, signed with
|       your release key. Upload it to boholwebcms.com/versions/. Sites then
|       accept directory packages signed with those keys (never core updates).
|       List every key that should stay valid; a key left out is revoked.
|
|   php tools/release.php verify [--out=DIR]
|       Re-checks the zip in the output folder against latest.json and the
|       public keys in config/cms.php — exactly what sites will do.
|
|   php tools/release.php verify --url=https://boholwebcms.com/versions/latest.json
|       The same check against what is ONLINE, after uploading. Explains a
|       "checksum mismatch" (incomplete or text-mode upload, zip from another
|       build, CDN cache).
*/

require __DIR__.'/../app/Cms/Updates/ReleaseSignature.php';
require __DIR__.'/../app/Cms/Support/VersionConstraint.php';
require __DIR__.'/../app/Cms/Extensions/Manifest.php';
require __DIR__.'/../app/Cms/Updates/DirectoryKeys.php';

use App\Cms\Extensions\Manifest;
use App\Cms\Updates\DirectoryKeys;
use App\Cms\Updates\ReleaseSignature;

if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}

$args = array_slice($argv, 1);
$command = $args[0] ?? 'help';
$opts = [];
foreach (array_slice($args, 1) as $arg) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $arg, $m)) {
        $opts[$m[1]] = $m[2] ?? true;
    }
}

$root = realpath($opts['root'] ?? dirname(__DIR__)) ?: exit("Project folder not found.\n");
$home = getenv('HOME') ?: getenv('USERPROFILE') ?: $root;
$keyFile = $opts['key'] ?? getenv('BOHOLWEBCMS_RELEASE_KEY') ?: $home.'/.boholwebcms/release.key';
$outDir = $opts['out'] ?? $root.'/release/versions';

function fail(string $message): never
{
    fwrite(STDERR, "\n  ✗ {$message}\n\n");
    exit(1);
}
function ok(string $message): void
{
    echo "  ✓ {$message}\n";
}

/** Public keys currently listed in config/cms.php (updates.public_keys). */
function configuredKeys(string $root): array
{
    $config = (string) @file_get_contents($root.'/config/cms.php');
    if (! preg_match("/'public_keys'\s*=>\s*array_filter\(\[(.*?)\]\)/s", $config, $m) && ! preg_match("/'public_keys'\s*=>\s*\[(.*?)\]/s", $config, $m)) {
        return [];
    }
    preg_match_all("/'([A-Za-z0-9+\/=]{40,})'/", $m[1], $keys);

    return $keys[1];
}

function projectVersion(string $root): string
{
    $config = (string) @file_get_contents($root.'/config/cms.php');

    return preg_match("/'version'\s*=>\s*'([^']+)'/", $config, $m) ? $m[1] : fail('Could not read the version from config/cms.php.');
}

function changelogFor(string $root, string $version): string
{
    $log = (string) @file_get_contents($root.'/CHANGELOG.md');
    if (preg_match('/^##\s*\[?'.preg_quote($version, '/').'\]?[^\n]*\n(.*?)(?=^##\s|\z)/ms', $log, $m)) {
        return trim($m[1]);
    }

    return '';
}

/**
 * Folders and files from version control, CI and editors. They never go into any zip this script makes
 * (core, extensions, templates), at any depth: a repo's .github/workflows (deploy keys, server names),
 * .gitlab-ci.yml and the like are for your own pipeline, not for the sites that install the package.
 */
const DEV_FILES = [
    '.git', '.github', '.gitlab', '.gitlab-ci.yml', '.gitattributes', '.gitmodules', '.circleci', '.husky',
    '.buildkite', '.travis.yml', 'bitbucket-pipelines.yml', '.editorconfig', '.idea', '.vscode', '.fleet', '.zed',
    '.DS_Store', 'Thumbs.db', 'node_modules', '.phpunit.cache', '.phpunit.result.cache',
];

/** Paths (relative, forward slashes) that never go into a release zip. */
function excluded(string $rel, bool $isDir): bool
{
    $name = basename($rel);
    if (in_array($name, DEV_FILES, true)) {
        return true;
    }
    foreach (['.env', 'release', 'versions', 'public/versions', 'public/storage', 'public/content', 'public/hot', 'public/__harness', 'storage/app/updates', 'storage/app/tmp', 'storage/app/.cms-installed'] as $path) {
        if ($rel === $path || str_starts_with($rel, $path.'/')) {
            return true;
        }
    }
    if (str_starts_with($rel, '.env.') && $rel !== '.env.example') {
        return true;
    }
    // storage/ and bootstrap/cache/: keep only the folder skeleton.
    if (! $isDir && (str_starts_with($rel, 'storage/') || str_starts_with($rel, 'bootstrap/cache/'))) {
        return ! in_array($name, ['.gitignore', '.htaccess'], true);
    }
    if (! $isDir && preg_match('#^database/.*\.sqlite(-journal)?$#', $rel)) {
        return true;
    }

    return false;
}

/** Name, version, requirements … of an extension folder (main file header) or template folder (template.json). */
function packageMeta(string $dir): array
{
    $parent = basename(dirname($dir));
    $type = in_array($parent, ['templates', 'themes'], true) ? 'template' : (in_array($parent, ['extensions', 'plugins'], true) ? 'extension' : fail("{$dir} is not inside content/extensions or content/templates."));
    $meta = ['type' => $type, 'name' => basename($dir), 'version' => '', 'description' => '', 'author' => '', 'author_website' => '', 'website' => '',
        'requires' => '', 'requires_php' => '', 'tested' => '', 'tags' => [], 'requires_extensions' => [], 'screenshot' => '',
        'license_type' => '', 'price' => '', 'buy_url' => ''];
    if ($type === 'template') {
        $json = json_decode((string) @file_get_contents($dir.'/template.json'), true) ?: fail('template.json not found.');
        foreach (['name', 'version', 'description', 'author', 'author_website', 'website', 'requires', 'requires_php', 'tested', 'screenshot', 'price', 'buy_url'] as $k) {
            $meta[$k] = trim((string) ($json[$k] ?? $meta[$k]));
        }
        $meta['license_type'] = trim((string) ($json['license_type'] ?? ''));
        $meta['tags'] = array_values(array_map('strval', (array) ($json['tags'] ?? [])));

        return withManifest($meta, Manifest::normalize($json, basename($dir)));
    }
    $headers = ['name' => 'Extension Name', 'version' => 'Version', 'description' => 'Description', 'author' => 'Author', 'author_website' => 'Author Website',
        'website' => 'Website', 'requires' => 'Requires CMS', 'requires_php' => 'Requires PHP', 'tested' => 'Tested up to', 'tags' => 'Tags', 'requires_extensions' => 'Requires Extensions',
        'license_type' => 'License Type', 'price' => 'Price', 'buy_url' => 'Buy URL'];
    foreach (glob($dir.'/*.php') ?: [] as $file) {
        $head = (string) file_get_contents($file, false, null, 0, 8192);
        if (! preg_match('/^[ \t\/*#@]*Extension Name:(.*)$/mi', $head)) {
            continue;
        }
        foreach ($headers as $k => $h) {
            if (preg_match('/^[ \t\/*#@]*'.preg_quote($h, '/').':(.*)$/mi', $head, $m)) {
                $value = trim(preg_replace('/\s*\*\/\s*$/', '', $m[1]));
                $meta[$k] = in_array($k, ['tags', 'requires_extensions'], true) ? array_values(array_filter(array_map('trim', explode(',', $value)))) : $value;
            }
        }
        $meta['main'] = basename($file);
        break;
    }

    $header = Manifest::fromHeader([
        'name' => $meta['name'], 'version' => $meta['version'], 'description' => $meta['description'], 'author' => $meta['author'],
        'author_uri' => $meta['author_website'], 'uri' => $meta['website'], 'requires' => $meta['requires'], 'requires_php' => $meta['requires_php'],
        'requires_extensions' => $meta['requires_extensions'],
    ], basename($dir));
    $header['main'] = $meta['main'] ?? '';
    $json = Manifest::fromFolder($dir, basename($dir));
    if ($json) {
        if ($json['version'] !== '' && $meta['version'] !== '' && $json['version'] !== $meta['version']) {
            fail("extension.json says version {$json['version']} but the file header says {$meta['version']}. Make them the same.");
        }
        foreach (['name' => 'name', 'version' => 'version', 'description' => 'description', 'author' => 'author', 'homepage' => 'website'] as $from => $to) {
            if ($json[$from] !== '') {
                $meta[$to] = $json[$from];
            }
        }
    }

    return withManifest($meta, $json ?? $header);
}

/** cms / php / dependencies from the manifest (validated) into the package meta and feed entry. */
function withManifest(array $meta, array $m): array
{
    if ($m['errors']) {
        fail(($meta['name'] ?: $m['slug']).': '.implode(' ', $m['errors']));
    }
    $meta['cms'] = $m['cms'];
    $meta['cms_max'] = $m['cms_max'];
    $meta['requires'] = $m['cms_min'] !== '' ? $m['cms_min'] : $meta['requires'];
    $meta['requires_php'] = $m['php'] !== '' ? ltrim($m['php'], '>=') : $meta['requires_php'];
    $meta['dependencies'] = $m['dependencies'];
    $meta['requires_extensions'] = array_keys($m['dependencies']);
    $meta['manifest'] = $m;

    return $meta;
}

/** Zip a package folder as <slug>/… (no node_modules, .git, .env, symlinks, BoholwebAI markers). */
function zipFolder(string $dir, string $slug, string $zipPath): int
{
    @unlink($zipPath);
    $zip = new ZipArchive;
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fail("Could not create {$zipPath}");
    }
    $count = 0;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            fn (SplFileInfo $f) => ! $f->isLink() && ! in_array($f->getFilename(), [...DEV_FILES, '.env', '.boholwebai.json'], true)
        ),
        RecursiveIteratorIterator::SELF_FIRST
    );
    $files = [];
    foreach ($iterator as $file) {
        $files[] = $file;
    }
    usort($files, fn ($a, $b) => strcmp($a->getPathname(), $b->getPathname())); // stable order → same zip for the same files
    foreach ($files as $file) {
        $rel = $slug.'/'.str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
        if ($file->isDir()) {
            $zip->addEmptyDir($rel);
            $zip->setMtimeName($rel.'/', 315532800);
        } elseif ($zip->addFile($file->getPathname(), $rel)) {
            $zip->setMtimeName($rel, 315532800); // fixed date: rebuilding unchanged files gives the same checksum
            $count++;
        }
    }
    $zip->close() || fail('Writing the zip failed.');

    return $count;
}

/** Static pages people can browse at boholwebcms.com/extensions/ and /templates/ (one list page + one page per package). */
function writeDirectoryPages(string $outDir, string $type, array $entries): void
{
    $h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $plural = $type.'s';
    $title = $type === 'template' ? 'Templates' : 'Extensions';
    $style = <<<'CSS'
:root{--bg:#f8fafc;--card:#fff;--text:#0f172a;--muted:#64748b;--line:#e2e8f0;--brand:#4f46e5}
*{box-sizing:border-box}body{margin:0;font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--text)}
a{color:var(--brand)}.skip{position:absolute;left:-999px}.skip:focus{left:1rem;top:1rem;background:#fff;padding:.5rem}
header,main,footer{max-width:1100px;margin:0 auto;padding:1.5rem 1rem}header p{color:var(--muted);margin:.25rem 0 0}
h1{margin:0;font-size:2rem}nav a{margin-right:1rem}.grid{list-style:none;padding:0;display:grid;gap:1rem;grid-template-columns:repeat(auto-fill,minmax(300px,1fr))}
.card{background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden;display:flex;flex-direction:column}
.card img{width:100%;display:block;background:#e2e8f0}.icon{width:64px;height:64px;border-radius:12px;object-fit:cover;float:left;margin:0 1rem .5rem 0}
.body{padding:1rem;flex:1}.card h2{font-size:1.15rem;margin:0}.meta{color:var(--muted);font-size:.85rem;margin:.25rem 0 .5rem}
.actions{padding:.75rem 1rem;border-top:1px solid var(--line);display:flex;gap:1rem;align-items:center}
.btn{display:inline-block;background:var(--brand);color:#fff;text-decoration:none;padding:.45rem .9rem;border-radius:8px;font-weight:600}
.tags{display:flex;flex-wrap:wrap;gap:.35rem;padding:0;list-style:none;margin:.5rem 0 0}.tags li{font-size:.75rem;border:1px solid var(--line);border-radius:999px;padding:0 .5rem}
pre{white-space:pre-wrap;font:inherit;background:#f1f5f9;padding:1rem;border-radius:8px}dl{display:grid;grid-template-columns:max-content 1fr;gap:.25rem 1rem}dt{color:var(--muted)}dd{margin:0}
footer{color:var(--muted);font-size:.85rem;border-top:1px solid var(--line)}
CSS;
    $page = function (string $pageTitle, string $body, string $root) use ($h, $style, $title) {
        return "<!doctype html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n"
            ."<title>{$h($pageTitle)}</title>\n<style>{$style}</style>\n</head>\n<body>\n<a class=\"skip\" href=\"#main\">Skip to content</a>\n"
            ."<header><nav aria-label=\"Directory\"><a href=\"https://boholwebcms.com/\">BoholwebCMS</a><a href=\"{$root}../extensions/\">Extensions</a><a href=\"{$root}../templates/\">Templates</a></nav></header>\n"
            ."<main id=\"main\">{$body}</main>\n<footer><p>Install from your site: ".($title === 'Templates' ? 'Design and Branding → Templates → Add New Template' : 'Extensions → Add New Extension')
            .". Every package is signed by BoholwebWP and checked by your site before it is installed.</p><p>© ".gmdate('Y')." BoholwebWP</p></footer>\n</body>\n</html>\n";
    };

    $cards = '';
    foreach ($entries as $slug => $e) {
        $img = $e[$type === 'template' ? 'screenshot' : 'icon'] ?? '';
        $imgHtml = $img === '' ? '' : ($type === 'template' ? "<img src=\"{$h($img)}\" alt=\"\" loading=\"lazy\" width=\"600\" height=\"450\">" : "<img class=\"icon\" src=\"{$h($img)}\" alt=\"\" loading=\"lazy\" width=\"64\" height=\"64\">");
        $tags = ! empty($e['tags']) ? '<ul class="tags">'.implode('', array_map(fn ($t) => '<li>'.$h($t).'</li>', $e['tags'])).'</ul>' : '';
        $cards .= "<li class=\"card\">".($type === 'template' ? $imgHtml : '')."<div class=\"body\">".($type === 'template' ? '' : $imgHtml)
            ."<h2><a href=\"{$h($slug)}/\">{$h($e['name'])}</a></h2><p class=\"meta\">Version {$h($e['version'])}".(! empty($e['author']) ? ' · by '.$h($e['author']) : '')
            .(! empty($e['requires']) ? ' · BoholwebCMS '.$h($e['requires']).'+' : '')."</p><p>{$h($e['description'] ?? '')}</p>{$tags}</div>"
            ."<div class=\"actions\">".(($e['license'] ?? '') === 'paid'
                ? (! empty($e['buy_url']) ? "<a class=\"btn\" href=\"{$h($e['buy_url'])}\">Buy".(! empty($e['price']) ? ' — '.$h($e['price']) : '')."</a>" : '<span>Paid</span>')
                : "<a class=\"btn\" href=\"{$h($e['download'])}\" download>Download {$h($e['version'])}</a>")
            ."<a href=\"{$h($slug)}/\">Details</a></div></li>\n";

        $notes = ! empty($e['changelog']) ? '<h2>What’s new in '.$h($e['version']).'</h2><pre>'.$h($e['changelog']).'</pre>' : '';
        $detail = '<article><h1>'.$h($e['name']).'</h1><p class="meta">Version '.$h($e['version']).(! empty($e['author']) ? ' · by '.(! empty($e['author_website']) ? '<a href="'.$h($e['author_website']).'">'.$h($e['author']).'</a>' : $h($e['author'])) : '').'</p>'
            .($img !== '' ? '<p><img src="../'.$h($img).'" alt="'.$h($e['name']).'" '.($type === 'template' ? 'width="800"' : 'width="128" height="128"').' style="max-width:100%;height:auto;border-radius:12px"></p>' : '')
            .'<p>'.$h($e['description'] ?? '').'</p>'.$tags
            .(($e['license'] ?? '') === 'paid'
                ? '<p>'.(! empty($e['buy_url']) ? '<a class="btn" href="'.$h($e['buy_url']).'">Buy'.(! empty($e['price']) ? ' — '.$h($e['price']) : '').'</a> ' : '')
                    .'Paid '.$type.': after buying, install it from your site with your license key.</p>'
                : '<p><a class="btn" href="../'.$h($e['download']).'" download>Download '.$h($e['version']).' (.zip)</a></p>')
            .'<dl><dt>Requires BoholwebCMS</dt><dd>'.$h($e['requires'] ?? '—').'</dd><dt>Requires PHP</dt><dd>'.$h($e['requires_php'] ?? '—').'</dd><dt>Released</dt><dd>'.$h($e['released'] ?? '').'</dd>'
            .'<dt>SHA-256</dt><dd><code>'.$h($e['sha256']).'</code></dd>'.(! empty($e['website']) ? '<dt>Website</dt><dd><a href="'.$h($e['website']).'">'.$h($e['website']).'</a></dd>' : '').'</dl>'
            .$notes.'</article>';
        @mkdir($outDir.'/'.$slug, 0755, true);
        file_put_contents($outDir.'/'.$slug.'/index.html', $page($e['name'].' — BoholwebCMS '.$title, $detail, '../'));
    }
    $list = '<h1>BoholwebCMS '.$title.'</h1><p>'.count($entries).' '.strtolower($title).' you can install from your site or download here.</p><ul class="grid">'.$cards.'</ul>';
    file_put_contents($outDir.'/index.html', $page('BoholwebCMS '.$title, $list, ''));
}

switch ($command) {
    /* ------------------------------------------------------------------ */
    case 'keygen':
        if (is_file($keyFile) && empty($opts['force'])) {
            $public = ReleaseSignature::publicKeyFromSecret(trim(file_get_contents($keyFile)));
            echo "\nA key already exists at {$keyFile} (use --force to replace it — sites would then reject releases signed with the new key until they get the new public key).\n\nPublic key:\n\n  {$public}\n\n";
            exit(0);
        }
        $pair = ReleaseSignature::generateKeyPair();
        @mkdir(dirname($keyFile), 0700, true);
        file_put_contents($keyFile, $pair['secret']."\n");
        @chmod($keyFile, 0600);
        echo "\n";
        ok("Secret key saved to {$keyFile}");
        echo "\n    Keep this file private and make a backup (password manager / USB).\n";
        echo "    Anyone with it can publish updates your sites will install.\n\n";
        echo "  Public key — paste it into config/cms.php → 'updates' → 'public_keys':\n\n    {$pair['public']}\n\n";
        exit(0);

    /* ------------------------------------------------------------------ */
    case 'directory-key':
        if (! is_file($keyFile)) {
            fail("No signing key at {$keyFile}. Run: php tools/release.php keygen");
        }
        $keys = array_values(array_filter(array_map('trim', explode(',', implode(',', array_filter(array_slice($args, 1), fn ($a) => ! str_starts_with($a, '--')))))));
        if (! $keys) {
            fail('Usage: php tools/release.php directory-key <public key>[,<another key>]   (Marketplace → Settings shows the key)');
        }
        foreach ($keys as $k) {
            if (strlen((string) base64_decode($k, true)) !== 32) {
                fail("Not an Ed25519 public key: {$k}");
            }
        }
        $secret = trim((string) file_get_contents($keyFile));
        if (in_array(ReleaseSignature::publicKeyFromSecret($secret), $keys, true)) {
            fail('That is your release key. Give the Marketplace its own key (Marketplace → Settings → Generate the directory key).');
        }
        $doc = [
            'keys' => $keys,
            'issued' => gmdate('Y-m-d'),
            'signature' => ReleaseSignature::sign(DirectoryKeys::SIGNED_VERSION, DirectoryKeys::digest($keys), $secret),
        ];
        @mkdir($outDir, 0755, true);
        file_put_contents($outDir.'/directory-keys.json', json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        $check = DirectoryKeys::fromDocument(json_decode((string) file_get_contents($outDir.'/directory-keys.json'), true), [ReleaseSignature::publicKeyFromSecret($secret)]);
        $check === $keys || fail('The written file did not verify. Nothing to upload.');
        ok('versions/directory-keys.json written and verified ('.count($keys).' key'.(count($keys) === 1 ? '' : 's').')');
        echo "\n  Upload it to https://boholwebcms.com/versions/ (the server's public/versions/).\n";
        echo "  Sites pick it up within a day, or at once when they meet a package signed with the new key.\n\n";
        exit(0);

    /* ------------------------------------------------------------------ */
    case 'build':
        if (! class_exists(ZipArchive::class)) {
            fail('The PHP zip extension is required.');
        }
        if (! is_file($keyFile)) {
            fail("No signing key at {$keyFile}. Run: php tools/release.php keygen");
        }
        $secret = trim((string) file_get_contents($keyFile));
        $public = ReleaseSignature::publicKeyFromSecret($secret);
        if (! in_array($public, configuredKeys($root), true)) {
            fail("Your public key is not in config/cms.php → updates.public_keys yet, so sites running this release could not verify later updates.\n    Add it:\n      {$public}");
        }

        $version = projectVersion($root);
        echo "\nBuilding BoholwebCMS {$version}\n\n";

        foreach (['vendor/autoload.php' => 'composer install --no-dev -o', 'public/build/manifest.json' => 'npm run build:all'] as $file => $fix) {
            if (! is_file($root.'/'.$file)) {
                fail("{$file} is missing. Run `{$fix}` first.");
            }
        }
        if (is_dir($root.'/vendor/phpunit') && empty($opts['allow-dev'])) {
            fail('vendor/ contains development packages (phpunit). Run `composer install --no-dev -o` first (or pass --allow-dev).');
        }
        foreach (array_merge(glob($root.'/content/templates/*/src', GLOB_ONLYDIR) ?: [], glob($root.'/content/themes/*/src', GLOB_ONLYDIR) ?: []) as $src) {
            if (! is_file(dirname($src).'/dist/template.js') && ! is_file(dirname($src).'/dist/theme.js')) {
                fail('Template '.basename(dirname($src)).' is not built. Run `npm run build:all` first.');
            }
        }
        // Fresh copies of the official extensions/templates for sites that update (resources/bundled).
        passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/bundle-packages.php').' --root='.escapeshellarg($root), $bundleCode);
        if ($bundleCode !== 0) {
            fail('Bundling the official extensions and templates failed.');
        }
        if (changelogFor($root, $version) === '') {
            echo "  ! No \"## {$version}\" section in CHANGELOG.md — the update screen will show no release notes.\n";
        }

        // Re-building a published version gives a new checksum, while sites may still have the
        // old release information cached → "checksum mismatch". Use a new version number instead.
        $published = json_decode((string) @file_get_contents($outDir.'/releases.json'), true);
        foreach (is_array($published) ? $published : [] as $old) {
            if (($old['version'] ?? null) === $version && empty($opts['force'])) {
                fail("{$version} was already built on {$old['released']} (sha256 ".substr((string) $old['sha256'], 0, 12)."…).\n"
                    ."    Building it again makes a different zip, and sites that already read latest.json would\n"
                    ."    reject it with \"checksum mismatch\". Bump 'version' in config/cms.php (e.g. a .1 release),\n"
                    ."    or pass --force if {$version} was never uploaded.");
            }
        }

        @mkdir($outDir, 0755, true);
        $zipName = "boholwebcms-{$version}.zip";
        $zipPath = $outDir.'/'.$zipName;
        @unlink($zipPath);

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            fail("Could not create {$zipPath}");
        }
        $outReal = realpath($outDir);
        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                function (SplFileInfo $file) use ($root, $outReal) {
                    if ($file->isLink()) {
                        return false; // never follow/ship symlinks (public/storage etc.)
                    }
                    if ($outReal && str_starts_with($file->getRealPath() ?: '', $outReal)) {
                        return false;
                    }
                    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

                    return ! excluded($rel, $file->isDir());
                }
            ),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $file) {
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if ($file->isDir()) {
                $zip->addEmptyDir('boholwebcms/'.$rel);
                continue;
            }
            $zip->addFile($file->getPathname(), 'boholwebcms/'.$rel);
            if ($rel === 'artisan') {
                $zip->setExternalAttributesName('boholwebcms/'.$rel, ZipArchive::OPSYS_UNIX, 0100755 << 16);
            }
            $count++;
        }
        if (! $zip->close()) {
            fail('Writing the zip failed.');
        }
        ok("{$zipName} — {$count} files, ".round(filesize($zipPath) / 1048576, 1).' MB');

        $sha256 = hash_file('sha256', $zipPath);
        $signature = ReleaseSignature::sign($version, $sha256, $secret);
        ok('Signed (sha256 '.substr($sha256, 0, 16).'…)');

        $composer = json_decode((string) @file_get_contents($root.'/composer.json'), true) ?: [];
        preg_match('/(\d+\.\d+(?:\.\d+)?)/', (string) ($composer['require']['php'] ?? ''), $php);
        $baseUrl = isset($opts['base-url']) ? rtrim($opts['base-url'], '/').'/' : '';

        $release = [
            'name' => 'BoholwebCMS',
            'version' => $version,
            'released' => gmdate('Y-m-d'),
            'download' => $baseUrl.$zipName,
            'size' => filesize($zipPath),
            'sha256' => $sha256,
            'signature' => $signature,
            'requires_php' => $php[1] ?? '8.2',
            'requires_from' => (string) ($opts['requires-from'] ?? ''),
            'changelog' => changelogFor($root, $version),
            'info_url' => 'https://boholwebcms.com',
        ];

        // latest.json — what sites read. Never downgrade it by accident.
        $latestFile = $outDir.'/latest.json';
        $current = json_decode((string) @file_get_contents($latestFile), true);
        if (is_array($current) && isset($current['version']) && version_compare($current['version'], $version, '>') && empty($opts['force'])) {
            fail("latest.json already announces {$current['version']}, newer than {$version}. Use --force to replace it.");
        }
        file_put_contents($latestFile, json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

        // releases.json — full history, newest first.
        $historyFile = $outDir.'/releases.json';
        $history = json_decode((string) @file_get_contents($historyFile), true);
        $history = array_values(array_filter(is_array($history) ? $history : [], fn ($r) => ($r['version'] ?? null) !== $version));
        array_unshift($history, $release);
        usort($history, fn ($a, $b) => version_compare($b['version'], $a['version']));
        file_put_contents($historyFile, json_encode($history, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        ok('latest.json and releases.json updated');

        echo "\n  Upload the contents of {$outDir}/ to https://boholwebcms.com/versions/\n";
        echo "  (the new zip first, then latest.json). Sites will offer the update\n";
        echo "  within 12 hours, or right away via Dashboard → System Updates → Check again.\n\n";
        exit(0);

    /* ------------------------------------------------------------------ */
    case 'package':
        if (! class_exists(ZipArchive::class)) {
            fail('The PHP zip extension is required.');
        }
        if (! is_file($keyFile)) {
            fail("No signing key at {$keyFile}. Run: php tools/release.php keygen");
        }
        $secret = trim((string) file_get_contents($keyFile));
        $folder = $args[1] ?? '';
        $dir = realpath($folder) ?: realpath($root.'/'.$folder);
        if ($folder === '' || ! $dir || ! is_dir($dir)) {
            fail('Usage: php tools/release.php package content/extensions/<slug>   (or content/templates/<slug>)');
        }
        $slug = basename($dir);
        $parent = basename(dirname($dir));
        $type = in_array($parent, ['templates', 'themes'], true) ? 'template' : (in_array($parent, ['extensions', 'plugins'], true) ? 'extension' : fail("{$dir} is not inside content/extensions or content/templates."));

        $meta = packageMeta($dir);
        if ($type === 'template' && is_dir($dir.'/src') && ! is_file($dir.'/dist/template.js') && ! is_file($dir.'/dist/theme.js')) {
            fail("The template is not built. Run `npm run build:templates -- {$slug}` first.");
        }
        if (! preg_match('/^\d+(\.\d+){0,3}([.-][0-9A-Za-z.-]+)?$/', $meta['version'])) {
            fail("{$meta['name']} has no valid Version (found \"{$meta['version']}\").");
        }
        $version = $meta['version'];
        echo "\nPackaging {$type} {$meta['name']} {$version}\n\n";

        @mkdir($outDir.'/packages', 0755, true);
        $zipName = "{$slug}-{$version}.zip";
        $zipPath = $outDir.'/packages/'.$zipName;
        @unlink($zipPath);
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            fail("Could not create {$zipPath}");
        }
        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                fn (SplFileInfo $f) => ! $f->isLink() && ! in_array($f->getFilename(), [...DEV_FILES, '.env'], true)
            ),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $file) {
            $rel = $slug.'/'.str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
            $file->isDir() ? $zip->addEmptyDir($rel) : ($zip->addFile($file->getPathname(), $rel) && $count++);
        }
        $zip->close() || fail('Writing the zip failed.');
        ok("packages/{$zipName} — {$count} files");

        $sha256 = hash_file('sha256', $zipPath);
        $signature = ReleaseSignature::sign(ReleaseSignature::packageVersion($type, $slug, $version), $sha256, $secret);
        ok('Signed (sha256 '.substr($sha256, 0, 16).'…)');

        $notes = (string) ($opts['changelog'] ?? '');
        if ($notes === '' && is_file($dir.'/CHANGELOG.md') && preg_match('/^##\s*\[?'.preg_quote($version, '/').'\]?[^\n]*\n(.*?)(?=^##\s|\z)/ms', (string) file_get_contents($dir.'/CHANGELOG.md'), $m)) {
            $notes = trim($m[1]);
        }

        $feedFile = $outDir.'/packages.json';
        $feed = json_decode((string) @file_get_contents($feedFile), true);
        $feed = is_array($feed) ? $feed : [];
        $feed += ['extensions' => [], 'templates' => []];
        $feed[$type.'s'][$slug] = array_filter([
            'name' => $meta['name'],
            'version' => $version,
            'released' => gmdate('Y-m-d'),
            'download' => 'packages/'.$zipName,
            'size' => filesize($zipPath),
            'sha256' => $sha256,
            'signature' => $signature,
            'requires' => $meta['requires'],
            'requires_php' => $meta['requires_php'],
            'cms' => $meta['cms'],
            'cms_max' => $meta['cms_max'],
            'dependencies' => $meta['dependencies'] ?: null,
            'tested' => $meta['tested'],
            'changelog' => $notes,
        ], fn ($v) => $v !== '' && $v !== null);
        ksort($feed['extensions']);
        ksort($feed['templates']);
        file_put_contents($feedFile, json_encode($feed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        ok('packages.json updated');

        echo "\n  Upload packages/{$zipName} and packages.json to https://boholwebcms.com/versions/\n";
        echo "  Sites with the package installed will see the update in Dashboard → System Updates.\n\n";
        exit(0);

    /* ------------------------------------------------------------------ */
    case 'manifest':
        // php tools/release.php manifest content/extensions/<slug> [--force]
        $folder = $args[1] ?? '';
        $dir = realpath($folder) ?: realpath($root.'/'.$folder);
        if ($folder === '' || ! $dir || ! is_dir($dir) || basename(dirname($dir)) !== 'extensions') {
            fail('Usage: php tools/release.php manifest content/extensions/<slug> [--force]');
        }
        $file = $dir.'/'.Manifest::FILE;
        if (is_file($file) && empty($opts['force'])) {
            fail(Manifest::FILE.' already exists. Pass --force to rewrite it from the file header.');
        }
        $meta = packageMeta($dir);
        $m = $meta['manifest'];
        $m['slug'] = basename($dir);
        $m['main'] = $meta['main'] ?? $m['main'];
        if ($m['cms_max'] === '' && $m['cms_min'] !== '') {
            $m['cms_max'] = explode('.', $m['cms_min'])[0].'.x';
        }
        file_put_contents($file, Manifest::toJson($m));
        ok(basename($dir).'/'.Manifest::FILE.' written:');
        echo "
".Manifest::toJson($m)."
";
        echo "  Check \"cms\" (min/max) and \"dependencies\" (e.g. {\"entry-fields\": \"^1.5\"}), then package or publish.\n\n";
        exit(0);

    /* ------------------------------------------------------------------ */
    case 'publish':
        // php tools/release.php publish content/extensions/<slug> [--force] [--key=PATH] [--out=DIR] [--changelog=TEXT]
        if (! class_exists(ZipArchive::class)) {
            fail('The PHP zip extension is required.');
        }
        if (! is_file($keyFile)) {
            fail("No signing key at {$keyFile}. Run: php tools/release.php keygen");
        }
        $secret = trim((string) file_get_contents($keyFile));
        $folder = $args[1] ?? '';
        $dir = realpath($folder) ?: realpath($root.'/'.$folder);
        if ($folder === '' || ! $dir || ! is_dir($dir)) {
            fail('Usage: php tools/release.php publish content/extensions/<slug>   (or content/templates/<slug>)');
        }
        $slug = basename($dir);
        if (! preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $slug)) {
            fail("The folder name \"{$slug}\" can't be used: lowercase letters, digits, - and _ only.");
        }
        $meta = packageMeta($dir);
        $type = $meta['type'];
        $version = $meta['version'];
        if (! preg_match('/^\d+(\.\d+){0,3}([.-][0-9A-Za-z.-]+)?$/', $version)) {
            fail("{$meta['name']} has no valid Version (found \"{$version}\").");
        }
        if ($type === 'template' && is_dir($dir.'/src') && ! is_file($dir.'/dist/template.js')) {
            fail("The template is not built. Run `npm run build:templates -- {$slug}` first.");
        }
        if ($meta['author'] === '') {
            fail('Add an Author to the package — sites match directory updates by folder name and author.');
        }

        // Paid packages: the zip goes to release/private/ (for the License Manager's storage, never the public site).
        $paid = ! empty($opts['paid']) || in_array(strtolower($meta['license_type']), ['paid', 'commercial', 'premium'], true);
        $price = (string) ($opts['price'] ?? $meta['price']);
        $buyUrl = (string) ($opts['buy-url'] ?? $meta['buy_url']);
        if ($paid && $buyUrl !== '' && ! preg_match('#^https://#i', $buyUrl)) {
            fail('--buy-url must be an https:// link.');
        }
        $dirOut = ($opts['out'] ?? $root.'/release').'/'.$type.'s';
        $zipDir = $paid ? ($opts['out'] ?? $root.'/release').'/private/'.$type.'s/'.$slug : $dirOut.'/'.$slug;
        @mkdir($dirOut.'/'.$slug, 0755, true);
        @mkdir($zipDir, 0755, true);
        if ($paid && glob($dirOut.'/'.$slug.'/*.zip')) {
            fail("{$dirOut}/{$slug}/ has public zip files from a free release. Delete them (and from the server) before publishing {$meta['name']} as paid.");
        }
        $feedFile = $dirOut.'/packages.json';
        $feed = json_decode((string) @file_get_contents($feedFile), true);
        $feed = is_array($feed) ? $feed : [];
        $feed[$type.'s'] = (array) ($feed[$type.'s'] ?? []);
        $previous = $feed[$type.'s'][$slug] ?? null;
        if ($previous && version_compare($version, (string) $previous['version'], '<') && empty($opts['force'])) {
            fail("The directory already has {$meta['name']} {$previous['version']}, newer than {$version}. Pass --force to publish an older version.");
        }

        echo "\nPublishing {$type} {$meta['name']} {$version} to the directory\n\n";
        $zipName = "{$slug}-{$version}.zip";
        $zipPath = $zipDir.'/'.$zipName;
        $tmpZip = $zipPath.'.tmp';
        $count = zipFolder($dir, $slug, $tmpZip);
        $sha256 = hash_file('sha256', $tmpZip);
        if ($previous && $previous['version'] === $version && ($previous['sha256'] ?? '') !== $sha256 && empty($opts['force'])) {
            @unlink($tmpZip);
            fail("{$meta['name']} {$version} was already published with different contents. Sites may have cached it — bump the Version instead, or pass --force.");
        }
        rename($tmpZip, $zipPath);
        ok(($paid ? "private/{$type}s/{$slug}/" : "{$type}s/{$slug}/")."{$zipName} — {$count} files".($paid ? ' (paid: not in the public folder)' : ''));

        $signature = ReleaseSignature::sign(ReleaseSignature::packageVersion($type, $slug, $version), $sha256, $secret);
        ok('Signed (sha256 '.substr($sha256, 0, 16).'…)');

        // Icon (extensions) or screenshot (templates) for the Add screens and the web page.
        $image = '';
        $candidates = $type === 'template'
            ? array_filter([$meta['screenshot'], 'screenshot.png', 'screenshot.jpg', 'screenshot.webp', 'screenshot.svg'])
            : ['icon.svg', 'icon.png', 'icon.jpg', 'icon.webp', 'assets/icon.svg', 'assets/icon.png', 'assets/icon.jpg'];
        foreach ($candidates as $file) {
            if (is_file($dir.'/'.$file) && ! str_contains($file, '..')) {
                $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                $name = ($type === 'template' ? 'screenshot' : 'icon').'.'.$ext;
                copy($dir.'/'.$file, $dirOut.'/'.$slug.'/'.$name);
                $image = $slug.'/'.$name;
                ok("{$type}s/{$image}");
                break;
            }
        }

        $notes = (string) ($opts['changelog'] ?? '');
        if ($notes === '' && is_file($dir.'/CHANGELOG.md') && preg_match('/^##\s*\[?'.preg_quote($version, '/').'\]?[^\n]*\n(.*?)(?=^##\s|\z)/ms', (string) file_get_contents($dir.'/CHANGELOG.md'), $m)) {
            $notes = trim($m[1]);
        }

        $feed[$type.'s'][$slug] = array_filter([
            'name' => $meta['name'],
            'version' => $version,
            'description' => $meta['description'],
            'author' => $meta['author'],
            'author_website' => $meta['author_website'],
            'website' => $meta['website'],
            'tags' => $meta['tags'],
            ($type === 'template' ? 'screenshot' : 'icon') => $image,
            'requires' => $meta['requires'],
            'requires_php' => $meta['requires_php'],
            'requires_extensions' => $meta['requires_extensions'],
            'cms' => $meta['cms'],
            'cms_max' => $meta['cms_max'],
            'dependencies' => $meta['dependencies'],
            'tested' => $meta['tested'],
            'released' => gmdate('Y-m-d'),
            'download' => $paid ? '' : $slug.'/'.$zipName,
            'license' => $paid ? 'paid' : '',
            'price' => $paid ? $price : '',
            'buy_url' => $paid ? $buyUrl : '',
            'size' => filesize($zipPath),
            'sha256' => $sha256,
            'signature' => $signature,
            'changelog' => $notes,
        ], fn ($v) => $v !== '' && $v !== null && $v !== []);
        ksort($feed[$type.'s']);
        $feed = ['name' => 'BoholwebCMS '.ucfirst($type).'s', 'generated' => gmdate(DATE_ATOM)] + $feed;
        file_put_contents($feedFile, json_encode($feed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        ok("{$type}s/packages.json updated (".count($feed[$type.'s']).' package'.(count($feed[$type.'s']) === 1 ? '' : 's').')');

        writeDirectoryPages($dirOut, $type, $feed[$type.'s']);
        ok("{$type}s/index.html and {$type}s/{$slug}/index.html written");

        if ($paid) {
            echo "\n  PAID: upload private/{$type}s/{$slug}/{$zipName} to the License Manager's storage on the server:\n";
            echo "        storage/app/license-manager/{$type}s/{$slug}/{$zipName}   (NOT inside public/)\n";
            echo "  Customers install and update it with a license key from Licenses → Add License.\n";
        }
        echo "\n  Upload the {$type}s/ folder to https://boholwebcms.com/{$type}s/ (the server's public/{$type}s/):\n";
        echo "  the zip and image first, then packages.json and the index.html pages.\n";
        echo "  Sites see it in ".($type === 'template' ? 'Design and Branding → Templates → Add New Template' : 'Extensions → Add New Extension').", and sites that have it get the update.\n\n";
        exit(0);

    /* ------------------------------------------------------------------ */
    case 'verify':
        if (! empty($opts['url'])) {
            // What a site sees: the published latest.json and the zip it points to.
            $feedUrl = $opts['url'];
            $get = function (string $url) {
                $ctx = stream_context_create(['http' => ['timeout' => 120, 'header' => "User-Agent: BoholwebCMS-release-verify\r\nCache-Control: no-cache\r\n", 'ignore_errors' => true]]);
                $body = @file_get_contents($url, false, $ctx);
                $status = isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m) ? (int) $m[1] : 0;
                $headers = implode("\n", $http_response_header ?? []);

                return [$body === false ? '' : $body, $status, $headers];
            };
            [$json, $status] = $get($feedUrl);
            $latest = json_decode($json, true);
            if ($status !== 200 || ! is_array($latest)) {
                fail("Could not read {$feedUrl} (HTTP {$status}).");
            }
            ok("latest.json announces {$latest['version']} (sha256 ".substr($latest['sha256'], 0, 16).'…, '.number_format((int) ($latest['size'] ?? 0)).' bytes)');
            $download = preg_match('#^https?://#i', $latest['download']) ? $latest['download'] : preg_replace('#[^/]*$#', '', $feedUrl).ltrim($latest['download'], '/');
            [$zip, $status, $headers] = $get($download);
            if ($status !== 200) {
                fail("Downloading {$download} failed (HTTP {$status}).");
            }
            $sha = hash('sha256', $zip);
            echo '  · Downloaded '.number_format(strlen($zip))." bytes from {$download}\n";
            if ($sha === $latest['sha256']) {
                ok('Checksum matches — sites can install this release');
                ReleaseSignature::verify($latest['version'], $sha, $latest['signature'], configuredKeys($root))
                    ? ok("Signature valid for {$latest['version']}")
                    : fail('Signature does NOT match the public keys in config/cms.php');
                exit(0);
            }
            echo "  ✗ Checksum does NOT match latest.json (got ".substr($sha, 0, 16)."…)\n\n  Likely cause:\n";
            if (! str_starts_with($zip, 'PK')) {
                echo "   - The server did not send a zip file. It starts with:\n       ".substr(preg_replace('/\s+/', ' ', $zip), 0, 160)."\n     A firewall, bot protection (e.g. Cloudflare), a redirect or an error page answered instead.\n";
            }
            $local = $outDir.'/'.basename(parse_url($download, PHP_URL_PATH) ?: '');
            if (! empty($latest['size']) && strlen($zip) !== (int) $latest['size']) {
                echo '   - The size differs ('.number_format(strlen($zip)).' vs '.number_format((int) $latest['size'])." bytes): the upload is incomplete,\n     or the FTP client used text (ASCII) mode — upload .zip files in binary mode.\n";
            } else {
                echo "   - The zip on the server is a different build than the one latest.json was made for\n     (e.g. built again, or another zip uploaded under the same name). Upload the zip AND\n     latest.json from the same `build` run, zip first.\n";
            }
            if (is_file($local)) {
                echo '   - Your local '.basename($local).' has sha256 '.substr(hash_file('sha256', $local), 0, 16)."… — ".(hash_file('sha256', $local) === $latest['sha256'] ? "it matches latest.json, so re-upload it (binary mode).\n" : "it does not match latest.json either; run build again and upload both files.\n");
            }
            if (preg_match('/^cf-cache-status:\s*(\S+)/mi', $headers, $cf)) {
                $age = preg_match('/^age:\s*(\d+)/mi', $headers, $a) ? ', cached '.round((int) $a[1] / 60).' min ago' : '';
                echo "   - Cloudflare answered from its cache ({$cf[1]}{$age}). If you re-uploaded a file with the same name,\n     Cloudflare still serves the old one: Caching → Configuration → Custom Purge → this URL.\n";
            }
            if (stripos($headers, 'content-encoding') !== false && stripos($headers, 'cf-cache-status') === false) {
                echo "   - A CDN/cache answered (".(stripos($headers, 'cf-cache-status') !== false ? 'Cloudflare' : 'compressed').") — purge its cache for /versions/.\n";
            }
            exit(1);
        }
        $latest = json_decode((string) @file_get_contents($outDir.'/latest.json'), true);
        if (! is_array($latest)) {
            fail("No latest.json in {$outDir}");
        }
        $zipPath = $outDir.'/'.basename(parse_url($latest['download'], PHP_URL_PATH) ?: $latest['download']);
        if (! is_file($zipPath)) {
            fail("{$zipPath} not found");
        }
        $sha = hash_file('sha256', $zipPath);
        $sha === $latest['sha256'] ? ok('Checksum matches') : fail('Checksum does NOT match latest.json');
        ReleaseSignature::verify($latest['version'], $sha, $latest['signature'], configuredKeys($root))
            ? ok("Signature valid for {$latest['version']}")
            : fail('Signature does NOT match the public keys in config/cms.php');
        exit(0);

    default:
        echo "Usage: php tools/release.php keygen | build | package <folder> | publish <folder> | directory-key <key> | verify   (see the top of this file)\n";
        exit($command === 'help' ? 0 : 1);
}
