<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/** Search only public destinations; use the authoritative database, not stale index hits. */
final class ArchiveSearch
{
    public const CATEGORIES = ['games', 'developers', 'resources', 'forum'];

    public static function category(mixed $value): string
    {
        abort_unless(is_string($value) && in_array($value, self::CATEGORIES, true), 422);
        return $value;
    }

    public const SUGGESTION_LIMIT = 8;

    /** One ordered query for global results and suggestions. Presentation,
     * pagination and endpoint-specific payloads remain at the call site. */
    public static function resultQuery(string $category, string $term, ?User $viewer,
        ?bool &$fuzzy = null, string $orderby = 'relevance', string $direction = 'asc', bool $suggestion = false): Builder|EloquentBuilder
    {
        self::category($category);
        $term = GameSearch::term($term);
        if ($category !== 'games') {
            return self::categoryQuery($category, $term, $viewer, $fuzzy, suggestion: $suggestion);
        }
        [$orderby, $direction] = GameSearch::normalizeOrder($orderby, $direction);
        $query = GameSearch::query($term, $viewer, $fuzzy)->withCatalogRows();
        return GameSearch::order($query, $term, $orderby, $direction, $viewer, $fuzzy);
    }

    /** Legacy game payloads retain 12 rows; category-aware payloads use 8. */
    public static function gameSuggestions(string $term, ?User $viewer, bool $legacy = false): EloquentCollection
    {
        $term = GameSearch::term($term);
        if (mb_strlen($term) < 2) return new EloquentCollection;
        $query = self::resultQuery('games', $term, $viewer);
        if (!$legacy) {
            // Modern suggestions only expose title, subtitle, maker and public
            // developer labels. Do not hydrate descriptions or unused relations.
            $query->withoutEagerLoads()
                ->select('games.id', 'games.title', 'games.subtitle', 'games.maker_id')
                ->with(['maker:id,title', 'catalogDevelopers']);
        }
        return $query->limit($legacy ? GameSearch::SUGGESTION_LIMIT : self::SUGGESTION_LIMIT)->get();
    }

    /** Keep suggestion destinations and ordering aligned with the result queries. */
    public static function suggestions(string $mode, string $term, ?User $viewer): array
    {
        $term = GameSearch::term($term);
        if ($mode !== 'all') self::category($mode);
        if (mb_strlen($term) < 2) return [];

        $groups = [];
        foreach ($mode === 'all' ? self::CATEGORIES : [$mode] as $category) {
            if ($category === 'games') {
                $groups[] = self::gameSuggestions($term, $viewer)->map(fn ($game) => [
                    'category' => $category, 'id' => $game->id, 'title' => $game->title,
                    'subtitle' => $game->subtitle,
                    'detail' => implode(' · ', array_filter([$game->maker?->title, $game->catalogDevelopers->pluck('name')->unique()->implode(', ')])),
                    'url' => route('games.show', [$game->id], false),
                ])->values()->all();
                continue;
            }
            $groups[] = self::resultQuery($category, $term, $viewer, suggestion: true)->limit(self::SUGGESTION_LIMIT)->get()->map(fn ($row) => [
                'category' => $category, 'id' => $row->id, 'title' => $row->title,
                'detail' => match ($category) {
                    'resources' => $row->type.' · '.$row->cat,
                    'forum' => $row->category_title,
                    default => '',
                },
                'url' => match ($category) {
                    'developers' => route('developer.show.sorted', [$row->id], false),
                    'resources' => route('resources.show', [$row->type,$row->cat,$row->id], false),
                    'forum' => route('board.thread.show', !$row->title_match && $row->matched_post_id
                        ? [$row->id, 'post' => $row->matched_post_id] : [$row->id], false),
                },
            ])->all();
        }

        // Round-robin across categories; keep the rank within every category.
        $result = [];
        for ($i = 0; $i < self::SUGGESTION_LIMIT; $i++) {
            foreach ($groups as $group) {
                if (isset($group[$i])) $result[] = $group[$i];
                if (count($result) === self::SUGGESTION_LIMIT) return $result;
            }
        }
        return $result;
    }

    private static function rank(Builder $query, string $column, string $term, string $id): Builder
    {
        return $query->orderByRaw("CASE WHEN $column = ? THEN 0 WHEN LOCATE(?, $column) = 1 THEN 1 WHEN LOCATE(?, $column) > 0 THEN 2 ELSE 3 END", [$term,$term,$term])
            ->orderBy($column)->orderBy($id);
    }

    private static function fallback(Builder $literal, Builder $candidate, ?string $pattern, callable $match, bool &$fuzzy): Builder
    {
        if ($pattern === null || (clone $literal)->exists()) return $literal;
        $fuzzy = true;
        return $candidate->where(fn ($q) => $match($q, $pattern));
    }

