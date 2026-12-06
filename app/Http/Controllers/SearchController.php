<?php

namespace App\Http\Controllers;

use App\Support\ArchiveSearch;
use App\Support\GameSearch;
use App\Support\GameListOrder;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function index($orderby = 'relevance', $direction = 'asc', $query = '')
    {
        $category = ArchiveSearch::category(request()->query('category','games'));
        $term = GameSearch::term($query);
        if ($term === '') return view('search.index', compact('category'));
        [$orderby, $direction] = GameSearch::normalizeOrder($orderby, $direction);
        $viewer = \Auth::user();
        if ($category !== 'games') {
            $results = ArchiveSearch::categoryQuery($category,$term,$viewer,$fuzzy)->paginate(25)->appends(['category'=>$category]);
            return response()->view('search.index',compact('results','category','term','orderby','direction','fuzzy'))
                ->header('Cache-Control','private, no-store');
        }
        $rows = GameListOrder::pageSize($viewer?->settings?->rows_per_page_games, (int) config('app.rows_per_page_games'));
        $games = GameSearch::order(GameSearch::query($term,$viewer,$fuzzy)->withCatalogRows(),$term,$orderby,$direction,$viewer)->paginate($rows);
        return response()->view('search.index', compact('games','category','term','orderby','direction','fuzzy'))
            ->header('Cache-Control','private, no-store');
    }

    public function search(Request $request, $orderby = 'relevance', $direction = 'asc')
    {
        $data = $request->validate(['term' => 'nullable|string|max:255','category'=>'sometimes|string|in:games,developers,resources,forum']);
        $term = GameSearch::term($data['term'] ?? '');
        [$orderby, $direction] = GameSearch::normalizeOrder($orderby,$direction);
        $category = $data['category'] ?? 'games';
        return redirect()->route('search.index.sorted', array_merge([$orderby,$direction,$term], $category === 'games' ? [] : ['category'=>$category]));
    }
}
