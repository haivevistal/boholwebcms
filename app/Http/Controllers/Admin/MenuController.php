<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Content\NavMenus;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Design and Branding → Navigation.
 */
class MenuController extends Controller
{
    public function index(Request $request, NavMenus $menus)
    {
        $all = $menus->all();
        $selectedId = $request->has('new') ? null : (int) $request->query('menu', $all[0]['id'] ?? 0);
        $selected = $selectedId ? $menus->get($selectedId) : null;
        if ($selectedId && ! $selected && $all && ! $request->has('new')) {
            $selected = $all[0];
        }

        return Inertia::render('Appearance/Menus', [
            'menus' => array_map(fn ($m) => ['id' => $m['id'], 'name' => $m['name'], 'count' => $this->count($m['items'])], $all),
            'menu' => $selected ? [
                'id' => $selected['id'],
                'name' => $selected['name'],
                'items' => $menus->itemsForEditor($selected),
            ] : null,
            'locations' => (object) $menus->locations(),
            'assignments' => (object) $menus->assignments(),
            'sources' => $menus->sources(),
            'maxDepth' => NavMenus::MAX_DEPTH,
        ]);
    }

    public function store(Request $request, NavMenus $menus)
    {
        $data = $request->validate(['name' => 'required|string|max:100']);
        $menu = $menus->create($data['name']);

        // The first menu goes to the primary location automatically if it's free.
        $locations = $menus->locations();
        if (count($menus->all()) === 1 && isset($locations['primary']) && ! isset($menus->assignments()['primary'])) {
            $menus->assign('primary', $menu['id']);
        }

        return redirect()->route('admin.menus', ['menu' => $menu['id']])->with('success', "Menu “{$menu['name']}” created. Now add some items.");
    }

    public function update(Request $request, NavMenus $menus, int $id)
    {
        abort_unless($menus->get($id), 404);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'items' => 'array|max:'.NavMenus::MAX_ITEMS,
            'items.*' => 'array',
            'locations' => 'array',
            'locations.*' => 'string|max:100',
        ]);

        $menu = $menus->update($id, $data['name'], $data['items'] ?? [], flat: true);
        $menus->assignMenuTo($id, $data['locations'] ?? []);

        return back()->with('success', "Menu “{$menu['name']}” saved.");
    }

    /** "Manage locations": location => menu id (0 = none). */
    public function locations(Request $request, NavMenus $menus)
    {
        $data = $request->validate(['assignments' => 'array', 'assignments.*' => 'nullable|integer']);
        $valid = array_keys($menus->locations());
        foreach ((array) ($data['assignments'] ?? []) as $location => $menuId) {
            if (in_array($location, $valid, true)) {
                $menus->assign($location, $menuId && $menus->get((int) $menuId) ? (int) $menuId : null);
            }
        }

        return back()->with('success', 'Menu locations saved.');
    }

    public function destroy(NavMenus $menus, int $id)
    {
        $menu = $menus->get($id);
        abort_unless($menu, 404);
        $menus->delete($id);

        return redirect()->route('admin.menus')->with('success', "Menu “{$menu['name']}” deleted.");
    }

    protected function count(array $items): int
    {
        $n = 0;
        NavMenus::walk($items, function () use (&$n) {
            $n++;
        });

        return $n;
    }
}
