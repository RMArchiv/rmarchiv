<?php

namespace App\Http\Controllers;

use App\Support\ArchiveSearch;
use App\Support\GameSearch;
use App\Support\GameListOrder;
use App\Support\SearchPagination;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function index($orderby = 'relevance', $direction = 'asc', $query = '')
    {
        $page = SearchPagination::page(request());
        $category = ArchiveSearch::category(request()->query('category','games'));
        $term = GameSearch::requestTerm($query);
        if ($term === '') return response()->view('search.index', compact('category'))->header('Cache-Control','private, no-store');
        [$orderby, $direction] = GameSearch::normalizeOrder($orderby, $direction);
        $viewer = \Auth::user();
        if ($category !== 'games') {
            $results = ArchiveSearch::resultQuery($category,$term,$viewer,$fuzzy)->paginate(25, ['*'], 'page', $page)->appends(array_merge(['category'=>$category], request()->query->has('term') ? ['term'=>$term] : []));
            return response()->view('search.index',compact('results','category','term','orderby','direction','fuzzy'))
                ->header('Cache-Control','private, no-store');
        }
        $rows = GameListOrder::pageSize($viewer?->settings?->rows_per_page_games, (int) config('app.rows_per_page_games'));
        $games = SearchPagination::games(ArchiveSearch::resultQuery($category,$term,$viewer,$fuzzy,$orderby,$direction), $rows, $page)
            ->appends(request()->query->has('term') ? ['term'=>$term] : []);
        return response()->view('search.index', compact('games','category','term','orderby','direction','fuzzy'))
            ->header('Cache-Control','private, no-store');
    }

    public function search(Request $request, $orderby = 'relevance', $direction = 'asc')
    {
        $data = $request->validate(['term' => 'nullable|string|max:255','category'=>'sometimes|string|in:games,developers,resources,forum']);
        $term = GameSearch::term($data['term'] ?? '');
        [$orderby, $direction] = GameSearch::normalizeOrder($orderby,$direction);
        $category = $data['category'] ?? 'games';
        return redirect()->to(GameSearch::resultUrl($term,$orderby,$direction,$category));
    }
}
