<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers\Api\v2;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Foundation\Testing\HttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class AuthenticationController extends Controller
{
    public function login(Request $request)
    {
        return response()->json(['status_code' => 501, 'message' => 'Legacy login was never implemented. Use /api/v3/auth/login.'], 501);
    }
}
