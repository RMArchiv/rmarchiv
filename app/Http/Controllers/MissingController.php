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
    private const DESCRIPTION_GAP = "(games.desc_md IS NULL OR games.desc_md = '')";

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
            'gamefiles' => $query->whereDoesntHave('gamefiles', self::registeredFiles(...)),
            'gamedesc' => $query->whereRaw(self::DESCRIPTION_GAP),
        };
    }

    private static function registeredFiles(Builder $files): Builder
    {
        return $files->where('forbidden', 0)->whereNull('games_files.deleted_at');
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
        $query = (clone $base)->withCatalogRows()->withExists([
            'screenshots', 'tags', 'gamefiles as registered_file_exists' => self::registeredFiles(...),
        ])->selectRaw(self::DESCRIPTION_GAP.' as missing_description');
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

        $games = GameListOrder::apply($query, $orderby, $direction)->paginate($rows);
        $gapKinds = $games->getCollection()->mapWithKeys(fn (Game $game) => [
            $game->id => array_keys(array_filter([
                'gamescreens' => !$game->screenshots_exists,
                'gamefiles' => !$game->registered_file_exists,
                'gamedesc' => (bool) $game->missing_description,
                'notags' => !$game->tags_exists,
            ])),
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
