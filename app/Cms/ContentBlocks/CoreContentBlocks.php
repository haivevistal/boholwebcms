<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\ContentBlocks;

use App\Cms\Content\NavMenus;
use App\Models\Comment;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Term;
use App\Sdk\Content;
use App\Sdk\Shortcode;
use App\Sdk\Site;

/**
 * The widgets that ship with BoholwebCMS. Each is registered through the same
 * public ContentBlock::register() API extensions use.
 */
class CoreContentBlocks
{
    public static function register(ContentBlockManager $w): void
    {
        $title = fn (string $default = '') => ['name' => 'title', 'label' => 'Title', 'type' => 'text', 'default' => $default];
        $count = fn (int $default = 5) => ['name' => 'count', 'label' => 'Number of items', 'type' => 'number', 'default' => $default, 'width' => 'small', 'attributes' => ['min' => 1, 'max' => 30]];

        $w->register('text', [
            'name' => 'Text',
            'description' => 'Text with basic formatting and shortcodes.',
            'icon' => 'file-text',
            'fields' => [$title(), ['name' => 'text', 'label' => 'Text', 'type' => 'textarea', 'default' => '', 'description' => 'Basic HTML (links, bold, lists) and shortcodes are allowed.']],
            'render' => fn (array $s) => trim((string) $s['text']) === '' ? '' : '<div class="cms-block-text">'.static::paragraphs(Shortcode::render((string) $s['text'])).'</div>',
        ]);

        $w->register('custom_html', [
            'name' => 'Custom HTML',
            'description' => 'Any HTML code — embeds, badges, forms.',
            'icon' => 'code',
            'fields' => [$title(), ['name' => 'html', 'label' => 'HTML', 'type' => 'code', 'default' => '', 'description' => 'Users without the “html.unfiltered” permission can only save safe HTML.']],
            'render' => fn (array $s) => trim((string) $s['html']) === '' ? '' : '<div class="custom-html">'.$s['html'].'</div>',
        ]);

        $w->register('image', [
            'name' => 'Image',
            'description' => 'An image from the media library, optionally linked.',
            'icon' => 'image',
            'fields' => [
                $title(),
                ['name' => 'image', 'label' => 'Image', 'type' => 'media', 'default' => null],
                ['name' => 'alt', 'label' => 'Alternative text', 'type' => 'text', 'default' => ''],
                ['name' => 'link', 'label' => 'Link to', 'type' => 'url', 'default' => '', 'placeholder' => 'https://… or /page'],
                ['name' => 'caption', 'label' => 'Caption', 'type' => 'text', 'default' => ''],
            ],
            'render' => function (array $s) {
                $media = $s['image'] ? Media::find($s['image']) : null;
                if (! $media) {
                    return '';
                }
                $img = '<img src="'.e($media->sizeUrl('large')).'" alt="'.e($s['alt'] ?: ($media->alt ?? '')).'" loading="lazy" style="max-width:100%;height:auto">';
                if ($s['link']) {
                    $img = '<a href="'.e($s['link']).'">'.$img.'</a>';
                }

                return '<figure class="image-widget">'.$img.($s['caption'] ? '<figcaption>'.e($s['caption']).'</figcaption>' : '').'</figure>';
            },
        ]);

        $w->register('search', [
            'name' => 'Search',
            'description' => 'A search box for your site.',
            'icon' => 'search',
            'fields' => [$title('Search'), ['name' => 'placeholder', 'label' => 'Placeholder', 'type' => 'text', 'default' => 'Search…']],
            'render' => fn (array $s) => '<form class="search-form" role="search" method="get" action="'.e(Site::url()).'">'
                .'<input type="search" name="s" placeholder="'.e($s['placeholder']).'" aria-label="Search">'
                .'<button type="submit">Search</button></form>',
        ]);

        $w->register('recent_entries', [
            'name' => 'Recent Entries',
            'description' => 'Your most recent entries.',
            'icon' => 'newspaper',
            'fields' => [
                $title('Recent Entries'), $count(),
                ['name' => 'category', 'label' => 'Only from category', 'type' => 'select', 'default' => '', 'choices' => fn () => ['' => 'All categories'] + Term::where('taxonomy', 'category')->orderBy('name')->pluck('name', 'slug')->all()],
                ['name' => 'show_date', 'label' => 'Show the date', 'type' => 'checkbox', 'default' => false],
            ],
            'render' => function (array $s) {
                $args = ['type' => 'entry', 'limit' => (int) $s['count']];
                if ($s['category'] !== '') {
                    $args += ['term' => [$s['category']], 'taxonomy' => 'category'];
                }
                $entries = Content::entries($args);
                if ($entries->isEmpty()) {
                    return '';
                }
                $html = '<ul class="cms-recent-entries">';
                foreach ($entries as $entry) {
                    $html .= '<li><a href="'.e($entry->permalink).'">'.e($entry->title).'</a>'
                        .($s['show_date'] ? ' <time datetime="'.e($entry->published_at?->toIso8601String()).'">'.e(Site::date($entry->published_at)).'</time>' : '')
                        .'</li>';
                }

                return $html.'</ul>';
            },
        ]);

        $w->register('categories', [
            'name' => 'Categories',
            'description' => 'A list of entry categories.',
            'icon' => 'folder',
            'fields' => [$title('Categories'), ['name' => 'show_count', 'label' => 'Show entry counts', 'type' => 'checkbox', 'default' => true], ['name' => 'hide_empty', 'label' => 'Hide empty categories', 'type' => 'checkbox', 'default' => true]],
            'render' => fn (array $s) => static::termList('category', (bool) $s['show_count'], (bool) $s['hide_empty']),
        ]);

        $w->register('tags', [
            'name' => 'Tags',
            'description' => 'Your tags, shown larger the more often they are used.',
            'icon' => 'tags',
            'fields' => [$title('Tags'), $count(20)],
            'render' => function (array $s) {
                $terms = Term::where('taxonomy', 'entry_tag')->where('count', '>', 0)->orderByDesc('count')->limit((int) $s['count'])->get();
                if ($terms->isEmpty()) {
                    return '';
                }
                $max = max(1, (int) $terms->max('count'));
                $html = '<div class="tag-cloud">';
                foreach ($terms->sortBy('name') as $t) {
                    $size = round(0.85 + 0.6 * ($t->count / $max), 2);
                    $html .= '<a href="'.e($t->link).'" style="font-size:'.$size.'em">'.e($t->name).'</a> ';
                }

                return $html.'</div>';
            },
        ]);

        $w->register('pages', [
            'name' => 'Pages',
            'description' => 'A list of your published pages.',
            'icon' => 'file',
            'fields' => [$title('Pages'), ['name' => 'sort', 'label' => 'Sort by', 'type' => 'select', 'default' => 'menu_order', 'choices' => ['menu_order' => 'Page order', 'title' => 'Title', 'published_at' => 'Date']]],
            'render' => function (array $s) {
                $pages = Entry::where('type', 'page')->published()->orderBy($s['sort'] === 'published_at' ? 'published_at' : $s['sort'], $s['sort'] === 'published_at' ? 'desc' : 'asc')->limit(50)->get(['id', 'type', 'title', 'slug', 'parent_id', 'published_at']);
                if ($pages->isEmpty()) {
                    return '';
                }
                $html = '<ul class="pages-widget">';
                foreach ($pages as $p) {
                    $html .= '<li><a href="'.e($p->permalink).'">'.e($p->title).'</a></li>';
                }

                return $html.'</ul>';
            },
        ]);

        $w->register('archives', [
            'name' => 'Archives',
            'description' => 'Monthly archive links.',
            'icon' => 'archive',
            'fields' => [$title('Archives'), ['name' => 'show_count', 'label' => 'Show entry counts', 'type' => 'checkbox', 'default' => false], $count(12)],
            'render' => function (array $s) {
                $months = Entry::where('type', 'entry')->published()->whereNotNull('published_at')->orderByDesc('published_at')->get(['published_at'])
                    ->groupBy(fn ($e) => $e->published_at->format('Y-m'))->take((int) $s['count']);
                if ($months->isEmpty()) {
                    return '';
                }
                $html = '<ul class="archives-widget">';
                foreach ($months as $ym => $items) {
                    [$y, $m] = explode('-', $ym);
                    $label = $items->first()->published_at->format('F Y');
                    $html .= '<li><a href="'.e(Site::url($y.'/'.$m)).'">'.e($label).'</a>'.($s['show_count'] ? ' ('.$items->count().')' : '').'</li>';
                }

                return $html.'</ul>';
            },
        ]);

        $w->register('recent_comments', [
            'name' => 'Recent Comments',
            'description' => 'The latest approved comments.',
            'icon' => 'message-square',
            'fields' => [$title('Recent Comments'), $count()],
            'render' => function (array $s) {
                $comments = Comment::with(['entry', 'user:id,name'])->where('status', 'approved')->latest()->limit((int) $s['count'])->get();
                $comments = $comments->filter(fn ($c) => $c->entry && $c->entry->status === 'publish' && $c->entry->type !== 'attachment');
                if ($comments->isEmpty()) {
                    return '';
                }
                $html = '<ul class="recent-comments">';
                foreach ($comments as $c) {
                    $author = $c->user?->name ?? $c->author_name ?? 'Someone';
                    $html .= '<li>'.e($author).' on <a href="'.e($c->entry->permalink).'#comment-'.$c->id.'">'.e($c->entry->title).'</a></li>';
                }

                return $html.'</ul>';
            },
        ]);

        $w->register('nav_menu', [
            'name' => 'Navigation Menu',
            'description' => 'A menu you built in Design and Branding → Navigation.',
            'icon' => 'list',
            'fields' => [$title(), ['name' => 'menu', 'label' => 'Menu', 'type' => 'select', 'default' => '', 'choices' => fn () => ['' => '— Select a menu —'] + collect(app(NavMenus::class)->all())->mapWithKeys(fn ($m) => [(string) $m['id'] => $m['name']])->all()]],
            'render' => function (array $s) {
                $items = $s['menu'] !== '' ? app(NavMenus::class)->itemsForMenu((int) $s['menu']) : [];

                return $items ? '<nav class="menu-widget">'.static::menuList($items).'</nav>' : '';
            },
        ]);

        $w->register('shortcode', [
            'name' => 'Shortcode',
            'description' => 'Output of any shortcode, e.g. [recent_entries count="3"].',
            'icon' => 'puzzle',
            'fields' => [$title(), ['name' => 'shortcode', 'label' => 'Shortcode', 'type' => 'text', 'default' => '', 'placeholder' => '[shortcode]']],
            'render' => fn (array $s) => trim((string) $s['shortcode']) === '' ? '' : Shortcode::render((string) $s['shortcode']),
        ]);
    }

