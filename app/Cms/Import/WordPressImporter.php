<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Import;

use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Content\NavMenus;
use App\Cms\Content\TaxonomyRegistry;
use App\Cms\Extensions\TemplateManager;
use App\Cms\Support\ImageProcessor;
use App\Models\Comment;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Term;
use App\Models\User;
use App\Sdk\Account;
use App\Sdk\Content;
use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Tools → Import → WordPress.
 *
 * 1. prepare()  reads the uploaded WXR file once and splits it into small
 *               JSON-lines files (attachments, content, menu items) in
 *               storage/app/imports/{token}/.
 * 2. start()    stores the choices from the mapping screen (authors, which
 *               WordPress post type becomes which entry type, options).
 * 3. step()     imports in small batches until a time budget is used up and
 *               reports progress — the browser keeps calling it, so big sites
 *               import on shared hosting without timeouts:
 *               authors → terms → attachments → content → menus → finish.
 *
 * Hooks:
 *   filter wordpress_import_entry_data ($data, $item, $state)    before an entry is created (return null to skip)
 *   filter wordpress_import_entry_meta ($meta, $item, $entryType)
 *   filter wordpress_import_type_map   ($map, $summary)          default post type → entry type mapping
 *   action wordpress_import_entry      ($entry, $item)           after an entry, its meta and terms are saved
 *   action wordpress_import_done       ($stats, $token)
 */
class WordPressImporter
{
    public const PHASES = ['authors', 'terms', 'attachments', 'items', 'menus', 'finish'];

    public function dir(string $token = '', string $file = ''): string
    {
        $token = preg_replace('/[^A-Za-z0-9]/', '', $token);

        return storage_path('app/imports'.($token !== '' ? '/'.$token : '').($file !== '' ? '/'.$file : ''));
    }

    /* ------------------------------------------------------------- prepare */

