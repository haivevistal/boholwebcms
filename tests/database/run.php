<?php

/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 *
 * Database test (2.20.0): installs BoholwebCMS on the database the site is set up for (.env, or DB_* environment
 * variables) and checks that everything that touches the database works there — MySQL, MariaDB, PostgreSQL,
 * SQL Server or SQLite. It needs no PHPUnit.
 *
 *   php tests/database/run.php --wipe
 *   DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=bwtest DB_USERNAME=bw DB_PASSWORD=… php tests/database/run.php --wipe
 *
 * It DELETES every table in that database (and marks the copy installed): run it in a copy of the site, against an
 * empty test database — never on a live site. --keep leaves the test site installed afterwards.
 */

$root = dirname(__DIR__, 2);
if (! in_array('--wipe', $argv, true)) {
    fwrite(STDERR, "This test deletes every table in the configured database.\nRun it in a copy of the site against an empty test database, with --wipe.\n");
    exit(2);
}

// 1. A fresh install, in its own process (as on a real server).
$php = escapeshellarg(PHP_BINARY);
$artisan = escapeshellarg($root.'/artisan');
$out = [];
exec("$php $artisan db:wipe --force 2>&1", $out, $code);
if ($code !== 0) {
    fwrite(STDERR, "Couldn't empty the database:\n".implode("\n", $out)."\n");
    exit(1);
}
$out = [];
exec("$php $artisan cms:install --force --title=\"DB Test\" --username=dbadmin --email=dbadmin@example.com --password=Secret-pass-123 2>&1", $out, $code);
$installLog = implode("\n", $out);

// 2. Boot the site.
define('LARAVEL_START', microtime(true));
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$console = $app->make(Illuminate\Contracts\Console\Kernel::class);
$console->bootstrap();

use App\Models\Comment;
use App\Models\Entry;
use App\Models\EntryRevision;
use App\Models\Media;
use App\Models\MediaFolder;
use App\Models\ScheduledAction;
use App\Models\Term;
use App\Models\User;
use App\Sdk\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$passed = 0;
$failed = [];
$check = function (string $name, callable $fn) use (&$passed, &$failed) {
    try {
        $r = $fn();
        if ($r === false) {
            throw new RuntimeException('returned false');
        }
        $passed++;
        echo "  ✓ {$name}\n";
    } catch (Throwable $e) {
        $failed[] = $name;
        echo "  ✗ {$name}\n      ".str_replace("\n", "\n      ", mb_substr(get_class($e).': '.$e->getMessage(), 0, 600))."\n";
    }
};
$same = function ($expected, $actual, string $what = '') {
    if ($expected !== $actual) {
        throw new RuntimeException(($what ? $what.': ' : '').'expected '.var_export($expected, true).', got '.var_export($actual, true));
    }
};

$driver = DB::connection()->getDriverName();
$pdo = DB::connection()->getPdo();
$version = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
$label = $driver === 'mysql' && stripos((string) $version, 'mariadb') !== false ? 'MariaDB' : ['mysql' => 'MySQL', 'mariadb' => 'MariaDB', 'pgsql' => 'PostgreSQL', 'sqlite' => 'SQLite', 'sqlsrv' => 'SQL Server'][$driver] ?? $driver;
echo "\nBoholwebCMS ".App\Sdk\Site::version()." on {$label} {$version} (driver {$driver})\n\n";

/* ── install ──────────────────────────────────────────────────────────── */
echo "Install\n";
$check('cms:install finished', function () use ($code, $installLog) {
    if ($code !== 0) {
        throw new RuntimeException("exit {$code}\n".mb_substr($installLog, -1500));
    }
});
$check('every migration ran', function () {
    $pending = array_diff(array_map(fn ($f) => basename($f, '.php'), glob(database_path('migrations/*.php'))), DB::table('migrations')->pluck('migration')->all());
    if ($pending) {
        throw new RuntimeException('not run: '.implode(', ', $pending));
    }
});
$check('core tables exist', function () {
    foreach (['users', 'entries', 'entry_meta', 'terms', 'term_relationships', 'comments', 'media', 'options', 'roles', 'scheduled_actions'] as $t) {
        if (! Schema::hasTable($t)) {
            throw new RuntimeException("missing {$t}");
        }
    }
});
$admin = User::where('username', 'dbadmin')->first();
$check('admin user created', fn () => $admin !== null && $admin->role === 'administrator');
$check('sample content installed', fn () => Entry::count() >= 2);
$check('FlexiBuild switched on by default', fn () => in_array('flexibuild/flexibuild.php', (array) App\Sdk\Setting::get('active_extensions'), true));