    /* ------------------------------------------------------------------ */

    protected static function termList(string $taxonomy, bool $counts, bool $hideEmpty): string
    {
        $terms = Content::terms($taxonomy, ['hide_empty' => $hideEmpty]);
        if ($terms->isEmpty()) {
            return '';
        }
        $byParent = $terms->groupBy(fn ($t) => (int) $t->parent_id);
        $walk = function (int $parent) use (&$walk, $byParent, $counts) {
            $html = '';
            foreach ($byParent[$parent] ?? [] as $t) {
                $html .= '<li><a href="'.e($t->link).'">'.e($t->name).'</a>'.($counts ? ' <span class="count">('.(int) $t->count.')</span>' : '')
                    .(isset($byParent[$t->id]) ? '<ul class="children">'.$walk($t->id).'</ul>' : '').'</li>';
            }

            return $html;
        };
        $ids = $terms->pluck('id')->all();
        // Terms whose parent is hidden are shown at the top level.
        $roots = $terms->filter(fn ($t) => ! $t->parent_id || ! in_array($t->parent_id, $ids, true));
        $html = '';
        foreach ($roots as $t) {
            $html .= '<li><a href="'.e($t->link).'">'.e($t->name).'</a>'.($counts ? ' <span class="count">('.(int) $t->count.')</span>' : '')
                .(isset($byParent[$t->id]) ? '<ul class="children">'.$walk($t->id).'</ul>' : '').'</li>';
        }

        return '<ul class="cms-categories">'.$html.'</ul>';
    }

    protected static function menuList(array $items): string
    {
        $html = '<ul>';
        foreach ($items as $item) {
            $target = ($item['target'] ?? '') === '_blank' ? ' target="_blank" rel="noopener noreferrer"' : '';
            $html .= '<li'.(! empty($item['classes']) ? ' class="'.e($item['classes']).'"' : '').'><a href="'.e($item['url']).'"'.$target.'>'.e($item['title']).'</a>'
                .(! empty($item['children']) ? static::menuList($item['children']) : '').'</li>';
        }

        return $html.'</ul>';
    }

    /** Blank-line separated text → paragraphs (single newlines → <br>). */
    public static function paragraphs(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '' || preg_match('#^\s*<(p|div|ul|ol|h[1-6]|table|blockquote|figure)[\s>]#i', $text)) {
            return $text;
        }

        return implode('', array_map(fn ($p) => '<p>'.nl2br(trim($p), false).'</p>', preg_split('/\n{2,}/', $text)));
    }
}
