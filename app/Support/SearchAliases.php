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

    private static function match(string $table, string $fk, string $parent, string $term, bool $exact): Builder
    {
        return DB::table($table.' as sa')->whereColumn('sa.'.$fk, $parent)
            ->whereNotNull('sa.published_at')->where('sa.published_at', '<=', now())
            ->where('sa.name', '<>', '')
            ->whereRaw($exact ? 'sa.name = ?' : 'LOCATE(?, sa.name) > 0', [$term])
            ->selectRaw('1');
    }
}
