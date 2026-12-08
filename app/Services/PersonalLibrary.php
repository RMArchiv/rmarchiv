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

    private function privacyActor(User $actor, bool $lock = false): User
    {
        $fresh = User::query()->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($actor->id);
        Gate::forUser($fresh)->authorize('export',UserGameState::class);
        return $fresh;
    }

    public function find(User $actor, int $gameId): ?UserGameState
    {
        $actor = $this->freshActor($actor);
        Game::visibleTo($actor)->findOrFail($gameId);
        return $this->owned($actor)->where('game_id',$gameId)->first();
    }

    /** Only the owner markers, never notes, for currently visible catalog IDs. */
    public function markers(?User $actor, array $ids): ?array
    {
        if (!$actor || !Gate::forUser($actor)->allows('viewAny',UserGameState::class)) return null;
        if (!$ids) return [];
        $actor = $this->freshActor($actor);
        return DB::table('user_game_states')->where('user_id',$actor->id)->whereIn('game_id',$ids)
            ->whereIn('game_id',Game::visibleTo($actor)->select('games.id')->toBase())
            ->get(['game_id','status','favorite'])->keyBy('game_id')->map(fn ($row)=>[
                'status'=>$row->status,'favorite'=>(bool)$row->favorite
            ])->all();
    }

    /** Explicit single-marker change; never overwrite a private note or another marker. */
    public function mark(User $actor, int $gameId, string $field, string $value): void
    {
        abort_unless(($field === 'favorite' && in_array($value,['0','1'],true))
            || ($field === 'status' && in_array($value,[...UserGameState::STATUSES,'none'],true)),422);
        DB::transaction(function () use ($actor,$gameId,$field,$value) {
            $actor = $this->freshActor($actor,true);
            Game::visibleTo($actor)->lockForUpdate()->findOrFail($gameId);
            $state = $this->owned($actor)->where('game_id',$gameId)->lockForUpdate()->first();
            $status = $field === 'status' ? ($value === 'none' ? null : $value) : $state?->status;
            $favorite = $field === 'favorite' ? $value === '1' : (bool)$state?->favorite;
            if ($state) {
                Gate::forUser($actor)->authorize('update',$state);
                if ($state->status === $status && $state->favorite === $favorite) return;
                if ($status === null && !$favorite && $state->note === null) {
                    // Explicitly clearing the last marker removes an otherwise empty entry.
                    Gate::forUser($actor)->authorize('delete',$state);
                    $state->delete();
                    return;
                }
                DB::table('user_game_states')->where('id',$state->id)->where('user_id',$actor->id)
                    ->update([$field=>$field === 'status' ? $status : (int)$favorite,'updated_at'=>now()->format('Y-m-d H:i:s')]);
            } elseif ($status !== null || $favorite) {
                Gate::forUser($actor)->authorize('create',UserGameState::class);
                $now = now()->format('Y-m-d H:i:s');
                DB::table('user_game_states')->insert(['user_id'=>$actor->id,'game_id'=>$gameId,
                    'status'=>$status,'favorite'=>(int)$favorite,'note'=>null,'created_at'=>$now,'updated_at'=>$now]);
            }
        },3);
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
        $entries = $query->paginate(20)->appends($filters);
        $ids=$entries->getCollection()->filter(fn ($state)=>$state->game !== null)->pluck('game_id')->all();
        $saves=app(LibrarySaveSummary::class)->forGames($actor,$ids);
        $resume=app(LibraryResume::class)->forGames($actor,array_keys($saves));
        return ['entries'=>$entries,'counts'=>$counts,'favorites'=>$favorites,'saveSummaries'=>$saves,'resumeCandidates'=>$resume];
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
            $actor = $this->privacyActor($actor,true);
            $state = $this->owned($actor)->where('game_id',$gameId)->lockForUpdate()->first();
            if (!$state) return;
            Gate::forUser($actor)->authorize('removeOwn',$state);
            $state->delete();
        },3);
    }

    /** Minimal self-service removal list, also available when collection is disabled. */
    public function privacyEntries(User $actor)
    {
        $actor = $this->privacyActor($actor);
        return DB::table('user_game_states')->where('user_id',$actor->id)->orderBy('game_id')->paginate(20,['game_id']);
    }

    /** Explicit owner-only data export, without resolving hidden catalog metadata. */
    public function export(User $actor,IsolatedSuspendedPrivacyGrant|RestrictedPrivacyExport|null $grant=null): iterable
    {
        $actor = $grant?$grant->actor($actor,'export'):$this->privacyActor($actor);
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
