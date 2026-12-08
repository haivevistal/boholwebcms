<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\HandleInertiaRequests;

class NoticeController extends Controller
{
    /** The × on an admin notice that has no dismiss action of its own: hide it for this user (2.20.10). */
    public function dismiss(string $key)
    {
        HandleInertiaRequests::dismissNotice((string) auth()->id(), $key);

        return back();
    }
}
