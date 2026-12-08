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
use App\Sdk\Hook;
use App\Sdk\Setting;
use Throwable;

/** Revisions for the admin: list rows and field-by-field comparisons. */
class RevisionPresenter
{
    public function row(EntryRevision $r, bool $current = false): array
    {
        return [
            'id' => $r->id,
            'date' => $this->date($r),
            'iso' => $r->created_at?->toIso8601String(),
            'ago' => $r->created_at?->diffForHumans(),
            'author' => $r->author ? ['name' => $r->author->name, 'avatar' => $r->author->avatarUrl(48)] : null,
            'note' => $r->note,
            'title' => (string) $r->title,
            'current' => $current,
        ];
    }

    public function date(EntryRevision $r): string
    {
        if (! $r->created_at) {
            return '';
        }

        return $r->created_at->copy()->timezone((string) Setting::get('timezone', 'UTC'))
            ->format(Setting::get('date_format', 'F j, Y').' '.Setting::get('time_format', 'g:i a'));
    }

    /**
     * @return array{from: ?array, to: array, fields: list<array>, unchanged: list<string>}
     */
    public function compare(Entry $entry, ?EntryRevision $from, EntryRevision $to): array
    {
        $old = $from?->payload() ?? ['title' => '', 'content' => '', 'excerpt' => '', 'meta' => []];
        $new = $to->payload();
        $latestId = (int) EntryRevision::where('entry_id', $entry->id)->max('id');

        $fields = [];
        $unchanged = [];
        $add = function (string $key, string $label, string $a, string $b, bool $show = true) use (&$fields, &$unchanged) {
            if ($a === $b) {
                $unchanged[] = $label;

                return;
            }
            if (! $show) {
                $fields[] = ['key' => $key, 'label' => $label, 'hidden' => true];

                return;
            }
            $diff = RevisionDiff::compare($a, $b);
            $fields[] = ['key' => $key, 'label' => $label, 'rows' => RevisionDiff::collapse($diff['rows']), 'added' => $diff['added'], 'removed' => $diff['removed'], 'truncated' => $diff['truncated']];
        };

        $add('title', __('Title'), $old['title'], $new['title']);
        $add('content', __('Content'), $old['content'], $new['content']);
        $add('excerpt', __('Excerpt'), $old['excerpt'], $new['excerpt']);

        $labels = $this->metaLabels($entry->type);
        $keys = array_unique(array_merge(array_keys($old['meta']), array_keys($new['meta'])));
        sort($keys);
        $hiddenGroup = [];
        foreach ($keys as $key) {
            $a = self::text($old['meta'][$key] ?? null);
            $b = self::text($new['meta'][$key] ?? null);
            $label = $labels[$key] ?? null;
            if ($label === false) {
                // Machine data (a page builder's layout tree …): restored with the rest, not shown line by line.
                if ($a !== $b) {
                    $hiddenGroup[] = $key;
                }
                continue;
            }
            $add($key, $label ?? $key, $a, $b);
        }
        if ($hiddenGroup) {
            $fields[] = ['key' => 'data', 'label' => __('Design and settings data'), 'hidden' => true, 'keys' => $hiddenGroup];
        }

        return (array) Hook::process('revisions:compare', [
            'from' => $from ? $this->row($from) : null,
            'to' => $this->row($to, $to->id === $latestId),
            'fields' => $fields,
            'unchanged' => $unchanged,
        ], $entry, $from, $to);
    }

    /** @return array<string, string|false> meta key => label (false: changed, but not shown as text) */
    public function metaLabels(string $type): array
    {
        $labels = [
            Seo::DESCRIPTION => __('Meta description'),
            Seo::NOINDEX => __('Hidden from search engines'),
            '_flx_html' => __('Page design (FlexiBuild)'),
            '_flx_data' => false, '_flx_css' => false, '_flx_fonts' => false, '_flx_settings' => false, '_flx_enabled' => false,
        ];
        try {
            foreach (app(EditorPanelRegistry::class)->forType($type) as $box) {
                foreach ($box['fields'] ?? [] as $field) {
                    if (! empty($field['name']) && ! isset($labels[$field['name']])) {
                        $labels[$field['name']] = (string) ($field['label'] ?: $field['name']);
                    }
                }
            }
        } catch (Throwable) {
        }

        return (array) Hook::process('revisions:meta_labels', $labels, $type);
    }

    /** A meta value as text to compare: strings as they are, everything else as pretty JSON. */
    public static function text(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }

        return (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
