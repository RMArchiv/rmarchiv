<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Support\GameListOrder;

class MissingController extends Controller
{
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
        // Keep historical release-date URLs, and use the same allowlist as the catalog.
        if ($orderby === 'game.release_date') {
            $orderby = 'release_date';
        }
        [$orderby, $direction] = GameListOrder::normalize($orderby, $direction);
        $rows = GameListOrder::pageSize(\Auth::user()?->settings?->rows_per_page_games, (int) config('app.rows_per_page_games'));
        $query = Game::visibleTo(\Auth::user())
            ->with(['maker', 'language', 'gamefiles.gamefiletype', 'tags.tag', 'cdcs']);

        match ($kind) {
            'notags' => $query->whereDoesntHave('tags'),
            'gamescreens' => $query->whereDoesntHave('screenshots'),
            // A restricted or withdrawn file is not an available release.
            'gamefiles' => $query->whereDoesntHave('gamefiles', fn ($files) => $files->where('forbidden', 0)),
            'gamedesc' => $query->where(fn ($game) => $game->whereNull('desc_md')->orWhere('desc_md', '')),
        };

        return view('missing.'.$kind.'.index', [
            'games' => GameListOrder::apply($query, $orderby, $direction)->paginate($rows),
            'orderby' => $orderby,
            'direction' => $direction,
        ]);
    }
}
