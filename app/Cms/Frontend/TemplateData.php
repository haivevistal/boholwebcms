<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Frontend;

use App\Cms\Extensions\TemplateManager;
use App\Cms\Seo\Seo;
use App\Cms\Support\Permalinks;
use App\Cms\ContentBlocks\ContentBlockManager;
use App\Models\Comment;
use App\Models\Entry;
use App\Models\Media;
use App\Sdk\Account;
use App\Sdk\Asset;
use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Site;
use App\Sdk\Template;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Builds the props every template receives, and the server-rendered <head> meta.
 *
 * Props (all filterable with "front:props"):
 *   site      name, description, url, logo, icon, search/login/register/logout URLs
 *   template  slug, stack (parent → child), settings (Customizer values), media, page_layouts
 *   view      kind, templates, title, entry, entries + pagination, archive, search_query
 *   menus     location => items          (filter: navigation.menu)
 *   regions   region => HTML              (event: template.region:{name}, filter: template.region_html:{name})
 *   comments  items, open, form settings  (single views only)
 *   toolbar   shortcuts for logged-in editors
 */
class TemplateData
{
    public function __construct(
        protected TemplateManager $templates,
        protected Permalinks $permalinks,
    ) {}

    public function build(Request $request, array $context): array
    {
        $template = $this->templates->active();
        $user = Account::user();

        $props = [
            'site' => $this->site($user),
            'template' => [
                'slug' => $this->templates->activeSlug(),
                'stack' => array_column($this->templates->stack(), 'slug'),
                'settings' => (object) $this->templates->settings(),
                'media' => (object) $this->settingMedia(),
                // Width, height and srcset of each image picked in the Customizer, by id (2.20.0).
                'media_info' => (object) $this->settingMediaInfo(),
                'page_layouts' => (object) $this->templates->pageLayouts(),
                'layout' => $this->templates->layout(),
            ],
            'view' => $this->view($context),
            'menus' => $this->menus($template, $context),
            'regions' => (object) $this->regions($context),
            'comments' => $context['entry'] instanceof Entry && in_array($context['kind'], ['single', 'page', 'front_page'], true)
                ? $this->comments($context['entry'])
                : null,
            'toolbar' => $this->toolbar($context),
            'privacy' => [
                'cookie_notice' => (bool) Setting::get('cookie_notice'),
                'cookie_notice_text' => (string) Setting::get('cookie_notice_text', ''),
                'policy_url' => ($id = (int) Setting::get('privacy_page')) && ($p = Entry::where('status', 'publish')->find($id)) ? $p->permalink : null,
            ],
            'customizePreview' => $request->boolean('customize_preview') && Account::can('templates.customize'),
            'errors' => (object) [],
        ];

        return Hook::process('front:props', $props, $context, $request);
    }

    /**
     * URLs for images picked in Customizer "media" controls, keyed by media id.
     */
    protected function settingMedia(): array
    {
        $values = $this->templates->settings();
        $ids = [];
        foreach ($this->templates->stack() as $template) {
            foreach ($template['customizer'] as $section) {
                foreach ($section['controls'] ?? [] as $control) {
                    if (($control['type'] ?? '') === 'media' && ! empty($values[$control['id'] ?? ''])) {
                        $ids[] = (int) $values[$control['id']];
                    }
                }
            }
        }

        return $ids ? Media::whereIn('id', $ids)->get()->mapWithKeys(fn ($m) => [$m->id => $m->url])->all() : [];
    }

    protected ?array $mediaInfo = null;

    protected function settingMediaInfo(): array
    {
        $ids = array_keys($this->settingMedia());

        return $this->mediaInfo ??= $ids ? Media::whereIn('id', $ids)->get()->mapWithKeys(fn ($m) => [$m->id => ['url' => $m->url, 'width' => $m->width, 'height' => $m->height, 'srcset' => $m->srcset()]])->all() : [];
    }

    /**
     * Enqueue the active template's bundle (and its parent's).
     */
    public function enqueueTemplateAssets(): void
    {
        foreach ($this->templates->stack() as $template) {
            $version = $template['version'] ?: null;
            if ($template['style'] && is_file($template['dir'].'/'.$template['style'])) {
                Asset::style('template-'.$template['slug'], $this->templates->assetUrl($template, $template['style']), ['version' => $version.'-'.@filemtime($template['dir'].'/'.$template['style'])]);
            }
            if ($template['script'] && is_file($template['dir'].'/'.$template['script'])) {
                Asset::script('template-'.$template['slug'], $this->templates->assetUrl($template, $template['script']), ['version' => $version.'-'.@filemtime($template['dir'].'/'.$template['script'])]);
            }
        }

        if ($layout = $this->templates->layout()) {
            Asset::inlineStyle(TemplateManager::layoutCss($layout));
        }
        if ($css = trim((string) Template::get('custom_css', ''))) {
            Asset::inlineStyle(str_replace('</style', '', $css));
        }
    }

