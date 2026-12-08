<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PrivacyDeliveryHeaders
{
    public static function apply(Response $response): Response
    {
        $response->headers->set('Cache-Control','private, no-store, max-age=0');
        $response->headers->set('Pragma','no-cache');
        $response->headers->set('X-Robots-Tag','noindex, nofollow');
        $response->headers->set('Referrer-Policy','no-referrer');
        $response->headers->set('X-Content-Type-Options','nosniff');
        $response->headers->set('X-Frame-Options','DENY');
        $response->headers->set('Content-Security-Policy',"default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        $response->headers->remove('ETag');
        $response->headers->remove('Last-Modified');
        return $response;
    }

    public function handle(Request $request,Closure $next): Response
    {
        $backup=$request->is('user_settings/backup','user_settings/backup/*');
        $machine=$request->is('tako/downlbla');
        if ($backup || $machine) {
            \Debugbar::disable();
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
        }
        $response=$next($request);
        if ($machine) {
            $response->headers->set('Cache-Control','private, no-store');
            $response->headers->set('Referrer-Policy','no-referrer');
            $response->headers->set('X-Robots-Tag','noindex, nofollow');
        }
        return ($backup || $request->is('privacy-delivery','privacy-delivery/*'))?self::apply($response):$response;
    }
}
