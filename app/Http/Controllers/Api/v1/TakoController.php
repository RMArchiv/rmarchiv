<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers\Api\v1;

use App\Models\Game;
use App\Models\GamesFile;
use App\Http\Controllers\Controller;
use App\Models\Maker;

class TakoController extends Controller
{
    public function filelist2(){
        $list = Game::catalogVisible()->with([
            'gamefiles' => fn ($q) => $q->withoutTrashed()->where('forbidden', 0),
            'maker',
            'developers' => fn ($q) => $q->whereNull('games_developer.deleted_at')
                ->whereHas('developer', fn ($developer) => $developer->visibleTo(null))
                ->with(['developer' => fn ($developer) => $developer->visibleTo(null)
                    ->with('user:id,name')]),
        ])->get();

        return response()->json($list)->header('Cache-Control', 'private, no-store');
    }

    public function filelist()
    {
        $list = GamesFile::where('forbidden', 0)->whereHas('game', fn ($query) => $query->catalogVisible())->with('gamefiletype', 'game.maker')->get(); //->take(5);

        return response()->json($list)->header('Cache-Control', 'private, no-store');
    }

    public function getdevelopers($gameid)
    {
        $devs = Game::catalogVisible()->whereId($gameid)->first();
        if (!$devs) { return response()->json(['message' => 'Game not found.'], 404)->header('Cache-Control', 'private, no-store'); }

        // Preserve the legacy scalar name response and the empty JSON result.
        $developer = $devs->catalogDevelopers()->first();
        return ($developer
            ? response($developer->name, 200)->header('Content-Type', 'text/plain; charset=UTF-8')
            : response()->json(null))->header('Cache-Control', 'private, no-store');
    }

    public function getMakers(){
        $maker = Maker::all();

        return $maker;
    }
}
