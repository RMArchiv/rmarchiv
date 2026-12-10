<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Validate before running search queries; never let an invalid page fall back to page one. */
final class SearchPagination
{
    public const MAX_PAGE = 1000000;

    public static function page(Request $request): int
    {
        abort_if(Validator::make($request->query(), [
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.self::MAX_PAGE],
        ])->fails(), 422);

        return (int) $request->query('page', 1);
    }
}
