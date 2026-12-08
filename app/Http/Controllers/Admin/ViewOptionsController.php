<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Admin\ViewOptions;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Saves the current user's View Options for one screen (JSON or Inertia).
 */
class ViewOptionsController extends Controller
{
    public function update(Request $request, ViewOptions $options, string $screen)
    {
        $data = $request->validate([
            'hidden' => 'sometimes|array|max:200',
            'collapsed' => 'sometimes|array|max:200',
            'order' => 'sometimes|nullable|array',
            'per_page' => 'sometimes|nullable|integer|min:1|max:'.ViewOptions::MAX_PER_PAGE,
            'settings' => 'sometimes|array|max:30',
        ]);

        $saved = $options->save($screen, $data);

        return $request->header('X-Inertia') ? back() : response()->json(['options' => $saved]);
    }
}
