<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers\Api\v2;

use Dingo\Api\Routing\Helpers;
use App\Http\Controllers\Controller;

class TestController extends Controller
{
    use Helpers;

    public function __construct()
    {
        // The obsolete JWT provider is no longer installed. Use the same
        // hashed-token contract as the supported v3 API.
        $this->middleware('api.token')->only(['show']);
    }

    public function show()
    {
        \Debugbar::disable();

        return response()->json(1)->header('Cache-Control', 'private, no-store');
    }

    public function index()
    {
        return 'index';
    }
}
