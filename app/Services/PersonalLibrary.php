<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\User;
use App\Models\UserGameState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Server-side foundation only. Actor must come from the trusted authentication context. */
final class PersonalLibrary
{
    private function owned(User $actor): Builder
    {
        return UserGameState::query()->where('user_id',$actor->id);
    }

    private function freshActor(User $actor, bool $lock = false): User
    {
        abort_unless(config('library.enabled') === true,404);
        $fresh = User::query()->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($actor->id);
        Gate::forUser($fresh)->authorize('viewAny',UserGameState::class);
        return $fresh;
    }

    public function find(User $actor, int $gameId): ?UserGameState
    {
        $actor = $this->freshActor($actor);
        Game::visibleTo($actor)->findOrFail($gameId);
        return $this->owned($actor)->where('game_id',$gameId)->first();
    }

    /**
     * Replace the user's complete state. All named states can be corrected freely.
     * Null status supports favorites or notes without inventing a play status.
     */
    public function save(User $actor, int $gameId, array $input): UserGameState
    {
        $actor = $this->freshActor($actor);
        if (array_diff(array_keys($input), ['status','favorite','note'])) {
            throw ValidationException::withMessages(['state'=>'Unexpected library fields.']);
        }
        $data = Validator::make($input, [
            'status'=>['present','nullable','string',Rule::in(UserGameState::STATUSES)],
            'favorite'=>['required','boolean'],
            // The legacy mysql connection uses utf8mb3 with non-strict writes.
            // Reject unsupported code points rather than silently corrupt private notes.
            'note'=>['present','nullable','string','max:2000','regex:/\A[\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}]*\z/u'],
        ])->validate();
        $data['favorite'] = (bool)$data['favorite'];
        $data['note'] = $data['note'] === null ? null : trim($data['note']);
        if ($data['note'] === '') $data['note'] = null;
        if ($data['status'] === null && !$data['favorite'] && $data['note'] === null) {
            throw ValidationException::withMessages(['state'=>'Use the explicit remove operation for an empty entry.']);
        }

        return DB::transaction(function () use ($actor,$gameId,$data) {
            // Serialize a user's writes, even when the pair does not yet exist.
            $actor = $this->freshActor($actor,true);
            Game::visibleTo($actor)->lockForUpdate()->findOrFail($gameId);
            $state = $this->owned($actor)->where('game_id',$gameId)->lockForUpdate()->first();
            if ($state) {
                Gate::forUser($actor)->authorize('update',$state);
            } else {
                Gate::forUser($actor)->authorize('create',UserGameState::class);
                $state = new UserGameState();
                $state->user_id = $actor->id;
                $state->game_id = $gameId;
            }
            $state->fill($data);
            if (!$state->exists || $state->isDirty()) {
                $state->save();
                // Return persisted timestamp precision, not the in-memory microseconds.
                $state->refresh();
            }
            return $state;
        },3);
    }

    /** Removal remains possible for an entry whose game has become hidden. */
    public function remove(User $actor, int $gameId): void
    {
        DB::transaction(function () use ($actor,$gameId) {
            $actor = $this->freshActor($actor,true);
            $state = $this->owned($actor)->where('game_id',$gameId)->lockForUpdate()->first();
            if (!$state) return;
            Gate::forUser($actor)->authorize('delete',$state);
            $state->delete();
        },3);
    }

    /** Explicit owner-only data export, without resolving hidden catalog metadata. */
    public function export(User $actor): iterable
    {
        $actor = $this->freshActor($actor);
        foreach ($this->owned($actor)->lazyById(200) as $state) {
            yield [
                'game_id'=>(int)$state->game_id,
                'status'=>$state->status,
                'favorite'=>$state->favorite,
                'note'=>$state->note,
                'created_at'=>$state->created_at?->toAtomString(),
                'updated_at'=>$state->updated_at?->toAtomString(),
            ];
        }
    }
}
