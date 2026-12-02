<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Game;
use Illuminate\Http\Request;
use App\Helpers\DatabaseHelper;

class SearchController extends Controller
{
    public function index($orderby = 'title', $direction = 'asc', $query = '')
    {
        if ($query == '') {
            return view('search.index');
        } else {
            abort_if(mb_strlen($query) > 255, 422);
            [$orderby, $direction] = \App\Support\GameListOrder::normalize($orderby, $direction);
            $rows = \App\Support\GameListOrder::pageSize(\Auth::user()?->settings?->rows_per_page_games, (int) config('app.rows_per_page_games'));
            $games = Game::with(['language','maker','gamefiles','cdcs','tags','developers'])
                ->whereNull('games.deleted_at')
                ->where(fn ($games) => $games->where('title', 'LIKE', '%'.$query.'%')
                    ->orWhere('subtitle', 'LIKE', '%'.$query.'%'));
            if (!\Auth::check()) {
                $games->where('games.nsfw', false);
            }
            $games = \App\Support\GameListOrder::apply($games, $orderby, $direction)->paginate($rows);

            return view('search.index', [
                'games'     => $games,
                'maxviews'  => DatabaseHelper::getGameViewsMax(),
                'term'      => $query,
                'orderby'   => $orderby,
                'direction' => $direction,
            ]);
        }
    }

    public function search(Request $request, $orderby = 'title', $direction = 'asc')
    {
        $data = $request->validate(['term' => 'nullable|string|max:255']);
        [$orderby, $direction] = \App\Support\GameListOrder::normalize($orderby, $direction);

        return redirect()->route('search.index.sorted', [
            $orderby, $direction, $data['term'] ?? '',
        ]);
    }
}
