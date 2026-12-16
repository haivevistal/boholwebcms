<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Core;

use App\Models\Entry;
use App\Models\Media;
use App\Models\Term;
use App\Sdk\Account;
use App\Sdk\Content;
use App\Sdk\Hook;
use App\Sdk\Safe;
use App\Sdk\Shortcode;
use App\Sdk\Setting;
use App\Sdk\Site;

/**
 * Built-in content: entry types, taxonomies, content filters, core
 * shortcodes and scheduled publishing. Registered with the public API, so
 * extensions can modify any of it with the usual hooks.
 */
class CoreContent
{
    public function register(): void
    {
        Content::registerType('entry', [
            'label' => 'Entries',
            'labels' => ['singular' => 'Entry', 'all' => 'All Entries', 'add' => 'Add Entry', 'menu' => 'Entries'],
            'public' => true,
            'icon' => 'pin',
            'menu_order' => 5,
            'archive' => true,
            'features' => ['title', 'editor', 'author', 'thumbnail', 'excerpt', 'comments', 'custom-fields'],
            'taxonomies' => ['category', 'entry_tag'],
            'permission_type' => 'entry',
            'builtin' => true,
        ]);

        Content::registerType('page', [
            'label' => 'Pages',
            'labels' => ['singular' => 'Page', 'all' => 'All Pages', 'add' => 'Add Page', 'menu' => 'Pages'],
            'public' => true,
            'hierarchical' => true,
            'icon' => 'file',
            'menu_order' => 20,
            'features' => ['title', 'editor', 'author', 'thumbnail', 'page-attributes', 'comments', 'custom-fields'],
            'permission_type' => 'page',
            'builtin' => true,
        ]);

        Content::registerTaxonomy('category', 'entry', [
            'label' => 'Categories',
            'labels' => ['singular' => 'Category'],
            'hierarchical' => true,
            'builtin' => true,
        ]);

        Content::registerTaxonomy('entry_tag', 'entry', [
            'label' => 'Tags',
            'labels' => ['singular' => 'Tag'],
            'hierarchical' => false,
            'builtin' => true,
        ]);

        // Content pipeline.
        Hook::modify('entry:content', [app(\App\Cms\Content\Embeds::class), 'content'], 8);
        Hook::modify('entry:content', [Shortcode::class, 'render'], 11);
        Hook::modify('entry:content', [$this, 'lazyLoadImages'], 20);
        Hook::modify('entry:excerpt', fn ($excerpt) => Shortcode::strip((string) $excerpt), 5);

        $this->shortcodes();

        // Scheduled entries.
        Hook::on('cron:tick', [$this, 'publishScheduled']);
    }

    /** Lazy-load content images — but never one marked fetchpriority="high" (a hero: the first thing on screen). */
    public function lazyLoadImages(string $html): string
    {
        return preg_replace('/<img(?![^>]*\b(?:loading=|fetchpriority=["\']?high))/i', '<img loading="lazy"', $html) ?? $html;
    }

    public function publishScheduled(): void
    {
        Entry::where('status', 'future')->where('published_at', '<=', now())->get()->each(function (Entry $entry) {
            $entry->status = 'publish';
            $entry->save();
            Hook::trigger('entry:status_changed', 'publish', 'future', $entry);
            Hook::trigger('entry:publish_scheduled', $entry);
        });
    }

