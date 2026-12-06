<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Developer;
use App\Support\DeveloperVisibility;

class DeveloperController extends Controller
{
    public function index($orderby = 'devname', $direction = 'asc')
    {
        $orderby = in_array($orderby, ['devname', 'gamecount'], true) ? $orderby : 'devname';
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';
        $rows = \App\Support\GameListOrder::pageSize(\Auth::user()?->settings?->rows_per_page_developer, (int) config('app.rows_per_page_developer'));

        $developer = \DB::table('developer')
            ->leftJoin('games_developer', function ($join) {
                $join->on('games_developer.developer_id', '=', 'developer.id')->whereNull('games_developer.deleted_at');
            })
            ->leftJoin('games', function ($join) {
                $join->on('games.id', '=', 'games_developer.game_id');
                \App\Support\GameVisibility::apply($join, \App\Support\GameVisibility::allowsNsfw(\Auth::user()));
            })
            ->whereNull('developer.deleted_at')
            ->where('developer.name', '<>', '')
            ->select(['developer.id as devid', 'developer.name as devname'])
            ->selectRaw('COUNT(DISTINCT games.id) as gamecount')
            ->groupBy('developer.id', 'developer.name')
            ->havingRaw('COUNT(DISTINCT games.id) > 0')
            ->orderBy($orderby, $direction)
            ->orderBy('developer.id');
        $developer = DeveloperVisibility::apply($developer)
            ->paginate($rows);

        return view('developer.index', ['developer' => $developer, 'orderby' => $orderby, 'direction' => $direction]);
    }

    public function show($id, $orderby = 'title', $direction = 'asc')
    {
        $developer = Developer::visibleTo(\Auth::user())->findOrFail($id);
        \Gate::authorize('view', $developer);
        [$orderby, $direction] = \App\Support\GameListOrder::normalize($orderby, $direction);
        $games = Game::withCatalogRows()
            ->visibleTo(\Auth::user())
            ->when(!$developer->internal_qa, fn ($query) => $query->where('games.internal_qa', 0))
            ->whereHas('developers', fn ($query) => $query->where('developer_id', $id)->whereNull('deleted_at'));
        $games = \App\Support\GameListOrder::apply($games, $orderby, $direction)->paginate(20);

        $response = response()->view('developer.show', [
            'games' => $games, 'orderby' => $orderby, 'direction' => $direction,
            'id' => $id, 'developer' => $developer,
        ]);
        if ($developer->internal_qa) {
            $response->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
        }
        return $response;
    }
}
