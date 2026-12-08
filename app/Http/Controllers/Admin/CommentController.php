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
use App\Models\Comment;
use App\Sdk\Hook;
use App\Sdk\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CommentController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status', 'all');

        $query = Comment::with(['entry:id,title,type,slug,status', 'user:id,name,email', 'parent:id,author_name'])->latest();
        if ($status === 'all') {
            $query->whereIn('status', ['approved', 'pending']);
        } else {
            $query->where('status', $status);
        }
        if ($s = trim((string) $request->query('s'))) {
            $query->whereSearch(['content', 'author_name', 'author_email'], $s);
        }
        if ($entryId = $request->query('entry_id')) {
            $query->where('entry_id', $entryId);
        }

        $perPage = app(\App\Cms\Admin\ViewOptions::class)->perPage('comments', 20);
        $comments = $query->paginate($perPage)->withQueryString()->through(fn (Comment $c) => [
            'id' => $c->id,
            'author_name' => $c->user?->name ?? $c->author_name,
            'author_email' => $c->user?->email ?? $c->author_email,
            'author_url' => $c->author_url,
            'author_ip' => $c->author_ip,
            'avatar' => $c->avatarUrl(48),
            'content' => $c->content,
            'status' => $c->status,
            'date' => Site::date($c->created_at, 'Y/m/d \a\t g:i a'),
            'in_reply_to' => $c->parent?->author_name,
            'entry' => $c->entry ? [
                'id' => $c->entry->id,
                'title' => $c->entry->title,
                'edit_url' => url('/admin/content/'.$c->entry->type.'/'.$c->entry->id.'/edit'),
                'view_url' => $c->entry->permalink,
            ] : null,
        ]);

        $counts = Comment::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');

        return Inertia::render('Comments/Index', [
            'comments' => $comments,
            'counts' => [
                'all' => ($counts['approved'] ?? 0) + ($counts['pending'] ?? 0),
                'pending' => $counts['pending'] ?? 0,
                'approved' => $counts['approved'] ?? 0,
                'spam' => $counts['spam'] ?? 0,
                'trash' => $counts['trash'] ?? 0,
            ],
            'filters' => ['status' => $status, 's' => $request->query('s'), 'entry_id' => $request->query('entry_id')],
        ]);
    }

    public function status(Request $request, Comment $comment)
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Comment::STATUSES))]]);
        $this->transition($comment, $data['status']);

        return back()->with('success', 'Comment '.strtolower(Comment::STATUSES[$data['status']]).'.');
    }

    public function update(Request $request, Comment $comment)
    {
        $data = $request->validate([
            'content' => 'required|string',
            'author_name' => 'nullable|string|max:191',
            'author_email' => 'nullable|email|max:191',
            'author_url' => 'nullable|url:http,https|max:191',
        ]);
        $comment->update($data);
        Hook::trigger('comment:updated', $comment);

        return back()->with('success', 'Comment updated.');
    }

    public function reply(Request $request, Comment $comment)
    {
        $data = $request->validate(['content' => 'required|string|max:65000']);
        $user = $request->user();

        $reply = Comment::create([
            'entry_id' => $comment->entry_id,
            'parent_id' => $comment->id,
            'user_id' => $user->id,
            'author_name' => $user->name,
            'author_email' => $user->email,
            'author_url' => $user->website,
            'author_ip' => $request->ip(),
            'content' => $data['content'],
            'status' => 'approved',
        ]);

        // Replying approves the parent.
        if ($comment->status === 'pending') {
            $this->transition($comment, 'approved');
        }

        Hook::trigger('comment:created', $reply, 'approved');

        return back()->with('success', 'Reply posted.');
    }

    public function destroy(Comment $comment)
    {
        Hook::trigger('comment:deleting', $comment);
        Comment::where('parent_id', $comment->id)->update(['parent_id' => $comment->parent_id]);
        $comment->delete();
        Hook::trigger('comment:deleted', $comment->id);

        return back()->with('success', 'Comment permanently deleted.');
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => 'required|in:approved,pending,spam,trash,delete',
            'ids' => 'required|array',
            'ids.*' => 'integer',
        ]);

        $comments = Comment::whereIn('id', $data['ids'])->get();
        foreach ($comments as $comment) {
            if ($data['action'] === 'delete') {
                Hook::trigger('comment:deleting', $comment);
                $comment->delete();
            } else {
                $this->transition($comment, $data['action']);
            }
        }

        return back()->with('success', $comments->count().' comment(s) updated.');
    }

    protected function transition(Comment $comment, string $status): void
    {
        $old = $comment->status;
        if ($old === $status) {
            return;
        }
        $comment->update(['status' => $status]);
        Hook::trigger('comment:status_changed', $status, $old, $comment);
        Hook::trigger("comment:status:{$status}", $comment);
    }
}
