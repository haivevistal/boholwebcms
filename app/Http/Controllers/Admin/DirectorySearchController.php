<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Updates\PackageDirectory;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /admin/directory/{extension|template}/search?q=&tag=&price=free|paid&sort=&page= */
class DirectorySearchController extends Controller
{
    public function search(Request $request, string $type, PackageDirectory $directory): JsonResponse
    {
        $this->authorizePermission($type.'s.install');
        abort_unless($directory->enabled(), 404);

        return response()->json($directory->search($type, $request->only(['q', 'tag', 'price', 'sort', 'page'])));
    }
}
