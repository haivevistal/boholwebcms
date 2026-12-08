<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Models;

use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Database\Eloquent\Model;

class Comment extends Model
{
    public const STATUSES = [
        'approved' => 'Approved',
        'pending' => 'Pending',
        'spam' => 'Spam',
        'trash' => 'Trash',
    ];

    protected $fillable = [
        'entry_id', 'user_id', 'parent_id', 'author_name', 'author_email', 'author_url', 'author_ip', 'user_agent', 'content', 'status',
    ];

    protected static function booted(): void
    {
        $recount = fn (Comment $c) => Entry::whereKey($c->entry_id)->update([
            'comment_count' => static::where('entry_id', $c->entry_id)->where('status', 'approved')->count(),
        ]);

        static::saved($recount);
        static::deleted($recount);
    }

    public function entry()
    {
        return $this->belongsTo(Entry::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function parent()
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    public function replies()
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    public function avatarUrl(int $size = 48): string
    {
        $hash = md5(strtolower(trim((string) ($this->user?->email ?? $this->author_email))));

        return Hook::process('user:avatar_url', "https://www.gravatar.com/avatar/{$hash}?s={$size}&d=mp", $this, $size);
    }

    public function toFrontArray(): array
    {
        return Hook::process('comment:data', [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'author' => $this->user?->name ?? $this->author_name ?? 'Anonymous',
            'author_url' => $this->author_url,
            'avatar' => $this->avatarUrl(),
            'content' => Hook::process('comment:content', nl2br(e($this->content)), $this),
            'status' => $this->status,
            'date' => $this->created_at?->toIso8601String(),
            'date_formatted' => Site::date($this->created_at, Setting::get('date_format', 'F j, Y').' '.Setting::get('time_format', 'g:i a')),
        ], $this);
    }
}
