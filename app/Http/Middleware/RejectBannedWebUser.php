<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RejectBannedWebUser
{
    public function handle(Request $request, Closure $next)
    {
        // Allow logout so a suspended account never traps the browser session.
        if ($request->user()?->isBanned() && !$request->is('logout')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Account is suspended.'], 403);
            }
            return response()->view('errors.suspended', [], 403);
        }
        return $next($request);
    }
}
