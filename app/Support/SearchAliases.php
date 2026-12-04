<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Only explicitly published alternative names may contribute to public search. */
final class SearchAliases
{
    public static function games(string $term, bool $exact = false): Builder
    {
        return self::match('game_aliases', 'game_id', 'games.id', $term, $exact);
    }

    public static function developers(string $term, string $parent = 'developer.id', bool $exact = false): Builder
    {
        return self::match('developer_aliases', 'developer_id', $parent, $term, $exact);
    }

    public static function fuzzyGames(string $pattern): Builder
    {
        return self::published('game_aliases', 'game_id', 'games.id')
            ->whereRaw(SearchTypos::sql('sa.name'), [$pattern]);
    }

    public static function fuzzyDevelopers(string $pattern, string $parent = 'developer.id'): Builder
    {
        return self::published('developer_aliases', 'developer_id', $parent)
            ->whereRaw(SearchTypos::sql('sa.name'), [$pattern]);
    }

    private static function published(string $table, string $fk, string $parent): Builder
    {
        $query = DB::table($table.' as sa')->whereColumn('sa.'.$fk, $parent)
            ->whereNotNull('sa.published_at')->where('sa.published_at', '<=', now())
            ->where('sa.name', '<>', '');

        if ($table === 'developer_aliases') {
            $query->whereExists(function ($developer) {
                $developer->selectRaw('1')->from('developer')
                    ->whereColumn('developer.id', 'sa.developer_id')
                    ->whereNull('developer.deleted_at')
                    ->when(!DeveloperVisibility::allowsInternalQa(auth()->user()),
                        fn ($visible) => $visible->where('developer.internal_qa', 0));
            });
        }

        return $query->selectRaw('1');
    }

    private static function match(string $table, string $fk, string $parent, string $term, bool $exact): Builder
    {
        return self::published($table, $fk, $parent)
            ->whereRaw($exact ? 'sa.name = ?' : 'LOCATE(?, sa.name) > 0', [$term]);
    }
}
