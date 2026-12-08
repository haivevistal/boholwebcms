<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Support;

use App\Cms\Content\EntryTypeRegistry;
use App\Cms\Content\TaxonomyRegistry;
use App\Models\Entry;
use App\Models\Term;
use App\Models\User;
use App\Sdk\Hook;
use App\Sdk\Setting;

/**
 * Builds URLs according to Configuration → Permalinks.
 *
 * Structure tags: {year} {month} {day} {hour} {minute} {second} {id} {slug} {category} {author}
 * Filters: entry_link, page_link, entry_type_link, term_link, author_link
 */
class Permalinks
{
    public const STRUCTURES = [
        'plain' => '',
        'day' => '/{year}/{month}/{day}/{slug}',
        'month' => '/{year}/{month}/{slug}',
        'numeric' => '/archives/{id}',
        'name' => '/{slug}',
    ];

    public const TAGS = [
        '{year}' => '(\d{4})',
        '{month}' => '(\d{1,2})',
        '{day}' => '(\d{1,2})',
        '{hour}' => '(\d{1,2})',
        '{minute}' => '(\d{1,2})',
        '{second}' => '(\d{1,2})',
        '{id}' => '(\d+)',
        '{slug}' => '([^/]+)',
        '{category}' => '(.+?)',
        '{author}' => '([^/]+)',
    ];

    public function structure(): string
    {
        $raw = (string) Setting::get('url_structure', '/{slug}');
        $fixed = static::repair($raw);
        if ($fixed !== $raw) {
            // Saved by 2.20.7 or older, which dropped the { } of the tags: put them back once and keep
            // the damaged structure as a previous one, so addresses already shared still redirect.
            static::rememberPrevious($raw);
            Setting::set('url_structure', $fixed);
        }

        return rtrim($fixed, '/');
    }

