<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Content;

use App\Cms\Admin\EditorPanelRegistry;
use App\Cms\Seo\Seo;
use App\Models\Entry;
use App\Models\EntryRevision;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Throwable;

/**
 * Revisions: after every save that changed an entry's title, content, excerpt or revisioned meta, a copy is kept
 * (the newest copy is the current state). Restoring copies a revision back and saves — which is a revision too,
 * so a restore can itself be undone.
 *
 * Revisioned meta: the editor's editor panel fields for that type, the Search engines box, and FlexiBuild's design
 * (_flx_*). Add keys: Hook::modify('revisions:meta_keys', fn (array $keys, string $type) => [...$keys, '_my_key', '_my_prefix_*']).
 * Stock levels, counters and the like are left alone on purpose: restoring old content must not reset them.
 *
 * Configuration → Writing → "Revisions to keep" (default 25, 0 turns them off). Entry types: 'revisions' => false.
 */
class Revisions
{
    public const DEFAULT_KEEP = 25;

    /** A note for the revision the next save records (set while restoring). */
    private ?string $pendingNote = null;

    public function __construct(private EntryTypeRegistry $types)
    {
    }

    /** Hook it up: record late on entry:saved, after extensions saved their meta. */
    public function register(): void
    {
        Hook::on('entry:saved', function (Entry $entry) {
            try {
                $this->record($entry);
            } catch (Throwable $e) {
                // A revision must never stop a save.
                if (function_exists('report')) {
                    report($e);
                }
            }
        }, 1000);
        // Deleted for good: its revisions go too (the foreign key does this where the database enforces it).
        Hook::on('entry:deleting', function ($entry) {
            if ($entry instanceof Entry && $entry->id) {
                EntryRevision::where('entry_id', $entry->id)->delete();
            }
        });
    }

    public static function keep(): int
    {
        return max(0, (int) Hook::process('revisions:keep', (int) Setting::get('revisions_keep', self::DEFAULT_KEEP)));
    }

    public function enabledFor(string $type): bool
    {
        $args = $this->types->get($type);

        return $args !== null && self::keep() > 0 && (bool) ($args['revisions'] ?? $args['admin_ui'] ?? true);
    }

    /** @return list<string> meta keys (or "prefix*") kept in revisions of this type */
    public function metaKeys(string $type): array
    {
        $keys = [Seo::DESCRIPTION, Seo::NOINDEX, '_flx_*'];
        try {
            foreach (app(EditorPanelRegistry::class)->forType($type) as $box) {
                foreach ($box['fields'] ?? [] as $field) {
                    if (! empty($field['name'])) {
                        $keys[] = (string) $field['name'];
                    }
                }
            }
        } catch (Throwable) {
        }

        return array_values(array_unique((array) Hook::process('revisions:meta_keys', $keys, $type)));
    }

    /** Does $key match one of the patterns ("_price", "_flx_*")? */
    public static function keyMatches(string $key, array $patterns): bool
    {
        foreach ($patterns as $p) {
            if ($p === $key || (str_ends_with($p, '*') && str_starts_with($key, substr($p, 0, -1)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * What a revision stores.
     *
     * @param array<string, mixed> $allMeta the entry's meta
     * @return array{title: string, content: string, excerpt: string, meta: array<string, mixed>}
     */
    public static function payloadFrom(string $title, ?string $content, ?string $excerpt, array $allMeta, array $patterns): array
    {
        $meta = [];
        foreach ($allMeta as $key => $value) {
            if (self::keyMatches((string) $key, $patterns)) {
                $meta[(string) $key] = $value;
            }
        }
        ksort($meta);

        return ['title' => $title, 'content' => (string) $content, 'excerpt' => (string) $excerpt, 'meta' => $meta];
    }

    public static function hash(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    public function payload(Entry $entry): array
    {
        $entry->flushMetaCache();

        return self::payloadFrom((string) $entry->title, $entry->content, $entry->excerpt, $entry->allMeta(), $this->metaKeys($entry->type));
    }

    /** Save a revision of the entry as it is now, unless nothing changed since the last one. */
    public function record(Entry $entry): ?EntryRevision
    {
        if (! $entry->exists || in_array($entry->status, ['trash', 'auto-draft'], true) || ! $this->enabledFor($entry->type)) {
            return null;
        }
        $payload = $this->payload($entry);
        $hash = self::hash($payload);
        $latest = EntryRevision::where('entry_id', $entry->id)->orderByDesc('id')->first(['id', 'hash']);
        if ($latest && $latest->hash === $hash) {
            $this->pendingNote = null;

            return null;
        }
        if (! Hook::process('revisions:should_save', true, $entry, $payload)) {
            return null;
        }

        $revision = EntryRevision::create($payload + [
            'entry_id' => $entry->id,
            'author_id' => Account::id() ?: $entry->author_id,
            'hash' => $hash,
            'note' => $this->pendingNote,
        ]);
        $this->pendingNote = null;
        $this->prune($entry->id);
        Hook::trigger('revision:created', $revision, $entry);

        return $revision;
    }

    /** Delete the oldest revisions beyond the number to keep. */
    public function prune(int $entryId): int
    {
        $keep = self::keep();
        $ids = EntryRevision::where('entry_id', $entryId)->orderByDesc('id')->skip($keep)->take(10_000)->pluck('id')->all();

        return $ids ? EntryRevision::whereIn('id', $ids)->delete() : 0;
    }

    /**
     * Put a revision's fields back and save. The current state is recorded first (in case it was never saved as a
     * revision), and the restored state becomes the newest revision, noted as a restore.
     */
    public function restore(Entry $entry, EntryRevision $revision): Entry
    {
        if ($revision->entry_id !== $entry->id) {
            throw new \InvalidArgumentException('That revision belongs to another entry.');
        }
        $this->record($entry);
        Hook::trigger('revision:restoring', $entry, $revision);

        $entry->title = (string) $revision->title;
        $entry->content = (string) $revision->content;
        $entry->excerpt = $revision->excerpt;
        $entry->save();

        $patterns = $this->metaKeys($entry->type);
        $saved = (array) ($revision->meta ?? []);
        foreach ($saved as $key => $value) {
            $entry->setMeta((string) $key, $value);
        }
        // Revisioned keys the revision didn't have did not exist then: remove them (e.g. a description written later).
        foreach (array_keys($entry->allMeta()) as $key) {
            if (! array_key_exists($key, $saved) && self::keyMatches($key, $patterns)) {
                $entry->deleteMeta($key);
            }
        }

        $when = $revision->created_at?->timezone((string) Setting::get('timezone', 'UTC'))->format((string) Setting::get('date_format', 'F j, Y').' '.Setting::get('time_format', 'g:i a'));
        $this->pendingNote = __('Restored from the revision of :date', ['date' => (string) $when]);
        Hook::trigger("entry:saved:{$entry->type}", $entry, true);
        Hook::trigger('entry:saved', $entry, true);
        Hook::trigger('revision:restored', $entry, $revision);

        return $entry;
    }
}