    /**
     * Server-rendered <head> tags (SEO works without SSR).
     */
    public function meta(array $context, array $props): array
    {
        $siteName = $props['site']['name'];
        $sep = Seo::separator(Setting::get('seo_title_separator'));
        $entry = $context['entry'] instanceof Entry ? $context['entry'] : null;
        // The SEO title typed in the Search engines box (entry, or the page chosen as Entries page).
        $seoEntry = $entry ?? ($context['page'] instanceof Entry ? $context['page'] : null);
        $written = $seoEntry && ($context['status'] ?? 200) !== 404 ? Seo::writtenTitle($seoEntry) : '';
        $title = match (true) {
            $written !== '' => $written,
            $context['kind'] === 'home' || ($context['is_front_page'] ?? false) => trim((string) $props['site']['description']) !== ''
                ? $siteName.' '.$sep.' '.trim((string) $props['site']['description']) : $siteName,
            default => Seo::documentTitle((string) $context['title'], $siteName, $sep),
        };

        [$description, $noindex] = $this->description($context, $props);
        $image = null;
        $imageAlt = null;
        if ($seoEntry && ($media = $this->socialImage($seoEntry))) {
            [$image, $imageAlt] = [$media->url, $media->alt ?: null];
        } elseif (($default = (int) Setting::get('seo_social_image')) && ($media = Media::find($default))) {
            [$image, $imageAlt] = [$media->url, $media->alt ?: null];
        }

        $canonical = $entry ? $entry->permalink : url()->current();
        if ($seoEntry && ($own = Seo::writtenCanonical($seoEntry)) !== '') {
            $canonical = $own;
        }

        // schema.org structured data (JSON-LD) for search engines.
        $home = $this->permalinks->home();
        $graph = [['@type' => 'WebSite', '@id' => $home.'#website', 'url' => $home, 'name' => $siteName, 'description' => (string) $props['site']['description'], 'inLanguage' => str_replace('_', '-', app()->getLocale()),
            'potentialAction' => ['@type' => 'SearchAction', 'target' => $home.'?s={search_term_string}', 'query-input' => 'required name=search_term_string']]];
        if (($entry = $context['entry']) instanceof Entry && $context['status'] !== 404) {
            $isPage = in_array($context['kind'], ['page', 'front_page'], true);
            $graph[] = array_filter([
                '@type' => $isPage ? 'WebPage' : 'Article',
                '@id' => $canonical.'#'.($isPage ? 'webpage' : 'article'),
                'url' => $canonical,
                ($isPage ? 'name' : 'headline') => trim(strip_tags((string) $entry->title)),
                'description' => $description,
                'datePublished' => $entry->published_at?->toIso8601String(),
                'dateModified' => $entry->updated_at?->toIso8601String(),
                'image' => $image,
                'author' => ! $isPage && $entry->author ? ['@type' => 'Person', 'name' => $entry->author->name, 'url' => $this->permalinks->author($entry->author)] : null,
                'isPartOf' => ['@id' => $home.'#website'],
            ], fn ($v) => $v !== null && $v !== '');
        }
        $structured = Hook::process('front:structured_data', ['@context' => 'https://schema.org', '@graph' => $graph], $context);

        return Hook::process('front:meta', [
            'structured_data' => $structured,
            'title' => Hook::process('front:title', $title, $context),
            'description' => $description,
            'canonical' => $canonical,
            'image' => $image,
            'type' => $context['entry'] instanceof Entry ? 'article' : 'website',
            'image_alt' => $imageAlt,
            'published_time' => $entry && ! in_array($context['kind'], ['page', 'front_page'], true) ? $entry->published_at?->toIso8601String() : null,
            'modified_time' => $entry ? $entry->updated_at?->toIso8601String() : null,
            'locale' => str_replace('-', '_', (string) Site::info('language') ?: app()->getLocale()),
            'twitter_site' => Seo::twitterHandle(Setting::get('seo_twitter_site')) ?: null,
            'verification' => array_filter([
                'google-site-verification' => Seo::verificationCode(Setting::get('seo_verify_google')),
                'msvalidate.01' => Seo::verificationCode(Setting::get('seo_verify_bing')),
            ]),
            'robots' => match (true) {
                Setting::get('discourage_search_engines') || $context['status'] === 404 => 'noindex, nofollow',
                $noindex || $context['kind'] === 'search' => 'noindex, follow',
                default => null,
            },
            'site_name' => $siteName,
            'language' => Site::info('language'),
            'icon' => $props['site']['icon'],
        ], $context);
    }