    /** Clean a structure typed or chosen in Configuration → Permalinks ('' = plain). */
    public static function sanitize(mixed $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        // Old %postname% style tags → {slug}; keep the { } of the tags.
        $value = \App\Cms\Install\NamesUpgrade::urlStructure($value);
        $value = '/'.trim(preg_replace('#[^a-z0-9_%/\-{}]#i', '', $value), '/');
        // Braces only around known tags; any other { or } is dropped.
        $parts = preg_split('/(\{[a-z_]+\})/i', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        $value = '';
        foreach ($parts as $part) {
            $tag = strtolower($part);
            $value .= isset(self::TAGS[$tag]) ? $tag : str_replace(['{', '}'], '', $part);
        }
        $value = '/'.trim(preg_replace('#/+#', '/', $value), '/');

        // A structure must contain something unique per entry.
        return preg_match('/\{(slug|id)\}/', $value) ? $value : rtrim($value, '/').'/{slug}';
    }

    /**
     * Undo the damage done by saving Configuration → Permalinks in 2.20.7 and older: the { } were removed and
     * "/{slug}" was appended, so "/{slug}" became "/slug/{slug}" and "/{year}/{month}/{slug}" became
     * "/year/month/slug/{slug}". Words that are tag names get their braces back; other words stay as typed.
     */
    public static function repair(string $structure): string
    {
        if (! preg_match('#^(.*)/(slug|id)/\{slug\}/?$#', $structure, $m)) {
            return $structure;
        }
        $segments = array_values(array_filter(explode('/', $m[1].'/'.$m[2]), 'strlen'));
        foreach ($segments as $i => $segment) {
            if (isset(self::TAGS['{'.$segment.'}'])) {
                $segments[$i] = '{'.$segment.'}';
            }
        }

        return '/'.implode('/', $segments);
    }

    /** Structures used before, newest first (old addresses redirect to the current ones). */
    public function previousStructures(): array
    {
        $list = Setting::get('url_structure_previous', []);

        return array_values(array_filter(is_array($list) ? $list : [], fn ($s) => is_string($s) && $s !== ''));
    }

    public static function rememberPrevious(string $structure): void
    {
        $structure = rtrim($structure, '/');
        if ($structure === '') {
            return;
        }
        $list = Setting::get('url_structure_previous', []);
        $list = array_values(array_diff(is_array($list) ? $list : [], [$structure]));
        array_unshift($list, $structure);
        Setting::set('url_structure_previous', array_slice($list, 0, 5));
    }

    public function isPlain(): bool
    {
        return $this->structure() === '';
    }

    public function categoryBase(): string
    {
        return trim((string) Setting::get('category_prefix', '') ?: 'category', '/');
    }

    public function tagBase(): string
    {
        return trim((string) Setting::get('tag_prefix', '') ?: 'tag', '/');
    }

    public function home(string $path = ''): string
    {
        $base = rtrim(url('/'), '/');

        return $path === '' ? $base.'/' : $base.'/'.ltrim($path, '/');
    }

    public function entry(Entry $entry): string
    {
        // A static front page links to the site root.
        if ($entry->type === 'page' && Setting::get('home_shows') === 'page' && (int) Setting::get('home_page') === $entry->id) {
            return Hook::process('link:page', $this->home(), $entry);
        }

        if ($entry->type === 'page') {
            $link = $this->isPlain() ? $this->home('?page_id='.$entry->id) : $this->home($this->hierarchicalPath($entry));

            return Hook::process('link:page', $link, $entry);
        }

        if ($entry->type === 'entry') {
            $link = $this->isPlain() ? $this->home('?p='.$entry->id) : $this->home(ltrim($this->fillStructure($entry), '/'));

            return Hook::process('link:entry', $link, $entry);
        }

        $type = app(EntryTypeRegistry::class)->get($entry->type);
        if ($this->isPlain() || ! $type || $type['url'] === false) {
            $link = $this->home('?entry_type='.$entry->type.'&p='.$entry->id);
        } else {
            $path = $type['hierarchical'] ? $this->hierarchicalPath($entry) : $entry->slug;
            $link = $this->home($type['url']['slug'].'/'.$path);
        }

        return Hook::process('link:entry_type', $link, $entry);
    }

    public function previewUrl(Entry $entry): string
    {
        return $this->home('?preview=1&p='.$entry->id);
    }

    public function term(Term $term): string
    {
        if ($term->taxonomy === 'category') {
            $link = $this->isPlain() ? $this->home('?cat='.$term->id) : $this->home($this->categoryBase().'/'.$this->termPath($term));
        } elseif ($term->taxonomy === 'entry_tag') {
            $link = $this->isPlain() ? $this->home('?tag='.$term->slug) : $this->home($this->tagBase().'/'.$term->slug);
        } else {
            $tax = app(TaxonomyRegistry::class)->get($term->taxonomy);
            $link = ($this->isPlain() || ! $tax || $tax['url'] === false)
                ? $this->home('?taxonomy='.$term->taxonomy.'&term='.$term->slug)
                : $this->home($tax['url']['slug'].'/'.$this->termPath($term));
        }

        return Hook::process('link:term', $link, $term);
    }

    public function author(User $user): string
    {
        $link = $this->isPlain() ? $this->home('?author='.$user->id) : $this->home('author/'.$user->username);

        return Hook::process('link:author', $link, $user);
    }

    public function archive(string $entryType): ?string
    {
        if ($entryType === 'entry') {
            return $this->entriesPage();
        }

        $type = app(EntryTypeRegistry::class)->get($entryType);
        if (! $type || ! $type['archive']) {
            return null;
        }

        $slug = is_string($type['archive']) ? $type['archive'] : ($type['url']['slug'] ?? $entryType);

        return $this->isPlain() ? $this->home('?entry_type='.$entryType) : $this->home($slug);
    }

    public function entriesPage(): string
    {
        if (Setting::get('home_shows') === 'page' && ($id = (int) Setting::get('entries_page'))) {
            $page = Entry::find($id);
            if ($page) {
                return $this->entry($page);
            }
        }

        return $this->home();
    }

    public function search(string $query = ''): string
    {
        return $this->home('?s='.urlencode($query));
    }

    public function paged(string $base, int $page): string
    {
        if ($page <= 1) {
            return $base;
        }

        $parts = parse_url($base);
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';
        $path = rtrim(strtok($base, '?'), '/');

        if ($this->isPlain() || $query !== '') {
            return $path.($query ? $query.'&' : '/?').'paged='.$page;
        }

        return $path.'/page/'.$page;
    }

    public function hierarchicalPath(Entry $entry): string
    {
        $slugs = [$entry->slug];
        $parent = $entry->parent_id ? Entry::find($entry->parent_id) : null;
        $guard = 0;
        while ($parent && $guard++ < 20) {
            array_unshift($slugs, $parent->slug);
            $parent = $parent->parent_id ? Entry::find($parent->parent_id) : null;
        }

        return implode('/', $slugs);
    }

    public function termPath(Term $term): string
    {
        $slugs = [$term->slug];
        $parent = $term->parent_id ? Term::find($term->parent_id) : null;
        $guard = 0;
        while ($parent && $guard++ < 20) {
            array_unshift($slugs, $parent->slug);
            $parent = $parent->parent_id ? Term::find($parent->parent_id) : null;
        }

        return implode('/', $slugs);
    }

    public function fillStructure(Entry $entry): string
    {
        $date = $entry->published_at ?? $entry->created_at ?? now();
        $category = $entry->terms->firstWhere('taxonomy', 'category');

        return strtr($this->structure(), [
            '{year}' => $date->format('Y'),
            '{month}' => $date->format('m'),
            '{day}' => $date->format('d'),
            '{hour}' => $date->format('H'),
            '{minute}' => $date->format('i'),
            '{second}' => $date->format('s'),
            '{id}' => (string) $entry->id,
            '{slug}' => $entry->slug,
            '{category}' => $category ? $this->termPath($category) : 'uncategorized', // fallback kept so existing addresses don't change
            '{author}' => $entry->author?->username ?? 'admin',
        ]);
    }

    /**
     * Turn the entry structure into a regex. Returns [regex, tag order].
     */
    public function structureRegex(?string $structure = null): array
    {
        $structure = trim($structure ?? $this->structure(), '/');
        preg_match_all('/\{[a-z_]+\}/', $structure, $m);
        $tags = $m[0];

        $regex = preg_quote($structure, '#');
        foreach (self::TAGS as $tag => $pattern) {
            $regex = str_replace(preg_quote($tag, '#'), $pattern, $regex);
        }

        return ['#^'.$regex.'$#', $tags];
    }
}
