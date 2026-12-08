<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Admin;

use App\Sdk\Account;
use App\Sdk\Hook;

/**
 *   Panel::dashboardCard('sales', ['title' => 'Sales this week', 'render' => fn () => '<p>$1,200</p>', 'column' => 'side']);
 *   Panel::dashboardCard('my_react', 'Chart', null, ['component' => 'my-extension/SalesChart', 'props' => [...]]);
 *   Panel::removeDashboardCard('quick_entry');
 */
class DashboardCards
{
    protected array $cards = [];

    protected array $removed = [];

    public function add(string $id, string $title, ?callable $render = null, array $options = []): void
    {
        $this->cards[$id] = array_merge([
            'id' => $id,
            'title' => $title,
            'render' => $render,
            'component' => null,     // built-in: core/overview, core/activity, core/quick-entry, core/welcome
            'props' => [],
            'column' => 'main',   // main | side
            'order' => 10,
            'permission' => 'site.read',
        ], $options);
    }

    public function remove(string $id): void
    {
        $this->removed[$id] = true;
    }

    public function resolve(): array
    {
        Hook::trigger('dashboard:setup', $this);

        $cards = array_filter(
            $this->cards,
            fn ($w, $id) => ! isset($this->removed[$id]) && Account::can($w['permission']),
            ARRAY_FILTER_USE_BOTH
        );

        try {
            $cards = Hook::process('dashboard:cards', $cards);
        } catch (\Throwable $e) {
            report($e); // an extension's change to the list failed: show the cards as they were
        }
        uasort($cards, fn ($a, $b) => $a['order'] <=> $b['order']);

        return array_values(array_map(function ($w) {
            // One broken card (an extension whose table is missing, say) must not take the whole dashboard down.
            try {
                $props = is_callable($w['props']) ? call_user_func($w['props']) : $w['props'];
                $html = $w['render'] ? (string) call_user_func($w['render']) : null;
            } catch (\Throwable $e) {
                report($e);
                \App\Cms\Extensions\Recovery::handle($e); // a code error: switched off when you may manage extensions
                $props = [];
                $html = '<p class="text-sm text-red-700">'.e(__('This card couldn’t load: :error', ['error' => \Illuminate\Support\Str::limit($e->getMessage(), 300)])).'</p>';
                $w['component'] = null;
            }

            return [
                'id' => $w['id'],
                'title' => __($w['title']),
                'column' => $w['column'] === 'side' ? 'side' : 'main',
                'component' => $w['component'],
                'props' => $props,
                'html' => $html,
            ];
        }, $cards));
    }
}