    /** The image for link previews: the Search engines box → the featured image. */
    protected function socialImage(Entry $entry): ?Media
    {
        $id = (int) $entry->getMeta(Seo::IMAGE, 0);
        if ($id && ($media = Media::find($id)) && str_starts_with((string) $media->mime_type, 'image/')) {
            return $media;
        }

        return $entry->featuredMedia;
    }

    /**
     * The meta description and whether the page asks not to be indexed.
     * Entries: the Search engines box → excerpt → content (never the content of a password-protected entry).
     * Lists: the page chosen as Entries page, the term's or author's description, or a sentence naming the list.
     *
     * @return array{0: string, 1: bool}
     */
    protected function description(array $context, array $props): array
    {
        $site = (string) $props['site']['name'];
        $tagline = Seo::clean((string) $props['site']['description']);
        $noindex = false;
        $archive = (array) ($context['archive'] ?? []);
        $entry = $context['entry'] instanceof Entry ? $context['entry'] : null;
        $page = $context['page'] instanceof Entry ? $context['page'] : null;

        if ($entry) {
            $noindex = Seo::noindex($entry);
            $description = Seo::entryDescription($entry);
            if ($description === '' && ! $entry->password) {
                // Content built by a page builder or shortcodes: use what the visitor sees.
                $description = Seo::clean((string) ($props['view']['entry']['content'] ?? ''));
            }
        } elseif ($page) {
            $noindex = Seo::noindex($page);
            $description = Seo::firstOf(Seo::written($page), (string) $page->excerpt);
        } else {
            $description = match ($archive['type'] ?? null) {
                'category', 'tag', 'taxonomy' => Seo::firstOf((string) ($archive['term']['description'] ?? ''))
                    ?: __('Entries in “:term” on :site.', ['term' => $archive['term']['name'] ?? '', 'site' => $site]),
                'author' => Seo::firstOf((string) ($archive['author']['bio'] ?? ''))
                    ?: __('Entries by :name on :site.', ['name' => $archive['author']['name'] ?? '', 'site' => $site]),
                'entry_type' => Seo::firstOf((string) ($archive['description'] ?? ''))
                    ?: __(':label on :site.', ['label' => $archive['label'] ?? '', 'site' => $site]),
                'date' => __('Entries from :date on :site.', ['date' => trim(strip_tags((string) $context['title'])), 'site' => $site]),
                default => '',
            };
        }
        if ($description === '' && (! in_array($context['kind'], ['single', 'page'], true) || $context['is_front_page'])) {
            $description = $tagline;
        }
        // Page 2, 3 … of a list: not the same description as page 1.
        $paged = (int) ($props['view']['pagination']['current'] ?? 1);
        if ($description !== '' && $paged > 1) {
            $description = __(':description – Page :page', ['description' => rtrim($description, '.…'), 'page' => $paged]);
        }

        return [(string) Hook::process('seo:description', $description, $context), $noindex];
    }

    /* ------------------------------------------------------------------ */

    protected function site($user): array
    {
        $logoId = (int) Template::get('custom_logo');
        $logo = $logoId ? Media::find($logoId) : null;
        $iconId = (int) Setting::get('site_favicon');
        $icon = $iconId ? Media::find($iconId) : null;

        return [
            'name' => Site::info('title'),
            'description' => Site::info('tagline'),
            'url' => $this->permalinks->home(),
            'language' => Site::info('language'),
            'logo' => $logo ? ['url' => $logo->url, 'alt' => $logo->alt ?: Site::info('title'), 'width' => $logo->width, 'height' => $logo->height, 'srcset' => $logo->srcset()] : null,
            'icon' => $icon?->sizeUrl('thumbnail'),
            'show_title' => (bool) Template::get('display_header_text', true),
            'search_url' => $this->permalinks->home(),
            'entries_url' => $this->permalinks->entriesPage(),
            'login_url' => route('login'),
            'register_url' => Setting::get('allow_registration') ? route('register') : null,
            'logout_url' => $user ? route('logout.get', ['_token' => csrf_token()]) : null,
            'admin_url' => $user && Account::can('site.read') ? url('/admin') : null,
            'ajax_url' => route('cms.ajax'),
            'user' => $user ? ['id' => $user->id, 'name' => $user->name, 'avatar' => $user->avatarUrl(48)] : null,
            'date_format' => Setting::get('date_format', 'F j, Y'),
        ];
    }

