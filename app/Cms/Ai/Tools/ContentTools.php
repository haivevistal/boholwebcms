<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Tools;

use App\Cms\Ai\Content\HtmlToFlexiBuild;
use App\Cms\Ai\Content\PageHtml;
use App\Cms\Ai\Content\Placeholder;
use App\Models\Entry;
use App\Sdk\Content;
use App\Sdk\Hook;
use Illuminate\Support\Facades\Storage;

/**
 * Pages, menus, widgets and the front page. Pages are created as drafts and published when the owner
 * approves activation; menus, widgets and Reading changes are planned now and applied then.
 */
final class ContentTools
{
    /** @return list<Tool> */
    public static function tools(): array
    {
        $pageProps = [
            'title' => ['type' => 'string'],
            'slug' => ['type' => 'string', 'description' => 'URL slug; derived from the title when left out.'],
            'html' => ['type' => 'string', 'description' => 'The page body as semantic HTML: <section> blocks with headings, paragraphs, lists, '
                .'<a class="button"> links, <img> (placeholder images only), grids as <div class="grid"> of <div> cards. No <script>/<style>; '
                .'styling comes from the template\'s CSS classes. Shortcodes like [contact_form] may be used as their own paragraph. '
                .'Leave empty for the blog/posts page.'],
            'parent_id' => ['type' => 'integer', 'description' => 'Parent page id (from an earlier create_page) for nested pages.'],
            'layout' => ['type' => 'string', 'description' => 'A page layout key from this template\'s template.json page_layouts.'],
            'order' => ['type' => 'integer'],
            'excerpt' => ['type' => 'string'],
            'meta_description' => ['type' => 'string', 'description' => 'What search engines show under the title: one plain sentence or two, 120–160 characters, '
                .'specific to this page (not the tagline). Saved in the page\'s Search engines box.'],
        ];

        return [
            new Tool(
                'get_page_builder_status',
                'Whether pages will be FlexiBuild designs (FlexiBuild active) or standard editor content.',
                Tool::schema(),
                fn (array $in, ToolContext $ctx) => SiteTools::builderStatus($ctx),
                label: 'Check page builder',
            ),
            new Tool(
                'create_page',
                'Create a page for the new site (as a draft until activation). With FlexiBuild active it is also saved as an editable FlexiBuild design, '
                .'otherwise as standard editor content. Write original copy for this site — never copy a reference site\'s text.',
                Tool::schema($pageProps, ['title', 'html']),
                fn (array $in, ToolContext $ctx) => self::createPage($in, $ctx),
                label: 'Create page',
                writes: true,
            ),
            new Tool(
                'update_page',
                'Change a page this build created (title, slug, html, layout, parent, order).',
                Tool::schema(['id' => ['type' => 'integer']] + $pageProps, ['id']),
                fn (array $in, ToolContext $ctx) => self::updatePage($in, $ctx),
                label: 'Update page',
                writes: true,
            ),
            new Tool(
                'remove_page',
                'Move a page this build created to the trash and drop it from the plan.',
                Tool::schema(['id' => ['type' => 'integer']], ['id']),
                fn (array $in, ToolContext $ctx) => self::removePage((int) $in['id'], $ctx),
                label: 'Remove page',
                writes: true,
            ),
            new Tool(
                'plan_menu',
                'Plan the menu for one of this template\'s menu locations (assigned on activation). Items link to pages by page_id '
                .'(pages from create_page or existing published pages) or to a url (http(s), mailto:, tel:, or a /relative path). Nest with children.',
                Tool::schema([
                    'location' => ['type' => 'string', 'description' => 'A key from template.json "menus".'],
                    'name' => ['type' => 'string'],
                    'items' => ['type' => 'array', 'items' => self::menuItemSchema(2)],
                ], ['location', 'name', 'items']),
                fn (array $in, ToolContext $ctx) => self::planMenu($in, $ctx),
                label: 'Plan menu',
                writes: true,
            ),
            new Tool(
                'plan_widgets',
                'Plan the widgets for one widget area (a key from template.json "regions"), replacing what is there on activation. '
                .'Use widget types from get_site_overview → widget_types and their field names as settings keys. '
                .'show_on: everywhere | front_page | not_front_page | singular | pages | lists.',
                Tool::schema([
                    'area' => ['type' => 'string'],
                    'widgets' => ['type' => 'array', 'items' => Tool::schema([
                        'type' => ['type' => 'string'],
                        'settings' => ['type' => 'object', 'description' => 'Field values, e.g. {"title":"About","text":"…"}'],
                        'show_on' => ['type' => 'string'],
                    ], ['type'])],
                ], ['area', 'widgets']),
                fn (array $in, ToolContext $ctx) => self::planWidgets($in, $ctx),
                label: 'Plan widgets',
                writes: true,
            ),
            new Tool(
                'set_front_page',
                'Plan Configuration → Reading for activation: show latest entries on the front page, or a static page (front_page_id) with entries on blog_page_id.',
                Tool::schema([
                    'mode' => ['type' => 'string', 'enum' => ['page', 'entries']],
                    'front_page_id' => ['type' => 'integer'],
                    'blog_page_id' => ['type' => 'integer'],
                ], ['mode']),
                fn (array $in, ToolContext $ctx) => self::setReading($in, $ctx),
                label: 'Plan front page',
                writes: true,
            ),
            new Tool(
                'create_placeholder_image',
                'Make an original placeholder image (SVG) for a page or template and get its URL. Use these instead of photos from the reference site.',
                Tool::schema([
                    'width' => ['type' => 'integer'],
                    'height' => ['type' => 'integer'],
                    'label' => ['type' => 'string', 'description' => 'Short text drawn on the image, e.g. "Team photo".'],
                    'background' => ['type' => 'string', 'description' => '#hex'],
                    'foreground' => ['type' => 'string', 'description' => '#hex'],
                    'style' => ['type' => 'string', 'enum' => ['photo', 'pattern']],
                ], ['width', 'height']),
                fn (array $in, ToolContext $ctx) => self::placeholder($in, $ctx),
                label: 'Create placeholder image',
                writes: true,
            ),
        ];
    }

