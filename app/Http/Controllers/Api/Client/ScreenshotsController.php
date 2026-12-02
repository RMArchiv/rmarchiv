<?php

namespace App\Http\Controllers\Api\Client;

use App\Http\Controllers\Controller;
use App\Models\Screenshot;
use Illuminate\Http\Request;

class ScreenshotsController extends Controller
{
    public function get_screens($id)
    {
        if (!\App\Models\Game::catalogVisible()->whereKey($id)->exists()) { return response()->json(['message' => 'Game not found.'], 404); }
        $screens = Screenshot::whereGameId($id)->get();

        return $screens;
    }
}
