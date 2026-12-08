<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Api;

use App\Cms\Api\RestError;
use App\Cms\Api\RestServer;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Frontend\CommentController as FrontComments;
use App\Models\Comment;
use App\Models\Entry;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * /api/v1/comments — approved comments are public; moderators see and change everything.
 */
class CommentsController extends Controller
{
    public function index(Request $request)
    {
        $q = Comment::query()->with(['user', 'entry']);
        $moderator = Account::can('comments.moderate');
        $status = (string) $request->query('status', 'approved');
        if ($status !== 'approved' && ! $moderator) {
            return RestError::forbidden(__('Status is forbidden.'))->toResponse();
        }
        if ($status !== 'any') {
            $q->where('status', $status);
        }
        if (! $moderator) {
            // Only comments on content the visitor can see.
            $q->whereHas('entry', fn ($e) => $e->visible());
        }
        foreach (['entry' => 'entry_id', 'parent' => 'parent_id', 'author' => 'user_id'] as $param => $column) {
            if ($request->has($param)) {
                $q->whereIn($column, array_map('intval', explode(',', (string) $request->query($param))));
            }
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $q->whereSearch('content', $search);
        }
        $q->orderBy($request->query('sort') === 'id' ? 'id' : 'created_at', strtolower((string) $request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc');
        $page = $q->paginate(RestServer::perPage($request), ['*'], 'page', max(1, (int) $request->query('page', 1)));

        return RestServer::paginated($page, array_map(fn ($c) => $this->present($c, $moderator), $page->items()), $request);
    }

    public function show(Request $request, int $id)
    {
        $comment = Comment::with('entry')->find($id);
        $moderator = Account::can('comments.moderate');
        if (! $comment || (! $moderator && ($comment->status !== 'approved' || ! $comment->entry?->isPubliclyViewable()))) {
            return RestError::notFound('comment')->toResponse();
        }

        return response()->json(RestServer::fields($this->present($comment, $moderator), $request));
    }

    public function store(Request $request)
    {
        $user = Account::user();
        $input = $request->all();
        if (isset($input['content']) && is_array($input['content'])) {
            $input['content'] = $input['content']['source'] ?? '';
        }
        $requireNameEmail = (bool) Setting::get('comments_require_name_email', true);
        $v = Validator::make($input, [
            'entry_id' => 'required|integer',
            'parent_id' => 'sometimes|nullable|integer',
            'content' => 'required|string|max:65525',
            'author_name' => ($user || ! $requireNameEmail ? 'nullable' : 'required').'|string|max:191',
            'author_email' => ($user || ! $requireNameEmail ? 'nullable' : 'required').'|email|max:191',
            'author_url' => 'nullable|url:http,https|max:191',
        ]);
        if ($v->fails()) {
            return RestServer::error('invalid_params', $v->errors()->first(), 400, ['params' => $v->errors()->toArray()]);
        }
        $data = $v->validated();
        $entry = Entry::find($data['entry_id']);
        if (! $entry || ! $entry->isPubliclyViewable()) {
            return RestServer::error('invalid_entry', __('Invalid entry id.'), 404);
        }
        if ($entry->comment_status !== 'open' || ! Hook::process('comments:open', true, $entry)) {
            return RestServer::error('comments_closed', __('Comments are closed.'), 403);
        }
        if (Setting::get('comments_require_login') && ! $user) {
            return RestServer::error('login_required', __('Sign in to leave a comment.'), 401);
        }
        if (! empty($data['parent_id']) && ! Comment::where('entry_id', $entry->id)->whereKey($data['parent_id'])->exists()) {
            return RestServer::error('invalid_parent', __('Invalid parent comment.'), 400);
        }

        $comment = new Comment([
            'entry_id' => $entry->id,
            'parent_id' => $data['parent_id'] ?? null,
            'user_id' => $user?->id,
            'author_name' => $user?->name ?? $data['author_name'] ?? 'Anonymous',
            'author_email' => $user?->email ?? $data['author_email'] ?? null,
            'author_url' => $user?->website ?? $data['author_url'] ?? null,
            'author_ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 250),
            'content' => trim($data['content']),
        ]);
        $comment->status = app(FrontComments::class)->moderate($comment);
        if (Account::can('comments.moderate') && $request->filled('status') && array_key_exists($request->input('status'), Comment::STATUSES)) {
            $comment->status = $request->input('status');
        }
        $comment = Hook::process('comment:before_save', $comment, $request);
        $comment->save();
        Hook::trigger('comment:created', $comment, $comment->status);
        Hook::trigger('api:comment:saved', $comment, $request, true);

        return response()->json($this->present($comment, Account::can('comments.moderate')), 201);
    }

    public function update(Request $request, int $id)
    {
        $comment = Comment::find($id);
        if (! $comment) {
            return RestError::notFound('comment')->toResponse();
        }
        if (! Account::can('comments.moderate') && ! Account::can('comment.edit', $comment)) {
            return RestError::forbidden()->toResponse();
        }
        $input = $request->all();
        if (isset($input['content']) && is_array($input['content'])) {
            $input['content'] = $input['content']['source'] ?? '';
        }
        $v = Validator::make($input, ['content' => 'sometimes|string|max:65525', 'status' => 'sometimes|in:approved,pending,spam,trash', 'author_name' => 'sometimes|string|max:191', 'author_email' => 'sometimes|nullable|email|max:191', 'author_url' => 'sometimes|nullable|url:http,https|max:191']);
        if ($v->fails()) {
            return RestServer::error('invalid_params', $v->errors()->first(), 400, ['params' => $v->errors()->toArray()]);
        }
        $data = $v->validated();
        $old = $comment->status;
        if (isset($data['status'])) {
            if (! Account::can('comments.moderate')) {
                return RestError::forbidden()->toResponse();
            }
            $comment->status = $data['status'];
        }
        foreach (['content', 'author_name', 'author_email', 'author_url'] as $field) {
            if (array_key_exists($field, $data)) {
                $comment->{$field} = $data[$field];
            }
        }
        $comment->save();
        if ($old !== $comment->status) {
            Hook::trigger('comment:status_changed', $comment->status, $old, $comment);
        }
        Hook::trigger('comment:updated', $comment);
        Hook::trigger('api:comment:saved', $comment, $request, false);

        return response()->json($this->present($comment, true));
    }

    public function destroy(Request $request, int $id)
    {
        $comment = Comment::find($id);
        if (! $comment) {
            return RestError::notFound('comment')->toResponse();
        }
        if (! Account::can('comments.moderate')) {
            return RestError::forbidden()->toResponse();
        }
        if (filter_var($request->query('force', $request->input('force', false)), FILTER_VALIDATE_BOOLEAN)) {
            $previous = $this->present($comment, true);
            Comment::where('parent_id', $comment->id)->update(['parent_id' => $comment->parent_id]);
            $comment->delete();

            return response()->json(['deleted' => true, 'previous' => $previous]);
        }
        $comment->update(['status' => 'trash']);

        return response()->json($this->present($comment, true));
    }

    protected function present(Comment $c, bool $private): array
    {
        $data = [
            'id' => $c->id,
            'entry_id' => $c->entry_id,
            'parent_id' => $c->parent_id,
            'user_id' => $c->user_id,
            'author' => [
                'name' => $c->user?->name ?? $c->author_name,
                'url' => (string) $c->author_url,
                'avatar' => $c->avatarUrl(96),
            ],
            'content' => ['html' => (string) Hook::process('comment:content', nl2br(e($c->content)), $c)],
            'status' => $c->status,
            'created_at' => $c->created_at?->toIso8601String(),
            'url' => $c->entry ? $c->entry->permalink.'#comment-'.$c->id : null,
        ];
        if ($private) {
            $data['author']['email'] = (string) $c->author_email;
            $data['author']['ip'] = (string) $c->author_ip;
            $data['content']['source'] = (string) $c->content;
        }

        return (array) Hook::process('api:comment:response', $data, $c);
    }
}
