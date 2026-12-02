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
        $list = Game::catalogVisible()->with(['gamefiles' => fn ($q) => $q->withoutTrashed()->where('forbidden', 0), 'maker', 'developers', 'developers.developer'])->get();

        return $list;
    }

    public function filelist()
    {
        $list = GamesFile::where('forbidden', 0)->whereHas('game', fn ($query) => $query->catalogVisible())->with('gamefiletype', 'game.maker')->get(); //->take(5);

        return $list;
    }

    public function getdevelopers($gameid)
    {
        $devs = Game::catalogVisible()->whereId($gameid)->first();
        if (!$devs) { return response()->json(['message' => 'Game not found.'], 404); }

        $res = [];

        foreach ($devs->developers()->get() as $dev) {
            if ($dev->developer) { return $dev->developer->name; }
        }
        return response()->json(null);
    }

    public function getMakers(){
        $maker = Maker::all();

        return $maker;
    }
}
