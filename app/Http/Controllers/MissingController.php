<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Support\GameListOrder;
use App\Support\GameVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class MissingController extends Controller
{
    private const KINDS = ['gamescreens', 'gamefiles', 'gamedesc', 'notags'];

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

    private function gap(Builder $query, string $kind): Builder
    {
        return match ($kind) {
            'notags' => $query->whereDoesntHave('tags'),
            'gamescreens' => $query->whereDoesntHave('screenshots'),
            // Registered, non-withdrawn and unrestricted versions only.
            // This does not certify physical file availability or integrity.
            'gamefiles' => $query->whereDoesntHave('gamefiles', fn ($files) =>
                $files->where('forbidden', 0)->whereNull('games_files.deleted_at')),
            'gamedesc' => $query->where(fn ($game) => $game->whereNull('desc_md')->orWhere('desc_md', '')),
        };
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
        $query = (clone $base)->withCatalogRows();
        $counts = [];

        if ($kind === 'all') {
            foreach (self::KINDS as $category) {
                $counts[$category] = $this->gap(clone $base, $category)->count();
            }
            // Keep the OR predicates inside the visibility-scoped query.
            $query->where(function (Builder $gaps) {
                foreach (self::KINDS as $category) {
                    $gaps->orWhere(fn (Builder $gap) => $this->gap($gap, $category));
                }
            });
        } else {
            $this->gap($query, $kind);
        }

        return view('missing.'.$kind.'.index', [
            'games' => GameListOrder::apply($query, $orderby, $direction)->paginate($rows),
            'orderby' => $orderby,
            'direction' => $direction,
            'counts' => $counts,
        ]);
    }
}
