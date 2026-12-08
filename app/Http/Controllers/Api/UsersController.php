<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Api;

use App\Cms\Api\ApiKeys;
use App\Cms\Api\RestError;
use App\Cms\Api\RestServer;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Entry;
use App\Models\Role;
use App\Models\User;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\I18n;
use App\Sdk\Safe;
use App\Sdk\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * /api/v1/users — authors of published content are public (name, avatar,
 * link); everything else needs list_users / edit_users.
 */
class UsersController extends Controller
{
    public function index(Request $request)
    {
        $q = User::query();
        $admin = Account::can('users.list');
        if (! $admin) {
            // Visitors only see people who published something.
            $q->whereIn('id', Entry::where('status', 'publish')->select('author_id'));
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $q->whereSearch($admin ? ['name', 'username', 'email'] : ['name', 'username'], $search);
        }
        if ($admin && $request->filled('role')) {
            $q->whereIn('role', explode(',', (string) $request->query('role')));
        }
        if ($request->filled('ids')) {
            $q->whereIn('id', array_map('intval', explode(',', (string) $request->query('ids'))));
        }
        $q->orderBy(in_array($request->query('sort'), ['id', 'username', 'created_at'], true) ? $request->query('sort') : 'name', strtolower((string) $request->query('direction', 'asc')) === 'desc' ? 'desc' : 'asc');
        $page = $q->paginate(RestServer::perPage($request), ['*'], 'page', max(1, (int) $request->query('page', 1)));

        return RestServer::paginated($page, array_map(fn ($u) => $this->present($u, $request), $page->items()), $request);
    }

    public function me(Request $request)
    {
        $user = Account::user();
        if (! $user) {
            return (new RestError('unauthenticated', __('You aren’t signed in.'), 401))->toResponse();
        }
        $request->query->set('view', 'edit');

        return response()->json(RestServer::fields($this->present($user, $request), $request));
    }

    public function show(Request $request, int $id)
    {
        $user = User::find($id);
        if (! $user) {
            return RestError::notFound('user')->toResponse();
        }
        $public = Entry::where('status', 'publish')->where('author_id', $user->id)->exists();
        if (! $public && ! Account::can('users.list') && $user->id !== Account::id()) {
            return RestError::notFound('user')->toResponse();
        }

        return response()->json(RestServer::fields($this->present($user, $request), $request));
    }

    public function store(Request $request)
    {
        if (! Account::can('users.create')) {
            return RestError::forbidden(__('You don’t have permission to add users.'))->toResponse();
        }
        $v = Validator::make($request->all(), [
            'username' => 'required|string|max:60|alpha_dash|unique:users,username',
            'email' => 'required|email|max:191|unique:users,email',
            'password' => 'required|string|min:8|max:200',
            'name' => 'sometimes|string|max:191',
            'first_name' => 'sometimes|nullable|string|max:191',
            'last_name' => 'sometimes|nullable|string|max:191',
            'website' => 'sometimes|nullable|url|max:191',
            'bio' => 'sometimes|nullable|string',
            'role' => 'sometimes|string|max:100',
            'locale' => 'sometimes|nullable|string|max:20',
        ]);
        if ($v->fails()) {
            return RestServer::error('invalid_params', $v->errors()->first(), 400, ['params' => $v->errors()->toArray()]);
        }
        $data = $v->validated();
        $role = $this->allowedRole($data['role'] ?? Setting::get('new_user_role', 'subscriber'));
        if ($role === null) {
            return RestError::forbidden(__('You don’t have permission to assign that role.'))->toResponse();
        }
        $user = User::create([
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => $data['password'],
            'name' => $data['name'] ?? $data['username'],
            'first_name' => $data['first_name'] ?? null,
            'last_name' => $data['last_name'] ?? null,
            'website' => $data['website'] ?? null,
            'bio' => isset($data['bio']) ? Safe::multiline($data['bio']) : null,
            'role' => $role,
        ]);
        if (! empty($data['locale'])) {
            $user->setMeta('locale', $data['locale']);
        }
        Hook::trigger('user:created', $user);
        $request->query->set('view', 'edit');

        return response()->json($this->present($user, $request), 201);
    }

