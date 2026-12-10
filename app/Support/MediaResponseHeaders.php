<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class MediaResponseHeaders
{
    public static function matches(Request $request): bool
    {
        return $request->is('storage/attachments/*','storage/content-attachments/*',
            'storage/message-attachments/*','storage/resources/*','storage/resource-preview/*','storage/resource-audio/*',
            'games/download/*','easyrpg/download/*');
    }

    public static function apply(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->remove('ETag');
        $response->headers->remove('Last-Modified');
        return $response;
    }
}