    protected function shortcodes(): void
    {
        Shortcode::add('site_title', fn () => e(Site::info('title')));

        Shortcode::add('year', fn () => date('Y'));

        // [button url="/contact" style="primary" target="_blank"]Contact us[/button]
        Shortcode::add('embed', [app(\App\Cms\Content\Embeds::class), 'shortcode']);

        Shortcode::add('button', function ($atts, $content) {
            $a = Shortcode::attributes(['url' => '#', 'style' => 'primary', 'target' => '', 'text' => ''], $atts, 'button');
            $label = $content !== null ? Shortcode::render($content) : e($a['text'] ?: 'Click here');
            $target = $a['target'] ? ' target="'.e($a['target']).'" rel="noopener"' : '';

            return '<a class="cms-button cms-button--'.e($a['style']).'" href="'.Safe::url($a['url']).'"'.$target.'>'.$label.'</a>';
        });

        // [gallery ids="4,5,6" columns="3" size="medium"]
        Shortcode::add('gallery', function ($atts) {
            $a = Shortcode::attributes(['ids' => '', 'columns' => 3, 'size' => 'medium', 'link' => 'file'], $atts, 'gallery');
            $ids = array_filter(array_map('intval', explode(',', (string) $a['ids'])));
            if (! $ids) {
                return '';
            }
            $items = Media::whereIn('id', $ids)->get()->sortBy(fn ($m) => array_search($m->id, $ids));
            $cols = max(1, min(8, (int) $a['columns']));
            $html = '<div class="cms-gallery" style="display:grid;gap:12px;grid-template-columns:repeat('.$cols.',minmax(0,1fr))">';
            foreach ($items as $m) {
                $img = '<img src="'.e($m->sizeUrl($a['size'])).'" alt="'.e($m->alt ?: $m->title).'" style="width:100%;height:100%;object-fit:cover;aspect-ratio:1">';
                $html .= '<figure class="cms-gallery__item" style="margin:0">'.($a['link'] === 'file' ? '<a href="'.e($m->url).'">'.$img.'</a>' : $img).'</figure>';
            }

            return $html.'</div>';
        });

        // [recent_entries count="5" type="entry" category="news" excerpt="true"]
        // Cards (2.17.0): [recent_entries category="news" layout="cards" columns="3" count="3" more="All news"]
        //   layout="list|cards", columns="1–4", image="true", date="true", excerpt (cards: true by default), words="25",
        //   more="label for a link to the category" (or more_url="/news"), offset="0",
        //   width="wide|content" (wide, the default: as wide as the site even in a narrow text column).
        $recentEntries = function ($atts) {
            $a = Shortcode::attributes(['count' => 5, 'type' => 'entry', 'category' => '', 'excerpt' => '', 'layout' => 'list', 'columns' => 3,
                'image' => 'true', 'date' => 'true', 'words' => 25, 'more' => '', 'more_url' => '', 'offset' => 0, 'width' => 'wide', 'sticky' => ''], $atts, 'recent_entries');
            $cards = $a['layout'] === 'cards';
            $args = ['type' => $a['type'], 'limit' => max(1, min(50, (int) $a['count']))];
            if ((int) $a['offset'] > 0) {
                $args['offset'] = (int) $a['offset'];
            }
            if (in_array($a['sticky'], ['first', 'only', 'exclude'], true)) {
                $args['sticky'] = $a['sticky'];
            }
            if ($a['category'] !== '') {
                $args['term'] = explode(',', $a['category']);
                $args['taxonomy'] = 'category';
            }
            $entries = Content::entries($args);
            if ($entries->isEmpty()) {
                // Visitors see nothing; editors see why (2.17.1).
                if (! Account::can('entries.edit')) {
                    return '';
                }
                $scheduled = Entry::where('type', $a['type'])->where('status', 'future')
                    ->when($a['category'] !== '', fn ($q) => $q->whereHas('terms', fn ($t) => $t->where('taxonomy', 'category')->whereIn('slug', explode(',', $a['category']))))->count();
                $what = $a['category'] !== '' ? 'in the category “'.e($a['category']).'”' : 'of this type';

                return '<p class="cms-recent-entries__empty" style="padding:.75em 1em;border:1px dashed currentColor;border-radius:8px;opacity:.75;font-size:.9em">'
                    .'Only you can see this: no published entries '.$what.' yet.'
                    .($scheduled ? ' '.$scheduled.' '.($scheduled === 1 ? 'is' : 'are').' scheduled for later; they will appear when their publish date comes.' : '')
                    .' Check the category’s slug under Entries → Categories.</p>';
            }
            $excerpt = $a['excerpt'] === '' ? $cards : filter_var($a['excerpt'], FILTER_VALIDATE_BOOLEAN);
            $words = max(5, min(80, (int) $a['words']));
            $more = '';
            if ($a['more'] !== '') {
                $url = $a['more_url'];
                if ($url === '' && $a['category'] !== '' && ($term = Term::where('taxonomy', 'category')->where('slug', explode(',', $a['category'])[0])->first())) {
                    $url = $term->link;
                }
                $more = $url !== '' ? '<p class="cms-recent-entries__more"><a href="'.e($url).'">'.e($a['more']).' <span aria-hidden="true">→</span></a></p>' : '';
            }
            if (! $cards) {
                $html = '<ul class="cms-recent-entries">';
                foreach ($entries as $entry) {
                    $html .= '<li><a href="'.e($entry->permalink).'">'.e($entry->title).'</a>';
                    if ($excerpt) {
                        $html .= '<p>'.e($entry->excerptText($words)).'</p>';
                    }
                    $html .= '</li>';
                }

                return $html.'</ul>'.$more;
            }

            $showImage = filter_var($a['image'], FILTER_VALIDATE_BOOLEAN);
            $showDate = filter_var($a['date'], FILTER_VALIDATE_BOOLEAN);
            $cols = max(1, min(4, (int) $a['columns']));
            // width="wide" (default): as wide as the site (Site Designer → Layout), even inside a narrow text column.
            $wide = $a['width'] !== 'content';
            $html = '<div class="cms-entry-cards-wrap'.($wide ? ' cms-entry-cards-wrap--wide' : '').'"><ul class="cms-entry-cards" style="--cms-cards:'.$cols.'">';
            foreach ($entries as $entry) {
                $media = $showImage ? $entry->featuredMedia : null;
                $html .= '<li class="cms-entry-card">'
                    .($media ? '<a class="cms-entry-card__image" href="'.e($entry->permalink).'" tabindex="-1" aria-hidden="true"><img src="'.e($media->sizeUrl('large')).'" alt="" loading="lazy" decoding="async"></a>' : '')
                    .'<div class="cms-entry-card__body">'
                    .($showDate && $entry->published_at ? '<time class="cms-entry-card__date" datetime="'.e($entry->published_at->toIso8601String()).'">'.e($entry->published_at->translatedFormat(Setting::get('date_format', 'F j, Y'))).'</time>' : '')
                    .'<h3 class="cms-entry-card__title"><a href="'.e($entry->permalink).'">'.e($entry->title).'</a></h3>'
                    .($excerpt ? '<p class="cms-entry-card__excerpt">'.e($entry->excerptText($words)).'</p>' : '')
                    .'</div></li>';
            }

            return $html.'</ul>'.$more.'</div>';
        };
        Shortcode::add('recent_entries', $recentEntries);

        // [categories] — list of categories with entry counts
        Shortcode::add('categories', function ($atts) {
            $a = Shortcode::attributes(['taxonomy' => 'category', 'count' => 'true'], $atts, 'categories');
            $terms = Term::where('taxonomy', $a['taxonomy'])->orderBy('name')->get();
            $html = '<ul class="cms-term-list">';
            foreach ($terms as $t) {
                $html .= '<li><a href="'.e($t->link).'">'.e($t->name).'</a>'.(filter_var($a['count'], FILTER_VALIDATE_BOOLEAN) ? ' <span>('.$t->count.')</span>' : '').'</li>';
            }

            return $html.'</ul>';
        });

        // [login_form redirect="/"]
        Shortcode::add('login_form', function ($atts) {
            if (Account::loggedIn()) {
                return '<p class="cms-logged-in">You are logged in as '.e(Account::user()->name).'. <a href="'.e(route('logout.get', ['_token' => csrf_token()])).'">Log out</a></p>';
            }
            $a = Shortcode::attributes(['redirect' => ''], $atts, 'login_form');

            return '<form class="cms-login-form" method="post" action="'.e(route('login')).'">'
                .csrf_field()
                .'<input type="hidden" name="return_to" value="'.e($a['redirect']).'">'
                .'<p><label>Username or Email<br><input name="login" required></label></p>'
                .'<p><label>Password<br><input type="password" name="password" required></label></p>'
                .'<p><label><input type="checkbox" name="remember" value="1"> Remember me</label></p>'
                .'<p><button type="submit" class="cms-button cms-button--primary">Log in</button></p></form>';
        });
    }
}
