<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * "Edit with FlexiBuild" in the front-end toolbar (Dashboard · + New · Edit Page · Site Designer …).
 *
 * The server works out which designs the current page uses and hands the links to the
 * browser two ways: window.FLX_TOOLBAR in <head> (first page load) and the `flexibuild_toolbar`
 * page prop (front:props — every Inertia navigation). assets/frontend.js puts them into the
 * core toolbar next to "Edit Page". Only people who can use FlexiBuild get any of this.
 */

namespace FlexiBuild;

final class Toolbar
{
    public static function register(): void
    {
        Guard::modify('front:props', [self::class, 'props'], 50);
        Guard::on('front:head', [self::class, 'printConfig'], 5);
        Guard::on('front:footer', [self::class, 'printConfig'], 5); // in case the Template doesn't print front:head
    }

    /** May this visitor see FlexiBuild toolbar links at all? */
    public static function enabled(): bool
    {
        return Compat::loggedIn() && Compat::can('html.unfiltered') && ! Frontend::isAdminRequest()
            && (bool) Compat::process('flexibuild:toolbar:show', true);
    }

    /** Links for the page in $ctx: [['label', 'url', 'main' => bool], …]. */
    public static function links(array $ctx): array
    {
        if (! self::enabled()) {
            return [];
        }
        $links = [];
        $entry = $ctx['entry'] ?? null;
        $singular = $entry && (($ctx['view'] ?? 'singular') === 'singular' || ! empty($ctx['is_front']));
        if ($singular && in_array($entry['type'], Storage::enabledTypes(), true) && Editor::canEdit('entry', (int) $entry['id'])) {
            $links[] = [
                'label' => Storage::isBuilderEntry((int) $entry['id']) ? 'Edit with FlexiBuild' : 'Use FlexiBuild',
                'url' => Editor::url('entry', (int) $entry['id']),
                'main' => true,
            ];
        }
        if (Pro::active() && (Compat::can('templates.customize') || Compat::can('settings.manage'))) {
            $plan = Frontend::plan($ctx) ?: [];
            $parts = ['layout' => $plan['layout'] ?? null];
            foreach (['header', 'footer'] as $p) {
                $parts[$p] = $plan ? ($plan[$p] ?? null) : (Frontend::swapAllowed($p, $ctx) ? Conditions::pick($p, $ctx) : null);
            }
            foreach (['layout' => 'Edit site layout', 'header' => 'Edit header', 'footer' => 'Edit footer'] as $k => $label) {
                if (! empty($parts[$k]['id'])) {
                    $links[] = ['label' => $label.': '.$parts[$k]['title'], 'url' => Editor::url('template', (int) $parts[$k]['id']), 'main' => false];
                }
            }
            foreach (Conditions::all('popup', $ctx) as $doc) {
                $links[] = ['label' => 'Edit popup: '.$doc['title'], 'url' => Editor::url('template', (int) $doc['id']), 'main' => false];
            }
        }

        return array_values((array) Compat::process('flexibuild:toolbar:links', $links, $ctx));
    }

    /** What the browser gets. */
    public static function data(?array $ctx = null): array
    {
        $path = function_exists('request') ? '/'.ltrim(request()->path(), '/') : '';

        return [
            'url' => $path === '//' ? '/' : $path,
            'links' => self::links($ctx ?? Context::current()),
            'base' => Compat::url('/flexibuild/edit/entry/'),
            'label' => 'Edit with FlexiBuild',
            'more' => 'FlexiBuild',
        ];
    }

    /** front:props — fresh links on every Inertia navigation. */
    public static function props($props)
    {
        if (! is_array($props) || ! self::enabled()) {
            return $props;
        }
        $props['flexibuild_toolbar'] = self::data();

        return $props;
    }

    /** front:head — links for the first page load. */
    private static bool $printed = false;

    public static function printConfig(): void
    {
        if (self::$printed || ! self::enabled()) {
            return;
        }
        self::$printed = true;
        echo '<script>window.FLX_TOOLBAR='.json_encode(self::data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES).';</script>';
    }
}