    protected function view(array $context): array
    {
        $view = [
            'kind' => $context['kind'],
            'templates' => $context['templates'],
            'title' => $context['title'],
            'is_front_page' => (bool) $context['is_front_page'],
            'is_home' => (bool) $context['is_home'],
            'status' => $context['status'],
            'archive' => $context['archive'],
            'search_query' => $context['search_query'],
            'entry' => $context['entry'] instanceof Entry ? $this->entryWithNav($context['entry']) : null,
            'page' => $context['page'] instanceof Entry ? $context['page']->toFrontArray() : null,
            'entries' => null,
            'pagination' => null,
        ];

        if ($context['entries'] instanceof LengthAwarePaginator) {
            $full = Setting::get('excerpt_on_archives', 'excerpt') === 'full';
            $p = $context['entries'];
            $view['entries'] = collect($p->items())->map(fn (Entry $entry) => $entry->toFrontArray($full))->all();

            $base = url()->current();
            $base = preg_replace('#/page/\d+$#', '', $base);
            $query = request()->except('paged');
            $baseWithQuery = $base.($query ? '?'.http_build_query($query) : '');

            $view['pagination'] = [
                'current' => $p->currentPage(),
                'last' => $p->lastPage(),
                'total' => $p->total(),
                'per_page' => $p->perPage(),
                'prev_url' => $p->currentPage() > 1 ? $this->permalinks->paged($baseWithQuery, $p->currentPage() - 1) : null,
                'next_url' => $p->hasMorePages() ? $this->permalinks->paged($baseWithQuery, $p->currentPage() + 1) : null,
                'pages' => collect(range(1, max(1, $p->lastPage())))->map(fn ($n) => [
                    'number' => $n,
                    'url' => $this->permalinks->paged($baseWithQuery, $n),
                    'current' => $n === $p->currentPage(),
                ])->all(),
            ];
        }

        return $view;
    }

    protected function entryWithNav(Entry $entry): array
    {
        $data = $entry->toFrontArray();

        if ($entry->type !== 'page') {
            $date = $entry->published_at ?? $entry->created_at;
            $prev = Entry::where('type', $entry->type)->published()->where('published_at', '<', $date)->orderByDesc('published_at')->first(['id', 'type', 'title', 'slug', 'published_at', 'parent_id']);
            $next = Entry::where('type', $entry->type)->published()->where('published_at', '>', $date)->orderBy('published_at')->first(['id', 'type', 'title', 'slug', 'published_at', 'parent_id']);
            $data['previous'] = $prev ? ['title' => $prev->title, 'url' => $prev->permalink] : null;
            $data['next'] = $next ? ['title' => $next->title, 'url' => $next->permalink] : null;
        } else {
            $data['children'] = $entry->children()->published()->orderBy('menu_order')->get(['id', 'type', 'title', 'slug', 'parent_id'])
                ->map(fn ($c) => ['title' => $c->title, 'url' => $c->permalink])->all();
        }

        if ($entry->password && ! session()->get('entry_password_'.$entry->id)) {
            $data['password_form_action'] = route('entry.unlock', $entry->id);
        }

        return $data;
    }

    protected function menus(?array $template, array $context): array
    {
        $current = rtrim(url()->current(), '/');
        $menus = [];

        $navMenus = app(\App\Cms\Content\NavMenus::class);
        $locations = array_keys($navMenus->locations() ?: ($template['menus'] ?? ['primary' => 'Primary']));

        foreach ($locations as $location) {
            // A menu built in Design and Branding → Navigation wins; otherwise the automatic defaults.
            $items = $navMenus->itemsFor($location);
            if ($items === null) {
                $items = $location === 'primary' ? $this->pageMenu() : [];
                if ($location === 'footer' && ($id = (int) Setting::get('privacy_page')) && ($p = Entry::where('status', 'publish')->find($id))) {
                    $items[] = ['id' => 'privacy', 'title' => $p->title, 'url' => $p->permalink, 'children' => []];
                }
            }
            $items = Hook::process('navigation:menu', $items, $location, $context);
            $menus[$location] = $this->markActive($items, $current);
        }

        return $menus;
    }

