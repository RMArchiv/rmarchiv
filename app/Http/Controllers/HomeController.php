<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Game;

class HomeController extends Controller
{

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $games = Game::catalogVisible(\App\Support\GameVisibility::allowsNsfw(\Auth::user()))->select('id', 'title', 'subtitle', 'release_date')->with('catalogDevelopers')->get();
        return view('index.games', [
            'games' => $games
        ]);
    }
}
