<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Search text is a viewer's input, not public page metadata. */
final class SearchResponsePrivacy
{
    public static function matches(Request $request): bool
    {
        return $request->is('search', 'search/*', 'ac_search', 'ac_search/*',
            'ac_search_new', 'ac_search_new/*', 'board/search');
    }

    public static function apply(Response $response): void
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->remove('ETag');
        $response->headers->remove('Last-Modified');
    }
}
