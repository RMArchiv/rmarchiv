<?php

namespace App\Http\Controllers;

use App\Support\SiteEnvironment;
use Illuminate\Http\Request;

final class RobotsController
{
    public function __invoke(Request $request)
    {
        $body = SiteEnvironment::isPublic($request)
            ? "User-agent: *\nDisallow: /*/download/\nSitemap: ".SiteEnvironment::canonical(Request::create('/sitemap'))."\n"
            : "User-agent: *\nDisallow: /\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
