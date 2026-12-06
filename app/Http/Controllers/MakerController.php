<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Maker;

class MakerController extends Controller
{
    public function index($orderby = 'title', $direction = 'asc')
    {
        $orderby = in_array($orderby, ['title', 'id', 'short'], true) ? $orderby : 'title';
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';
        $makers = Maker::whereNull('makers.deleted_at')
            ->where('makers.title', '<>', '')
            ->whereHas('games', fn ($games) => $games->catalogVisible(\App\Support\GameVisibility::allowsNsfw(\Auth::user())))
            ->withCount(['games' => function ($games) {
                $games->catalogVisible(\App\Support\GameVisibility::allowsNsfw(\Auth::user()));
            }])->orderBy($orderby, $direction)->orderBy('id')->paginate(25);

        return view('maker.index', [
            'makers'    => $makers,
            'orderby'   => $orderby,
            'direction' => $direction,
        ]);
    }

    public function show($makerid, $orderby = 'title', $direction = 'asc')
    {
        $maker = Maker::whereNull('deleted_at')->findOrFail($makerid);
        [$orderby, $direction] = \App\Support\GameListOrder::normalize($orderby, $direction);
        $games = Game::withCatalogRows()
            ->where('games.maker_id', $makerid)->catalogVisible(\App\Support\GameVisibility::allowsNsfw(\Auth::user()));
        $games = \App\Support\GameListOrder::apply($games, $orderby, $direction)->paginate(20);

        return view('maker.show', [
            'games'     => $games,
            'maker'     => $maker,
            'orderby'   => $orderby,
            'direction' => $direction,
            'id'        => $makerid,
        ]);
    }
}
