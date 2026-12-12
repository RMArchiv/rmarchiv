<?php

namespace App\Support;

use App\Models\Game;
use Illuminate\Database\Eloquent\Builder;

/** Registered metadata only: no integrity, rights or preservation verdict. */
final class ArchiveMetadataGaps
{
    public const KINDS = ['gamescreens', 'gamefiles', 'gamedesc', 'notags'];
    private const DESCRIPTION_GAP = "(games.desc_md IS NULL OR games.desc_md = '')";

    public static function apply(Builder $query, string $kind): Builder
    {
        return match ($kind) {
            'notags' => $query->whereDoesntHave('tags'),
            'gamescreens' => $query->whereDoesntHave('screenshots'),
            'gamefiles' => $query->whereDoesntHave('gamefiles', self::registeredFiles(...)),
            'gamedesc' => $query->whereRaw(self::DESCRIPTION_GAP),
        };
    }

    private static function registeredFiles(Builder $files): Builder
    {
        return $files->where('forbidden', 0)->whereNull('games_files.deleted_at');
    }

    /** Apply to an already visibility-scoped game query. */
    public static function project(Builder $query): Builder
    {
        return $query->withExists([
            'screenshots', 'tags', 'gamefiles as registered_file_exists' => self::registeredFiles(...),
        ])->selectRaw(self::DESCRIPTION_GAP.' as missing_description');
    }

    /** Read only the projections, never lazily load relations. */
    public static function missing(Game $game): array
    {
        return array_keys(array_filter([
            'gamescreens' => !$game->screenshots_exists,
            'gamefiles' => !$game->registered_file_exists,
            'gamedesc' => (bool) $game->missing_description,
            'notags' => !$game->tags_exists,
        ]));
    }
}