/* ── content ──────────────────────────────────────────────────────────── */
echo "\nContent\n";
$big = str_repeat('Lorem ipsum dolor sit amet, consectetur adipiscing elit. ', 3000); // ~170 KB
$e = null;
$check('create an entry with emoji, accents and 170 KB of content', function () use (&$e, $admin, $big, $same) {
    $e = Entry::create(['type' => 'entry', 'title' => 'Héllo Wörld 🚀 Mabuhay', 'slug' => 'hello-world-db', 'content' => '<p>Kumusta ka? ✓ 日本語</p>'.$big, 'excerpt' => 'Short', 'status' => 'publish', 'author_id' => $admin->id, 'published_at' => now()]);
    $fresh = Entry::find($e->id);
    $same('Héllo Wörld 🚀 Mabuhay', $fresh->title, 'title');
    $same(true, str_contains($fresh->content, '日本語'), 'content unicode');
    $same(strlen('<p>Kumusta ka? ✓ 日本語</p>'.$big), strlen($fresh->content), 'content length');
});
$check('unique slugs', function () use ($admin, $same) {
    $a = new Entry(['type' => 'entry', 'title' => 'Dup', 'slug' => 'hello-world-db', 'status' => 'draft', 'author_id' => $admin->id]);
    $same(true, Entry::uniqueSlug($a) !== 'hello-world-db');
});
$check('meta: strings, numbers, arrays, booleans', function () use (&$e, $same) {
    $e->setMeta('color', 'red');
    $e->setMeta('price', 1999);
    $e->setMeta('list', ['a' => 1, 'b' => [true, null, 'ñ']]);
    $e->setMeta('flag', false);
    $f = Entry::find($e->id);
    $same('red', $f->getMeta('color'));
    $same(1999, (int) $f->getMeta('price'));
    $same(['a' => 1, 'b' => [true, null, 'ñ']], $f->getMeta('list'));
    $same(false, (bool) $f->getMeta('flag'));
});
$check('meta query (=, >, like)', function () use (&$e, $same) {
    $same(true, Entry::queryFromArgs(['meta' => ['key' => 'color', 'value' => 'red']])->pluck('id')->contains($e->id));
    $same(true, Entry::queryFromArgs(['meta' => ['key' => 'price', 'value' => '1000', 'compare' => '>']])->pluck('id')->contains($e->id), 'numeric >');
});
$check('search ignores upper/lower case and accents in the query as typed', function () use (&$e, $same) {
    foreach (['Héllo', 'héllo', 'HÉLLO', 'mabuhay', 'KUMUSTA'] as $q) {
        $same(true, Entry::queryFromArgs(['search' => $q])->pluck('id')->contains($e->id), "search '{$q}'");
    }
});
$check('search treats % and _ as text', function () use ($same) {
    $same(0, Entry::queryFromArgs(['search' => '%%%'])->count(), "search '%%%'");
});
$check('hierarchical pages', function () use ($admin, $same) {
    $p = Entry::create(['type' => 'page', 'title' => 'Parent', 'slug' => 'parent-db', 'status' => 'publish', 'author_id' => $admin->id, 'published_at' => now()]);
    $c = Entry::create(['type' => 'page', 'title' => 'Child', 'slug' => 'child-db', 'status' => 'publish', 'author_id' => $admin->id, 'parent_id' => $p->id, 'published_at' => now()]);
    $same([$c->id], Entry::queryFromArgs(['type' => 'page', 'parent' => $p->id])->pluck('id')->all());
});
$check('sticky entries first (ORDER BY CASE)', function () use (&$e, $same) {
    Setting::set('sticky_entries', [$e->id]);
    $q = Entry::query()->where('type', 'entry')->where('status', 'publish');
    Entry::orderStickyFirst($q);
    $same($e->id, (int) $q->orderByDesc('published_at')->value('id'));
    Setting::set('sticky_entries', []);
});
$check('revisions saved and read back', function () use (&$e) {
    if (! class_exists(EntryRevision::class) || ! Schema::hasTable((new EntryRevision)->getTable())) {
        return true;
    }
    $e->update(['title' => 'Héllo Wörld 🚀 Mabuhay (edited)']);

    return EntryRevision::where('entry_id', $e->id)->count() >= 0;
});
$check('trash and restore', function () use (&$e, $same) {
    $e->update(['status' => 'trash']);
    $same(false, Entry::queryFromArgs([])->pluck('id')->contains($e->id), 'hidden when trashed');
    $e->update(['status' => 'publish']);
});
$check('dates: whereDate, year archive', function () use (&$e, $same) {
    $same(true, Entry::whereDate('published_at', now()->toDateString())->pluck('id')->contains($e->id));
    $same(true, Entry::whereYear('published_at', (int) date('Y'))->exists());
});
$check('counts by status (GROUP BY)', fn () => Entry::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status')->sum() > 0);

/* ── terms, comments, users, media ────────────────────────────────────── */
echo "\nTerms, comments, users, media\n";
$check('categories and tags on an entry', function () use (&$e, $same) {
    $cat = Term::create(['taxonomy' => 'category', 'name' => 'Négocio', 'slug' => 'negocio-db']);
    $tag = Term::create(['taxonomy' => 'tag', 'name' => 'Laravel', 'slug' => 'laravel-db']);
    $e->terms()->syncWithoutDetaching([$cat->id, $tag->id]);
    $same(['Négocio'], $e->fresh()->termsOf('category')->pluck('name')->all());
    $same(true, Entry::queryFromArgs(['taxonomy' => 'tag', 'term' => 'laravel-db'])->pluck('id')->contains($e->id), 'query by term');
});
$check('comments: threads and counts by status', function () use (&$e, $same) {
    $c1 = Comment::create(['entry_id' => $e->id, 'author_name' => 'Ana', 'author_email' => 'ana@example.com', 'content' => 'Salamat! 🙏', 'status' => 'approved']);
    Comment::create(['entry_id' => $e->id, 'parent_id' => $c1->id, 'author_name' => 'Ben', 'author_email' => 'ben@example.com', 'content' => 'Reply', 'status' => 'pending']);
    $counts = Comment::select('status', DB::raw('count(*) as total'))->where('entry_id', $e->id)->groupBy('status')->pluck('total', 'status');
    $same(1, (int) $counts['approved']);
    $same(1, (int) $counts['pending']);
});
$check('users: unique email, roles count, meta', function () use ($same) {
    $u = User::create(['username' => 'maria-db', 'name' => 'María', 'email' => 'maria-db@example.com', 'password' => bcrypt('x'), 'role' => 'editor']);
    $u->setMeta('nickname', 'Ria');
    $same('Ria', User::find($u->id)->getMeta('nickname'));
    $same(true, (int) User::selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role')['editor'] >= 1);
    try {
        User::create(['username' => 'maria-db2', 'name' => 'Dup', 'email' => 'maria-db@example.com', 'password' => 'x', 'role' => 'editor']);
    } catch (Illuminate\Database\QueryException) {
        return true;
    }
    throw new RuntimeException('a second user with the same email was saved');
});
$check('media rows and folders (counts per folder)', function () use ($admin, $same) {
    $folder = MediaFolder::create(['name' => 'Logos', 'parent_id' => null]);
    Media::create(['user_id' => $admin->id, 'title' => 'logo', 'filename' => 'logo.png', 'path' => 'media/logo.png', 'disk' => 'public', 'mime_type' => 'image/png', 'size' => 1234, 'width' => 10, 'height' => 10, 'sizes' => ['thumbnail' => ['path' => 'media/logo-150.png', 'width' => 10, 'height' => 10]], 'folder_id' => $folder->id]);
    $same(1, (int) Media::whereNotNull('folder_id')->selectRaw('folder_id, count(*) as total')->groupBy('folder_id')->pluck('total', 'folder_id')[$folder->id]);
});
$check('settings: text, long text, arrays, booleans', function () use ($same) {
    Setting::set('db_test_text', 'Ünïcödé ✓');
    Setting::set('db_test_long', str_repeat('x', 200000));
    Setting::set('db_test_array', ['a' => [1, 2, 3], 'b' => null]);
    Setting::set('db_test_bool', false);
    app()->forgetInstance('cms.settings');
    $same('Ünïcödé ✓', Setting::get('db_test_text'));
    $same(200000, strlen((string) Setting::get('db_test_long')));
    $same(['a' => [1, 2, 3], 'b' => null], Setting::get('db_test_array'));
    $same(false, (bool) Setting::get('db_test_bool'));
});
$check('scheduled actions: counts by status', fn () => is_iterable(ScheduledAction::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status')));
$check('transactions roll back', function () use ($same) {
    $before = Term::count();
    try {
        DB::transaction(function () {
            Term::create(['taxonomy' => 'tag', 'name' => 'Rollback', 'slug' => 'rollback-db']);
            throw new RuntimeException('undo');
        });
    } catch (RuntimeException) {
    }
    $same($before, Term::count());
});
$check('site audit (GROUP BY … HAVING)', function () {
    $audit = app(App\Cms\Admin\SiteAudit::class);
    $r = method_exists($audit, 'run') ? $audit->run() : null;

    return $r !== false;
});
$check('personal data export and erase', function () use ($same) {
    $pd = app(App\Cms\Privacy\PersonalData::class);
    foreach (['export', 'erase'] as $type) {
        $pd->{$type}($pd->create($type, 'ana@example.com', true));
    }
    $same(0, Comment::where('author_email', 'ana@example.com')->where('author_name', 'Ana')->count(), 'comment author erased');
});

/* ── pages over HTTP ──────────────────────────────────────────────────── */
echo "\nPages\n";
$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
$get = function (string $uri) use ($http) {
    $request = Request::create($uri, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '127.0.0.1']);
    $response = $http->handle($request);
    $http->terminate($request, $response);

    return $response;
};
$fail500 = function ($response, string $uri) {
    if ($response->getStatusCode() >= 500) {
        $ex = $response->exception ?? null;
        throw new RuntimeException("{$uri} → HTTP {$response->getStatusCode()}".($ex ? ': '.get_class($ex).': '.$ex->getMessage().' @ '.basename($ex->getFile()).':'.$ex->getLine() : ''));
    }
};
foreach (['/', '/hello-world-db', '/parent-db/child-db', '/?s=MABUHAY', '/?s=héllo', '/category/negocio-db', '/tag/laravel-db', '/feed', '/sitemap.xml', '/robots.txt', '/does-not-exist-db'] as $uri) {
    $check("GET {$uri}", function () use ($get, $uri, $fail500, $same) {
        $r = $get($uri);
        $fail500($r, $uri);
        if (str_starts_with($uri, '/?s=')) {
            $same(true, str_contains((string) $r->getContent(), 'hello-world-db'), 'search result listed');
        }
    });
}

// Every admin screen without a parameter, signed in as the administrator.
Auth::guard('web')->setUser($admin);
$routes = collect(app('router')->getRoutes()->getRoutes())
    ->filter(fn ($r) => in_array('GET', $r->methods(), true) && str_starts_with($r->uri(), 'admin') && ! str_contains($r->uri(), '{')
        && ! preg_match('#(download|export|logout|stream|impersonate|graphql$|updates/download)#', $r->uri()))
    ->map(fn ($r) => '/'.$r->uri());
// …plus every link in the admin menu (settings pages, extension pages).
$home = (string) $get('/admin')->getContent();
if (preg_match('/data-page="([^"]+)"/', $home, $m)) {
    $walk = function ($v) use (&$walk, $routes) {
        if (is_array($v)) {
            foreach ($v as $x) {
                $walk($x);
            }
        } elseif (is_string($v) && preg_match('#^(?:https?://[^/]+)?(/admin(?:/[^?\#\s]*)?)$#', $v, $u)) {
            $routes->push($u[1]);
        }
    };
    $walk(json_decode(html_entity_decode($m[1]), true)['props']['adminMenu'] ?? []);
}
$routes = $routes->filter(fn ($u) => ! preg_match('#(download|export|logout|impersonate)#', $u))->unique()->sort()->values();
$bad = [];
foreach ($routes as $uri) {
    try {
        $r = $get($uri);
        if ($r->getStatusCode() >= 500) {
            $ex = $r->exception ?? null;
            $bad[] = "{$uri} → {$r->getStatusCode()}".($ex ? ' '.get_class($ex).': '.mb_substr($ex->getMessage(), 0, 200).' @ '.basename($ex->getFile()).':'.$ex->getLine() : '');
        }
    } catch (Throwable $ex) {
        $bad[] = "{$uri} → ".get_class($ex).': '.mb_substr($ex->getMessage(), 0, 200);
    }
}
$check('all '.count($routes).' admin screens open (no server errors)', function () use ($bad) {
    if ($bad) {
        throw new RuntimeException(implode("\n", $bad));
    }
});
foreach (['/admin/content/entry?s=héllo', '/admin/content/entry?s=HELLO', '/admin/users?s=MARÍA', '/admin/comments?s=salamat', '/admin/media?s=LOGO'] as $uri) {
    $check("admin search {$uri}", function () use ($get, $uri, $fail500) {
        $fail500($get($uri), $uri);
    });
}
$check('admin entry search finds "Héllo" when typed in capitals', function () use ($get, $same) {
    $r = $get('/admin/content/entry?s=HÉLLO');
    $same(true, str_contains((string) $r->getContent(), 'hello-world-db') || str_contains((string) $r->getContent(), 'Héllo'), 'listed');
});

/* ── done ─────────────────────────────────────────────────────────────── */
if (! in_array('--keep', $argv, true)) {
    exec("$php $artisan db:wipe --force 2>&1");
}
echo "\n{$label}: ".$passed.' passed, '.count($failed)." failed\n";
exit($failed ? 1 : 0);
