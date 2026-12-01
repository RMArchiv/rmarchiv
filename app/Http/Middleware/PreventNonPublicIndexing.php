<?php

namespace App\Http\Middleware;

use App\Support\SiteEnvironment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PreventNonPublicIndexing
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!SiteEnvironment::isPublic($request) || $response->getStatusCode() >= 400) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
