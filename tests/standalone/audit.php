<?php
/**
 * Site Audit: reading live pages (title, description, headings, images, assets), scoring and the text report.
 *   php tests/standalone/audit.php
 */

$base = dirname(__DIR__, 2);
spl_autoload_register(function ($class) use ($base) {
    if (str_starts_with($class, 'App\\')) {
        $file = $base.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) require $file;
    }
});
$GLOBALS['public'] = sys_get_temp_dir().'/bwcms-audit-'.getmypid();
@mkdir($GLOBALS['public'].'/build/assets', 0777, true);
file_put_contents($GLOBALS['public'].'/build/assets/app.js', str_repeat('x', 300 * 1024));
file_put_contents($GLOBALS['public'].'/build/assets/app.css', str_repeat('y', 40 * 1024));
register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($GLOBALS['public'])));
function url($p = '') { return 'https://site.test'.($p === '' || $p === '/' ? '/' : '/'.ltrim($p, '/')); }
function public_path($p = '') { return $GLOBALS['public'].'/'.ltrim($p, '/'); }
function base_path($p = '') { return $GLOBALS['public'].'/../nope/'.ltrim($p, '/'); }

$pass = 0; $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++; echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
}

$audit = new App\Cms\Admin\SiteAudit();
echo "Page analysis\n";
$html = <<<'HTML'
<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Dive Bohol — Reef trips and courses in Panglao</title>
<meta name="description" content="Daily reef trips, PADI courses and night dives around Panglao and Balicasag, with small groups and local guides.">
<meta name="viewport" content="width=device-width"><link rel="canonical" href="https://site.test/">
<link rel="stylesheet" href="/build/assets/app.css"><script src="https://site.test/build/assets/app.js"></script><script src="https://cdn.example/x.js"></script>
<meta name="generator" content="BoholwebCMS"></head>
<body><h1>Dive Bohol</h1><img src="a.jpg" alt="Reef"><img src="b.jpg"><img src="c.jpg" alt="" loading="lazy"></body></html>
HTML;
$p = $audit->analysePage(['url' => 'https://site.test/', 'html' => $html, 'status' => 200, 'ms' => 420, 'bytes' => 51200, 'headers' => ['content-encoding' => 'br']]);
check('title and description', [$p['title'], mb_strlen($p['description']) > 50], ['Dive Bohol — Reef trips and courses in Panglao', true]);
check('h1, images, alt, lazy', [$p['h1'], $p['images'], $p['images_no_alt'], $p['lazy']], [1, 3, 1, 1]);
check('lang, viewport, canonical, generator', [$p['lang'], $p['viewport'], $p['canonical'], $p['generator']], [true, true, true, 'BoholwebCMS']);
check('scripts, styles and local asset weight (CDN ignored)', [$p['scripts'], $p['styles'], $p['asset_kb']], [2, 1, 340]);
check('size, time, compression', [$p['kb'], $p['ms'], $p['encoding']], [50, 420, 'br']);
$bare = $audit->analysePage(['url' => 'https://site.test/about', 'html' => '<html><body><h1>A</h1><h1>B</h1><img src="x"></body></html>', 'status' => 200]);
check('a bare page: what is missing', [$bare['title'], $bare['description'], $bare['h1'], $bare['lang'], $bare['viewport'], $bare['canonical'], $bare['images_no_alt']], ['', '', 2, false, false, false, 1]);
check('noindex detected', $audit->analysePage(['url' => 'https://site.test/x', 'html' => '<meta name="robots" content="noindex, follow">'])['noindex'], true);
check('path traversal in asset urls ignored', $audit->analysePage(['url' => 'https://site.test/', 'html' => '<script src="/../../etc/passwd"></script>'])['asset_kb'], 0);

echo "Scoring\n";
$s = App\Cms\Admin\SiteAudit::score([['status' => 'critical'], ['status' => 'recommended'], ['status' => 'recommended'], ['status' => 'good'], ['status' => 'info']]);
check('critical −20, recommended −6', [$s['score'], $s['critical'], $s['recommended'], $s['good'], $s['info']], [68, 1, 2, 1, 1]);
check('only notes → not scored', App\Cms\Admin\SiteAudit::score([['status' => 'info']])['score'], null);
check('never below 0', App\Cms\Admin\SiteAudit::score(array_fill(0, 9, ['status' => 'critical']))['score'], 0);

