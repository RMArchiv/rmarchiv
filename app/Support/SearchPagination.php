<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;

/** Validate before running search queries; never let an invalid page fall back to page one. */
final class SearchPagination
{
    public const MAX_PAGE = 1000000;

    /** Exact total from the same statement as a populated game results page.
     * Only the catalog row projection enters the window's temporary table.
     * Empty later pages still need the exact total for the existing paginator.
     */
    public static function games(Builder $query, int $rows, int $page): LengthAwarePaginator
    {
        $items = (clone $query)->select([
            'games.id','games.title','games.subtitle','games.maker_id','games.lang_id',
            'games.release_date','games.created_at','games.voteup','games.votedown',
            'games.avg','games.comments','games.views','games.nsfw','games.internal_qa',
        ])->selectRaw('COUNT(*) OVER () AS search_total')->forPage($page,$rows)->get();
        $total = $items->isNotEmpty() ? (int) $items->first()->search_total
            : ($page === 1 ? 0 : $query->toBase()->getCountForPagination());
        foreach ($items as $item) unset($item->search_total);

        return new LengthAwarePaginator($items,$total,$rows,$page,[
            'path'=>Paginator::resolveCurrentPath(), 'pageName'=>'page',
        ]);
    }

    public static function page(Request $request): int
    {
        abort_if(Validator::make($request->query(), [
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.self::MAX_PAGE],
        ])->fails(), 422);

        return (int) $request->query('page', 1);
    }
}