    protected function pageMenu(): array
    {
        $pages = Entry::where('type', 'page')->published()->orderBy('menu_order')->orderBy('title')->get(['id', 'type', 'title', 'slug', 'parent_id', 'menu_order']);
        $frontId = Setting::get('home_shows') === 'page' ? (int) Setting::get('home_page') : 0;
        $privacyId = (int) Setting::get('privacy_page');

        $build = function ($parentId) use (&$build, $pages, $frontId, $privacyId) {
            return $pages->where('parent_id', $parentId)
                ->reject(fn ($p) => $p->id === $privacyId)
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'title' => $p->title,
                    'url' => $p->permalink,
                    'children' => $build($p->id),
                    'is_front_page' => $p->id === $frontId,
                ])->values()->all();
        };

        $items = $build(null);

        // Always offer a way home (unless a page already is the homepage).
        if (! $frontId) {
            array_unshift($items, ['id' => 'home', 'title' => 'Home', 'url' => $this->permalinks->home(), 'children' => []]);
        } else {
            usort($items, fn ($a, $b) => ($b['is_front_page'] ?? false) <=> ($a['is_front_page'] ?? false));
        }

        return $items;
    }

    protected function markActive(array $items, string $current): array
    {
        return array_map(function ($item) use ($current) {
            $item['children'] = $this->markActive($item['children'] ?? [], $current);
            $item['active'] = rtrim((string) $item['url'], '/') === $current
                || collect($item['children'])->contains(fn ($c) => $c['active'] ?? false);

            return $item;
        }, $items);
    }

    /**
     * Region HTML: the widgets placed in the area (Design and Branding → Content Blocks)
     * followed by anything hooked to the cms_region_{name} action.
     */
    protected function regions(array $context = []): array
    {
        $widgets = app(ContentBlockManager::class);
        $out = [];
        foreach (array_keys($widgets->areas() + $this->templates->regions()) as $region) {
            $html = $widgets->render((string) $region, $context).Hook::capture("template:region:{$region}", $context);
            // Actions and filters share one registry, so the filter needs its own
            // name — applying "cms_region_{$region}" would re-run the echoing
            // actions outside the output buffer (HTML printed above the page).
            $out[$region] = (string) Hook::process("template:region_html:{$region}", $html, $context);
        }

        return $out;
    }

    protected function comments(Entry $entry): array
    {
        $items = Comment::where('entry_id', $entry->id)
            ->where(function ($q) {
                $q->where('status', 'approved');
                // Visitors see their own pending comments.
                if ($ids = session('my_pending_comments', [])) {
                    $q->orWhereIn('id', $ids);
                }
            })
            ->with('user:id,name,email')
            ->orderBy('created_at')->get()
            ->map(fn (Comment $c) => $c->toFrontArray())->all();

        $open = $entry->comment_status === 'open';
        if ($open && Setting::get('comments_auto_close') && $entry->published_at) {
            $open = $entry->published_at->diffInDays(now()) <= (int) Setting::get('comments_close_after_days', 14);
        }
        $open = (bool) Hook::process('comments:open', $open, $entry);

        return [
            'items' => $items,
            'count' => count(array_filter($items, fn ($c) => $c['status'] === 'approved')),
            'open' => $open,
            'comments_require_name_email' => (bool) Setting::get('comments_require_name_email', true),
            'registration_required' => (bool) Setting::get('comments_require_login'),
            'logged_in' => Account::loggedIn(),
            'threaded' => (bool) Setting::get('comments_threaded', true),
            'max_depth' => (int) Setting::get('comments_thread_depth', 5),
            'avatars_enabled' => (bool) Setting::get('avatars_enabled', true),
            'action' => route('comments.store'),
            'entry_id' => $entry->id,
        ];
    }

    protected function toolbar(array $context): ?array
    {
        if (! Account::loggedIn() || ! Account::can('entries.edit')) {
            return null;
        }

        $items = [
            ['id' => 'dashboard', 'title' => 'Dashboard', 'url' => url('/admin')],
            ['id' => 'new-entry', 'title' => '+ New', 'url' => url('/admin/content/entry/create')],
        ];
        if ($context['entry'] instanceof Entry && Account::can('entry.edit', $context['entry'])) {
            $type = app(\App\Cms\Content\EntryTypeRegistry::class)->get($context['entry']->type);
            $items[] = ['id' => 'edit', 'title' => 'Edit '.($type['labels']['singular'] ?? 'Entry'), 'url' => url('/admin/content/'.$context['entry']->type.'/'.$context['entry']->id.'/edit')];
        }
        if (Account::can('templates.customize')) {
            $items[] = ['id' => 'customize', 'title' => 'Site Designer', 'url' => url('/admin/customize')];
        }

        return ['items' => Hook::process('front:toolbar', $items, $context)];
    }
}