echo "Text report\n";
$report = ['site' => ['url' => 'https://site.test/', 'cms' => '2.2.6', 'php' => '8.3.1'], 'generated_at' => '2026-10-08T10:00:00+08:00', 'score' => 74,
    'counts' => ['critical' => 1, 'recommended' => 1, 'good' => 3],
    'sections' => [['title' => 'SEO', 'score' => 74, 'items' => [
        ['status' => 'critical', 'title' => 'Search engines are asked not to index the site', 'detail' => 'Settings → Reading.', 'fix' => 'Untick it.'],
        ['status' => 'recommended', 'title' => '/about has no meta description', 'detail' => ''],
        ['status' => 'good', 'title' => 'ok'],
    ]]],
    'pages' => [['url' => 'https://site.test/', 'status' => 200, 'ms' => 420, 'kb' => 50, 'asset_kb' => 340, 'title' => 'Dive Bohol']],
    'extensions' => [['name' => 'FlexiBuild', 'version' => '2.2.4', 'active' => true, 'update' => '2.3.0', 'problems' => []]],
    'server' => [['label' => 'Server', 'fields' => [['label' => 'PHP', 'value' => '8.3.1']]]]];
$t = App\Cms\Admin\SiteAudit::toText($report);
check('text has score, issues with fixes, passed count, pages, extensions, server', [
    str_contains($t, 'Score 74/100'), str_contains($t, '[CRITICAL] Search engines are asked not to index the site: Settings → Reading. Fix: Untick it.'),
    str_contains($t, '1 check(s) passed'), str_contains($t, '420 ms'), str_contains($t, 'FlexiBuild 2.2.4 → 2.3.0 available'), str_contains($t, 'PHP: 8.3.1')], [true, true, true, true, true, true]);
check('text is capped', mb_strlen(App\Cms\Admin\SiteAudit::toText($report, 100)) <= 101, true);

echo "Sections from extensions\n";
$n = App\Cms\Admin\SiteAudit::normaliseSections([
    'updates' => ['id' => 'updates', 'title' => 'Updates', 'items' => []],
    'backups' => ['label' => 'Backups (FileSafe)', 'items' => [['status' => 'good', 'title' => 'Fresh backup'], ['title' => 'No status'], 'junk']],
    'my-thing' => [],
    'broken' => 'not a section',
]);
check('a title is kept', $n['updates']['title'], 'Updates');
check('label works as the title', $n['backups']['title'], 'Backups (FileSafe)');
check('the id comes from the key', $n['backups']['id'], 'backups');
check('items without a status are info', $n['backups']['items'][1]['status'], 'info');
check('items that are not lists are dropped', count($n['backups']['items']), 2);
check('no title or label: named after the key', [$n['my-thing']['title'], $n['my-thing']['items']], ['My thing', []]);
check('a section that is not a list is dropped', isset($n['broken']), false);
foreach ($n as $k => $s) { $n[$k] = $s + App\Cms\Admin\SiteAudit::score($s['items']); }
$warn = null;
set_error_handler(function ($no, $m) use (&$warn) { $warn = $m; return true; });
$t = App\Cms\Admin\SiteAudit::toText(['site' => ['url' => 'x', 'cms' => '2', 'php' => '8'], 'generated_at' => 'now', 'score' => 1, 'counts' => ['critical' => 0, 'recommended' => 0, 'good' => 1], 'sections' => array_values($n), 'pages' => [], 'extensions' => [], 'server' => [], 'ai_summary' => null]);
restore_error_handler();
check('the text report names it, without warnings', [str_contains($t, '## Backups (FileSafe)'), $warn], [true, null]);

echo "\n".($fail ? "{$fail} failed, {$pass} passed\n" : "{$pass} passed, 0 failed\n");
exit($fail ? 1 : 0);
