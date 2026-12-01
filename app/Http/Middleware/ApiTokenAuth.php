<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ApiTokenAuth
{
    public function handle(Request $request, Closure $next)
    {
        $token = $this->extractToken($request);

        if ($token === null || $token === '') {
            return response()->json([
                'status_code' => 401,
                'message' => 'Missing API token.',
            ], 401);
        }

        $hashedToken = hash('sha256', $token);
        $user = User::where('api_token', '=', $hashedToken)->first();

        if (! $user) {
            return response()->json([
                'status_code' => 401,
                'message' => 'Invalid API token.',
            ], 401);
        }

        if ($user->isBanned()) {
            return response()->json(['status_code' => 403, 'message' => 'Account is suspended.'], 403);
        }

        if (!$request->isMethod('HEAD')) {
            $user->api_token_last_used_at = now();
            $user->save();
        }

        Auth::setUser($user);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->remove('ETag');
        $response->headers->remove('Last-Modified');
        return $response;
    }

    private function extractToken(Request $request): ?string
    {
        $header = $request->header('Authorization', '');
        if (is_string($header) && Str::startsWith($header, 'Bearer ')) {
            return trim(Str::after($header, 'Bearer '));
        }

        $token = $request->header('X-Api-Token');
        if ($token !== null) {
            return is_string($token) ? trim($token) : null;
        }

        // Read the complete query array to reject array-shaped input without
        // Symfony InputBag throwing on a non-scalar query parameter.
        $token = $request->query()['api_token'] ?? null;

        return is_string($token) ? trim($token) : null;
    }
}
