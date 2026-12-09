<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Models\Developer;
use App\Models\GamesDeveloper;

class DeveloperController extends Controller
{
    public function show($id)
    {
        $developer = Developer::visibleTo(null)->whereKey($id)->first();
        if (!$developer) {
            return response()->json(['message' => 'Developer not found.'], 404)->header('Cache-Control', 'private, no-store');
        }

        $games = [];
        $ids = GamesDeveloper::whereDeveloperId($id)->whereNull('games_developer.deleted_at')
            ->whereHas('game', fn ($query) => $query->catalogVisible())
            ->with('game')->get();

        foreach ($ids as $game) {
            if (!$game->game) continue;
            $games[] = [
                'id' => $game->game->id,
                'title' => $game->game->title,
                'subtitle' => $game->game->subtitle,
            ];
        }

        return response()->json($games)->header('Cache-Control', 'private, no-store');
    }
}
