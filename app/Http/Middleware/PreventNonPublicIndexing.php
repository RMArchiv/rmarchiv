<?php

namespace App\Http\Middleware;

use App\Support\SiteEnvironment;
use App\Support\SearchResponsePrivacy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PreventNonPublicIndexing
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('playtime/data','playtime/data/*')) {
            $request->headers->set('Accept','application/json');
            \Debugbar::disable();
        }
        if ($request->is('player/*','playermv/*','mv-runtime/*','mv-player/*','savegames/*','savegame/*','preservation','preservation/*','library/privacy','library/privacy/*','library/export','lists/export')) \Debugbar::disable();
        $resourceFavorites=$request->is('library/resource-favorites','library/resource-favorites/*');
        if ($resourceFavorites) {
            \Debugbar::disable();
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
        }
        $search = SearchResponsePrivacy::matches($request);
        if ($search) {
            \Debugbar::disable();
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
        }
        $response = $next($request);
        if ($search || $resourceFavorites) SearchResponsePrivacy::apply($response);

        if (!SiteEnvironment::isPublic($request) || $response->getStatusCode() >= 400) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        if ($request->is('player/*','playermv/*','mv-runtime/*','mv-player/*','savegames/*','savegame/*','preservation','preservation/*','playtime','playtime/*','library','library/*','lists','lists/*','api/v3/lists','api/v3/lists/*','api/v3/users/me/lists','api/v3/users/me/lists/*','api/v3/users/*/lists')) {
            $response->headers->set('Cache-Control','private, no-store');
            $response->headers->set('X-Robots-Tag','noindex, nofollow');
            $response->headers->set('Referrer-Policy','no-referrer');
        }

        if (\App\Support\MediaResponseHeaders::matches($request)) {
            \App\Support\MediaResponseHeaders::apply($response);
        }

        // Report content and internal moderation notes must never be shared-cacheable.
        if ($request->is('reports','reports/*','reported/comments','reported/comments/*','api/v3/reports','api/v3/reports/*')) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Referrer-Policy', 'no-referrer');
            $response->headers->remove('ETag');
            $response->headers->remove('Last-Modified');
        }

        // Tag discovery is viewer-dependent and must not cache either
        // a positive result or a denied direct link across visibility changes.
        if ($request->is('tags','tags/*','ac_tag/*','api/v3/meta/tags')) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->remove('ETag');
            $response->headers->remove('Last-Modified');
        }

        return $response;
    }
}
