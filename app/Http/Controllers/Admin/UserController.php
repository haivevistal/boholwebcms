<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\Role;
use App\Models\User;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\I18n;
use App\Sdk\Safe;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $role = $request->query('role');
        $query = User::query()->withCount('entries');
        if ($role) {
            $query->where('role', $role);
        }
        if ($s = trim((string) $request->query('s'))) {
            $query->whereSearch(['username', 'name', 'email'], $s);
        }

        $sortable = ['username', 'name', 'email', 'created_at'];
        $orderby = in_array($request->query('orderby'), $sortable, true) ? $request->query('orderby') : 'username';
        $query->orderBy($orderby, $request->query('order') === 'desc' ? 'desc' : 'asc');

        $roles = Role::orderBy('id')->get(['slug', 'name']);
        $roleNames = $roles->pluck('name', 'slug');

        $perPage = app(\App\Cms\Admin\ViewOptions::class)->perPage('users', 20);
        $users = $query->paginate($perPage)->withQueryString()->through(fn (User $u) => [
            'id' => $u->id,
            'username' => $u->username,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->role,
            'role_name' => $roleNames[$u->role] ?? $u->role,
            'entries_count' => $u->entries_count,
            'avatar' => $u->avatarUrl(48),
            'registered' => Site::date($u->created_at),
            'is_self' => $u->id === Account::id(),
            'custom' => Hook::process('admin:users:cell', [], $u),
        ]);

        $counts = User::select('role', DB::raw('count(*) as total'))->groupBy('role')->pluck('total', 'role');

        return Inertia::render('Users/Index', [
            'users' => $users,
            'roles' => $roles,
            'counts' => $counts,
            'total' => User::count(),
            'filters' => $request->only(['role', 's', 'orderby', 'order']),
            'extraColumns' => Hook::process('admin:users:columns', []),
        ]);
    }

    public function create()
    {
        return Inertia::render('Users/Edit', [
            'user' => null,
            'roles' => $this->assignableRoles(),
            'defaultRole' => Setting::get('new_user_role', 'subscriber'),
            'extraFields' => $this->extraFields(null),
            'mode' => 'create',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|alpha_dash|max:60|unique:users,username',
            'email' => 'required|email|max:190|unique:users,email',
            'first_name' => 'nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'website' => 'nullable|url:http,https|max:190',
            'password' => ['required', Password::min(8)],
            'role' => ['required', Rule::in($this->assignableRoles()->pluck('slug'))],
            'meta' => 'nullable|array',
        ]);

        $user = User::create([
            ...collect($data)->except('meta')->all(),
            'name' => trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')) ?: $data['username'],
        ]);

        $this->saveMeta($user, $data['meta'] ?? []);
        Hook::trigger('user:created', $user);

        return redirect()->route('admin.users.index')->with('success', 'New user created.');
    }

    public function edit(User $user)
    {
        $this->authorizePermission('user.edit', $user);

        return Inertia::render('Users/Edit', [
            'user' => $this->present($user),
            'roles' => $this->assignableRoles(),
            'extraFields' => $this->extraFields($user),
            'mode' => 'edit',
            'canChangeRole' => Account::can('users.promote') && $user->id !== Account::id(),
            'apiKeys' => $this->apiKeys($user),
            'twoFactor' => TwoFactorController::state($user, $user->id === Account::id(), request()),
            'sessions' => app(\App\Cms\Security\UserSessions::class)->list($user, request()),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->authorizePermission('user.edit', $user);
        $this->persist($request, $user, Account::can('users.promote') && $user->id !== Account::id());

        return back()->with('success', 'User updated.');
    }

    public function profile()
    {
        $user = Account::user();

        return Inertia::render('Users/Edit', [
            'user' => $this->present($user),
            'roles' => $this->assignableRoles(),
            'extraFields' => $this->extraFields($user),
            'mode' => 'profile',
            'canChangeRole' => false,
            'apiKeys' => $this->apiKeys($user),
            'twoFactor' => TwoFactorController::state($user, true, request()),
            'sessions' => app(\App\Cms\Security\UserSessions::class)->list($user, request()),
        ]);
    }

    /**
     * Log out sessions (2.18.0): one ("session" given) or every other one. Your own sessions
     * from your profile; someone else's with permission to edit that user.
     */
    public function logoutSessions(Request $request, User $user)
    {
        if ($user->id !== Account::id()) {
            $this->authorizePermission('user.edit', $user);
        }
        $request->validate(['session' => 'nullable|integer']);
        $sessions = app(\App\Cms\Security\UserSessions::class);
        $count = $sessions->revoke($user, $request->input('session') ? (int) $request->input('session') : null, $user->id === Account::id() ? $request : null);

        return back()->with('success', $request->input('session')
            ? 'That session was logged out.'
            : ($user->id === Account::id() ? "Logged out everywhere else ({$count} session(s))." : "{$user->name} was logged out everywhere ({$count} session(s))."));
    }

    public function updateProfile(Request $request)
    {
        $this->persist($request, Account::user(), false);

        return back()->with('success', 'Profile updated.');
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === Account::id(), 422, 'You cannot delete your own account here.');
        $this->authorizePermission('user.delete', $user);
        $this->deleteUser($user, $request->input('reassign'));

        return redirect()->route('admin.users.index')->with('success', 'User deleted.');
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => 'required|string',
            'ids' => 'required|array',
            'ids.*' => 'integer',
            'role' => 'nullable|string',
            'reassign' => 'nullable|integer',
        ]);
        $users = User::whereIn('id', $data['ids'])->where('id', '!=', Account::id())->get()
            // Accounts that can do more than you are left alone (2.21.1).
            ->filter(fn ($u) => Account::can($data['action'] === 'delete' ? 'user.delete' : 'user.edit', $u))->values();

        if ($data['action'] === 'delete') {
            $this->authorizePermission('users.delete');
            $users->each(fn ($u) => $this->deleteUser($u, $data['reassign'] ?? null));
        } elseif ($data['action'] === 'role') {
            $this->authorizePermission('users.promote');
            abort_unless($this->assignableRoles()->pluck('slug')->contains($data['role']), 422);
            $users->each(function ($u) use ($data) {
                $old = $u->role;
                $u->update(['role' => $data['role']]);
                Hook::trigger('user:role_changed', $u, $data['role'], $old);
            });
        }

        return back()->with('success', $users->count().' user(s) updated.');
    }

    /* ------------------------------------------------------------------ */

    protected function persist(Request $request, User $user, bool $canChangeRole): void
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'first_name' => 'nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'name' => 'required|string|max:190',
            'website' => 'nullable|url:http,https|max:190',
            'bio' => 'nullable|string|max:5000',
            'password' => ['nullable', 'confirmed', Password::min(8)],
            'role' => ['nullable', Rule::in($this->assignableRoles()->pluck('slug'))],
            'meta' => 'nullable|array',
        ]);

        // Changing your own email or password needs your current password, so a session left open (or stolen) can't
        // take the account over — and an email address can't be claimed to inherit someone's purchases.
        $emailChanged = strcasecmp((string) $data['email'], (string) $user->email) !== 0;
        if ($user->id === Account::id() && ($emailChanged || ! empty($data['password']))) {
            if (! \Illuminate\Support\Facades\Hash::check((string) $request->input('current_password', ''), (string) $user->password)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['current_password' => __('Enter your current password to change your email address or password.')]);
            }
        }

        $old = $user->role;
        $user->fill(collect($data)->only(['email', 'first_name', 'last_name', 'name', 'website', 'bio'])->all());
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        if ($canChangeRole && ! empty($data['role'])) {
            $user->role = $data['role'];
        }
        $user->save();

        $this->saveMeta($user, $data['meta'] ?? []);

        if ($old !== $user->role) {
            Hook::trigger('user:role_changed', $user, $user->role, $old);
        }
        Hook::trigger('user:updated', $user);
    }

    protected function deleteUser(User $user, mixed $reassign): void
    {
        Hook::trigger('user:deleting', $user, $reassign);

        if ($reassign && User::whereKey($reassign)->exists()) {
            Entry::where('author_id', $user->id)->update(['author_id' => $reassign]);
        } else {
            Entry::where('author_id', $user->id)->update(['status' => 'trash']);
        }
        $user->delete();

        Hook::trigger('user:deleted', $user->id);
    }

    /**
     * Extra profile fields added by extensions:
     *   Hook::modify('admin:profile_fields', fn ($f) => [...$f, ['name' => 'twitter', 'label' => 'Twitter']]);
     */
    protected function extraFields(?User $user): array
    {
        $fields = Hook::process('admin:profile_fields', [], $user);

        return array_map(function ($f) use ($user) {
            $f = array_merge(['type' => 'text', 'description' => null, 'choices' => []], $f);
            $f['value'] = $user ? $user->getMeta($f['name']) : null;

            return I18n::strings($f, ['label', 'description', 'placeholder']);
        }, $fields);
    }

    protected function saveMeta(User $user, array $meta): void
    {
        $allowed = array_column(Hook::process('admin:profile_fields', [], $user), 'name');
        foreach ($meta as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $user->setMeta($key, is_string($value) ? Safe::multiline($value) : $value);
            }
        }
    }

    /* ------------------------------------------------------------ API keys */

    protected function apiKeys(User $user): ?array
    {
        if (! config('cms.api.enabled', true) || ! \Illuminate\Support\Facades\Schema::hasTable('api_keys') || ! \App\Cms\Api\ApiKeys::allowedFor($user)) {
            return null;
        }

        return \App\Models\ApiKey::where('user_id', $user->id)->latest()->get()->map->toPublicArray()->all();
    }

    /** Create an API key; the plain key is returned once (JSON). */
    public function storeApiKey(Request $request, \App\Cms\Api\ApiKeys $keys, User $user)
    {
        abort_unless($user->id === Account::id() || Account::can('user.edit', $user), 403);
        abort_unless(\App\Cms\Api\ApiKeys::allowedFor($user), 403, __('This account’s role can’t have API keys.'));
        $data = $request->validate(['name' => 'required|string|max:100', 'access' => 'nullable|in:full,read']);
        [$record, $plain] = $keys->create($user, $data['name'], $data['access'] ?? 'full');

        return response()->json(['item' => $record->toPublicArray(), 'password' => $plain, 'username' => $user->username]);
    }

    public function destroyApiKey(\App\Cms\Api\ApiKeys $keys, User $user, int $key)
    {
        abort_unless($user->id === Account::id() || Account::can('users.edit'), 403);
        $record = \App\Models\ApiKey::where('user_id', $user->id)->findOrFail($key);
        $keys->revoke($record);

        return back()->with('success', __('API key revoked.'));
    }

    protected function present(User $user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'name' => $user->name,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'website' => $user->website,
            'bio' => $user->bio,
            'role' => $user->role,
            'avatar' => $user->avatarUrl(96),
            'registered' => Site::date($user->created_at),
            'email_unconfirmed' => \App\Cms\Security\EmailConfirmation::pending($user),
        ];
    }

    /** "Confirm now" / "Send the link again" for an account that hasn't opened its confirmation link (2.21.0). */
    public function confirmEmail(Request $request, User $user)
    {
        $this->authorizePermission('user.edit', $user);
        if ($request->input('action') === 'resend') {
            $sent = \App\Cms\Security\EmailConfirmation::send($user);

            return back()->with($sent ? 'success' : 'error', $sent ? __('Confirmation link sent again to :email.', ['email' => $user->email]) : __('The email couldn’t be sent. Check the site’s email settings.'));
        }
        \App\Cms\Security\EmailConfirmation::confirm($user);

        return back()->with('success', __('Email confirmed: :user can log in now.', ['user' => $user->username]));
    }

    protected function assignableRoles()
    {
        $roles = Role::orderBy('id')->get(['slug', 'name']);

        // Only administrators may hand out the administrator role.
        if (! Account::can('roles.manage')) {
            $roles = $roles->reject(fn ($r) => $r->slug === 'administrator')->values();
        }
        // Nor any role that can do more than you can (2.21.1).
        $me = Account::user();
        if ($me) {
            $perms = app(\App\Cms\Support\Permissions::class);
            $roles = $roles->reject(fn ($r) => $perms->roleOutranks((string) $r->slug, $me))->values();
        }

        return Hook::process('access:assignable_roles', $roles);
    }
}
