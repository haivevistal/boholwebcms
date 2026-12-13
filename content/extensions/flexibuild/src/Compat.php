<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * The one place FlexiBuild talks to BoholwebCMS. Everything goes through the CMS 2.0
 * developer API (App\Sdk: Hook, Setting, Account, Panel, Content, Template, Extension, Asset,
 * Shortcode, ContentBlock, Navigation, Respond, Site). If a call ever changes in a future CMS
 * version, it only needs fixing here.
 */

namespace FlexiBuild;

final class Compat
{
    /** Entry model classes tried for direct content writes (first that exists wins). */
    public const ENTRY_MODELS = ['App\\Models\\Entry', 'App\\Cms\\Models\\Entry'];

    /** Fully-qualified SDK class, or null when it is not available. */
    public static function sdk(string $class): ?string
    {
        $fqn = 'App\\Sdk\\'.$class;

        return class_exists($fqn) ? $fqn : null;
    }

    /** Call an SDK method if it exists; otherwise return $fallback. */
    private static function try(string $class, string $method, array $args, $fallback = null)
    {
        $c = self::sdk($class);
        if (! $c || ! method_exists($c, $method)) {
            return $fallback;
        }

        return $c::$method(...$args);
    }

    // ------------------------------------------------------------------ hooks (events & modifiers)

    public static function on(string $hook, callable $cb, int $priority = 10): void
    {
        self::try('Hook', 'on', [$hook, $cb, $priority]);
    }

    public static function modify(string $hook, callable $cb, int $priority = 10): void
    {
        self::try('Hook', 'modify', [$hook, $cb, $priority]);
    }

    public static function trigger(string $hook, ...$args): void
    {
        self::try('Hook', 'trigger', [$hook, ...$args]);
    }

    public static function process(string $hook, $value, ...$args)
    {
        $c = self::sdk('Hook');

        return $c ? $c::process($hook, $value, ...$args) : $value;
    }

    /** Run an event and return what its listeners printed. */
    public static function capture(string $hook, ...$args): string
    {
        $c = self::sdk('Hook');
        if ($c && method_exists($c, 'capture')) {
            return (string) $c::capture($hook, ...$args);
        }
        ob_start();
        self::trigger($hook, ...$args);

        return (string) ob_get_clean();
    }

    // ------------------------------------------------------------------ settings

    public static function option(string $name, $default = null)
    {
        $c = self::sdk('Setting');

        return $c ? $c::get($name, $default) : $default;
    }

    public static function updateOption(string $name, $value): void
    {
        self::try('Setting', 'set', [$name, $value]);
    }

    public static function addOption(string $name, $value): void
    {
        self::try('Setting', 'add', [$name, $value]);
    }

    public static function forgetOption(string $name): void
    {
        self::try('Setting', 'forget', [$name]);
    }

    /** First non-empty setting among several possible names. */
    public static function firstOption(array $names, $default = null)
    {
        foreach ($names as $n) {
            $v = self::option($n, null);
            if ($v !== null && $v !== '' && $v !== false) {
                return $v;
            }
        }

        return $default;
    }

    // ------------------------------------------------------------------ entries

    public static function getMeta(int $id, string $key, $default = null)
    {
        try {
            $v = self::try('Content', 'meta', [$id, $key]);
        } catch (\Throwable) {
            $v = null;
        }

        return ($v === null || $v === '' || $v === false) ? $default : $v;
    }

    public static function setMeta(int $id, string $key, $value): void
    {
        self::try('Content', 'setMeta', [$id, $key, $value]);
    }

    public static function deleteMeta(int $id, string $key): void
    {
        $c = self::sdk('Content');
        if ($c && method_exists($c, 'forgetMeta')) {
            $c::forgetMeta($id, $key);
        } elseif ($c) {
            $c::setMeta($id, $key, null);
        }
    }

    /** One entry as a normalized array, or null. */
    private static int $entryDepth = 0;

    public static function entry($idOrEntry): ?array
    {
        if ($idOrEntry === null || $idOrEntry === 0 || $idOrEntry === '') {
            return null;
        }
        if (self::$entryDepth > 4) { // a hook that loads entries while an entry loads: stop instead of looping
            return null;
        }
        self::$entryDepth++;
        try {
            return self::entryInner($idOrEntry);
        } finally {
            self::$entryDepth--;
        }
    }

    private static function entryInner($idOrEntry): ?array
    {
        if (is_array($idOrEntry) || is_object($idOrEntry)) {
            return self::normalizeEntry($idOrEntry);
        }
        $raw = null;
        try {
            $raw = self::try('Content', 'entry', [(int) $idOrEntry]);
        } catch (\Throwable) {
        }
        if (! $raw && ($model = self::entryModel())) {
            $raw = $model::query()->find((int) $idOrEntry);
        }

        return $raw ? self::normalizeEntry($raw) : null;
    }

    public static function normalizeEntry($e): ?array
    {
        if ($e === null) {
            return null;
        }
        $raw = $e;
        if (is_object($e) && method_exists($e, 'toArray')) {
            $a = $e->toArray();
        } elseif (is_object($e)) {
            $a = get_object_vars($e);
        } else {
            $a = (array) $e;
        }
        $pick = function (array $keys, $default = '') use ($a) {
            foreach ($keys as $k) {
                if (isset($a[$k]) && $a[$k] !== '') {
                    return $a[$k];
                }
            }

            return $default;
        };
        $text = function ($v, array $keys = ['html', 'source', 'text']) {
            if (is_array($v)) {
                foreach ($keys as $k) {
                    if (isset($v[$k]) && is_string($v[$k])) {
                        return $v[$k];
                    }
                }

                return '';
            }

            return (string) $v;
        };
        $id = (int) $pick(['id'], 0);
        $entry = [
            'id' => $id,
            'type' => (string) $pick(['type', 'entry_type'], 'entry'),
            'title' => $text($pick(['title'])),
            'slug' => (string) $pick(['slug']),
            'content' => $text($pick(['content']), ['source', 'html']),
            'excerpt' => $text($pick(['excerpt']), ['source', 'text']),
            'status' => (string) $pick(['status'], 'publish'),
            'author_id' => (int) $pick(['author_id', 'user_id'], 0),
            'parent_id' => (int) $pick(['parent_id'], 0),
            'date' => (string) $pick(['published_at', 'date', 'created_at']),
            'modified' => (string) $pick(['updated_at', 'modified']),
            'featured_image' => '',
            'url' => '',
            'raw' => $raw,
        ];
        try {
            $entry['featured_image'] = self::featuredImageOf($a, $raw, $id);
        } catch (\Throwable) {
            $entry['featured_image'] = '';
        }
        try {
            $entry['url'] = self::permalink($raw, $id);
        } catch (\Throwable) {
            $entry['url'] = '';
        }

        return $entry;
    }

