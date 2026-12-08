<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Content;

use App\Models\Entry;
use App\Models\User;
use App\Sdk\Account;
use App\Sdk\Hook;
use Illuminate\Support\Facades\DB;

/**
 * Editing locks and autosaves (2.18.0).
 *
 * Lock: the meta key _edit_lock holds "time:user_id". The editor renews it every 30 seconds;
 * it counts as held for 150 seconds (modifier editor:lock_window). Taking over writes your id.
 *
 * Autosave: one row per entry and user in entry_autosaves with the title, content and excerpt.
 * It is shown when it's newer than the entry and different from it, and removed when you save.
 *
 * Hooks: events editor:lock_taken_over ($entry, $previousUserId), editor:autosaved ($entry, $userId);
 * modifiers editor:lock_window (seconds), editor:autosave_data ($data, $entry).
 */
class EditorState
{
    public const META = '_edit_lock';

    public function window(): int
    {
        return max(30, (int) Hook::process('editor:lock_window', 150));
    }

    /** ['user_id' => int, 'time' => int] when someone holds a current lock, else null. */
    public function lock(Entry $entry): ?array
    {
        $raw = (string) $entry->getMeta(self::META, '');
        if (! preg_match('/^(\d+):(\d+)$/', $raw, $m)) {
            return null;
        }
        $time = (int) $m[1];
        if ($time < time() - $this->window()) {
            return null;
        }

        return ['user_id' => (int) $m[2], 'time' => $time];
    }

    /** The user holding the lock, when it isn't the current user. */
    public function lockedByOther(Entry $entry): ?User
    {
        $lock = $this->lock($entry);
        if (! $lock || $lock['user_id'] === (int) Account::id()) {
            return null;
        }

        return User::find($lock['user_id']);
    }

    public function setLock(Entry $entry, ?int $userId = null): void
    {
        $userId ??= (int) Account::id();
        $previous = $this->lock($entry);
        $entry->setMeta(self::META, time().':'.$userId);
        if ($previous && $previous['user_id'] !== $userId) {
            Hook::trigger('editor:lock_taken_over', $entry, $previous['user_id']);
        }
    }

    public function release(Entry $entry): void
    {
        $lock = $this->lock($entry);
        if ($lock && $lock['user_id'] === (int) Account::id()) {
            $entry->deleteMeta(self::META);
        }
    }

    public function presentUser(?User $user): ?array
    {
        return $user ? ['id' => $user->id, 'name' => $user->name, 'avatar' => method_exists($user, 'avatarUrl') ? $user->avatarUrl(64) : null] : null;
    }

    /* Autosaves ---------------------------------------------------------- */

    public function autosave(Entry $entry, array $data, ?int $userId = null): void
    {
        $userId ??= (int) Account::id();
        $data = Hook::process('editor:autosave_data', [
            'title' => (string) ($data['title'] ?? ''),
            'content' => (string) ($data['content'] ?? ''),
            'excerpt' => (string) ($data['excerpt'] ?? ''),
        ], $entry);

        // Same as the saved entry: nothing to keep.
        if ($data['title'] === (string) $entry->title && $data['content'] === (string) $entry->content && $data['excerpt'] === (string) $entry->excerpt) {
            $this->forget($entry, $userId);

            return;
        }

        $now = now();
        $exists = DB::table('entry_autosaves')->where('entry_id', $entry->id)->where('user_id', $userId)->exists();
        if ($exists) {
            DB::table('entry_autosaves')->where('entry_id', $entry->id)->where('user_id', $userId)->update($data + ['updated_at' => $now]);
        } else {
            DB::table('entry_autosaves')->insert($data + ['entry_id' => $entry->id, 'user_id' => $userId, 'created_at' => $now, 'updated_at' => $now]);
        }
        Hook::trigger('editor:autosaved', $entry, $userId);
    }

    /** The current user's autosave when it is newer than the entry and differs from it. */
    public function pending(Entry $entry, ?int $userId = null): ?array
    {
        $userId ??= (int) Account::id();
        $row = DB::table('entry_autosaves')->where('entry_id', $entry->id)->where('user_id', $userId)->first();
        if (! $row) {
            return null;
        }
        $updated = \Illuminate\Support\Carbon::parse($row->updated_at);
        $same = (string) $row->title === (string) $entry->title && (string) $row->content === (string) $entry->content && (string) $row->excerpt === (string) $entry->excerpt;
        if ($same || ($entry->updated_at && $updated->lte($entry->updated_at))) {
            return null;
        }

        return [
            'title' => (string) $row->title,
            'content' => (string) $row->content,
            'excerpt' => (string) $row->excerpt,
            'saved_at' => $updated->toIso8601String(),
            'saved_human' => \App\Sdk\Site::date($updated, 'M j, Y \a\t g:i a'),
        ];
    }

    public function forget(Entry $entry, ?int $userId = null): void
    {
        DB::table('entry_autosaves')->where('entry_id', $entry->id)->where('user_id', $userId ?? (int) Account::id())->delete();
    }
}
