<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\User;
use App\Support\GameHistory;

class HistoryController extends Controller
{
    public function index($id)
    {
        $game = Game::visibleTo(\Auth::user())->findOrFail($id);
        $a = GameHistory::query($game)->paginate(25);

        // Resolve only actual user actors; legacy polymorphic types may no longer exist.
        $userTypes = [User::class, (new User())->getMorphClass()];
        $actors = User::query()->whereKey($a->getCollection()->whereIn('causer_type', $userTypes)
            ->pluck('causer_id')->filter()->unique()->values()->all())->get(['id', 'name'])->keyBy('id');

        return view('history.index_game', [
            'activity' => $a,
            'actors'   => $actors,
            'userTypes' => $userTypes,
            'game'     => $game,
        ]);
    }
}
