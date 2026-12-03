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
        // Binary result transport bypasses the legacy connection's utf8mb3
        // result conversion; the column itself remains normal utf8mb4 TEXT.
        return UserGameState::query()
            ->select(['id','user_id','game_id','status','favorite','created_at','updated_at'])
            ->selectRaw('CAST(note AS BINARY) AS note')
            ->where('user_id',$actor->id);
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

    /** Private paginated overview. Hidden games retain only their owner's state. */
    public function overview(User $actor, array $filters): array
    {
        $actor = $this->freshActor($actor);
        $base = $this->owned($actor);
        $counts = (clone $base)->reorder()->select('status')->selectRaw('COUNT(*) AS total')
            ->groupBy('status')->toBase()->get()->pluck('total','status');
        $favorites = (clone $base)->where('favorite',true)->count();
        $query = (clone $base)->with(['game'=>fn ($q)=>$q->visibleTo($actor)->select('games.id','games.title','games.subtitle')]);
        if (($filters['status'] ?? '') === 'none') $query->whereNull('status');
        elseif (!empty($filters['status'])) $query->where('status',$filters['status']);
        if (!empty($filters['favorite'])) $query->where('favorite',true);
        if (($filters['q'] ?? '') !== '') {
            $term = str_replace(['!','%','_'],['!!','!%','!_'],$filters['q']);
            $query->whereIn('game_id',Game::visibleTo($actor)->select('games.id')
                ->where(fn ($q)=>$q->whereRaw("title LIKE ? ESCAPE '!'",['%'.$term.'%'])
                    ->orWhereRaw("subtitle LIKE ? ESCAPE '!'",['%'.$term.'%']))->toBase());
        }
        $query->orderBy('updated_at',($filters['sort'] ?? '') === 'oldest' ? 'asc' : 'desc')->orderBy('id');
        return ['entries'=>$query->paginate(20)->appends($filters),'counts'=>$counts,'favorites'=>$favorites];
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
            // Valid UTF-8 scalar values, allowing tab and line breaks but not C0 controls.
            'note'=>['present','nullable','string','max:2000','regex:/\A[\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]*\z/u'],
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
                $state->fill($data);
                if (!$state->isDirty()) return $state;
            } else {
                Gate::forUser($actor)->authorize('create',UserGameState::class);
            }

            // Bound ASCII hex preserves all UTF-8 bytes over the utf8mb3 client
            // connection. Decode on the server into the existing utf8mb4 column.
            // Keep the write and all ownership/visibility locks on this connection.
            $encoded = $data['note'] === null ? null : bin2hex($data['note']);
            $now = now()->format('Y-m-d H:i:s');
            if ($state) {
                DB::update('UPDATE user_game_states SET status=?, favorite=?, note=CONVERT(UNHEX(?) USING utf8mb4), updated_at=? WHERE user_id=? AND game_id=?',
                    [$data['status'],(int)$data['favorite'],$encoded,$now,$actor->id,$gameId]);
            } else {
                DB::insert('INSERT INTO user_game_states (status,favorite,note,created_at,updated_at,user_id,game_id) VALUES (?,?,CONVERT(UNHEX(?) USING utf8mb4),?,?,?,?)',
                    [$data['status'],(int)$data['favorite'],$encoded,$now,$now,$actor->id,$gameId]);
            }

            $saved = $this->owned($actor)->where('game_id',$gameId)->firstOrFail();
            // Fail closed inside the transaction rather than accepting a lossy write.
            if ($saved->note !== $data['note']) {
                throw new \RuntimeException('Library note did not round-trip losslessly.');
            }
            return $saved;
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