    private static function menuItemSchema(int $depth): array
    {
        $props = [
            'title' => ['type' => 'string'],
            'page_id' => ['type' => 'integer'],
            'url' => ['type' => 'string'],
        ];
        if ($depth > 0) {
            $props['children'] = ['type' => 'array', 'items' => self::menuItemSchema($depth - 1)];
        }

        return Tool::schema($props, ['title']);
    }

    /* pages */

    private static function slugify(string $s): string
    {
        $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s), '-'));

        return mb_substr($s, 0, 80) ?: 'page';
    }

    private static function entryId(mixed $e): int
    {
        return is_object($e) ? (int) $e->id : (int) $e;
    }

    private static function ownPage(int $id, ToolContext $ctx): array
    {
        foreach ($ctx->plan()['pages'] as $i => $p) {
            if ((int) $p['id'] === $id) {
                return [$i, $p];
            }
        }
        throw new ToolException("Page {$id} was not created by this build, so it can't be changed here.");
    }

    private static function pagePath(int $id): string
    {
        try {
            $url = (string) Content::url(Content::entry($id));
            $query = parse_url($url, PHP_URL_QUERY);

            return (string) (parse_url($url, PHP_URL_PATH) ?: '/').($query ? '?'.$query : '');
        } catch (\Throwable) {
            return '/';
        }
    }

    private static function createPage(array $in, ToolContext $ctx): array
    {
        $ctx->requireTemplate();
        $title = trim(strip_tags((string) $in['title']));
        if ($title === '') {
            throw new ToolException('title is required.');
        }
        $slug = self::slugify((string) ($in['slug'] ?? '') ?: $title);
        $parentId = isset($in['parent_id']) ? (int) $in['parent_id'] : null;

        $same = Entry::where('type', 'page')->where('slug', $slug)->where('status', '!=', 'trash');
        $parentId ? $same->where('parent_id', $parentId) : $same->whereNull('parent_id');
        if ($existing = $same->first()) {
            $mine = (int) Content::meta($existing->id, '_boholwebai_build') === $ctx->buildId;
            throw new ToolException($mine
                ? "This build already created /{$slug} (id {$existing->id}); use update_page."
                : "A page with the slug \"{$slug}\" already exists (id {$existing->id}, {$existing->status}). Choose another slug, or ask the owner whether that page should be replaced.");
        }

        $html = PageHtml::clean((string) ($in['html'] ?? ''));
        $data = (array) Hook::process('boholwebai:page:data', array_filter([
            'type' => 'page',
            'title' => $title,
            'slug' => $slug,
            'content' => $html,
            'excerpt' => isset($in['excerpt']) ? mb_substr(strip_tags((string) $in['excerpt']), 0, 400) : PageHtml::excerpt($html),
            'status' => 'draft',
            'parent_id' => $parentId,
            'template' => isset($in['layout']) ? (string) $in['layout'] : null,   // the page layout (template.json page_layouts)
            'menu_order' => isset($in['order']) ? (int) $in['order'] : null,
            'comment_status' => 'closed',
            'author_id' => $ctx->userId,
        ], fn ($v) => $v !== null), $ctx);

        $id = self::entryId(Content::save($data));
        if ($id <= 0) {
            throw new ToolException('The page could not be saved.');
        }
        Content::setMeta($id, '_boholwebai_build', $ctx->buildId);
        self::saveMetaDescription($id, $in);

        $builder = self::applyBuilder($id, $html, $ctx);

        $plan = $ctx->plan();
        $plan['pages'][] = ['id' => $id, 'title' => $title, 'slug' => $slug, 'path' => self::pagePath($id), 'builder' => $builder, 'parent_id' => $parentId];
        $ctx->savePlan($plan);

        return ['id' => $id, 'title' => $title, 'path' => self::pagePath($id), 'status' => 'draft until activation', 'editor' => $builder];
    }

    /** The page's Search engines box (meta key _meta_description): plain text, at most 320 characters. */
    private static function saveMetaDescription(int $id, array $in): void
    {
        if (! isset($in['meta_description'])) {
            return;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $in['meta_description']), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        Content::setMeta($id, '_meta_description', mb_substr($text, 0, 320));
    }

    /** FlexiBuild when it is active, the standard editor otherwise. */
    private static function applyBuilder(int $id, string $html, ToolContext $ctx): string
    {
        $fb = $ctx->bridge->flexibuild();
        if ($fb['state'] !== 'active' || trim($html) === '') {
            Content::setMeta($id, '_boholwebai_editor', 'standard');

            return 'standard';
        }
        $built = (new HtmlToFlexiBuild())->build($html, '');
        $ctx->bridge->saveFlexiBuild($id, $built['data'], $built['html'], $built['css']);
        Content::setMeta($id, '_boholwebai_editor', 'flexibuild');

        return 'flexibuild';
    }

    private static function updatePage(array $in, ToolContext $ctx): array
    {
        $id = (int) $in['id'];
        [$i, $page] = self::ownPage($id, $ctx);
        $data = ['id' => $id];
        if (isset($in['title'])) {
            $data['title'] = trim(strip_tags((string) $in['title']));
            $page['title'] = $data['title'];
        }
        if (isset($in['slug'])) {
            $data['slug'] = self::slugify((string) $in['slug']);
            $page['slug'] = $data['slug'];
        }
        foreach (['layout' => ['template', 'strval'], 'order' => ['menu_order', 'intval'], 'parent_id' => ['parent_id', 'intval']] as $k => [$field, $cast]) {
            if (isset($in[$k])) {
                $data[$field] = $cast($in[$k]);
            }
        }
        $html = null;
        if (isset($in['html'])) {
            $html = PageHtml::clean((string) $in['html']);
            $data['content'] = $html;
            $data['excerpt'] = isset($in['excerpt']) ? mb_substr(strip_tags((string) $in['excerpt']), 0, 400) : PageHtml::excerpt($html);
        }
        Content::save((array) Hook::process('boholwebai:page:data', $data, $ctx));
        self::saveMetaDescription($id, $in);
        if ($html !== null) {
            $page['builder'] = self::applyBuilder($id, $html, $ctx);
        }
        $page['path'] = self::pagePath($id);

        $plan = $ctx->plan();
        $plan['pages'][$i] = $page;
        $ctx->savePlan($plan);

        return ['id' => $id, 'updated' => array_keys($data), 'path' => $page['path'], 'editor' => $page['builder']];
    }

    private static function removePage(int $id, ToolContext $ctx): string
    {
        [$i] = self::ownPage($id, $ctx);
        Content::save(['id' => $id, 'status' => 'trash']);
        $plan = $ctx->plan();
        array_splice($plan['pages'], $i, 1);
        $ctx->savePlan($plan);

        return "Page {$id} moved to the trash.";
    }

    /* menus, widgets, reading */

    private static function manifest(ToolContext $ctx): array
    {
        $slug = $ctx->requireTemplate();
        try {
            $m = json_decode($ctx->files->read($slug, 'template.json'), true);
        } catch (\Throwable) {
            $m = null;
        }
        if (! is_array($m)) {
            throw new ToolException('Write a valid template.json first — menu locations and widget areas come from it.');
        }

        return $m;
    }

    private static function checkItems(array $items, ToolContext $ctx, int $depth = 0): array
    {
        if ($depth > 2) {
            throw new ToolException('Menus can be nested at most 3 levels.');
        }
        $own = array_map(fn ($p) => (int) $p['id'], $ctx->plan()['pages']);
        $out = [];
        foreach ($items as $it) {
            $title = trim(strip_tags((string) ($it['title'] ?? '')));
            if ($title === '') {
                throw new ToolException('Every menu item needs a title.');
            }
            $item = ['title' => $title];
            if (! empty($it['page_id'])) {
                $pid = (int) $it['page_id'];
                if (! in_array($pid, $own, true)) {
                    $e = Content::entry($pid);
                    if (! $e || (string) $e->status !== 'publish') {
                        throw new ToolException("Menu item \"{$title}\": page {$pid} is neither a page of this build nor a published page.");
                    }
                }
                $item['entry_id'] = $pid;
            } elseif (! empty($it['url'])) {
                $url = trim((string) $it['url']);
                if (! preg_match('#^(https?://|mailto:|tel:|/|\#)#i', $url)) {
                    throw new ToolException("Menu item \"{$title}\": URLs must be http(s), mailto:, tel:, # or start with /.");
                }
                $item['url'] = $url;
            } else {
                throw new ToolException("Menu item \"{$title}\" needs page_id or url.");
            }
            if (! empty($it['children'])) {
                $item['children'] = self::checkItems((array) $it['children'], $ctx, $depth + 1);
            }
            $out[] = $item;
        }

        return $out;
    }

    private static function planMenu(array $in, ToolContext $ctx): array
    {
        $manifest = self::manifest($ctx);
        $location = (string) $in['location'];
        $locations = (array) ($manifest['menus'] ?? []);
        if (! array_key_exists($location, $locations)) {
            throw new ToolException("\"{$location}\" is not a menu location in template.json. Locations: ".(implode(', ', array_keys($locations)) ?: 'none — add "menus" to template.json').'.');
        }
        $items = self::checkItems((array) $in['items'], $ctx);
        $plan = $ctx->plan();
        $plan['menus'][$location] = ['name' => mb_substr(trim((string) $in['name']), 0, 80) ?: $locations[$location], 'items' => $items];
        $ctx->savePlan($plan);

        return ['location' => $location, 'items' => count($items), 'note' => 'Assigned when the owner activates the template.'];
    }

    private static function planWidgets(array $in, ToolContext $ctx): array
    {
        $manifest = self::manifest($ctx);
        $area = (string) $in['area'];
        $areas = (array) ($manifest['regions'] ?? []);
        if (! array_key_exists($area, $areas)) {
            throw new ToolException("\"{$area}\" is not a widget area in template.json. Areas: ".(implode(', ', array_keys($areas)) ?: 'none — add "regions" to template.json').'.');
        }
        $types = $ctx->bridge->widgetTypes();
        $widgets = [];
        foreach ((array) $in['widgets'] as $w) {
            $type = (string) ($w['type'] ?? '');
            if (! isset($types[$type])) {
                throw new ToolException("Unknown widget type \"{$type}\". Available: ".implode(', ', array_keys($types)).'.');
            }
            $settings = [];
            foreach ((array) ($w['settings'] ?? []) as $k => $v) {
                $settings[(string) $k] = is_string($v) ? ($type === 'custom_html' ? PageHtml::clean($v) : mb_substr(strip_tags($v, '<a><strong><em><br><p>'), 0, 5000)) : $v;
            }
            $show = (string) ($w['show_on'] ?? 'everywhere');
            $widgets[] = ['type' => $type, 'settings' => $settings, 'show_on' => in_array($show, ['everywhere', 'front_page', 'not_front_page', 'singular', 'pages', 'lists'], true) ? $show : 'everywhere'];
        }
        $plan = $ctx->plan();
        $plan['widgets'][$area] = $widgets;
        $ctx->savePlan($plan);

        return ['area' => $area, 'widgets' => count($widgets), 'note' => 'Placed when the owner activates the template.'];
    }

    private static function setReading(array $in, ToolContext $ctx): array
    {
        $mode = (string) $in['mode'];
        $front = isset($in['front_page_id']) ? (int) $in['front_page_id'] : null;
        $blog = isset($in['blog_page_id']) ? (int) $in['blog_page_id'] : null;
        if ($mode === 'page' && ! $front) {
            throw new ToolException('front_page_id is required when mode is "page".');
        }
        foreach (array_filter([$front, $blog]) as $pid) {
            $mine = in_array($pid, array_map(fn ($p) => (int) $p['id'], $ctx->plan()['pages']), true);
            if (! $mine && (string) (Content::entry($pid)->status ?? '') !== 'publish') {
                throw new ToolException("Page {$pid} is neither a page of this build nor a published page.");
            }
        }
        $plan = $ctx->plan();
        $plan['reading'] = ['mode' => $mode, 'front_page_id' => $front, 'blog_page_id' => $blog];
        $ctx->savePlan($plan);

        return $plan['reading'] + ['note' => 'Applied when the owner activates the template.'];
    }

    private static function placeholder(array $in, ToolContext $ctx): array
    {
        $svg = Placeholder::svg(
            (int) $in['width'], (int) $in['height'], (string) ($in['label'] ?? ''),
            (string) ($in['background'] ?? '#1f2937'), (string) ($in['foreground'] ?? '#ffffff'),
            (string) ($in['style'] ?? 'photo'),
        );
        $name = 'boholwebai/b'.$ctx->buildId.'-'.substr(sha1($svg), 0, 10).'.svg';
        Storage::disk('public')->put($name, $svg);
        $plan = $ctx->plan();
        $plan['images'][] = $name;
        $ctx->savePlan($plan);

        return ['url' => Storage::disk('public')->url($name), 'width' => (int) $in['width'], 'height' => (int) $in['height']];
    }
}
