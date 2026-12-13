<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class LostGameVisibilityGuard
{
    public function __construct(private ArchiveProvenance $provenance) {}

    /** Hard deletion cannot remove a retained register decision or its evidence.
     * Caller locks the parent before enforcing this on a write path.
     */
    public function blocksHardDelete(int $gameId): bool
    {
        try {
            if (!app(LostGamePrivacy::class)->available(DB::connection())) return false;
        } catch (\RuntimeException $error) {
            // Incomplete migration is not permission to remove history.
            return true;
        }
        return DB::table('lost_game_search_events')->where('game_id',$gameId)->exists()
            || $this->held($gameId)
            || DB::table('lost_game_file_guards')->where('game_id',$gameId)->exists();
    }

    /** Caller holds the game row lock inside the same transaction. */
    public function acquire(int $gameId): void
    {
        DB::table('lost_game_visibility_guards')->updateOrInsert(
            ['game_id'=>$gameId], ['public_key'=>1]
        );
    }

    public function held(int $gameId): bool
    {
        return DB::table('lost_game_visibility_guards')->where('game_id',$gameId)->where('public_key',1)->exists();
    }

    /** Caller holds the game row lock and has recorded the terminal revision. */
    public function release(int $gameId): void
    {
        app(LostGameFileGuard::class)->release($gameId);
        DB::table('lost_game_visibility_guards')->where('game_id',$gameId)->delete();
    }

    /**
     * Explicit staff operation, even when the candidate flag is off.
     * Raw visibility updates with a current guard fail via the restrictive FK.
     * Only the ordinary catalogue classification fields are accepted.
     */
    public function change(User $actor, int $gameId, array $fields): void
    {
        $actor = $this->provenance->authorize($actor);
        abort_if($fields === [] || array_diff(array_keys($fields),['deleted_at','is_banned','internal_qa','nsfw']),422);
        foreach (['is_banned','internal_qa','nsfw'] as $field) {
            if (array_key_exists($field,$fields)) {
                abort_unless(in_array($fields[$field],[0,1],true),422);
            }
        }
        // Only logical deletion or restoration, no arbitrary date input.
        if (array_key_exists('deleted_at',$fields)) {
            abort_unless($fields['deleted_at'] === null || $fields['deleted_at'] instanceof \DateTimeInterface,422);
        }
        DB::transaction(function () use ($actor,$gameId,$fields) {
            $game = Game::lockForUpdate()->findOrFail($gameId);
            $next = array_replace($game->getAttributes(),$fields);
            $public = $next['deleted_at'] === null && (string)$next['is_banned'] === '0'
                && (string)$next['internal_qa'] === '0' && (string)$next['nsfw'] === '0';
            if (!$public) {
                $latest = DB::table('lost_game_search_events')->where('game_id',$gameId)
                    ->orderByDesc('revision')->lockForUpdate()->first();
                if ($latest && in_array($latest->state,['pending','searching','recovered'],true)) {
                    DB::table('lost_game_search_events')->insert([
                        'game_id'=>$gameId, 'revision'=>(int)$latest->revision+1,
                        'state'=>'withdrawn','actor_id'=>$actor->id,'created_at'=>now(),
                    ]);
                }
                $this->release($gameId);
            }
            DB::table('games')->where('id',$gameId)->update($fields+['updated_at'=>now()]);
        },3);
    }
}
