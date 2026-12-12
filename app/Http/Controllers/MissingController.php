<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Support\ArchiveMetadataGaps;
use App\Support\GameListOrder;
use App\Support\GameVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class MissingController extends Controller
{
    public function index($orderby = 'title', $direction = 'asc')
    {
        return $this->listing('all', $orderby, $direction);
    }

    public function index_notags($orderby = 'title', $direction = 'asc')
    {
        return $this->listing('notags', $orderby, $direction);
    }

    public function index_gamescreens($orderby = 'title', $direction = 'asc')
    {
        return $this->listing('gamescreens', $orderby, $direction);
    }

    public function index_gamefiles($orderby = 'title', $direction = 'asc')
    {
        return $this->listing('gamefiles', $orderby, $direction);
    }

    public function index_gamedesc($orderby = 'title', $direction = 'asc')
    {
        return $this->listing('gamedesc', $orderby, $direction);
    }

    private function listing(string $kind, string $orderby, string $direction)
    {
        if ($orderby === 'game.release_date') {
            $orderby = 'release_date';
        }
        [$orderby, $direction] = GameListOrder::normalize($orderby, $direction);
        $viewer = Auth::user();
        $rows = GameListOrder::pageSize($viewer?->settings?->rows_per_page_games, (int) config('app.rows_per_page_games'));
        $base = Game::catalogVisible(GameVisibility::allowsNsfw($viewer));
        $query = ArchiveMetadataGaps::project((clone $base)->withCatalogRows());
        $counts = [];

        if ($kind === 'all') {
            foreach (ArchiveMetadataGaps::KINDS as $category) {
                $counts[$category] = ArchiveMetadataGaps::apply(clone $base, $category)->count();
            }
            // Keep the OR predicates inside the visibility-scoped query.
            $query->where(function (Builder $gaps) {
                foreach (ArchiveMetadataGaps::KINDS as $category) {
                    $gaps->orWhere(fn (Builder $gap) => ArchiveMetadataGaps::apply($gap, $category));
                }
            });
        } else {
            ArchiveMetadataGaps::apply($query, $kind);
        }

        $games = GameListOrder::apply($query, $orderby, $direction)->paginate($rows);
        $gapKinds = $games->getCollection()->mapWithKeys(fn (Game $game) => [
            $game->id => ArchiveMetadataGaps::missing($game),
        ])->all();

        return view('missing.'.$kind.'.index', [
            'games' => $games,
            'gapKinds' => $gapKinds,
            'orderby' => $orderby,
            'direction' => $direction,
            'counts' => $counts,
        ]);
    }
}