    public static function permalink($raw, int $id = 0): string
    {
        $c = self::sdk('Content');
        if ($c && method_exists($c, 'url')) {
            foreach ([$raw, $id] as $arg) {
                if (! $arg) {
                    continue;
                }
                try {
                    return (string) $c::url($arg);
                } catch (\Throwable) {
                }
            }
        }

        return self::homeUrl('/');
    }

    /**
     * The featured image URL of an entry, whatever shape the core hands over: a URL, a media object or array,
     * a media ID (image_id / featured_image_id / featured_media_id …), or — when the data passed along doesn't
     * carry it (e.g. page props) — the entry row itself or its meta.
     */
    private static array $featuredMemo = [];

    private static int $featuredDepth = 0;

    public static function featuredImageOf(array $a, $raw = null, int $id = 0): string
    {
        if ($id > 0 && isset(self::$featuredMemo[$id])) {
            return self::$featuredMemo[$id];
        }
        if (self::$featuredDepth > 2) {
            return '';
        }
        self::$featuredDepth++;
        try {
            return self::featuredImageInner($a, $raw, $id);
        } finally {
            self::$featuredDepth--;
        }
    }

    private static function featuredImageInner(array $a, $raw, int $id): string
    {
        $urlOf = function ($v) {
            if (is_object($v)) {
                $v = method_exists($v, 'toArray') ? $v->toArray() + ['__obj' => $v] : get_object_vars($v);
            }
            if (is_array($v)) {
                $obj = $v['__obj'] ?? null;
                unset($v['__obj']);
                foreach (['url', 'src', 'full_url', 'original_url', 'original', 'full'] as $k) {
                    if (! empty($v[$k]) && is_string($v[$k])) {
                        return $v[$k];
                    }
                }
                if (! empty($v['sizes']) && is_array($v['sizes'])) {
                    foreach (['full', 'large', 'medium_large', 'medium'] as $k) {
                        $sz = $v['sizes'][$k] ?? null;
                        if (is_string($sz) && $sz !== '') {
                            return $sz;
                        }
                        if (is_array($sz) && ! empty($sz['url'])) {
                            return (string) $sz['url'];
                        }
                    }
                }
                if ($obj) {
                    $u = self::mediaUrl($obj);
                    if ($u !== '') {
                        return $u;
                    }
                }
                if (! empty($v['id']) && is_numeric($v['id'])) {
                    return self::attachmentUrl((int) $v['id']);
                }

                return self::mediaUrl($v);
            }
            if (is_numeric($v) && (int) $v > 0) {
                return self::attachmentUrl((int) $v);
            }

            return is_string($v) ? trim($v) : '';
        };
        $urlKeys = ['featured_image_url', 'image_url', 'thumbnail_url', 'featured_image', 'featured_media', 'thumbnail', 'image', 'cover_image', 'cover'];
        $idKeys = ['image_id', 'featured_image_id', 'featured_media_id', 'thumbnail_id', 'media_id', 'cover_image_id'];
        $look = function (array $src) use ($urlKeys, $idKeys, $urlOf) {
            foreach ($urlKeys as $k) {
                if (isset($src[$k]) && $src[$k] !== '' && $src[$k] !== null && $src[$k] !== []) {
                    $u = $urlOf($src[$k]);
                    if ($u !== '') {
                        return $u;
                    }
                }
            }
            foreach ($idKeys as $k) {
                if (! empty($src[$k]) && is_numeric($src[$k])) {
                    $u = self::attachmentUrl((int) $src[$k]);
                    if ($u !== '') {
                        return $u;
                    }
                }
            }

            return '';
        };
        $url = $look($a);
        // Relations the model loads lazily (not in toArray()).
        if ($url === '' && is_object($raw)) {
            foreach (['image', 'featuredImage', 'featured_image', 'thumbnail', 'media'] as $rel) {
                try {
                    $v = $raw->{$rel} ?? null;
                } catch (\Throwable) {
                    $v = null;
                }
                if ($v) {
                    $url = $urlOf($v);
                    if ($url !== '') {
                        break;
                    }
                }
            }
        }
        // The core's own helper, when it has one.
        if ($url === '' && ($c = self::sdk('Content'))) {
            foreach (['featuredImageUrl', 'imageUrl', 'featuredImage', 'thumbnailUrl', 'thumbnail'] as $m) {
                if (method_exists($c, $m)) {
                    try {
                        $url = $urlOf($c::$m($raw ?: $id));
                    } catch (\Throwable) {
                        $url = '';
                    }
                    if ($url !== '') {
                        break;
                    }
                }
            }
        }
        // The data passed along may be a slimmed copy (page props): read the entry row itself, then its meta.
        if ($url === '' && $id > 0 && ! ($a['__flx_db'] ?? false)) {
            foreach (['App\\Models\\Entry', 'App\\Cms\\Models\\Entry', 'App\\Models\\Post'] as $cls) {
                if (class_exists($cls)) {
                    try {
                        $row = $cls::query()->find($id);
                        if ($row) {
                            $url = self::featuredImageOf(['__flx_db' => true] + $row->toArray(), $row, 0);
                        }
                    } catch (\Throwable) {
                    }
                    break;
                }
            }
            if ($url === '') {
                foreach (['_thumbnail_id', '_featured_image', '_featured_image_id', 'featured_image', '_image_id'] as $k) {
                    $v = self::getMeta($id, $k);
                    if ($v) {
                        $url = $urlOf($v);
                        if ($url !== '') {
                            break;
                        }
                    }
                }
            }
        }

        $url = (string) self::process('flexibuild:featured_image', $url, $raw, $id);
        if ($id > 0) {
            self::$featuredMemo[$id] = $url;
        }

        return $url;
    }

