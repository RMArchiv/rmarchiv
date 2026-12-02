<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

class HistoryController extends Controller
{
    public function index($id)
    {
        $game = Game::visibleTo(\Auth::user())->findOrFail($id);
        $a = Activity::where('subject_type', '=', Game::class)
            ->where('subject_id', '=', $game->id)
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(25);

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
