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
                $response = response()->json(['message' => 'Account is suspended.'], 403);
            } else {
                $response = response()->view('errors.suspended', [], 403);
            }
            return $response->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
        }
        $response = $next($request);
        if ($request->user()) {
            // Personalized HTML and opt-in content must never enter a shared cache.
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->remove('ETag');
            $response->headers->remove('Last-Modified');
        }
        return $response;
    }
}
