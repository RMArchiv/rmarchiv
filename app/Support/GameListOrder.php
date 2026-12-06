<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class GameListOrder
{
    private const COLUMNS = ['title', 'developer.name', 'release_date', 'created_at',
        'voteup', 'votedown', 'avg', 'views', 'comments'];

    public static function normalize(string $column, string $direction): array
    {
        return [
            in_array($column, self::COLUMNS, true) ? $column : 'title',
            strtolower($direction) === 'desc' ? 'desc' : 'asc',
        ];
    }

    public static function apply(Builder $games, string $column, string $direction): Builder
    {
        [$column, $direction] = self::normalize($column, $direction);
        // One sortable developer name per game, without multiplying game rows.
        if ($column === 'developer.name') {
            $name = DB::table('games_developer')
                ->join('developer', 'developer.id', '=', 'games_developer.developer_id')
                ->whereColumn('games_developer.game_id', 'games.id')
                ->whereNull('games_developer.deleted_at')
                ->whereNull('developer.deleted_at')->where('developer.internal_qa', 0)
                ->selectRaw('MIN(developer.name)');
            $games->orderBy($name, $direction);
        } else {
            $games->orderBy('games.'.$column, $direction);
        }

        return $games->orderBy('games.title')->orderBy('games.subtitle')->orderBy('games.id');
    }

    public static function pageSize(mixed $value, int $default = 20): int
    {
        $size = filter_var($value, FILTER_VALIDATE_INT);
        // Preserve the existing settings choices, including the legacy all-items option.
        return in_array($size, [1, 5, 10, 15, 20, 25, 50, 100, 9999], true) ? $size : $default;
    }
}