    public function update(Request $request, int|string $id)
    {
        $user = $id === 'me' ? Account::user() : User::find((int) $id);
        if (! $user) {
            return RestError::notFound('user')->toResponse();
        }
        $self = $user->id === Account::id();
        if (! $self && ! Account::can('user.edit', $user)) {
            return RestError::forbidden(__('You don’t have permission to edit this user.'))->toResponse();
        }
        $v = Validator::make($request->all(), [
            'email' => ['sometimes', 'email', 'max:191', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => 'sometimes|string|min:8|max:200',
            'name' => 'sometimes|string|max:191',
            'first_name' => 'sometimes|nullable|string|max:191',
            'last_name' => 'sometimes|nullable|string|max:191',
            'website' => 'sometimes|nullable|url|max:191',
            'bio' => 'sometimes|nullable|string',
            'role' => 'sometimes|string|max:100',
            'locale' => 'sometimes|nullable|string|max:20',
        ]);
        if ($v->fails()) {
            return RestServer::error('invalid_params', $v->errors()->first(), 400, ['params' => $v->errors()->toArray()]);
        }
        $data = $v->validated();
        // An API key can't change sign-in details: a leaked key must not be enough to take over an account.
        if (app()->bound('cms.api_key') && (array_key_exists('password', $data) || (array_key_exists('email', $data) && $data['email'] !== $user->email))) {
            return RestError::forbidden(__('Change the email address and password while signed in, not with an API key.'))->toResponse();
        }
        if (isset($data['role'])) {
            if (! Account::can('users.promote') || $self) {
                return RestError::forbidden(__('Sorry, you are not allowed to change roles.'))->toResponse();
            }
            $role = $this->allowedRole($data['role']);
            if ($role === null) {
                return RestError::forbidden(__('You don’t have permission to assign that role.'))->toResponse();
            }
            $user->role = $role;
            Hook::trigger('user:role_changed', $user, $role);
        }
        foreach (['email' => 'email', 'name' => 'name', 'first_name' => 'first_name', 'last_name' => 'last_name', 'website' => 'website'] as $in => $column) {
            if (array_key_exists($in, $data)) {
                $user->{$column} = $data[$in];
            }
        }
        if (array_key_exists('bio', $data)) {
            $user->bio = Safe::multiline((string) $data['bio']);
        }
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();
        if (array_key_exists('locale', $data)) {
            $user->setMeta('locale', (string) $data['locale']);
        }
        Hook::trigger('user:updated', $user);
        $request->query->set('view', 'edit');

        return response()->json($this->present($user, $request));
    }

    public function destroy(Request $request, int $id)
    {
        $user = User::find($id);
        if (! $user) {
            return RestError::notFound('user')->toResponse();
        }
        if (! Account::can('user.delete', $user) || $user->id === Account::id()) {
            return RestError::forbidden(__('You don’t have permission to delete this user.'))->toResponse();
        }
        if (! filter_var($request->query('force', $request->input('force', false)), FILTER_VALIDATE_BOOLEAN)) {
            return RestServer::error('trash_not_supported', __('Users can’t be trashed. Add force=true and reassign=<user id>.'), 501);
        }
        $reassign = $request->query('reassign', $request->input('reassign'));
        $previous = $this->present($user, $request);
        Hook::trigger('user:deleting', $user, $reassign);
        if ($reassign && User::whereKey((int) $reassign)->exists()) {
            Entry::where('author_id', $user->id)->update(['author_id' => (int) $reassign]);
        } else {
            Entry::where('author_id', $user->id)->update(['status' => 'trash']);
        }
        $user->delete();

        return response()->json(['deleted' => true, 'previous' => $previous]);
    }

    /* ----------------------------------------------------------- API keys */

    public function apiKeys(int|string $id)
    {
        $user = $this->keyOwner($id);
        if ($user instanceof RestError) {
            return $user->toResponse();
        }

        return response()->json(ApiKey::where('user_id', $user->id)->latest()->get()->map->toPublicArray()->values());
    }

    public function createApiKey(Request $request, ApiKeys $keys, int|string $id)
    {
        $user = $this->keyOwner($id);
        if ($user instanceof RestError) {
            return $user->toResponse();
        }
        if (app()->bound('cms.api_key')) {
            // A key can't mint more keys; log in to create one.
            return RestError::forbidden(__('Create API keys from the admin or while logged in.'))->toResponse();
        }
        if (! ApiKeys::allowedFor($user)) {
            return RestError::forbidden(__('This account’s role can’t have API keys.'))->toResponse();
        }
        $data = $request->validate(['name' => 'required|string|max:100', 'access' => 'sometimes|in:full,read']);
        [$record, $plain] = $keys->create($user, $data['name'], $data['access'] ?? 'full');

        return response()->json($record->toPublicArray() + ['password' => $plain], 201);
    }

    public function revokeApiKey(ApiKeys $keys, int|string $id, int $key)
    {
        $user = $this->keyOwner($id);
        if ($user instanceof RestError) {
            return $user->toResponse();
        }
        $record = ApiKey::where('user_id', $user->id)->find($key);
        if (! $record) {
            return RestError::notFound('api_key')->toResponse();
        }
        $keys->revoke($record);

        return response()->json(['deleted' => true, 'previous' => $record->toPublicArray()]);
    }

    protected function keyOwner(int|string $id): User|RestError
    {
        $user = $id === 'me' ? Account::user() : User::find((int) $id);
        if (! $user) {
            return Account::loggedIn() ? RestError::notFound('user') : RestError::forbidden();
        }
        if ($user->id !== Account::id() && ! Account::can('user.edit', $user)) {
            return RestError::forbidden();
        }

        return $user;
    }

    /* ------------------------------------------------------------ helpers */

    protected function allowedRole(string $role): ?string
    {
        $role = Role::where('slug', $role)->value('slug') ?? Role::where('name', $role)->value('slug');
        if (! $role) {
            return null;
        }
        // Only administrators can create administrators, and nobody can hand out a role that can do more than they can.
        if ($role === 'administrator' && ! Account::can('roles.manage')) {
            return null;
        }
        $me = Account::user();
        if ($me && app(\App\Cms\Support\Permissions::class)->roleOutranks($role, $me)) {
            return null;
        }

        return $role;
    }

    protected function present(User $u, Request $request): array
    {
        $edit = $request->query('view') === 'edit' && ($u->id === Account::id() || Account::can('users.edit'));
        $data = [
            'id' => $u->id,
            'name' => $u->name,
            'username' => $u->username,
            'website' => (string) $u->website,
            'bio' => (string) $u->bio,
            'url' => app(\App\Cms\Support\Permalinks::class)->author($u),
            'avatar' => ['small' => $u->avatarUrl(24), 'medium' => $u->avatarUrl(48), 'large' => $u->avatarUrl(96)],
        ];
        if ($edit || Account::can('users.list')) {
            $data += [
                'email' => $u->email,
                'first_name' => (string) $u->first_name,
                'last_name' => (string) $u->last_name,
                'role' => $u->role,
                'created_at' => $u->created_at?->toIso8601String(),
                'locale' => (string) ($u->getMeta('locale') ?: I18n::locale()),
            ];
        }

        return (array) Hook::process('api:user:response', $data, $u, $request);
    }
}