    /** Read the export file and split it into work files. Returns the token. */
    public function prepare(string $path, string $originalName = 'export.xml'): string
    {
        $parser = new WxrParser($path);
        $header = $parser->header();

        $token = Str::random(32);
        $dir = $this->dir($token);
        File::ensureDirectoryExists($dir);

        $files = ['attachments' => fopen($dir.'/attachments.jsonl', 'w'), 'items' => fopen($dir.'/items.jsonl', 'w'), 'menus' => fopen($dir.'/menus.jsonl', 'w')];
        $types = [];
        $taxonomies = [];
        $counts = ['attachments' => 0, 'items' => 0, 'menus' => 0, 'comments' => 0];
        $menuNames = [];
        try {
            foreach ($parser->items() as $item) {
                $type = $item['post_type'];
                $file = match (true) {
                    $type === 'attachment' => 'attachments',
                    $type === 'nav_menu_item' => 'menus',
                    in_array($type, WordPressContent::INTERNAL_TYPES, true) => null,
                    default => 'items',
                };
                if ($file === 'items') {
                    if (WordPressContent::status($item['status']) === null) {
                        continue; // auto-drafts etc.
                    }
                    $types[$type] = ($types[$type] ?? 0) + 1;
                    $counts['comments'] += count($item['comments']);
                    foreach ($item['terms'] as $t) {
                        if (! in_array($t['taxonomy'], WordPressContent::INTERNAL_TAXONOMIES, true)) {
                            $taxonomies[$t['taxonomy']] = ($taxonomies[$t['taxonomy']] ?? 0) + 0; // seen
                        }
                    }
                }
                if ($file === 'menus') {
                    foreach ($item['terms'] as $t) {
                        if ($t['taxonomy'] === 'nav_menu') {
                            $menuNames[$t['slug']] = $t['name'];
                        }
                    }
                }
                if ($file) {
                    fwrite($files[$file], json_encode($item, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
                    $counts[$file]++;
                }
            }
        } finally {
            foreach ($files as $fh) {
                fclose($fh);
            }
        }

        // Terms declared in the header (with parents) + the ones only used on items.
        $terms = [];
        foreach (array_merge($header['categories'], $header['tags'], $header['terms']) as $t) {
            if ($t['slug'] === '' || in_array($t['taxonomy'], WordPressContent::INTERNAL_TAXONOMIES, true)) {
                if ($t['taxonomy'] === 'nav_menu' && $t['slug'] !== '') {
                    $menuNames[$t['slug']] = $t['name'] ?: $t['slug'];
                }

                continue;
            }
            $terms[$t['taxonomy'].':'.$t['slug']] = $t;
            $taxonomies[$t['taxonomy']] = ($taxonomies[$t['taxonomy']] ?? 0) + 1;
        }

        $state = [
            'token' => $token,
            'file' => mb_substr($originalName, 0, 200),
            'created_at' => time(),
            'user_id' => Account::id(),
            'site' => ['title' => $header['title'], 'url' => $header['base_blog_url'], 'base_url' => $header['base_url'], 'version' => $header['version']],
            'authors' => array_values($header['authors']),
            'terms' => $terms,
            'menus' => $menuNames,
            'types' => $types,
            'taxonomies' => $taxonomies,
            'counts' => $counts,
            'phase' => 'ready',
        ];
        $this->save($token, $state);

        return $token;
    }

    /** Data for the mapping screen. */
    public function summary(string $token): array
    {
        $state = $this->load($token);
        $cmsTypes = $this->cmsTypes();
        $cmsTaxonomies = array_keys(app(TaxonomyRegistry::class)->all());

        $typeMap = [];
        foreach ($state['types'] as $type => $count) {
            $typeMap[$type] = WordPressContent::suggestType($type, array_keys($cmsTypes));
        }
        $typeMap = (array) Hook::process('importer:wordpress:type_map', $typeMap, $state);

        $users = User::orderBy('name')->get(['id', 'name', 'username', 'email']);
        $authors = array_map(function ($a) use ($users) {
            $match = $users->first(fn ($u) => strcasecmp($u->username, $a['login']) === 0 || ($a['email'] !== '' && strcasecmp($u->email, $a['email']) === 0));

            return $a + ['suggest' => $match ? (string) $match->id : 'new'];
        }, $state['authors']);

        return [
            'token' => $token,
            'file' => $state['file'],
            'site' => $state['site'],
            'counts' => $state['counts'],
            'types' => collect($state['types'])->map(fn ($count, $type) => ['type' => $type, 'count' => $count, 'suggest' => $typeMap[$type] ?? ''])->values()->all(),
            'taxonomies' => collect($state['taxonomies'])->map(fn ($c, $tax) => ['taxonomy' => $tax, 'count' => count(array_filter($state['terms'], fn ($t) => $t['taxonomy'] === $tax)), 'suggest' => WordPressContent::suggestTaxonomy($tax, $cmsTaxonomies) ?? ''])->values()->all(),
            'menus' => array_values($state['menus']),
            'authors' => $authors,
            'cmsTypes' => collect($cmsTypes)->map(fn ($t, $name) => ['value' => $name, 'label' => $t['label']])->values()->all(),
            'cmsTaxonomies' => collect(app(TaxonomyRegistry::class)->all())->map(fn ($t, $name) => ['value' => $name, 'label' => $t['label'] ?? $name])->values()->all(),
            'users' => $users->map(fn ($u) => ['value' => (string) $u->id, 'label' => "{$u->name} ({$u->username})"])->values()->all(),
            'phase' => $state['phase'],
        ];
    }

    /* --------------------------------------------------------------- start */

    public function start(string $token, array $options): array
    {
        $state = $this->load($token);
        $cmsTypes = array_keys($this->cmsTypes());
        $cmsTaxonomies = array_keys(app(TaxonomyRegistry::class)->all());

        $types = [];
        foreach ($state['types'] as $type => $count) {
            $target = (string) ($options['types'][$type] ?? '');
            $types[$type] = in_array($target, $cmsTypes, true) ? $target : null;
        }
        $taxonomies = [];
        foreach ($state['taxonomies'] as $tax => $count) {
            $target = (string) ($options['taxonomies'][$tax] ?? '');
            $taxonomies[$tax] = in_array($target, $cmsTaxonomies, true) ? $target : null;
        }
        $authors = [];
        foreach ($state['authors'] as $a) {
            $choice = (string) ($options['authors'][$a['login']] ?? 'new');
            $authors[$a['login']] = $choice === 'new' || ctype_digit($choice) ? $choice : 'new';
        }

        $state['options'] = [
            'types' => $types,
            'taxonomies' => $taxonomies,
            'authors' => $authors,
            'attachments' => (bool) ($options['attachments'] ?? true),
            'comments' => (bool) ($options['comments'] ?? true),
            'menus' => (bool) ($options['menus'] ?? true),
            'skip_existing' => (bool) ($options['skip_existing'] ?? true),
            'strip_blocks' => (bool) ($options['strip_blocks'] ?? true),
            'rewrite_links' => (bool) ($options['rewrite_links'] ?? true),
        ];
        $state['phase'] = 'authors';
        $state['offset'] = 0;
        $state['line'] = 0;
        $state['maps'] = ['users' => [], 'terms' => [], 'wpterms' => [], 'entries' => [], 'media' => [], 'urls' => [], 'links' => [], 'parents' => [], 'thumbs' => [], 'galleries' => [], 'created' => []];
        $state['stats'] = ['authors' => 0, 'terms' => 0, 'media' => 0, 'entries' => 0, 'comments' => 0, 'menus' => 0, 'skipped' => 0, 'failed' => 0];
        $state['log'] = [];
        $state['started_at'] = time();
        $this->save($token, $state);

        return $this->progress($state);
    }

    /* ---------------------------------------------------------------- step */

    /** Import for up to $seconds, then report progress. */
    public function step(string $token, float $seconds = 8.0): array
    {
        $state = $this->load($token);
        if (! in_array($state['phase'], self::PHASES, true)) {
            return $this->progress($state);
        }
        $until = microtime(true) + $seconds;
        @set_time_limit(max(60, (int) ($seconds * 4)));

        try {
            while (microtime(true) < $until && in_array($state['phase'], self::PHASES, true)) {
                $more = match ($state['phase']) {
                    'authors' => $this->importAuthors($state),
                    'terms' => $this->importTerms($state),
                    'attachments' => $this->importLines($state, 'attachments.jsonl', function (array $item) use (&$state) { $this->importAttachment($state, $item); }, $until),
                    'items' => $this->importLines($state, 'items.jsonl', function (array $item) use (&$state) { $this->importItem($state, $item); }, $until),
                    'menus' => $this->importMenus($state),
                    'finish' => $this->finish($state, $until),
                };
                if (! $more) {
                    $next = array_search($state['phase'], self::PHASES, true) + 1;
                    $state['phase'] = self::PHASES[$next] ?? 'done';
                    $state['offset'] = 0;
                    $state['line'] = 0;
                    if ($state['phase'] === 'done') {
                        $state['finished_at'] = time();
                        Hook::trigger('importer:wordpress:done', $state['stats'], $token);
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);
            $state['error'] = $e->getMessage();
            $state['phase'] = 'error';
        }

        $this->save($token, $state);

        return $this->progress($state);
    }

    public function progress(array $state): array
    {
        $c = $state['counts'];
        $total = max(1, 2 + ($state['options']['attachments'] ?? true ? $c['attachments'] : 0) + $c['items'] + 2);
        $done = match ($state['phase']) {
            'ready', 'authors' => 0,
            'terms' => 1,
            'attachments' => 2 + ($state['line'] ?? 0),
            'items' => 2 + (($state['options']['attachments'] ?? true) ? $c['attachments'] : 0) + ($state['line'] ?? 0),
            'menus', 'finish' => $total - 1,
            default => $total,
        };

        return [
            'phase' => $state['phase'],
            'percent' => $state['phase'] === 'done' ? 100 : (int) min(99, round($done / $total * 100)),
            'stats' => $state['stats'] ?? [],
            'log' => array_slice($state['log'] ?? [], -50),
            'error' => $state['error'] ?? null,
            'finished' => in_array($state['phase'], ['done', 'error'], true),
        ];
    }

    public function cancel(string $token): void
    {
        File::deleteDirectory($this->dir($token));
    }

    /** Remove work folders older than two days (runs daily). */
    public function cleanup(): void
    {
        foreach (glob($this->dir().'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (filemtime($dir) < time() - 2 * 86400) {
                File::deleteDirectory($dir);
            }
        }
    }

    /* -------------------------------------------------------------- phases */

    protected function importAuthors(array &$state): bool
    {
        foreach ($state['authors'] as $a) {
            $choice = $state['options']['authors'][$a['login']] ?? 'new';
            if ($choice !== 'new' && User::whereKey((int) $choice)->exists()) {
                $state['maps']['users'][$a['login']] = (int) $choice;

                continue;
            }
            $existing = User::where('username', $a['login'])->orWhere(fn ($q) => $a['email'] !== '' ? $q->where('email', $a['email']) : $q->whereRaw('1 = 0'))->first();
            if ($existing) {
                $state['maps']['users'][$a['login']] = $existing->id;

                continue;
            }
            $username = Str::slug($a['login'], '_') ?: 'author_'.Str::random(5);
            while (User::where('username', $username)->exists()) {
                $username .= '_'.Str::lower(Str::random(3));
            }
            $email = filter_var($a['email'], FILTER_VALIDATE_EMAIL) && ! User::where('email', $a['email'])->exists() ? $a['email'] : $username.'@imported.invalid';
            $user = User::create([
                'username' => $username,
                'name' => $a['display_name'] ?: $username,
                'first_name' => $a['first_name'] ?: null,
                'last_name' => $a['last_name'] ?: null,
                'email' => $email,
                'password' => Str::random(40), // they set their own with "Lost your password?"
                'role' => 'author',
            ]);
            $state['maps']['users'][$a['login']] = $user->id;
            $state['stats']['authors']++;
            $this->log($state, "Created user “{$user->name}” ({$username}) for the WordPress author {$a['login']}.");
        }

        return false;
    }

    protected function importTerms(array &$state): bool
    {
        $created = [];
        foreach ($state['terms'] as $key => $t) {
            $tax = $state['options']['taxonomies'][$t['taxonomy']] ?? null;
            if (! $tax) {
                continue;
            }
            $term = Term::firstOrCreate(['taxonomy' => $tax, 'slug' => Str::limit($t['slug'], 180, '')], ['name' => html_entity_decode($t['name'] ?: $t['slug'], ENT_QUOTES), 'description' => $t['description'] ?: null]);
            $state['maps']['terms'][$key] = $term->id;
            $state['maps']['wpterms'][(string) $t['id']] = $term->id;
            if ($term->wasRecentlyCreated) {
                $state['stats']['terms']++;
                $created[$key] = $term->id;
            }
        }
        // Parents (category_parent / term_parent are slugs).
        foreach ($state['terms'] as $key => $t) {
            if (isset($created[$key]) && $t['parent'] !== '' && isset($state['maps']['terms'][$t['taxonomy'].':'.$t['parent']])) {
                Term::whereKey($created[$key])->update(['parent_id' => $state['maps']['terms'][$t['taxonomy'].':'.$t['parent']]]);
            }
        }

        return false;
    }

    /** Run $callback for each line of a work file, resuming where the last step stopped. */
    protected function importLines(array &$state, string $file, callable $callback, float $until): bool
    {
        if ($file === 'attachments.jsonl' && ! $state['options']['attachments']) {
            return false;
        }
        $fh = fopen($this->dir($state['token'], $file), 'r');
        fseek($fh, (int) $state['offset']);
        try {
            while (microtime(true) < $until && ($line = fgets($fh)) !== false) {
                $item = json_decode($line, true);
                if (is_array($item)) {
                    try {
                        $callback($item);
                    } catch (Throwable $e) {
                        report($e);
                        $state['stats']['failed']++;
                        $this->log($state, 'Failed: “'.($item['title'] ?: '#'.$item['id']).'” — '.$e->getMessage(), 'error');
                    }
                }
                $state['offset'] = ftell($fh);
                $state['line']++;
            }

            return ! feof($fh) && fgets($fh) !== false;
        } finally {
            fclose($fh);
        }
    }

    protected function importAttachment(array &$state, array $item): void
    {
        $url = $item['attachment_url'] ?: $item['guid'];
        if ($url === '') {
            return;
        }
        // Already imported earlier (same file name in the same month folder)?
        $date = WordPressContent::date($item['date_gmt'], $item['date']);
        $dir = trim(config('cms.media.directory', 'media'), '/');
        if (preg_match('#/uploads/(\d{4}/\d{2})/#', $url, $m)) {
            $dir .= '/'.$m[1];
        } elseif ($date && Setting::get('uploads_by_month', true)) {
            $dir .= '/'.substr($date, 0, 4).'/'.substr($date, 5, 2);
        }

        $media = $this->download($url, $dir, $state);
        if (! $media) {
            return;
        }
        $media->update(array_filter([
            'title' => html_entity_decode($item['title'], ENT_QUOTES) ?: null,
            'caption' => $item['excerpt'] ?: null,
            'description' => strip_tags($item['content']) ?: null,
            'alt' => WordPressContent::metaValue($item['meta'], '_wp_attachment_image_alt') ?: null,
            'user_id' => $state['maps']['users'][$item['creator']] ?? null,
        ]));
        if ($date) {
            $media->forceFill(['created_at' => $date, 'updated_at' => $date])->save();
        }
        $state['maps']['media'][(string) $item['id']] = $media->id;
        $state['maps']['urls'][$url] = $media->url;
        $state['stats']['media']++;
    }

    protected function importItem(array &$state, array $item): void
    {
        $type = $state['options']['types'][$item['post_type']] ?? null;
        $status = WordPressContent::status($item['status']);
        if (! $type || ! $status) {
            return;
        }
        $slug = Str::limit($item['slug'] ?: (Str::slug($item['title']) ?: 'item-'.$item['id']), 180, '');

        if ($state['options']['skip_existing'] && ($existing = Entry::where('type', $type)->where('slug', $slug)->first())) {
            $state['maps']['entries'][(string) $item['id']] = $existing->id;
            $state['maps']['links'][$item['link']] = $existing->id;
            $state['stats']['skipped']++;

            return;
        }

        $layout = WordPressContent::metaValue($item['meta'], '_wp_page_template');
        $layouts = $this->layouts($type);
        $data = [
            'type' => $type,
            'status' => $status,
            'title' => html_entity_decode($item['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'slug' => $slug,
            'content' => WordPressContent::content($item['content'], $state['options']['strip_blocks']),
            'excerpt' => $item['excerpt'] !== '' ? strip_tags($item['excerpt']) : null,
            'author_id' => $state['maps']['users'][$item['creator']] ?? ($state['user_id'] ?: null),
            'menu_order' => $item['menu_order'],
            'comment_status' => $item['comment_status'] === 'open' ? 'open' : 'closed',
            'password' => $item['password'] !== '' ? $item['password'] : null,
            'template' => $layout && isset($layouts[$layout]) ? $layout : null,
            'published_at' => WordPressContent::date($item['date_gmt'], $item['date']),
        ];
        $data = Hook::process('importer:wordpress:entry_data', $data, $item, $state);
        if (! is_array($data)) {
            return;
        }

        $entry = new Entry(['type' => $type]);
        $entry->fill(array_intersect_key($data, array_flip($entry->getFillable())));
        $entry->type = $type;
        $entry->save();
        if ($data['published_at']) {
            $entry->forceFill(['created_at' => $data['published_at']])->saveQuietly();
        }

        // Meta (WooCommerce products → shop product fields).
        $meta = WordPressContent::meta($item['meta']);
        if ($type === 'product' || $item['post_type'] === 'product') {
            $meta = WordPressContent::productMeta($meta);
        }
        if ($item['sticky']) {
            $meta['_sticky'] = true;
        }
        $meta = (array) Hook::process('importer:wordpress:entry_meta', $meta, $item, $type);
        foreach ($meta as $key => $value) {
            $entry->setMeta((string) $key, $value);
        }
        if ($item['sticky']) {
            $entry->setSticky(true); // shows as sticky in the lists and on the blog (2.18.0)
        }

        // Terms.
        $termIds = [];
        foreach ($item['terms'] as $t) {
            $tax = $state['options']['taxonomies'][$t['taxonomy']] ?? null;
            if (! $tax) {
                continue;
            }
            $key = $t['taxonomy'].':'.$t['slug'];
            if (! isset($state['maps']['terms'][$key])) {
                $term = Term::firstOrCreate(['taxonomy' => $tax, 'slug' => Str::limit($t['slug'], 180, '')], ['name' => html_entity_decode($t['name'] ?: $t['slug'], ENT_QUOTES)]);
                $state['maps']['terms'][$key] = $term->id;
                $state['stats']['terms'] += $term->wasRecentlyCreated ? 1 : 0;
            }
            $termIds[$tax][] = $state['maps']['terms'][$key];
        }
        foreach ($termIds as $tax => $ids) {
            $entry->setTerms($tax, array_values(array_unique($ids)));
        }

        // Things that point at other items are resolved in the finish phase.
        if ($item['parent']) {
            $state['maps']['parents'][(string) $entry->id] = $item['parent'];
        }
        if ($thumb = WordPressContent::metaValue($item['meta'], '_thumbnail_id')) {
            $state['maps']['thumbs'][(string) $entry->id] = (int) $thumb;
        }
        if ($gallery = WordPressContent::metaValue($item['meta'], '_product_image_gallery')) {
            $state['maps']['galleries'][(string) $entry->id] = array_map('intval', array_filter(explode(',', $gallery)));
        }

        $state['maps']['entries'][(string) $item['id']] = $entry->id;
        $state['maps']['links'][$item['link']] = $entry->id;
        $state['maps']['created'][] = $entry->id;
        $state['stats']['entries']++;

        if ($state['options']['comments'] && $item['comments']) {
            $this->importComments($state, $entry, $item['comments']);
        }

        Hook::trigger('importer:wordpress:entry_imported', $entry, $item);
    }

    protected function importComments(array &$state, Entry $entry, array $comments): void
    {
        $authorsById = array_column($state['authors'], 'login', 'id');
        $map = [];
        foreach ($comments as $c) {
            $status = WordPressContent::commentStatus($c['approved']);
            if (! $status || in_array($c['type'], ['pingback', 'trackback'], true)) {
                continue;
            }
            $login = $authorsById[$c['user_id']] ?? null;
            $comment = new Comment([
                'entry_id' => $entry->id,
                'user_id' => $login ? ($state['maps']['users'][$login] ?? null) : null,
                'author_name' => mb_substr($c['author'], 0, 250) ?: 'Anonymous',
                'author_email' => mb_substr($c['author_email'], 0, 250) ?: null,
                'author_url' => mb_substr($c['author_url'], 0, 250) ?: null,
                'author_ip' => mb_substr($c['author_ip'], 0, 45) ?: null,
                'content' => $c['content'],
                'status' => $status,
            ]);
            $date = WordPressContent::date($c['date_gmt'], $c['date']);
            if ($date) {
                $comment->created_at = $date;
                $comment->updated_at = $date;
            }
            $comment->save();
            $map[$c['id']] = ['id' => $comment->id, 'parent' => $c['parent']];
            $state['stats']['comments']++;
        }
        foreach ($map as $wpId => $c) {
            if ($c['parent'] && isset($map[$c['parent']])) {
                Comment::whereKey($c['id'])->update(['parent_id' => $map[$c['parent']]['id']]);
            }
        }
    }

    protected function importMenus(array &$state): bool
    {
        if (! $state['options']['menus'] || ! $state['counts']['menus']) {
            return false;
        }
        $items = [];
        $fh = fopen($this->dir($state['token'], 'menus.jsonl'), 'r');
        while (($line = fgets($fh)) !== false) {
            if (is_array($item = json_decode($line, true))) {
                $items[] = $item;
            }
        }
        fclose($fh);

        // Group by menu (the nav_menu term on each item).
        $byMenu = [];
        foreach ($items as $item) {
            foreach ($item['terms'] as $t) {
                if ($t['taxonomy'] === 'nav_menu') {
                    $byMenu[$t['slug']][] = $item;
                }
            }
        }

        $menus = app(NavMenus::class);
        $existingNames = array_map(fn ($m) => mb_strtolower($m['name']), $menus->all());
        $locations = $menus->locations();
        $assignments = $menus->assignments();

        foreach ($byMenu as $slug => $menuItems) {
            usort($menuItems, fn ($a, $b) => $a['menu_order'] <=> $b['menu_order']);
            $nodes = [];
            foreach ($menuItems as $mi) {
                $node = $this->menuNode($state, $mi);
                if ($node) {
                    $nodes[$mi['id']] = $node + ['_parent' => (int) WordPressContent::metaValue($mi['meta'], '_menu_item_menu_item_parent'), 'children' => []];
                }
            }
            // Build the tree (children whose parent was skipped move up a level).
            $tree = [];
            $refs = [];
            foreach ($nodes as $id => $node) {
                $refs[$id] = $node;
            }
            foreach (array_keys($refs) as $id) {
                $parent = $refs[$id]['_parent'];
                if ($parent && isset($refs[$parent]) && $parent !== $id) {
                    $refs[$parent]['children'][] = &$refs[$id];
                } else {
                    $tree[] = &$refs[$id];
                }
            }
            $tree = json_decode(json_encode($tree), true); // drop references
            $strip = function (array $list) use (&$strip) {
                return array_map(fn ($n) => array_merge(array_diff_key($n, ['_parent' => 1, 'children' => 1]), ['children' => $strip($n['children'] ?? [])]), $list);
            };

            $name = $state['menus'][$slug] ?? Str::headline($slug);
            if (in_array(mb_strtolower($name), $existingNames, true)) {
                $name .= ' (imported)';
            }
            $menu = $menus->create($name);
            $menus->update($menu['id'], $name, $strip($tree));
            $state['stats']['menus']++;
            $this->log($state, "Created the menu “{$name}” with ".count($nodes).' items.');

            // Use the first imported menu for the template's primary location if it's empty.
            if (isset($locations['primary']) && ! isset($assignments['primary'])) {
                $menus->assign('primary', $menu['id']);
                $assignments['primary'] = $menu['id'];
            }
        }

        return false;
    }

    protected function menuNode(array $state, array $mi): ?array
    {
        $kind = WordPressContent::metaValue($mi['meta'], '_menu_item_type');
        $object = (string) WordPressContent::metaValue($mi['meta'], '_menu_item_object');
        $objectId = (string) WordPressContent::metaValue($mi['meta'], '_menu_item_object_id');
        $base = [
            'id' => 'wp'.$mi['id'],
            'title' => html_entity_decode($mi['title'], ENT_QUOTES),
            'target' => WordPressContent::metaValue($mi['meta'], '_menu_item_target') === '_blank' ? '_blank' : '',
            'classes' => implode(' ', array_filter((array) WordPressContent::unserialize((string) WordPressContent::metaValue($mi['meta'], '_menu_item_classes')), 'is_string')),
        ];

        if ($kind === 'post_type') {
            $type = $state['options']['types'][$object] ?? null;
            $id = $state['maps']['entries'][$objectId] ?? null;

            return $type && $id ? $base + ['type' => 'entry_type', 'object' => $type, 'object_id' => $id] : null;
        }
        if ($kind === 'taxonomy') {
            $tax = $state['options']['taxonomies'][$object] ?? null;
            $id = $state['maps']['wpterms'][$objectId] ?? null;

            return $tax && $id ? $base + ['type' => 'taxonomy', 'object' => $tax, 'object_id' => $id] : null;
        }
        if ($kind === 'post_type_archive') {
            $type = $state['options']['types'][$object] ?? null;
            $url = $type ? Content::archiveUrl($type) : null;

            return $url && $base['title'] !== '' ? $base + ['type' => 'custom', 'object' => 'custom', 'url' => $url] : null;
        }
        $url = (string) WordPressContent::metaValue($mi['meta'], '_menu_item_url');
        if ($state['options']['rewrite_links'] && $state['site']['url'] !== '' && str_starts_with($url, rtrim($state['site']['url'], '/'))) {
            $path = substr($url, strlen(rtrim($state['site']['url'], '/')));
            $url = $path === '' || $path === '/' ? Site::url() : $url;
        }

        return $base['title'] !== '' && $url !== '' ? $base + ['type' => 'custom', 'object' => 'custom', 'url' => $url] : null;
    }

    /** Parents, featured images, galleries, and links/images inside the content. */
    protected function finish(array &$state, float $until): bool
    {
        $maps = &$state['maps'];

        foreach ($maps['parents'] as $entryId => $wpParent) {
            if (isset($maps['entries'][(string) $wpParent])) {
                Entry::whereKey((int) $entryId)->update(['parent_id' => $maps['entries'][(string) $wpParent]]);
            }
        }
        $maps['parents'] = [];

        foreach ($maps['thumbs'] as $entryId => $wpMedia) {
            if (isset($maps['media'][(string) $wpMedia])) {
                Entry::whereKey((int) $entryId)->update(['featured_media_id' => $maps['media'][(string) $wpMedia]]);
            }
        }
        $maps['thumbs'] = [];

        foreach ($maps['galleries'] as $entryId => $ids) {
            $mapped = array_values(array_filter(array_map(fn ($id) => $maps['media'][(string) $id] ?? null, $ids)));
            if ($mapped && ($entry = Entry::find((int) $entryId))) {
                $entry->setMeta('_gallery', $mapped);
            }
        }
        $maps['galleries'] = [];

        // Rewrite URLs in the imported content, in batches.
        $links = [];
        if ($state['options']['rewrite_links']) {
            $permalinks = Entry::whereIn('id', array_values(array_unique($maps['links'])))->get()->mapWithKeys(fn ($e) => [$e->id => $e->permalink]);
            foreach ($maps['links'] as $old => $id) {
                if ($old !== '' && isset($permalinks[$id])) {
                    $links[$old] = $permalinks[$id];
                }
            }
        }
        while ($maps['created'] && microtime(true) < $until) {
            $batch = array_splice($maps['created'], 0, 50);
            foreach (Entry::whereIn('id', $batch)->get(['id', 'content']) as $entry) {
                $html = WordPressContent::replaceLinks(WordPressContent::replaceUrls((string) $entry->content, $maps['urls']), $links);
                if ($html !== $entry->content) {
                    Entry::whereKey($entry->id)->update(['content' => $html]);
                }
            }
        }
        if ($maps['created']) {
            return true; // more next step
        }

        Term::recount(Term::pluck('id')->all());
        $this->log($state, 'Import finished.');

        return false;
    }

    /* ------------------------------------------------------------- helpers */

    /** Download one file into the media library. */
    protected function download(string $url, string $dir, array &$state): ?Media
    {
        $allowed = array_diff(
            array_map('strtolower', array_map('trim', explode(',', (string) Hook::process('media:allowed_types', config('cms.media.allowed_mimes'))))),
            ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'shtml', 'htaccess', 'htm', 'html', 'js', 'exe', 'sh', 'cgi', 'pl', 'py', 'svg']
        );
        $path = (string) parse_url($url, PHP_URL_PATH);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (! in_array($ext, $allowed, true)) {
            $this->log($state, 'Skipped '.basename($path).' (file type not allowed).', 'warning');
            $state['stats']['failed']++;

            return null;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'wpimp');
        try {
            static::assertPublicUrl($url);
            $response = Http::timeout(60)->connectTimeout(10)->withOptions([
                'allow_redirects' => ['max' => 3, 'protocols' => ['http', 'https'], 'on_redirect' => fn ($req, $res, $uri) => static::assertPublicUrl((string) $uri)],
            ])->withUserAgent(config('cms.name').' importer; '.url('/'))->get($url);
            if (! $response->successful()) {
                throw new RuntimeException('HTTP '.$response->status());
            }
            $max = (int) config('cms.media.max_upload_kb', 20480) * 1024;
            if (strlen($response->body()) > $max) {
                throw new RuntimeException('larger than the upload limit');
            }
            file_put_contents($tmp, $response->body());
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: 'application/octet-stream';
            if (str_contains($mime, 'php') || str_contains($mime, 'html') || str_contains($mime, 'x-sh')) {
                throw new RuntimeException('unsafe file contents');
            }

            $disk = config('cms.media.disk', 'public');
            $base = Str::slug(pathinfo($path, PATHINFO_FILENAME)) ?: 'file';
            $name = $base.'.'.$ext;
            $i = 1;
            while (Storage::disk($disk)->exists($dir.'/'.$name)) {
                $name = $base.'-'.$i++.'.'.$ext;
            }
            $stream = fopen($tmp, 'r');
            Storage::disk($disk)->put($dir.'/'.$name, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            $meta = app(ImageProcessor::class)->process($disk, $dir.'/'.$name, $mime);

            $media = Media::create(Hook::process('media:data', [
                'user_id' => $state['user_id'] ?: null,
                'title' => Str::headline($base),
                'filename' => $name,
                'path' => $dir.'/'.$name,
                'disk' => $disk,
                'mime_type' => $mime,
                'size' => filesize($tmp),
                'width' => $meta['width'],
                'height' => $meta['height'],
                'sizes' => $meta['sizes'],
            ]));
            Hook::trigger('media:added', $media);

            return $media;
        } catch (Throwable $e) {
            $this->log($state, 'Could not download '.basename($path).': '.$e->getMessage(), 'warning');
            $state['stats']['failed']++;

            return null;
        } finally {
            @unlink($tmp);
        }
    }

    /** Never fetch from this server or the private network (the file's URLs are untrusted). */
    public static function assertPublicUrl(string $url): void
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('not an http(s) URL');
        }
        if (Hook::process('importer:wordpress:allow_private_urls', false, $url)) {
            return;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : array_merge(
            array_column(@dns_get_record($host, DNS_A) ?: [], 'ip'),
            array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6')
        );
        if (! $ips) {
            $ip = gethostbyname($host);
            $ips = $ip !== $host ? [$ip] : [];
        }
        if (! $ips) {
            throw new RuntimeException("the host {$host} could not be found");
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException("{$host} is a private or local address");
            }
        }
    }

    protected function cmsTypes(): array
    {
        return array_filter(app(EntryTypeRegistry::class)->all(), fn ($t) => $t['admin_ui'] ?? true);
    }

    protected function layouts(string $type): array
    {
        try {
            return (array) app(TemplateManager::class)->pageLayouts($type);
        } catch (Throwable) {
            return [];
        }
    }

    protected function log(array &$state, string $message, string $level = 'info'): void
    {
        $state['log'][] = ['level' => $level, 'message' => $message];
        if (count($state['log']) > 500) {
            $state['log'] = array_slice($state['log'], -500);
        }
    }

    public function load(string $token): array
    {
        $file = $this->dir($token, 'state.json');
        $state = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($state) || ($state['token'] ?? null) !== $token) {
            throw new RuntimeException('This import was not found or has expired. Upload the file again.');
        }

        return $state;
    }

    protected function save(string $token, array $state): void
    {
        file_put_contents($this->dir($token, 'state.json'), json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX);
    }
}
