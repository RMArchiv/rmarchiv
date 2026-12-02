<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Game;

class DeveloperController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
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
                $join->on('games.id', '=', 'games_developer.game_id')->whereNull('games.deleted_at');
                if (!\Auth::check()) {
                    $join->where('games.nsfw', false);
                }
            })
            ->whereNull('developer.deleted_at')
            ->select([
                'developer.id as devid',
                'developer.name as devname',
            ])
            ->selectRaw('COUNT(DISTINCT games.id) as gamecount')
            ->groupBy('developer.id', 'developer.name')
            ->orderBy($orderby, $direction)
            ->orderBy('developer.id')
            ->paginate($rows);

        return view('developer.index', [
            'developer' => $developer,
            'orderby'   => $orderby,
            'direction' => $direction,
        ]);
    }

    /**
     * Display the specified resource.
     *
     * @param int $id
     *
     * @return \Illuminate\Http\Response
     */
    public function show($id, $orderby = 'title', $direction = 'asc')
    {
        \App\Models\Developer::whereNull('deleted_at')->findOrFail($id);
        [$orderby, $direction] = \App\Support\GameListOrder::normalize($orderby, $direction);
        $games = Game::with(['language','maker','gamefiles','cdcs','tags','developers'])
            ->whereNull('games.deleted_at')
            ->whereHas('developers', fn ($query) => $query->where('developer_id', $id)->whereNull('deleted_at'));
        if (!\Auth::check()) {
            $games->where('games.nsfw', false);
        }
        $games = \App\Support\GameListOrder::apply($games, $orderby, $direction)->paginate(20);

        return view('developer.show', [
            'games'     => $games,
            'orderby'   => $orderby,
            'direction' => $direction,
            'id'        => $id,
        ]);
    }
}
