<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Media;

use App\Models\Media;
use App\Models\MediaFolder;
use App\Sdk\Extension;
use App\Sdk\Hook;

/**
 * Media Library folders (2.18.0).
 *
 * They switch themselves off while an extension with its own folders is active (Boholweb MediaSpark),
 * so the library never shows two folder systems. Hooks: modifier media:folders_enabled ($bool),
 * events media:folder_created / media:folder_renamed / media:folder_deleted ($folder), media:moved ($ids, $folderId).
 */
class MediaFolders
{
    public function enabled(): bool
    {
        $own = false;
        foreach (['boholweb-mediaspark', 'mediaspark'] as $key) {
            try {
                $own = $own || Extension::active($key);
            } catch (\Throwable) {
                // not installed
            }
        }

        return (bool) Hook::process('media:folders_enabled', ! $own);
    }

    /** Flat list in tree order, each with depth and file count. */
    public function tree(): array
    {
        $folders = MediaFolder::orderBy('sort')->orderBy('name')->get();
        $counts = Media::whereNotNull('folder_id')->selectRaw('folder_id, count(*) as total')->groupBy('folder_id')->pluck('total', 'folder_id');
        $byParent = $folders->groupBy(fn ($f) => (int) $f->parent_id);
        $out = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$out, $byParent, $counts) {
            foreach ($byParent[$parent] ?? [] as $f) {
                $out[] = ['id' => $f->id, 'name' => $f->name, 'parent_id' => $f->parent_id, 'depth' => $depth, 'count' => (int) ($counts[$f->id] ?? 0)];
                if ($depth < 20) {
                    $walk($f->id, $depth + 1);
                }
            }
        };
        $walk(0, 0);

        return $out;
    }

    /** The folder and every folder inside it. */
    public function withChildren(int $id): array
    {
        $ids = [$id];
        $queue = [$id];
        while ($queue && count($ids) < 1000) {
            $children = MediaFolder::whereIn('parent_id', $queue)->pluck('id')->all();
            $queue = array_diff($children, $ids);
            $ids = array_merge($ids, $queue);
        }

        return $ids;
    }

    public function unfiledCount(): int
    {
        return Media::whereNull('folder_id')->count();
    }
}
