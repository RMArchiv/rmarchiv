<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Game;
use Spatie\Activitylog\Models\Activity;

class HistoryController extends Controller
{
    public function index($id)
    {
        $game = Game::visibleTo(\Auth::user())->findOrFail($id);
        $a = Activity::where('subject_type', '=', Game::class)
            ->where('subject_id', '=', $game->id)->get();

        return view('history.index_game', [
            'activity' => $a,
            'game'     => $game,
        ]);
    }
}
