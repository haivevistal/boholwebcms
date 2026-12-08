<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Entry;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Front-end comment submission .
 */
class CommentController extends Controller
{
    public function store(Request $request)
    {
        $user = Account::user();
        $requireNameEmail = (bool) Setting::get('comments_require_name_email', true);

        $data = $request->validate([
            'entry_id' => 'required|integer|exists:entries,id',
            'parent_id' => 'nullable|integer|exists:comments,id',
            'content' => 'required|string|max:65525',
            'author_name' => ($user || ! $requireNameEmail ? 'nullable' : 'required').'|string|max:191',
            'author_email' => ($user || ! $requireNameEmail ? 'nullable' : 'required').'|email|max:191',
            'author_url' => 'nullable|url:http,https|max:191',
            'website' => 'nullable|max:0', // honeypot
        ]);

        $entry = Entry::findOrFail($data['entry_id']);

        if (! $entry->isPubliclyViewable() || $entry->comment_status !== 'open' || ! Hook::process('comments:open', true, $entry)) {
            throw ValidationException::withMessages(['content' => 'Comments are closed.']);
        }
        if (Setting::get('comments_require_login') && ! $user) {
            throw ValidationException::withMessages(['content' => 'Sign in to leave a comment.']);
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

        $comment->status = $this->moderate($comment);
        $comment = Hook::process('comment:before_save', $comment, $request);
        $comment->save();

        if ($comment->status === 'pending') {
            $request->session()->push('my_pending_comments', $comment->id);
        }

        Hook::trigger('comment:created', $comment, $comment->status);

        $message = $comment->status === 'approved' ? 'Thanks for your comment!' : 'Thanks! Your comment will appear once it’s approved.';

        return redirect()->to($entry->permalink.'#comment-'.$comment->id)->with('success', $message);
    }

    /**
     * Decide approved/pending/spam/trash using Discussion settings (check_comment()).
     */
    public function moderate(Comment $comment): string
    {
        if (Account::can('comments.moderate')) {
            return 'approved';
        }

        $text = implode("\n", [$comment->author_name, $comment->author_email, $comment->author_url, $comment->content, $comment->author_ip, $comment->user_agent]);

        foreach (preg_split('/\R/', (string) Setting::get('comments_block_words', '')) as $word) {
            $word = trim($word);
            if ($word !== '' && stripos($text, $word) !== false) {
                return 'trash';
            }
        }

        $status = 'approved';

        if (Setting::get('comments_hold_all')) {
            $status = 'pending';
        }

        $maxLinks = (int) Setting::get('comments_max_links', 2);
        if ($maxLinks && preg_match_all('/<a |https?:\/\//i', $comment->content) >= $maxLinks) {
            $status = 'pending';
        }

        foreach (preg_split('/\R/', (string) Setting::get('comments_hold_words', '')) as $word) {
            $word = trim($word);
            if ($word !== '' && stripos($text, $word) !== false) {
                $status = 'pending';
            }
        }

        if ($status === 'approved' && Setting::get('comments_trust_returning', true) && ! $comment->user_id) {
            $known = Comment::where('author_email', $comment->author_email)->where('status', 'approved')->exists();
            if (! $known) {
                $status = 'pending';
            }
        }

        return (string) Hook::process('comment:approval', $status, $comment);
    }
}
