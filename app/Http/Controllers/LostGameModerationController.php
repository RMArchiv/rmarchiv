<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\User;
use App\Services\ArchiveProvenance;
use App\Services\LostGameSearchRegister;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class LostGameModerationController extends Controller
{
    private function actor(Request $request, ArchiveProvenance $provenance): User
    {
        LostGameSearchRegister::requireEnabled();
        return $provenance->authorize($request->user());
    }

    private function game(string $game): Game
    {
        abort_unless(preg_match('/\\A[1-9][0-9]{0,9}\\z/', $game) && (int) $game <= 4294967295, 404);
        return Game::catalogVisible(false)->findOrFail((int) $game);
    }

    public function index(Request $request, ArchiveProvenance $provenance)
    {
        $this->actor($request, $provenance);
        abort_if(array_diff(array_keys($request->query()), ['state', 'page']), 422);
        $validator = Validator::make($request->query(), [
            'state' => ['sometimes', 'required', 'string', 'in:pending,searching,rejected,withdrawn,recovered'],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000000'],
        ]);
        abort_if($validator->fails(), 422);
        $state = $validator->validated()['state'] ?? 'pending';
        $latest = DB::table('lost_game_search_events')->selectRaw('MAX(id) AS event_id')->groupBy('game_id');
        $games = Game::catalogVisible(false)
            ->join('lost_game_search_events as event', 'event.game_id', '=', 'games.id')
            ->whereIn('event.id', $latest)->where('event.state', $state)
            ->orderBy('games.title')->orderBy('games.id')
            ->paginate(25, ['games.id', 'games.title', 'games.subtitle'], 'page', (int) ($validator->validated()['page'] ?? 1))
            ->appends(['state' => $state]);
        return response()->view('preservation.lost-game-queue', compact('games', 'state'));
    }

    public function show(Request $request, string $game, ArchiveProvenance $provenance)
    {
        $actor = $this->actor($request, $provenance);
        abort_if(array_diff(array_keys($request->query()), ['page']), 422);
        $validator = Validator::make($request->query(), ['page' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000000']]);
        abort_if($validator->fails(), 422);
        $entry = $this->game($game);
        $events = DB::table('lost_game_search_events')->where('game_id', $entry->id)->orderByDesc('revision');
        $current = (clone $events)->first();
        $revision = (int) ($current->revision ?? 0);
        $state = $current->state ?? 'none';
        $actions = match ($state) {
            'none', 'rejected', 'withdrawn' => ['pending'],
            'pending' => $current->restore_epoch === LostGameSearchRegister::requireEnabled()
                && $current->actor_id !== null && (int) $current->actor_id !== (int) $actor->id
                ? ['searching', 'rejected', 'withdrawn'] : ['withdrawn'],
            'searching' => ['withdrawn'],
            'recovered' => ['pending', 'withdrawn'],
        };
        $history = $events->paginate(25, ['revision', 'state', 'created_at'], 'page', (int) ($validator->validated()['page'] ?? 1));
        return response()->view('preservation.lost-game-moderation', compact('entry', 'history', 'revision', 'state', 'actions'));
    }

    public function transition(Request $request, string $game, ArchiveProvenance $provenance, LostGameSearchRegister $register)
    {
        $actor = $this->actor($request, $provenance);
        abort_if($request->query() !== [] || array_diff(array_keys($request->all()), ['_token', 'revision', 'state', 'confirm']), 422);
        $validator = Validator::make($request->all(), [
            'revision' => ['required', 'integer', 'min:0', 'max:4294967294'],
            'state' => ['required', 'string', 'in:pending,searching,rejected,withdrawn'],
            'confirm' => ['required', 'in:1'],
        ]);
        abort_if($validator->fails(), 422);
        $entry = $this->game($game);
        $data = $validator->validated();
        $register->transition($actor, (int) $entry->id, (int) $data['revision'], $data['state']);
        return redirect()->route('preservation.lost-games.show', $entry->id)->with('lost_game_saved', true);
    }
}
