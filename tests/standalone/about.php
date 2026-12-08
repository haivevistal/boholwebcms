<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/**
 * Framework-free tests for the About screen and the changelog parser:
 *   php tests/standalone/about.php
 */

namespace App\Sdk {
    final class Hook
    {
        public static array $modifiers = [];

        public static array $triggered = [];

        public static function process(string $hook, mixed $value = null, mixed ...$args): mixed
        {
            foreach (self::$modifiers[$hook] ?? [] as $cb) {
                $value = $cb($value, ...$args);
            }

            return $value;
        }

        public static function trigger(string $hook, mixed ...$args): void
        {
            self::$triggered[] = $hook;
        }
    }
    final class Setting
    {
        public static array $data = [];

        public static function get(string $k, mixed $d = null): mixed { return self::$data[$k] ?? $d; }

        public static function set(string $k, mixed $v, bool $autoload = true): void { self::$data[$k] = $v; }
    }
    final class Account
    {
        public static array $meta = [];

        public static bool $in = true;

        public static function loggedIn(): bool { return self::$in; }

        public static function id(): int { return 1; }

        public static function can(string $p): bool { return true; }

        public static function meta(int $id, string $k, mixed $d = null): mixed { return self::$meta[$id][$k] ?? $d; }

        public static function setMeta(int $id, string $k, mixed $v): void { self::$meta[$id][$k] = $v; }
    }
    final class Site
    {
        public static string $version = '2.1.0';

        public static function version(): string { return self::$version; }

        public static function credits(): array
        {
            return ['name' => 'BoholwebCMS', 'version' => self::$version, 'company' => 'BoholwebWP', 'company_url' => 'https://boholwebwp.com', 'website' => 'https://boholwebcms.com', 'license' => 'MIT', 'year' => '2026', 'copyright' => '© 2026 BoholwebWP', 'author' => 'BoholwebWP'];
        }
    }
    final class I18n
    {
        public static function plural(string $s, string $p, int $n, string $d = 'default'): string { return $n === 1 ? $s : $p; }
    }
}

namespace {
    $base = dirname(__DIR__, 2);
    function base_path(string $p = ''): string { return $GLOBALS['fakeBase'].($p !== '' ? '/'.$p : ''); }
    function __($t = null, $d = 'default') { return $t; }
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
    function url(string $p = '/') { return 'https://site.test'.($p === '/' ? '' : $p); }
    function report($e) {}
    $GLOBALS['refreshes'] = 0;
    function app($abstract) { return new class { public function refresh() { $GLOBALS['refreshes']++; return []; } }; }
    function config(string $k, $d = null) { return ['cms.name' => 'BoholwebCMS', 'cms.website' => 'https://boholwebcms.com', 'cms.company' => 'BoholwebWP', 'cms.company_url' => 'https://boholwebwp.com', 'cms.license' => 'MIT'][$k] ?? $d; }

    require $base.'/app/Cms/Updates/Changelog.php';
    require $base.'/app/Cms/Admin/AboutPage.php';

    use App\Cms\Admin\AboutPage;
    use App\Cms\Updates\Changelog;
    use App\Sdk\Account;
    use App\Sdk\Hook;
    use App\Sdk\Setting;
    use App\Sdk\Site;

    $pass = 0;
    $fail = 0;
    function check(string $label, $actual, $expected)
    {
        global $pass, $fail;
        if ($actual === $expected) {
            $pass++;
            echo "  ✓ {$label}\n";

            return;
        }
        $fail++;
        echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
    }

