<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\GamesDeveloper;
use Illuminate\Http\Request;

class DeveloperController extends Controller
{
    public function show($id)
    {
        if (!\App\Models\Developer::whereNull('deleted_at')->whereKey($id)->exists()) { return response()->json(['message' => 'Developer not found.'], 404); }
        $games = [];

        $ids = GamesDeveloper::whereDeveloperId($id)->whereHas('game', fn ($query) => $query->catalogVisible())->with('game')->get();

        foreach ($ids as $game) {
            $tgame = [];
            $tgame['id'] = $game->game->id;
            $tgame['title'] = $game->game->title;
            $tgame['subtitle'] = $game->game->subtitle;

            $games[] = $tgame;
        }

        return $games;
    }
}