    public static function attachmentUrl(int $id): string
    {
        $media = self::sdk('Media');
        foreach (['url', 'urlOf', 'imageUrl'] as $m) {
            if ($media && method_exists($media, $m)) {
                try {
                    $u = (string) $media::$m($id);
                    if ($u !== '') {
                        return $u;
                    }
                } catch (\Throwable) {
                }
            }
        }
        foreach (['App\\Models\\Media', 'App\\Cms\\Models\\Media', 'App\\Models\\Attachment'] as $cls) {
            if (class_exists($cls)) {
                try {
                    $m = $cls::query()->find($id);
                } catch (\Throwable) {
                    $m = null;
                }

                return $m ? self::mediaUrl($m) : '';
            }
        }

        return '';
    }

    public static function mediaUrl($m): string
    {
        if (is_object($m)) {
            foreach (['url', 'full_url'] as $p) { // accessors that aren't part of toArray()
                try {
                    $v = $m->{$p} ?? null;
                } catch (\Throwable) {
                    $v = null;
                }
                if (is_string($v) && $v !== '') {
                    return $v;
                }
            }
            foreach (['url', 'getUrl'] as $fn) {
                if (method_exists($m, $fn)) {
                    try {
                        $v = $m->{$fn}();
                        if (is_string($v) && $v !== '') {
                            return $v;
                        }
                    } catch (\Throwable) {
                    }
                }
            }
        }
        $a = is_object($m) && method_exists($m, 'toArray') ? $m->toArray() : (array) $m;
        foreach (['url', 'src', 'full_url'] as $k) {
            if (! empty($a[$k]) && is_string($a[$k])) {
                return $a[$k];
            }
        }
        foreach (['path', 'file', 'filename'] as $k) {
            if (! empty($a[$k]) && is_string($a[$k])) {
                return function_exists('asset') ? asset('storage/'.ltrim($a[$k], '/')) : '/storage/'.ltrim($a[$k], '/');
            }
        }

        return '';
    }

    public static function entryModel(): ?string
    {
        foreach (self::ENTRY_MODELS as $cls) {
            if (class_exists($cls)) {
                return $cls;
            }
        }

        return null;
    }