    $md = <<<'MD'
# Changelog

Intro text that is not a release.

## 2.2.0 — 2026-12-01

- New: **Future.** Not released.

## 2.1.2 — 2026-11-02

- Security: Escaped the search term.
- Fixed: A crash on the Media screen.
- Fixed: Wrong date in feeds.

## [2.1.1]

- Fixed: One bug.
- Improved: Faster `Hook::process()`.

## 2.1.0 — 2026-10-06

**The About screen.** It shows what's new.

Second paragraph with a [link](https://boholwebcms.com) and <script>.

- New: **What's new after an update.** You land on the About screen.
- New: **release history.** Every release,
  with a continuation line.
- New: a line without a bold title.
- Changed: The greeting.
- Something without a kind.

## 2.0.0

- New: **The SDK.** `Hook::on()`.
- Removed: old names.

## 1.7.0

- New: **Translations.** Filipino.
MD;

    echo "Changelog parser\n";
    $c = new Changelog($md);
    $s = $c->sections();
    check('finds every release, newest first', array_column($s, 'version'), ['2.2.0', '2.1.2', '2.1.1', '2.1.0', '2.0.0', '1.7.0']);
    check('reads the date', $s[1]['date'], '2026-11-02');
    check('no date → null', $c->section('2.1.1')['date'], null);
    check('bracketed version heading', $c->section('2.1.1') !== null, true);
    check('line', $c->section('2.1.2')['line'], '2.1');
    check('patch flag', [$c->section('2.1.2')['patch'], $c->section('2.1.0')['patch']], [true, false]);
    $r = $c->section('2.1.0');
    check('intro has two paragraphs', substr_count($r['intro'], '<p>'), 2);
    check('intro bold', str_contains($r['intro'], '<strong>The About screen.</strong>'), true);
    check('intro escapes HTML', str_contains($r['intro'], '&lt;script&gt;') && ! str_contains($r['intro'], '<script>'), true);
    check('intro link', str_contains($r['intro'], '<a href="https://boholwebcms.com" target="_blank" rel="noopener noreferrer">link</a>'), true);
    check('item count (continuation joined)', count($r['items']), 5);
    check('item kinds', array_column($r['items'], 'kind'), ['new', 'new', 'new', 'changed', 'other']);
    check('bold title extracted, trailing dot removed', $r['items'][0]['title'], 'What&#039;s new after an update');
    check('title capitalised', $r['items'][1]['title'], 'Release history');
    check('continuation line', $r['items'][1]['html'], 'Every release, with a continuation line.');
    check('no title → null', $r['items'][2]['title'], null);
    check('code spans', $c->section('2.1.1')['items'][1]['html'], 'Faster <code>Hook::process()</code>.');
    check('"New for developers:" kind', (new Changelog("## 1.0.0\n\n- New for developers: `x()`.\n- Fixed: lowercase start."))->section('1.0.0')['items'][0]['kind'], 'developers');
    check('first letter capitalised', (new Changelog("## 1.0.0\n\n- Fixed: lowercase start."))->section('1.0.0')['items'][0]['html'], 'Lowercase start.');
    check('code inside code is not bolded', Changelog::inline('`**x**`'), '<code>**x**</code>');
    check('javascript: links are not linked', Changelog::inline('[x](javascript:alert(1))'), '[x](javascript:alert(1))');
    check('counts', Changelog::counts($c->section('2.1.2')), ['security' => 1, 'fixed' => 2]);
    check('lineRelease = x.y.0', $c->lineRelease('2.1')['version'], '2.1.0');
    check('patch releases up to the running version', array_column($c->patchReleases('2.1', '2.1.1'), 'version'), ['2.1.1']);
    check('between', array_column($c->between('1.7.0', '2.1.1'), 'version'), ['2.1.1', '2.1.0', '2.0.0']);
    check('line()', [Changelog::line('2.10.3'), Changelog::line('3.0'), Changelog::line('2.1.0-beta.1')], ['2.10', '3.0', '2.1']);
    check('fromSections sorts', array_column(Changelog::fromSections([['version' => '1.0.0'], ['version' => '1.2.0']])->sections(), 'version'), ['1.2.0', '1.0.0']);

    echo "\nRelease summaries\n";
    $tmp = sys_get_temp_dir().'/cms-about-'.bin2hex(random_bytes(4));
    mkdir($tmp);
    $GLOBALS['fakeBase'] = $tmp;
    file_put_contents("$tmp/CHANGELOG.md", $md);
    file_put_contents("$tmp/LICENSE", "MIT License\n\nCopyright (c) 2026 BoholwebWP");
    file_put_contents("$tmp/composer.json", json_encode(['require' => ['laravel/framework' => '^12']]));
    file_put_contents("$tmp/package.json", json_encode(['dependencies' => ['react' => '^19'], 'devDependencies' => ['vite' => '^7']]));
    register_shutdown_function(function () use ($tmp) { array_map('unlink', glob("$tmp/*")); @rmdir($tmp); });

    $about = new AboutPage;
    check('security + bugs', $about->summary($c->section('2.1.2')), 'Version 2.1.2 fixed 1 security issue and 2 bugs.');
    check('bugs + other', $about->summary($c->section('2.1.1')), 'Version 2.1.1 fixed 1 bug, and has 1 other change.');
    check('only changes', $about->summary($c->section('2.0.0')), 'Version 2.0.0 has 2 changes.');
    check('empty', $about->summary(['version' => '9.9.9', 'items' => []]), 'Version 9.9.9 is a maintenance release.');

    echo "\nWhat's New\n";
    Site::$version = '2.1.2';
    $w = $about->whatsNew();
    check('feature release of the line', $w['release']['version'], '2.1.0');
    check('feature cards = New lines with a title', array_column($w['features'], 'title'), ['What&#039;s new after an update', 'Release history']);
    check('other lines under "also in this release"', count($w['more']), 3);
    check('patch releases listed, newest first', array_column($w['patches'], 'version'), ['2.1.2', '2.1.1']);
    check('a newer (unreleased) section is ignored', in_array('2.2.0', array_column($w['patches'], 'version'), true), false);
    check('no update recorded → no update box', $w['update'], null);

    echo "\nUpdate hand-off\n";
    Setting::$data = [];
    Site::$version = '2.0.0';
    $about->syncVersion();
    check('fresh site stores its version silently', [Setting::$data[AboutPage::SEEN_VERSION], Setting::get(AboutPage::ANNOUNCE)], ['2.0.0', null]);
    check('no notice on a fresh site', $about->notice(), null);
    check('official packages are checked when new code runs', $GLOBALS['refreshes'], 1);

    // One-click update (core:updated listener) 1.7.0 → 2.1.0
    Site::$version = '2.1.0';
    $about->recordUpdate('1.7.0', '2.1.0');
    check('update recorded', [Setting::get(AboutPage::ANNOUNCE)['from'], Setting::get(AboutPage::SEEN_VERSION)], ['1.7.0', '2.1.0']);
    $n = $about->notice();
    check('notice shown after a new line', $n !== null && $n['type'] === 'success', true);
    check('notice links to About', str_contains($n['message'], 'href="https://site.test/admin/about"'), true);
    check('notice dismiss URL', $n['dismiss'], 'https://site.test/admin/about/dismiss');
    $w = $about->whatsNew();
    check('skipped versions from other lines', array_column($w['skipped'], 'version'), ['2.0.0']);
    check('update box data', $w['update']['from'], '1.7.0');
    $about->markSeen();
    check('seen → notice gone', $about->notice(), null);
    Account::$meta = [];
    Hook::$modifiers['admin:about:announce'][] = fn ($show) => false;
    check('admin:about:announce can hide the notice', $about->notice(), null);
    Hook::$modifiers = [];

    // Patch update by copying files: 2.1.0 → 2.1.1 — recorded, not announced.
    Account::$meta = [];
    Site::$version = '2.1.1';
    $about->syncVersion();
    check('manual update detected', Setting::get(AboutPage::ANNOUNCE)['from'], '2.1.0');
    check('…and the official packages refreshed', $GLOBALS['refreshes'] >= 2, true);
    check('patch releases do not announce', $about->notice(), null);

    // Manual update to a new line: announced.
    Site::$version = '2.2.0';
    $about->syncVersion();
    check('manual minor update announced', $about->notice() !== null, true);
    Setting::$data[AboutPage::ANNOUNCE]['at'] = time() - 31 * 86400;
    check('notice expires after 30 days', $about->notice(), null);
    Account::$in = false;
    check('no notice when logged out', $about->notice(), null);
    Account::$in = true;

    Setting::$data['bundled_refresh_last'] = ['at' => time(), 'results' => [['name' => 'Aurora', 'from' => '1.3.0', 'to' => '2.0.0', 'ok' => true], ['name' => 'X', 'from' => '1', 'to' => '2', 'ok' => false]]];
    check('What\'s New lists packages updated with the core', $about->whatsNew()['packages'], [['name' => 'Aurora', 'from' => '1.3.0', 'to' => '2.0.0']]);
    Setting::$data['bundled_refresh_last']['at'] = time() - 40 * 86400;
    check('…only recently', $about->refreshedPackages(), []);

    echo "\nTabs\n";
    Hook::$modifiers['admin:about:tabs'][] = function ($tabs) {
        $tabs['shop'] = ['label' => 'Shop', 'order' => 15, 'render' => fn () => '<p>Shop news</p>'];
        $tabs['echo'] = ['label' => 'Echo', 'order' => 99, 'render' => function () { echo '<b>printed</b>'; }];
        unset($tabs['community']);

        return $tabs;
    };
    check('tab order', array_column($about->tabList(), 'key'), ['whats-new', 'shop', 'history', 'credits', 'license', 'privacy', 'echo']);
    check('custom flag', array_column($about->tabList(), 'custom', 'key')['shop'], true);
    check('render returns HTML', $about->renderTab('shop'), '<p>Shop news</p>');
    check('render can print', $about->renderTab('echo'), '<b>printed</b>');
    check('core tab has no HTML', $about->renderTab('credits'), null);
    Hook::$modifiers = [];

    echo "\nCredits, license, links\n";
    $credits = $about->credits();
    check('maker', $credits['makers'][0]['name'], 'BoholwebWP');
    check('software from composer/package.json', array_column($credits['software'], 'name'), ['Laravel', 'React', 'Vite']);
    check('license text', str_contains($about->license()['text'], 'BoholwebWP'), true);
    check('links point to BoholwebCMS/BoholwebWP', array_column($about->links(), 'url'), ['https://boholwebcms.com', 'https://boholwebcms.com/versions/', 'https://boholwebwp.com']);

    echo "\nThe real CHANGELOG.md\n";
    $real = Changelog::fromFile($base.'/CHANGELOG.md');
    $config = file_get_contents($base.'/config/cms.php');
    preg_match("/'version'\s*=>\s*'([^']+)'/", $config, $m);
    check('has a section for the current version', $real->section($m[1]) !== null, true);
    check('current release has items', count($real->section($m[1])['items']) > 0, true);
    check('every release parsed', count($real->sections()) >= 14, true);
    check('the header paragraph is not a release', $real->sections()[count($real->sections()) - 1]['version'], '1.0.0');

    echo "\n{$pass} passed, {$fail} failed\n";
    exit($fail ? 1 : 0);
}
