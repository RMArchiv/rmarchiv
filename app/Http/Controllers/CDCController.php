<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\Game;
use Illuminate\Http\Request;
use App\Models\GamesCoupdecoeur;

class CDCController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $cdc = GamesCoupdecoeur::whereHas('game', fn ($game) => $game->catalogVisible(\App\Support\GameVisibility::allowsNsfw(\Auth::user())))
            ->with(['game' => fn ($game) => $game->without('developers')->withCatalogRows()])
            ->orderBy('created_at')->orderBy('id')->get();

        return view('cdc.index', [
            'cdcs' => $cdc,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $this->authorize('create', GamesCoupdecoeur::class);
        return view('cdc.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $this->authorize('create', GamesCoupdecoeur::class);
        $this->validate($request, [
            'gamename' => 'required|string|max:511',
        ]);

        // Prüfen ob das Spiel auch wirklich existiert
        $title = explode(' -=- ', $request->get('gamename'), 2);

        if (count($title) == 1) {
            $game = Game::visibleTo(\Auth::user())->whereTitle($title[0])
                ->first();
        } else {
            $game = Game::visibleTo(\Auth::user())->whereTitle($title[0])
                ->where('subtitle', '=', $title[1])
                ->first();
        }

        abort_unless($game, 404);
        GamesCoupdecoeur::firstOrCreate([
            'game_id'    => $game->id,
            'user_id'    => \Auth::id(),
        ]);

        return redirect()->action('MsgBoxController@cdc_add', [$game->id]);
    }
}
