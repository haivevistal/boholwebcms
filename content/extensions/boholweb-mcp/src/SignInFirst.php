<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

use Closure;
use Illuminate\Http\Request;

/**
 * Guests go to the login form and come back to the approval page. "return_to" is used besides Laravel's remembered
 * address, because the login page's own background requests replace that one.
 */
final class SignInFirst
{
    public function handle(Request $request, Closure $next)
    {
        return $request->user() ? $next($request) : redirect()->guest(route('login', ['return_to' => '/boholweb-mcp/authorize?'.$request->getQueryString()]));
    }
}
