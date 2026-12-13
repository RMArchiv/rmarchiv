<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Game;
use App\Services\ArchiveProvenance;
use App\Services\LostGameRecoveryHints;
use App\Services\LostGameSearchRegister;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class LostGameRecoveryHintController extends Controller
{
    private function game(string $game): Game
    {
        abort_unless(preg_match('/\\A[1-9][0-9]{0,9}\\z/', $game) && (int) $game <= 4294967295, 404);
        return Game::catalogVisible(false)->findOrFail((int) $game);
    }

    public function create(Request $request, string $game, LostGameRecoveryHints $hints)
    {
        $actor = $hints->member($request->user());
        abort_if($request->query() !== [], 422);
        $entry = $this->game($game);
        $event = $hints->activeSearch((int) $entry->id);
        $submitted = DB::table('lost_game_recovery_hints')->where('search_event_id', $event->id)
            ->where('submitted_by', $actor->id)->exists();
        return response()->view('preservation.lost-game-hint-form', [
            'entry' => $entry, 'revision' => $event->revision, 'submitted' => $submitted,
            'generation'=>app(\App\Services\PlaytimeGeneration::class)->current($actor),
        ]);
    }

    public function store(Request $request, string $game, LostGameRecoveryHints $hints)
    {
        $actor = $hints->member($request->user());
        abort_if($request->query() !== [] || array_diff(array_keys($request->all()), ['_token','revision','hint','confirm','generation']), 422);
        $validator = Validator::make($request->all(), [
            'revision' => ['required','integer','min:1','max:4294967295'],
            'hint' => ['required','string','max:1000'],
            'generation'=>['required','integer','min:0','max:'.PHP_INT_MAX],
            'confirm' => ['required','in:1'],
        ]);
        abort_if($validator->fails(), 422);
        $entry = $this->game($game);
        $data = $validator->validated();
        $hints->submit($actor, (int) $entry->id, (int) $data['revision'], $data['hint'], (int)$data['generation']);
        return redirect()->route('preservation.lost-games.hint', $entry->id);
    }

    public function index(Request $request, string $game, ArchiveProvenance $provenance)
    {
        LostGameSearchRegister::requireEnabled();
        $provenance->authorize($request->user());
        abort_if(array_diff(array_keys($request->query()), ['page']), 422);
        $validator = Validator::make($request->query(), ['page' => ['sometimes','required','integer','min:1','max:1000000']]);
        abort_if($validator->fails(), 422);
        $entry = $this->game($game);
        $hints = DB::table('lost_game_recovery_hints as hint')
            ->join('lost_game_search_events as event','event.id','=','hint.search_event_id')
            ->where('event.game_id',$entry->id)->whereNotNull('hint.submitted_by')->orderByDesc('hint.id')
            ->paginate(25, ['hint.id','hint.hint','hint.created_at','event.revision'], 'page', (int) ($validator->validated()['page'] ?? 1));
        return response()->view('preservation.lost-game-hints', compact('entry','hints'));
    }
}
