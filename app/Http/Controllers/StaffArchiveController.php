<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Developer;
use App\Models\Game;
use App\Support\GameSearch;
use App\Support\GameVisibility;
use Illuminate\Http\Request;

final class StaffArchiveController extends Controller
{
    public function index(Request $request)
    {
        $viewer = $request->user();
        abort_unless(GameVisibility::allowsInternalQa($viewer), 404);
        \Debugbar::disable();
        $term = $request->query('q', '');
        abort_unless(is_string($term), 422);
        $term = GameSearch::term($term);
        $games = Game::visibleTo($viewer)->where('games.internal_qa', 1)
            ->when($term !== '', fn ($query) => $query->where(fn ($query) =>
                $query->whereRaw('LOCATE(?, games.title) > 0', [$term])
                    ->orWhereRaw('LOCATE(?, games.subtitle) > 0', [$term])))
            ->orderBy('title')->orderBy('id')->paginate(25, ['id','title','subtitle'], 'games_page');
        $developers = Developer::visibleTo($viewer)->where('developer.internal_qa', 1)
            ->when($term !== '', fn ($query) => $query->whereRaw('LOCATE(?, developer.name) > 0', [$term]))
            ->orderBy('name')->orderBy('id')->paginate(25, ['id','name'], 'developers_page');
        $games->appends(['q' => $term, 'developers_page' => $developers->currentPage()]);
        $developers->appends(['q' => $term, 'games_page' => $games->currentPage()]);

        return response()->view('staff.archive', compact('games','developers','term'))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
