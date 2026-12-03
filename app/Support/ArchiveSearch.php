<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Query\Builder;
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

    private static function rank(Builder $query, string $column, string $term, string $id): Builder
    {
        return $query->orderByRaw("CASE WHEN $column = ? THEN 0 WHEN LOCATE(?, $column) = 1 THEN 1 WHEN LOCATE(?, $column) > 0 THEN 2 ELSE 3 END", [$term,$term,$term])
            ->orderBy($column)->orderBy($id);
    }

    public static function categoryQuery(string $category, string $term, ?User $viewer): Builder
    {
        $term = GameSearch::term($term);
        switch ($category) {
            case 'developers':
                $query = DB::table('developer')
                    ->select('developer.id','developer.name as title')
                    ->whereNull('developer.deleted_at')->where('developer.name','<>','')
                    ->whereExists(DB::table('games_developer as gd')
                        ->whereColumn('gd.developer_id','developer.id')->whereNull('gd.deleted_at')
                        ->whereIn('gd.game_id',Game::visibleTo($viewer)->select('games.id')->toBase())->selectRaw('1'))
                    ->whereRaw('LOCATE(?, developer.name) > 0',[$term]);
                $query = self::rank($query,'developer.name',$term,'developer.id');
                break;
            case 'resources':
                $tags = DB::table('tag_relations as tr')->join('tags as tag','tag.id','=','tr.tag_id')
                    ->whereColumn('tr.content_id','resources.id')->where('tr.content_type','resource')
                    ->whereRaw('LOCATE(?, tag.title) > 0',[$term])->selectRaw('1');
                $query = DB::table('resources')->select('id','title','type','cat','desc_md')
                    ->where('title','<>','')->where('type','<>','')->where('cat','<>','')
                    ->whereRaw("LOCATE('/', type) = 0 AND LOCATE('/', cat) = 0")
                    ->where(fn ($q) => $q->whereRaw('LOCATE(?, title) > 0',[$term])
                        ->orWhereRaw('LOCATE(?, desc_md) > 0',[$term])->orWhereExists($tags));
                $query = self::rank($query,'resources.title',$term,'resources.id');
                break;
            case 'forum':
                // Threads with an existing category and at least one current post.
                // Match post text via EXISTS; return one thread, never private messages.
                $posts = DB::table('board_posts as bp')->whereColumn('bp.thread_id','board_threads.id')
                    ->whereColumn('bp.cat_id','board_threads.cat_id')->selectRaw('1');
                $query = DB::table('board_threads')->join('board_cats','board_cats.id','=','board_threads.cat_id')
                    ->select('board_threads.id','board_threads.title','board_cats.title as category_title','board_threads.last_created_at')
                    ->whereExists(clone $posts)
                    ->where(fn ($q) => $q->whereRaw('LOCATE(?, board_threads.title) > 0',[$term])
                        ->orWhereExists((clone $posts)->whereRaw('LOCATE(?, bp.content_md) > 0',[$term])));
                $query = self::rank($query,'board_threads.title',$term,'board_threads.id');
                break;
            default:
                abort(422);
        }

        return $term === '' ? $query->whereRaw('1 = 0') : $query;
    }
}
