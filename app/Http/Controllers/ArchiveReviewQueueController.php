<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Game;
use App\Services\ArchiveProvenance;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class ArchiveReviewQueueController extends Controller
{
    public const FILTERS = ['sources', 'unchecked', 'not_matched'];

    public function index(Request $request, ArchiveProvenance $provenance)
    {
        $actor = $provenance->authorize($request->user());
        abort_if(array_diff(array_keys($request->query()), ['filter', 'page']), 422);
        $validator = Validator::make($request->query(), [
            'filter' => ['sometimes', 'required', 'string', 'in:'.implode(',', self::FILTERS)],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000000'],
        ]);
        abort_if($validator->fails(), 422);
        $filter = $validator->validated()['filter'] ?? 'sources';
        $page = (int) ($validator->validated()['page'] ?? 1);

        // Staff evidence queue deliberately uses ordinary catalog visibility;
        // internal QA remains accessible through the existing separate staff index.
        $query = Game::catalogVisible(\App\Support\GameVisibility::allowsNsfw($actor));
        if ($filter === 'sources') {
            $query->whereNotExists(fn (Builder $sources) => $sources->selectRaw('1')
                ->from('archive_sources')->whereColumn('archive_sources.game_id', 'games.id')
                ->where('status', 'approved')->whereNull('withdrawn_at'));
        } else {
            $query->whereExists(function (Builder $files) use ($filter) {
                $files->selectRaw('1')->from('games_files')
                    ->whereColumn('games_files.game_id', 'games.id')
                    ->whereNull('games_files.deleted_at')->where('games_files.forbidden', 0);
                if ($filter === 'unchecked') {
                    $files->whereNotExists(fn (Builder $checks) => $checks->selectRaw('1')
                        ->from('archive_file_checks')->whereColumn('gamefile_id', 'games_files.id'));
                } else {
                    // Select latest receipt before checking its status; a later
                    // success must supersede an earlier failure and vice versa.
                    $files->whereExists(fn (Builder $checks) => $checks->selectRaw('1')
                        ->from('archive_file_checks as receipt')
                        ->whereColumn('receipt.gamefile_id', 'games_files.id')
                        ->where('receipt.id', '=', fn (Builder $latest) => $latest->from('archive_file_checks')
                            ->whereColumn('gamefile_id', 'games_files.id')->selectRaw('MAX(id)'))
                        ->where('receipt.status', '<>', 'matched'));
                }
            });
        }
        $games = $query->orderBy('games.title')->orderBy('games.id')
            ->paginate(25, ['games.id', 'games.title', 'games.subtitle'], 'page', $page)
            ->appends(['filter' => $filter]);

        return response()->view('preservation.review-queue', [
            'games' => $games, 'filter' => $filter, 'filters' => self::FILTERS,
        ]);
    }
}
