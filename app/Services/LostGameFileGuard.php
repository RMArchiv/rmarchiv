<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GamesFile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LostGameFileGuard
{
    /** Caller holds the game and file locks in the same transaction. */
    public function acquire(int $gameId, int $fileId, int $eventId): void
    {
        DB::table('lost_game_file_guards')->insert([
            'game_id'=>$gameId, 'gamefile_id'=>$fileId, 'file_game_id'=>$gameId, 'available_key'=>1,
            'recovered_event_id'=>$eventId,
        ]);
    }

    public function release(int $gameId): void
    {
        DB::table('lost_game_file_guards')->where('game_id',$gameId)->delete();
    }

    /**
     * Called only after the existing file mutation policy has authorized the
     * actor, with game then file locks. Applies even with the feature off.
     * The current deployed schema need not have the unreleased table yet.
     */
    public function beforeLoss(User $actor, GamesFile $file): void
    {
        if (!Schema::hasTable('lost_game_file_guards')) {
            return;
        }
        $guard = DB::table('lost_game_file_guards')->where('game_id',$file->game_id)
            ->where('gamefile_id',$file->id)->lockForUpdate()->first();
        if (!$guard) {
            return;
        }
        $latest = DB::table('lost_game_search_events')->where('game_id',$file->game_id)
            ->orderByDesc('revision')->lockForUpdate()->first();
        abort_unless($latest && $latest->state === 'recovered'
            && (int)$latest->id === (int)$guard->recovered_event_id
            && (int)$latest->revision < 4294967295,409);
        DB::table('lost_game_search_events')->insert([
            'game_id'=>$file->game_id,'revision'=>(int)$latest->revision+1,
            'state'=>'withdrawn','actor_id'=>$actor->id,'created_at'=>now(),
        ]);
        app(LostGameVisibilityGuard::class)->release((int)$file->game_id);
    }
}
