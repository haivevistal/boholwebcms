<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Support\Permissions;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class RoleController extends Controller
{
    public function index(Permissions $permissions)
    {
        $counts = User::selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');

        return Inertia::render('Users/Roles', [
            'roles' => Role::orderBy('id')->get()->map(fn (Role $r) => [
                'id' => $r->id,
                'slug' => $r->slug,
                'name' => $r->name,
                'permissions' => $permissions->explicit(array_values(array_filter((array) ($r->capabilities ?? []), 'is_string')), $r->slug),
                'had_everything' => $r->slug !== 'administrator' && in_array('*', (array) ($r->capabilities ?? []), true),
                'is_core' => $r->isCore(),
                'users' => $counts[$r->slug] ?? 0,
            ]),
            'permissionGroups' => $permissions->all(),
        ]);
    }

    public function store(Request $request, Permissions $permissions)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'slug' => 'nullable|alpha_dash|max:100|unique:roles,slug',
            'copy_from' => 'nullable|exists:roles,slug',
        ]);

        $slug = $data['slug'] ?: Str::slug($data['name'], '_');
        abort_if(Role::where('slug', $slug)->exists(), 422, 'A role with that slug already exists.');

        $granted = $data['copy_from'] ? (Role::where('slug', $data['copy_from'])->value('capabilities') ?? ['site.read']) : ['site.read'];
        // Copying from Administrator copies its permissions one by one, never "*", so they can be unticked later.
        $granted = $permissions->explicit((array) $granted, $slug);
        $role = Role::create(['slug' => $slug, 'name' => $data['name'], 'capabilities' => $granted]);
        Hook::trigger('role:added', $role);

        return back()->with('success', 'Role created.');
    }

    public function update(Request $request, Role $role, Permissions $permissions)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'permissions' => 'array',
            'permissions.*' => 'string|max:100',
        ]);

        // Keep the administrator role all-powerful so nobody locks themselves out.
        // Other roles never keep "*": it would grant everything whatever is ticked.
        $granted = $role->slug === 'administrator' ? ['*'] : array_values(array_diff(array_unique($data['permissions'] ?? []), ['*']));

        $role->update(['name' => $data['name'], 'capabilities' => $granted]);
        $permissions->flush();
        Hook::trigger('role:updated', $role);

        return back()->with('success', 'Role updated.');
    }

    public function destroy(Role $role)
    {
        abort_if($role->isCore(), 422, 'Built-in roles cannot be deleted.');

        $fallback = (string) Setting::get('new_user_role', 'subscriber');
        User::where('role', $role->slug)->update(['role' => $fallback === $role->slug ? 'subscriber' : $fallback]);
        $role->delete();
        Hook::trigger('role:removed', $role->slug);

        return back()->with('success', 'Role deleted. Its users were moved to the default role.');
    }
}