    /**
     * Query entries with Content::entries(). Accepts FlexiBuild's own argument names
     * (number, orderby, order …) and translates them to the 2.0 names.
     */
    public static function entries(array $args): array
    {
        $n = (int) ($args['number'] ?? $args['limit'] ?? 10);
        $sortMap = ['date' => 'date', 'modified' => 'updated', 'title' => 'title', 'menu_order' => 'order', 'rand' => 'random', 'include' => 'include'];
        $q = array_filter([
            'type' => $args['type'] ?? 'entry',
            'status' => $args['status'] ?? 'publish',
            'limit' => $n > 0 ? $n : null,
            'offset' => (int) ($args['offset'] ?? 0) ?: null,
            'sort' => $sortMap[$args['orderby'] ?? 'date'] ?? null,
            'direction' => strtolower((string) ($args['order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc',
            'include' => $args['include'] ?? null,
            'exclude' => $args['exclude'] ?? null,
            'search' => $args['search'] ?? null,
            'slug' => $args['slug'] ?? null,
            'taxonomy' => $args['taxonomy'] ?? null,
            'term' => $args['term'] ?? null,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
        if ($q['status'] === 'any') {
            unset($q['status']);
        }

        $rows = null;
        $c = self::sdk('Content');
        if ($c) {
            try {
                $rows = $c::entries($q);
            } catch (\Throwable) {
                // An unknown sort value or argument — retry with the basics only.
                try {
                    $rows = $c::entries(array_intersect_key($q, array_flip(['type', 'status', 'limit', 'offset', 'include', 'exclude', 'search'])));
                } catch (\Throwable) {
                    $rows = null;
                }
            }
        }
        if ($rows === null && ($model = self::entryModel())) {
            $b = $model::query()->where('type', $q['type']);
            if (isset($q['status'])) {
                $b->where('status', $q['status']);
            }
            if (! empty($q['include'])) {
                $b->whereIn('id', (array) $q['include']);
            }
            if (! empty($q['exclude'])) {
                $b->whereNotIn('id', (array) $q['exclude']);
            }
            if (! empty($q['search'])) {
                $b->where('title', 'like', '%'.$q['search'].'%');
            }
            $col = ['title' => 'title', 'updated' => 'updated_at', 'order' => 'order'][$q['sort'] ?? ''] ?? 'published_at';
            $b->orderBy($col, $q['direction'])->skip($q['offset'] ?? 0)->take($n > 0 ? $n : 100);
            $rows = $b->get();
        }
        if (is_object($rows) && method_exists($rows, 'items')) {
            $rows = $rows->items();
        }
        if ($rows instanceof \Traversable) {
            $rows = iterator_to_array($rows, false);
        }
        $out = [];
        foreach ((array) $rows as $r) {
            $e = self::normalizeEntry($r);
            if (! $e || ! $e['id']) {
                continue;
            }
            if (! empty($args['exclude']) && in_array($e['id'], (array) $args['exclude'], true)) {
                continue;
            }
            $out[] = $e;
        }

        return $n > 0 ? array_slice($out, 0, $n) : $out;
    }

    /** Create an entry; returns its id (0 on failure). */
    public static function createEntry(array $data): int
    {
        try {
            $res = self::try('Content', 'save', [$data]);
        } catch (\Throwable) {
            $res = null;
        }
        if (is_numeric($res)) {
            return (int) $res;
        }
        if (is_object($res)) {
            return (int) ($res->id ?? 0);
        }
        if (is_array($res)) {
            return (int) ($res['id'] ?? 0);
        }

        return 0;
    }

    /** Write raw HTML into an entry's content (bypassing the editor sanitizer). */
    public static function setEntryContent(int $id, string $html): bool
    {
        if ($model = self::entryModel()) {
            try {
                $model::query()->whereKey($id)->update(['content' => $html]);

                return true;
            } catch (\Throwable) {
            }
        }
        try {
            self::try('Content', 'save', [['id' => $id, 'content' => $html]]);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function entryTypes(): array
    {
        $types = [];
        $c = self::sdk('Content');
        foreach (['types', 'entryTypes', 'registeredTypes'] as $m) {
            if ($c && method_exists($c, $m)) {
                try {
                    foreach ((array) $c::$m() as $k => $t) {
                        $slug = is_string($k) ? $k : (is_string($t) ? $t : ($t->name ?? $t['name'] ?? ''));
                        if (! $slug || $slug === 'attachment') {
                            continue;
                        }
                        $label = is_array($t) ? ($t['labels']['plural'] ?? $t['label'] ?? $slug) : (is_object($t) ? ($t->labels['plural'] ?? $t->label ?? $slug) : ucfirst($slug));
                        $types[$slug] = is_string($label) ? $label : ucfirst($slug);
                    }
                } catch (\Throwable) {
                }
                break;
            }
        }
        $types += ['page' => 'Pages', 'entry' => 'Entries'];

        return $types;
    }

    /** Terms of an entry in a taxonomy, as [['name' => …, 'url' => …], …]. */
    public static function termsOf(array $entry, string $taxonomy, bool $withUrl = false): array
    {
        $taxonomy = trim($taxonomy) !== '' ? trim($taxonomy) : 'category';
        // The names people type and the names cores use differ: try the usual spellings.
        $aliases = [
            'category' => ['category', 'categories', 'entry_category'],
            'categories' => ['categories', 'category', 'entry_category'],
            'tag' => ['tag', 'tags', 'post_tag', 'entry_tag'],
            'tags' => ['tags', 'tag', 'post_tag', 'entry_tag'],
            'post_tag' => ['post_tag', 'tag', 'tags'],
        ];
        $names = $aliases[strtolower($taxonomy)] ?? [$taxonomy];
        $c = self::sdk('Content');
        $list = function ($v): array {
            if ($v instanceof \Traversable) {
                return iterator_to_array($v, false);
            }
            if (is_object($v) && method_exists($v, 'all')) {
                return (array) $v->all();
            }
            if (is_object($v) && method_exists($v, 'toArray')) {
                return (array) $v->toArray();
            }

            return is_array($v) ? $v : [];
        };
        $arr = fn ($t) => is_object($t) && method_exists($t, 'toArray') ? (array) $t->toArray() : (is_object($t) ? get_object_vars($t) : (array) $t);
        // Keep the terms of $tax from whatever came back: a flat list (with a taxonomy on each term, or not), or
        // a list grouped by taxonomy.
        $pick = function (array $terms, string $tax) use ($list, $arr): array {
            if ($terms && ! array_is_list($terms)) {
                return isset($terms[$tax]) ? $list($terms[$tax]) : [];
            }
            $out = [];
            foreach ($terms as $t) {
                $a = $arr($t);
                $tt = $a['taxonomy'] ?? ($a['taxonomy_name'] ?? null);
                if (is_array($tt)) {
                    $tt = $tt['name'] ?? ($tt['slug'] ?? null);
                }
                if ($tt === null || $tt === '' || (string) $tt === $tax) {
                    $out[] = $t;
                }
            }

            return $out;
        };
        $found = [];
        $usedTax = $taxonomy;
        foreach ($names as $tax) {
            if ($c && method_exists($c, 'termsOf')) {
                foreach (array_values(array_filter([is_object($entry['raw'] ?? null) ? $entry['raw'] : null, (int) ($entry['id'] ?? 0)])) as $arg) {
                    try {
                        $found = $pick($list($c::termsOf($arg, $tax)), $tax);
                    } catch (\Throwable) {
                        $found = [];
                    }
                    if ($found) {
                        break;
                    }
                }
            }
            // The entry model's terms relation, when the SDK has nothing.
            if (! $found && is_object($entry['raw'] ?? null)) {
                foreach (['terms', 'taxonomies'] as $rel) {
                    try {
                        $v = $entry['raw']->{$rel} ?? null;
                    } catch (\Throwable) {
                        $v = null;
                    }
                    if ($v) {
                        $found = $pick($list($v), $tax);
                        if ($found) {
                            break;
                        }
                    }
                }
            }
            // Terms the page data already carries (entry.terms / entry.categories / entry.tags).
            if (! $found) {
                $a = is_array($entry['raw'] ?? null) ? $entry['raw'] : [];
                foreach ([$a['terms'][$tax] ?? null, $a[$tax] ?? null, isset($a['terms']) && is_array($a['terms']) && array_is_list($a['terms']) ? $pick($a['terms'], $tax) : null] as $v) {
                    if ($v) {
                        $found = $list($v);
                        if ($found) {
                            break;
                        }
                    }
                }
            }
            if ($found) {
                $usedTax = $tax;
                break;
            }
        }
        $out = [];
        foreach ($found as $t) {
            $a = $arr($t);
            $name = (string) ($a['name'] ?? $a['title'] ?? (is_string($t) ? $t : ''));
            if ($name === '') {
                continue;
            }
            $url = (string) ($a['url'] ?? $a['link'] ?? '');
            if ($withUrl && $url === '' && $c && method_exists($c, 'termUrl')) {
                try {
                    $url = (string) $c::termUrl($t, $usedTax);
                } catch (\Throwable) {
                    try {
                        $url = (string) $c::termUrl($a, $usedTax);
                    } catch (\Throwable) {
                    }
                }
            }
            $out[] = ['name' => $name, 'url' => $withUrl ? $url : '', 'id' => (int) ($a['id'] ?? 0), 'slug' => (string) ($a['slug'] ?? ''), 'count' => (int) ($a['count'] ?? $a['entries_count'] ?? 0), 'description' => (string) ($a['description'] ?? ''), 'taxonomy' => $usedTax, 'parent' => (int) ($a['parent_id'] ?? $a['parent'] ?? 0)];
        }

        return (array) self::process('flexibuild:entry_terms', $out, $entry, $taxonomy);
    }

    /** Taxonomies as name => label (Categories and Tags at least). */
    public static function taxonomies(): array
    {
        $out = [];
        foreach (['App\\Cms\\Content\\TaxonomyRegistry'] as $cls) {
            if (class_exists($cls)) {
                try {
                    $reg = app($cls);
                    foreach ((array) (method_exists($reg, 'all') ? $reg->all() : []) as $name => $t) {
                        $t = is_object($t) && method_exists($t, 'toArray') ? $t->toArray() : (array) $t;
                        $key = is_string($name) ? $name : (string) ($t['name'] ?? '');
                        if ($key !== '') {
                            $out[$key] = (string) ($t['label'] ?? $t['labels']['plural'] ?? ucfirst($key));
                        }
                    }
                } catch (\Throwable) {
                }
            }
        }
        $out += ['category' => 'Categories', 'tag' => 'Tags'];

        return (array) self::process('flexibuild:taxonomies', $out);
    }

    /** A term as ['id','name','slug','url','count','description','taxonomy','parent']. */
    public static function normalizeTerm($t, string $taxonomy = ''): ?array
    {
        $a = is_object($t) && method_exists($t, 'toArray') ? (array) $t->toArray() : (is_object($t) ? get_object_vars($t) : (array) $t);
        $name = (string) ($a['name'] ?? $a['title'] ?? '');
        if ($name === '') {
            return null;
        }
        $tax = (string) ($a['taxonomy'] ?? $taxonomy);
        $url = (string) ($a['url'] ?? $a['link'] ?? '');
        $c = self::sdk('Content');
        if ($url === '' && $c && method_exists($c, 'termUrl')) {
            foreach ([[$t, $tax], [$a, $tax], [(int) ($a['id'] ?? 0), $tax]] as $args) {
                try {
                    $url = (string) $c::termUrl(...$args);
                    if ($url !== '') {
                        break;
                    }
                } catch (\Throwable) {
                }
            }
        }
        $count = $a['count'] ?? $a['entries_count'] ?? null;
        if ($count === null && is_object($t)) {
            foreach (['entries_count', 'count'] as $p) {
                try {
                    if (isset($t->{$p})) {
                        $count = $t->{$p};
                        break;
                    }
                } catch (\Throwable) {
                }
            }
        }

        return [
            'id' => (int) ($a['id'] ?? 0), 'name' => $name, 'slug' => (string) ($a['slug'] ?? ''), 'url' => $url,
            'count' => (int) ($count ?? 0), 'description' => (string) ($a['description'] ?? ''), 'taxonomy' => $tax,
            'parent' => (int) ($a['parent_id'] ?? $a['parent'] ?? 0), 'raw' => $t,
        ];
    }

    /**
     * Terms of a taxonomy. $args: hide_empty, orderby (name|count|id|slug), order, parent (int, 0 = top level), include (ids).
     *
     * @return array<int, array>
     */
    public static function terms(string $taxonomy, array $args = []): array
    {
        $names = ['category' => ['category', 'categories'], 'categories' => ['categories', 'category'], 'tag' => ['tag', 'tags', 'post_tag'], 'tags' => ['tags', 'tag', 'post_tag']][strtolower($taxonomy)] ?? [$taxonomy];
        $c = self::sdk('Content');
        $raw = [];
        $used = $taxonomy;
        foreach ($names as $tax) {
            if ($c && method_exists($c, 'terms')) {
                try {
                    $v = $c::terms(array_filter(['taxonomy' => $tax, 'hide_empty' => $args['hide_empty'] ?? false, 'parent' => $args['parent'] ?? null, 'include' => $args['include'] ?? null], fn ($x) => $x !== null));
                    $raw = $v instanceof \Traversable ? iterator_to_array($v, false) : (is_object($v) && method_exists($v, 'all') ? $v->all() : (array) $v);
                } catch (\Throwable) {
                    $raw = [];
                }
            }
            if (! $raw) {
                foreach (['App\\Models\\Term', 'App\\Cms\\Models\\Term', 'App\\Models\\Category'] as $cls) {
                    if (! class_exists($cls)) {
                        continue;
                    }
                    try {
                        $q = $cls::query();
                        $table = (new $cls())->getTable();
                        $cols = MediaStore::columns($table);
                        if (in_array('taxonomy', $cols, true)) {
                            $q->where('taxonomy', $tax);
                        }
                        if (method_exists($cls, 'entries')) {
                            try {
                                $q->withCount('entries');
                            } catch (\Throwable) {
                            }
                        }
                        $raw = $q->limit(500)->get()->all();
                    } catch (\Throwable) {
                        $raw = [];
                    }
                    break;
                }
            }
            if ($raw) {
                $used = $tax;
                break;
            }
        }
        $terms = array_values(array_filter(array_map(fn ($t) => self::normalizeTerm($t, $used), $raw)));
        if (isset($args['parent'])) {
            $terms = array_values(array_filter($terms, fn ($t) => $t['parent'] === (int) $args['parent']));
        }
        if (! empty($args['include'])) {
            $ids = array_map('intval', (array) $args['include']);
            $terms = array_values(array_filter($terms, fn ($t) => in_array($t['id'], $ids, true)));
            usort($terms, fn ($a, $b) => array_search($a['id'], $ids, true) <=> array_search($b['id'], $ids, true));
        } else {
            $by = (string) ($args['orderby'] ?? 'name');
            $dir = strtolower((string) ($args['order'] ?? 'asc')) === 'desc' ? -1 : 1;
            usort($terms, fn ($a, $b) => $dir * match ($by) {
                'count' => $a['count'] <=> $b['count'],
                'id' => $a['id'] <=> $b['id'],
                'slug' => strcmp($a['slug'], $b['slug']),
                default => strcasecmp($a['name'], $b['name']),
            });
        }
        if (! empty($args['hide_empty'])) {
            $terms = array_values(array_filter($terms, fn ($t) => $t['count'] > 0));
        }

        return (array) self::process('flexibuild:terms', $terms, $taxonomy, $args);
    }

    public static function term(int $id, string $taxonomy = ''): ?array
    {
        if ($id <= 0) {
            return null;
        }
        foreach (['App\\Models\\Term', 'App\\Cms\\Models\\Term'] as $cls) {
            if (class_exists($cls)) {
                try {
                    $t = $cls::query()->find($id);

                    return $t ? self::normalizeTerm($t, $taxonomy) : null;
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        return null;
    }

    public static function termMeta(int $termId, string $key)
    {
        if ($termId <= 0) {
            return null;
        }
        $c = self::sdk('Content');
        if ($c && method_exists($c, 'termMeta')) {
            try {
                return $c::termMeta($termId, $key);
            } catch (\Throwable) {
            }
        }
        $v = Fields::value($key, 'term_'.$termId); // EntryField term fields

        return $v;
    }

    /** @var array<int, array> */
    private static array $authors = [];

    /** An author as ['id','name','bio','avatar','url','website','email_hash']. */
    public static function author(int $id, int $size = 160): array
    {
        $empty = ['id' => $id, 'name' => '', 'bio' => '', 'avatar' => '', 'url' => '', 'website' => ''];
        if ($id <= 0) {
            return $empty;
        }
        if (! isset(self::$authors[$id])) {
            $a = $empty;
            try {
                $u = class_exists('App\\Models\\User') ? \App\Models\User::query()->find($id) : null;
            } catch (\Throwable) {
                $u = null;
            }
            if ($u) {
                $get = function (array $keys) use ($u) {
                    foreach ($keys as $k) {
                        try {
                            $v = $u->{$k} ?? null;
                        } catch (\Throwable) {
                            $v = null;
                        }
                        if (is_scalar($v) && (string) $v !== '') {
                            return (string) $v;
                        }
                    }
                    $acc = self::sdk('Account');
                    if ($acc && method_exists($acc, 'meta')) {
                        foreach ($keys as $k) {
                            try {
                                $v = $acc::meta($k, null, $u->id);
                            } catch (\Throwable) {
                                try {
                                    $v = $acc::meta($u->id, $k);
                                } catch (\Throwable) {
                                    $v = null;
                                }
                            }
                            if (is_scalar($v) && (string) $v !== '') {
                                return (string) $v;
                            }
                        }
                    }

                    return '';
                };
                $email = $get(['email']);
                $a = [
                    'id' => $id,
                    'name' => $get(['display_name', 'name', 'username']),
                    'bio' => $get(['bio', 'description', 'about']),
                    'avatar' => $get(['avatar_url', 'avatar', 'photo_url', 'profile_photo_url']),
                    'url' => '',
                    'website' => $get(['website', 'url', 'user_url']),
                    'slug' => $get(['username', 'slug', 'nicename']),
                    'email_hash' => $email !== '' ? md5(strtolower(trim($email))) : '',
                ];
                $c = self::sdk('Content');
                foreach (['authorUrl', 'userUrl'] as $m) {
                    if ($a['url'] === '' && $c && method_exists($c, $m)) {
                        try {
                            $a['url'] = (string) $c::$m($u);
                        } catch (\Throwable) {
                        }
                    }
                }
                if ($a['url'] === '' && $a['slug'] !== '') {
                    $a['url'] = self::homeUrl('/author/'.rawurlencode($a['slug']));
                }
            }
            self::$authors[$id] = (array) self::process('flexibuild:author', $a, $id);
        }
        $a = self::$authors[$id];
        if (($a['avatar'] ?? '') === '' && ($a['email_hash'] ?? '') !== '') {
            $a['avatar'] = 'https://www.gravatar.com/avatar/'.$a['email_hash'].'?s='.max(32, min(512, $size)).'&d=mp';
        }
        unset($a['email_hash']);

        return $a + $empty;
    }

    /**
     * The entries before and after this one (same type, by publish date). With $taxonomy: only entries sharing a term.
     *
     * @return array{0: ?array, 1: ?array}
     */
    public static function adjacent(array $entry, string $taxonomy = ''): array
    {
        $pre = self::process('flexibuild:adjacent', null, $entry, $taxonomy);
        if (is_array($pre)) {
            return [$pre[0] ?? null, $pre[1] ?? null];
        }
        $args = ['type' => $entry['type'], 'number' => 400, 'orderby' => 'date', 'order' => 'asc'];
        if ($taxonomy !== '') {
            $slugs = array_filter(array_column(self::termsOf($entry, $taxonomy), 'slug'));
            if ($slugs) {
                $args['tax_query'] = [['taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => array_values($slugs)]];
                $args['taxonomy'] = $taxonomy;
                $args['term'] = implode(',', $slugs);
            }
        }
        $list = self::entries($args);
        $ids = array_map(fn ($e) => (int) $e['id'], $list);
        $i = array_search((int) $entry['id'], $ids, true);
        if ($i === false) {
            return [null, null];
        }

        return [$list[$i - 1] ?? null, $list[$i + 1] ?? null];
    }

    // ------------------------------------------------------------------ users & permissions

    public static function userId(): int
    {
        return (int) (self::try('Account', 'id', []) ?? 0);
    }

    public static function user(): array
    {
        $u = self::try('Account', 'user', []);
        if (! $u) {
            return ['id' => 0, 'name' => '', 'email' => '', 'roles' => []];
        }
        $a = is_object($u) && method_exists($u, 'toArray') ? $u->toArray() : (array) $u;

        return [
            'id' => (int) ($a['id'] ?? 0),
            'name' => (string) ($a['display_name'] ?? $a['name'] ?? $a['username'] ?? ''),
            'email' => (string) ($a['email'] ?? ''),
            'roles' => array_values((array) ($a['roles'] ?? (isset($a['role']) ? [$a['role']] : []))),
        ];
    }

    public static function loggedIn(): bool
    {
        return (bool) self::try('Account', 'loggedIn', [], false);
    }

    /** Permission check (2.0 names: html.unfiltered, entry.edit, templates.customize, settings.manage …). */
    public static function can(string $permission, ...$args): bool
    {
        try {
            return (bool) self::try('Account', 'can', [$permission, ...$args], false);
        } catch (\Throwable) {
            return false;
        }
    }

    // ------------------------------------------------------------------ site, urls, assets

    public static function homeUrl(string $path = '/'): string
    {
        $c = self::sdk('Site');
        if ($c && method_exists($c, 'url')) {
            return (string) $c::url($path);
        }

        return function_exists('url') ? url($path) : $path;
    }

    public static function url(string $path): string
    {
        return function_exists('url') ? url($path) : $path;
    }

    public static function assetUrl(string $rel): string
    {
        $src = FLEXIBUILD_DIR.'/'.$rel;
        $ver = '?ver='.FLEXIBUILD_VERSION.'-'.@filemtime($src);
        $c = self::sdk('Extension');
        $url = $c && method_exists($c, 'url') ? (string) $c::url(FLEXIBUILD_FILE, $rel) : self::url('/content/extensions/flexibuild/'.$rel);

        // nginx servers (CloudPanel, Forge …) answer .css/.js URLs straight from public/, so the file must exist
        // there. The core copies extension assets into public/content/ — make sure FlexiBuild's copy exists and is
        // current, and if public/ can't be written, serve the file through FlexiBuild's own route instead.
        if (function_exists('public_path') && is_file($src)) {
            $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));
            $base = (string) parse_url(self::url('/'), PHP_URL_PATH);
            if ($base !== '' && $base !== '/' && str_starts_with($path, rtrim($base, '/').'/')) {
                $path = substr($path, strlen(rtrim($base, '/'))); // site in a sub-folder
            }
            if (str_starts_with($path, '/') && ! str_contains($path, '..')) {
                $pub = public_path(ltrim($path, '/'));
                if (! is_file($pub) || @filemtime($pub) < @filemtime($src) || @filesize($pub) !== @filesize($src)) {
                    if (! is_dir(dirname($pub))) {
                        @mkdir(dirname($pub), 0755, true);
                    }
                    @copy($src, $pub);
                }
                if (! is_file($pub) && ! (bool) self::process('flexibuild:assets_served_from_content', false)) {
                    return self::url('/flexibuild/asset/'.$rel).$ver;
                }
            }
        }

        return $url.$ver;
    }

    public static function csrf(): string
    {
        return function_exists('csrf_token') ? (string) csrf_token() : '';
    }

    /** Site facts: 'title' or 'tagline'. */
    public static function siteInfo(string $key): string
    {
        $aliases = ['name' => ['title', 'name', 'site_title'], 'title' => ['title', 'name', 'site_title'], 'description' => ['tagline', 'description', 'site_tagline'], 'tagline' => ['tagline', 'description', 'site_tagline']][$key] ?? [$key];
        $c = self::sdk('Site');
        foreach ($aliases as $k) {
            if ($c && method_exists($c, 'info')) {
                try {
                    $v = $c::info($k);
                    if (is_string($v) && $v !== '') {
                        return $v;
                    }
                } catch (\Throwable) {
                }
            }
        }

        return (string) self::firstOption(array_map(fn ($k) => str_starts_with($k, 'site_') ? $k : 'site_'.$k, $aliases), '');
    }

    /** Format a date the way the site is set up (Site::date), or with an explicit PHP format. */
    public static function formatDate(string $value, string $format = ''): string
    {
        if ($format === '') {
            $c = self::sdk('Site');
            if ($c && method_exists($c, 'date')) {
                try {
                    return (string) $c::date($value);
                } catch (\Throwable) {
                }
            }
            $format = (string) self::option('date_format', 'F j, Y');
        }
        try {
            return (new \DateTimeImmutable($value))->format($format);
        } catch (\Throwable) {
            return $value;
        }
    }

    /** Logo URL from the template's Customizer (Template::get('logo')) or site settings. */
    public static function siteLogo(): string
    {
        $v = null;
        foreach (['logo', 'site_logo', 'custom_logo'] as $k) {
            try {
                $v = self::try('Template', 'get', [$k]);
            } catch (\Throwable) {
                $v = null;
            }
            if ($v) {
                break;
            }
        }
        $v = $v ?: self::firstOption(['site_logo', 'logo'], '');
        if (is_numeric($v) && $v) {
            return self::attachmentUrl((int) $v);
        }
        if (is_array($v)) {
            return (string) ($v['url'] ?? '');
        }

        return (string) $v;
    }

    public static function timezone(): string
    {
        return (string) (self::firstOption(['timezone', 'site_timezone']) ?: (function_exists('config') ? config('app.timezone', 'UTC') : 'UTC'));
    }

    public static function adminEmail(): string
    {
        return (string) self::firstOption(['admin_email', 'site_email', 'email'], '');
    }

    /** ID of the page shown on the front page (0 when the front page lists entries). */
    public static function frontPageId(): int
    {
        // Configuration → Reading: home_shows = 'page' | 'entries', home_page, entries_page.
        $shows = self::option('home_shows', null);
        if ($shows !== null && $shows !== '' && $shows !== 'page') {
            return 0;
        }

        return (int) self::firstOption(['home_page', 'front_page', 'front_page_id'], 0);
    }

    /** ID of the page that lists the latest entries (0 when none): FlexiBuild → Settings, else Configuration → Reading. */
    public static function entriesPageId(): int
    {
        $chosen = (int) self::option('flexibuild_entries_page', 0);
        $id = $chosen > 0 ? $chosen : ($chosen === -1 ? 0 : self::readingEntriesPageId());

        return (int) Compat::process('flexibuild:entries_page_id', $id);
    }

    /** The entries page from Configuration → Reading, under any of the names cores use for it. */
    public static function readingEntriesPageId(): int
    {
        $names = ['entries_page', 'entries_page_id', 'page_for_entries', 'blog_page', 'blog_page_id', 'posts_page', 'page_for_posts', 'news_page'];
        $id = (int) self::firstOption($names, 0);
        if (! $id) {
            foreach (['reading', 'reading_settings', 'cms_reading'] as $group) { // settings stored as one array
                $g = self::option($group, null);
                if (is_string($g)) {
                    $g = json_decode($g, true);
                }
                if (is_array($g)) {
                    foreach ($names as $n) {
                        if (! empty($g[$n]) && (int) $g[$n] > 0) {
                            $id = (int) $g[$n];
                            break 2;
                        }
                    }
                }
            }
        }

        return $id;
    }

    public static function navMenuItems(string $location): array
    {
        try {
            $items = self::try('Navigation', 'items', [$location], []);
        } catch (\Throwable) {
            return [];
        }

        return array_map(fn ($i) => self::normalizeMenuItem($i), is_array($items) ? $items : (is_iterable($items) ? iterator_to_array($items, false) : []));
    }

    private static function normalizeMenuItem($i): array
    {
        $a = is_object($i) && method_exists($i, 'toArray') ? $i->toArray() : (array) $i;

        return [
            'title' => (string) ($a['title'] ?? ''),
            'url' => (string) ($a['url'] ?? '#'),
            'target' => (string) ($a['target'] ?? ''),
            'classes' => is_array($a['classes'] ?? null) ? implode(' ', $a['classes']) : (string) ($a['classes'] ?? ''),
            'active' => ! empty($a['active']),
            'children' => array_map(fn ($c) => self::normalizeMenuItem($c), (array) ($a['children'] ?? [])),
        ];
    }

    public static function menuLocations(): array
    {
        $locs = [];
        try {
            $locs = (array) (self::try('Navigation', 'locations', [], []) ?? []);
        } catch (\Throwable) {
        }
        $locs = (array) self::process('navigation:locations', $locs);

        return $locs + ['primary' => 'Primary Menu', 'footer' => 'Footer Menu'];
    }

    /** Content block areas: the template's regions plus ContentBlock::area() ones. */
    public static function widgetAreas(): array
    {
        $areas = [];
        try {
            $areas = (array) (self::try('ContentBlock', 'areas', [], []) ?? []);
        } catch (\Throwable) {
        }
        $areas = (array) self::process('content_blocks:areas', $areas);
        $out = [];
        foreach ($areas as $k => $v) {
            $out[is_string($k) ? $k : (string) $v] = is_string($v) ? $v : (is_array($v) ? ($v['name'] ?? $v['label'] ?? $k) : $k);
        }

        return $out + ['sidebar' => 'Sidebar', 'footer' => 'Footer'];
    }

    /** Render a content block area (ContentBlock::render). */
    public static function renderWidgetArea(string $name): string
    {
        try {
            return (string) self::try('ContentBlock', 'render', [$name], '');
        } catch (\Throwable) {
            return '';
        }
    }

    // ------------------------------------------------------------------ shortcodes

    public static function addShortcode(string $tag, callable $cb): void
    {
        self::try('Shortcode', 'add', [$tag, $cb]);
    }

    public static function shortcodeAttributes(array $defaults, $attrs, string $tag): array
    {
        $c = self::sdk('Shortcode');

        return $c && method_exists($c, 'attributes') ? (array) $c::attributes($defaults, (array) $attrs, $tag) : array_merge($defaults, array_intersect_key((array) $attrs, $defaults));
    }

    public static function renderShortcodes(string $html): string
    {
        if (! str_contains($html, '[')) {
            return $html;
        }
        $c = self::sdk('Shortcode');

        return $c && method_exists($c, 'render') ? (string) $c::render($html) : $html;
    }

    // ------------------------------------------------------------------ assets

    public static function style(string $handle, string $src): void
    {
        self::try('Asset', 'style', [$handle, $src]);
    }

    public static function script(string $handle, string $src): void
    {
        self::try('Asset', 'script', [$handle, $src, ['footer' => true]]);
    }

    public static function inlineStyle(string $handle, string $css): bool
    {
        $c = self::sdk('Asset');
        if ($c && method_exists($c, 'inlineStyle')) {
            $c::inlineStyle($handle, $css);

            return true;
        }

        return false;
    }

    // ------------------------------------------------------------------ admin (Panel)

    public static function menu(string $slug, array $options): void
    {
        self::try('Panel', 'menu', [$slug, $options]);
    }

    public static function submenu(string $parent, string $slug, array $options): void
    {
        self::try('Panel', 'submenu', [$parent, $slug, $options]);
    }

    /** A box beside the entry editor (Panel::editorPanel). */
    public static function editorPanel(string $id, array $options): void
    {
        $c = self::sdk('Panel');
        if ($c && method_exists($c, 'editorPanel')) {
            $c::editorPanel($id, $options);
        } elseif ($c && method_exists($c, 'metaBox')) {
            $c::metaBox($id, $options); // CMS 2.0 / 2.1
        }
    }

    /** A card in Tools → Available Tools (Panel::tool). */
    public static function tool(string $slug, array $options): void
    {
        self::try('Panel', 'tool', [$slug, $options]);
    }

    public static function notice(string $message, string $type = 'info'): void
    {
        self::try('Panel', 'notice', [$message, $type]);
    }

    /** URL of an admin page registered with Panel::menu()/submenu(). */
    public static function pageUrl(string $slug): string
    {
        try {
            $u = self::try('Panel', 'pageUrl', [$slug]);
        } catch (\Throwable) {
            $u = null;
        }

        return is_string($u) && $u !== '' ? $u : self::url('/admin/'.$slug);
    }

    /** URL admin forms post to (a hidden `handler` field triggers admin:form:{handler}). */
    public static function formUrl(): string
    {
        try {
            $u = self::try('Panel', 'url', ['form']);
        } catch (\Throwable) {
            $u = null;
        }

        return is_string($u) && $u !== '' ? $u : self::url('/admin/form');
    }

    // ------------------------------------------------------------------ extension lifecycle

    public static function onActivate(callable $cb): void
    {
        self::try('Extension', 'onActivate', [FLEXIBUILD_FILE, $cb]);
    }

    public static function onDeactivate(callable $cb): void
    {
        self::try('Extension', 'onDeactivate', [FLEXIBUILD_FILE, $cb]);
    }

    // ------------------------------------------------------------------ responses & escaping

    /** End the request with a response from inside a hook (Respond::with). */
    public static function respond($response)
    {
        $c = self::sdk('Respond');
        if ($c && method_exists($c, 'with')) {
            return $c::with($response);
        }
        if (is_object($response) && method_exists($response, 'send')) {
            $response->send();
            exit;
        }
        echo $response;
        exit;
    }

    public static function redirect(string $url)
    {
        $c = self::sdk('Respond');
        if ($c && method_exists($c, 'redirect')) {
            return $c::redirect($url);
        }

        return redirect($url);
    }

    public static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function escUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('~^\s*(javascript|vbscript|data):~i', $url)) {
            return '#';
        }

        return self::esc($url);
    }
}