    public static function categoryQuery(string $category, string $term, ?User $viewer, ?bool &$fuzzy = null, ?int $forumCategory = null, bool $forumBodyOnly = false, bool $suggestion = false): Builder
    {
        $fuzzy = false;
        $term = GameSearch::term($term);
        $pattern = SearchTypos::pattern($term);
        switch ($category) {
            case 'developers':
                $query = DeveloperVisibility::apply(DB::table('developer'))
                    ->select('developer.id','developer.name as title')
                    ->where('developer.name','<>','')
                    ->whereExists(DB::table('games_developer as gd')
                        ->whereColumn('gd.developer_id','developer.id')->whereNull('gd.deleted_at')
                        ->whereIn('gd.game_id',Game::catalogVisible(GameVisibility::allowsNsfw($viewer))->select('games.id')->toBase())->selectRaw('1'));
                $query = self::fallback(
                    (clone $query)->where(fn ($q) => $q->whereRaw('LOCATE(?, developer.name) > 0', [$term])
                        ->orWhereExists(SearchAliases::developers($term))),
                    $query, $pattern,
                    fn ($q, $p) => $q->whereRaw(SearchTypos::sql('developer.name'), [$p])
                        ->orWhereExists(SearchAliases::fuzzyDevelopers($p)), $fuzzy
                );
                if ($fuzzy) {
                    // A current canonical name takes priority over an alias
                    // match. Both are already restricted to visible parents.
                    $query->orderByRaw('CASE WHEN '.SearchTypos::sql('developer.name').' THEN 0 ELSE 1 END', [$pattern])
                        ->orderBy('developer.name')->orderBy('developer.id');
                    break;
                }
                $exactAlias = SearchAliases::developers($term, 'developer.id', true);
                $query = $query->orderByRaw('CASE WHEN developer.name = ? THEN 0
                    WHEN EXISTS ('.$exactAlias->toSql().') THEN 1
                    WHEN LOCATE(?, developer.name) = 1 THEN 2
                    WHEN LOCATE(?, developer.name) > 0 THEN 3 ELSE 4 END',
                    array_merge([$term], $exactAlias->getBindings(), [$term,$term]))
                    ->orderBy('developer.name')->orderBy('developer.id');
                break;
            case 'resources':
                $tags = DB::table('tag_relations as tr')->join('tags as tag','tag.id','=','tr.tag_id')
                    ->whereColumn('tr.content_id','resources.id')->where('tr.content_type','resource')
                    ->whereRaw('LOCATE(?, tag.title) > 0',[$term])->selectRaw('1');
                $query = DB::table('resources')->select('id','title','type','cat')
                    ->when(!$suggestion, fn ($q) => $q->addSelect('desc_md'))
                    ->where('title','<>','')->where('type','<>','')->where('cat','<>','')
                    ->whereRaw("LOCATE('/', type) = 0 AND LOCATE('/', cat) = 0");
                $query = self::fallback(
                    (clone $query)->where(fn ($q) => $q->whereRaw('LOCATE(?, title) > 0',[$term])
                        ->orWhereRaw('LOCATE(?, desc_md) > 0',[$term])->orWhereExists($tags)),
                    $query, $pattern, fn ($q, $p) => $q->whereRaw(SearchTypos::sql('resources.title'), [$p]), $fuzzy
                );
                // Rank matching metadata before description-only hits, just
                // as game search does. Fuzzy candidates match only the title.
                $query = $fuzzy
                    ? self::rank($query,'resources.title',$term,'resources.id')
                    : $query->orderByRaw('CASE WHEN resources.title = ? THEN 0
                        WHEN LOCATE(?, resources.title) = 1 THEN 1
                        WHEN LOCATE(?, resources.title) > 0 THEN 2
                        WHEN EXISTS ('.$tags->toSql().') THEN 3 ELSE 4 END',
                        array_merge([$term,$term,$term], $tags->getBindings()))
                        ->orderBy('resources.title')->orderBy('resources.id');
                break;
            case 'forum':
                // Threads with an existing category and at least one current post.
                // Match post text via EXISTS; return one thread, never private messages.
                $posts = DB::table('board_posts as bp')->whereColumn('bp.thread_id','board_threads.id')
                    ->whereColumn('bp.cat_id','board_threads.cat_id')->selectRaw('1');
                $matching = (clone $posts)->whereRaw('LOCATE(?, bp.content_md) > 0', [$term]);
                $query = DB::table('board_threads')->join('board_cats','board_cats.id','=','board_threads.cat_id')
                    ->select('board_threads.id','board_threads.title','board_cats.title as category_title')
                    ->when(!$suggestion, fn ($q) => $q->addSelect('board_threads.last_created_at','board_threads.cat_id'))
                    ->selectSub((clone $matching)->select('bp.id')->orderBy('bp.id')->limit(1), 'matched_post_id')
                    ->when(!$suggestion, fn ($q) => $q->selectSub((clone $matching)->select([])->selectRaw('SUBSTRING(bp.content_md, GREATEST(1, LOCATE(?, bp.content_md) - 60), 180)', [$term])
                        ->orderBy('bp.id')->limit(1), 'matched_excerpt'))
                    ->selectRaw('LOCATE(?, board_threads.title) > 0 AS title_match', [$term])
                    ->when($forumCategory !== null, fn ($q) => $q->where('board_threads.cat_id', $forumCategory))
                    ->whereExists(clone $posts);
                if ($forumBodyOnly) {
                    // Existing :ID: references in stored post text, not titles
                    // or fuzzy results. No claim of an editorial association.
                    $query->whereExists(clone $matching)->orderBy('board_threads.title')->orderBy('board_threads.id');
                    break;
                }
                $query = self::fallback(
                    (clone $query)->where(fn ($q) => $q->whereRaw('LOCATE(?, board_threads.title) > 0',[$term])
                        ->orWhereExists(clone $matching)),
                    $query, $pattern, fn ($q, $p) => $q->whereRaw(SearchTypos::sql('board_threads.title'), [$p]), $fuzzy
                );
                $query = self::rank($query,'board_threads.title',$term,'board_threads.id');
                break;
            default:
                abort(422);
        }

        return $term === '' ? $query->whereRaw('1 = 0') : $query;
    }
}
