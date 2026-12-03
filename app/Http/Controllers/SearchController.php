<?php

namespace App\Http\Controllers;

use App\Support\GameSearch;
use App\Support\GameListOrder;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function index($orderby = 'relevance', $direction = 'asc', $query = '')
    {
        $term = GameSearch::term($query);
        if ($term === '') return view('search.index');
        [$orderby, $direction] = GameSearch::normalizeOrder($orderby, $direction);
        $viewer = \Auth::user();
        $rows = GameListOrder::pageSize($viewer?->settings?->rows_per_page_games, (int) config('app.rows_per_page_games'));
        $games = GameSearch::order(GameSearch::query($term,$viewer)->withCatalogRows(),$term,$orderby,$direction)->paginate($rows);
        return response()->view('search.index', compact('games','term','orderby','direction'))
            ->header('Cache-Control','private, no-store');
    }

    public function search(Request $request, $orderby = 'relevance', $direction = 'asc')
    {
        $data = $request->validate(['term' => 'nullable|string|max:255']);
        $term = GameSearch::term($data['term'] ?? '');
        [$orderby, $direction] = GameSearch::normalizeOrder($orderby,$direction);
        return redirect()->route('search.index.sorted', [$orderby,$direction,$term]);
    }
}
