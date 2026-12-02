<?php

namespace App\Http\Controllers;

use App\Support\SiteEnvironment;
use Illuminate\Http\Request;

final class DesignSystemController extends Controller
{
    public function __invoke(Request $request)
    {
        // Explicit DEV host and configured origin, not merely APP_DEBUG or a client header.
        abort_unless(SiteEnvironment::isDevelopmentUrl((string) config('app.url'))
            && $request->getHost() === 'dev.rmarchiv.de', 404);

        return view('_pages.design-system');
    }
}
