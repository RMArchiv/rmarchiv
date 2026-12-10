<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as SqlBuilder;
use Illuminate\Support\Facades\DB;

/** SQL source of truth for visible game results and suggestions. */
final class GameSearch
{
    public const SUGGESTION_LIMIT = 12;

    public static function term(string $term): string
    {
        abort_unless(mb_check_encoding($term, 'UTF-8') && mb_strlen($term) <= 255
            && !preg_match('/[\x00-\x1f\x7f]/', $term), 422);
        return trim($term);
    }

    /** Preserve old share links for ordinary words; transport reserved characters
     * as query data rather than ambiguous encoded route segments. */
    public static function resultUrl(string $term, string $orderby = 'relevance', string $direction = 'asc', string $category = 'games'): string
    {
        $params = ['orderby' => $orderby, 'direction' => $direction];
        if ($term !== '') {
            if (preg_match('/\A[\p{L}\p{M}\p{N} _.-]+\z/u', $term) && !in_array($term, ['.', '..'], true)) {
                $params['query'] = $term;
            } else {
                $params['term'] = $term;
            }
        }
        if ($category !== 'games') $params['category'] = $category;
        return route('search.index.sorted', $params);
    }

    /** Legacy path and modern query forms are mutually exclusive. */
    public static function requestTerm(string $path = ''): string
    {
        if (!request()->query->has('term')) return self::term($path);
        $term = request()->query('term');
        abort_unless($path === '' && is_string($term), 422);
        return self::term($term);
    }

    private static function developers(string $term, ?User $viewer): SqlBuilder
    {
        return DB::table('games_developer as gd')
            ->join('developer as dev', 'dev.id', '=', 'gd.developer_id')
            ->whereColumn('gd.game_id', 'games.id')
            ->whereNull('gd.deleted_at')->whereNull('dev.deleted_at')
            ->where('dev.internal_qa',0)
            ->where(fn ($query) => $query->whereRaw('LOCATE(?, dev.name) > 0', [$term])
                ->orWhereExists(SearchAliases::developers($term, 'dev.id')))->selectRaw('1');
    }

    private static function tags(string $term): SqlBuilder
    {
        return DB::table('tag_relations as tr')->join('tags as tag', 'tag.id', '=', 'tr.tag_id')
            ->whereColumn('tr.content_id', 'games.id')->where('tr.content_type', 'game')
            ->whereRaw('LOCATE(?, tag.title) > 0', [$term])->selectRaw('1');
    }

    private static function fuzzyDevelopers(string $pattern, ?User $viewer): SqlBuilder
    {
        return DB::table('games_developer as gd')
            ->join('developer as dev', 'dev.id', '=', 'gd.developer_id')
            ->whereColumn('gd.game_id', 'games.id')->whereNull('gd.deleted_at')->whereNull('dev.deleted_at')
            ->where('dev.internal_qa',0)
            ->where(fn ($q) => $q->whereRaw(SearchTypos::sql('dev.name'), [$pattern])
                ->orWhereExists(SearchAliases::fuzzyDevelopers($pattern, 'dev.id')))->selectRaw('1');
    }

    public static function query(string $term, ?User $viewer, ?bool &$fuzzy = null): Builder
    {
        $fuzzy = false;
        $term = self::term($term);
        $games = Game::catalogVisible(GameVisibility::allowsNsfw($viewer));
        if ($term === '') return $games->whereRaw('1 = 0');

        $literal = (clone $games)->where(fn (Builder $q) => $q
            ->whereRaw('LOCATE(?, games.title) > 0', [$term])
            ->orWhereRaw('LOCATE(?, games.subtitle) > 0', [$term])
            ->orWhereExists(SearchAliases::games($term))
            ->orWhereExists(self::developers($term,$viewer))
            ->orWhereExists(self::tags($term))
            ->orWhereRaw('LOCATE(?, games.desc_md) > 0', [$term]));
        $pattern = SearchTypos::pattern($term);
        if ($pattern === null || (clone $literal)->exists()) return $literal;

        $fuzzy = true;
        return $games->where(fn (Builder $q) => $q
            ->whereRaw(SearchTypos::sql('games.title'), [$pattern])
            ->orWhereRaw(SearchTypos::sql('games.subtitle'), [$pattern])
            ->orWhereExists(SearchAliases::fuzzyGames($pattern))
            ->orWhereExists(self::fuzzyDevelopers($pattern,$viewer)));
    }

    public static function order(Builder $games, string $term, string $column, string $direction, ?User $viewer = null, bool $fuzzy = false): Builder
    {
        if ($column !== 'relevance') return GameListOrder::apply($games, $column, $direction);
        if ($fuzzy && ($pattern = SearchTypos::pattern($term)) !== null) {
            // All candidates have one permitted edit. Prefer the actual
            // matching field, not the alphabetic order of unrelated titles.
            $alias = SearchAliases::fuzzyGames($pattern);
            $developers = self::fuzzyDevelopers($pattern, $viewer);
            return $games->orderByRaw('CASE
                WHEN '.SearchTypos::sql('games.title').' THEN 0
                WHEN EXISTS ('.$alias->toSql().') THEN 1
                WHEN '.SearchTypos::sql('games.subtitle').' THEN 2
                WHEN EXISTS ('.$developers->toSql().') THEN 3
                ELSE 4 END', array_merge([$pattern], $alias->getBindings(), [$pattern], $developers->getBindings()))
                ->orderBy('games.title')->orderBy('games.subtitle')->orderBy('games.id');
        }
        // Canonical exact title, exact alias, canonical prefix/substring,
        // other alias, subtitle, developer, tag, description. Stable ties.
        $exactAlias = SearchAliases::games($term, true);
        $alias = SearchAliases::games($term);
        $developers = self::developers($term,$viewer);
        $tags = self::tags($term);
        return $games->orderByRaw('CASE
            WHEN games.title = ? THEN 0
            WHEN EXISTS ('.$exactAlias->toSql().') THEN 1
            WHEN LOCATE(?, games.title) = 1 THEN 2
            WHEN LOCATE(?, games.title) > 0 THEN 3
            WHEN EXISTS ('.$alias->toSql().') THEN 4
            WHEN LOCATE(?, games.subtitle) > 0 THEN 5
            WHEN EXISTS ('.$developers->toSql().') THEN 6
            WHEN EXISTS ('.$tags->toSql().') THEN 7
            ELSE 8 END', array_merge([$term], $exactAlias->getBindings(), [$term,$term], $alias->getBindings(), [$term], $developers->getBindings(), $tags->getBindings()))
            ->orderBy('games.title')->orderBy('games.subtitle')->orderBy('games.id');
    }

    public static function normalizeOrder(string $column, string $direction): array
    {
        return $column === 'relevance' ? ['relevance','asc'] : GameListOrder::normalize($column,$direction);
    }

    public static function suggestions(string $term, ?User $viewer): \Illuminate\Database\Eloquent\Collection
    {
        $term = self::term($term);
        if (mb_strlen($term) < 2) return new \Illuminate\Database\Eloquent\Collection;
        $query = self::query($term,$viewer,$fuzzy)->withCatalogRows();
        return self::order($query,$term,'relevance','asc',$viewer,$fuzzy)
            ->limit(self::SUGGESTION_LIMIT)->get();
    }
}
