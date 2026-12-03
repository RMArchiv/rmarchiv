<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\User;
use App\Models\UserGameState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Read-only metadata for the owner's visible library games, not a player compatibility check. */
final class LibrarySaveSummary
{
    public function forGames(User $actor, array $gameIds): array
    {
        if (!$gameIds) return [];
        Gate::forUser($actor)->authorize('viewAny',UserGameState::class);

        // Historical versions remain distinguishable, even if withdrawn. Never
        // select payloads, infer playtime, or fall back to another gamefile ID.
        $rows = DB::table('games_savegames as s')
            ->join('games_files as f','f.id','=','s.gamefile_id')
            ->where('s.user_id',$actor->id)
            ->whereIn('f.game_id',$gameIds)
            ->whereIn('f.game_id',Game::visibleTo($actor)->select('games.id')->toBase())
            ->select(['f.game_id','f.id as file_id','f.release_version','f.deleted_at','f.forbidden'])
            ->selectRaw('COUNT(DISTINCT s.slot_id) AS slots, MAX(s.updated_at) AS saved_at')
            ->groupBy('f.game_id','f.id','f.release_version','f.deleted_at','f.forbidden')
            ->orderByDesc('saved_at')->orderByDesc('f.id')->get();

        return $rows->groupBy('game_id')->map(function ($versions) {
            $latest = $versions->first();
            $withdrawn = $latest->deleted_at !== null;
            $restricted = (int)$latest->forbidden !== 0;
            $date = is_string($latest->saved_at) ? \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$latest->saved_at) : false;
            return [
                'slots'=>(int)$versions->sum('slots'),
                'versions'=>$versions->count(),
                'file_id'=>(int)$latest->file_id,
                'version'=>$withdrawn || $restricted ? null : $latest->release_version,
                'availability'=>$withdrawn ? 'withdrawn' : ($restricted ? 'restricted' : 'unverified'),
                'saved_at'=>$date && $date->format('Y-m-d H:i:s') === $latest->saved_at
                    ? \Illuminate\Support\Carbon::instance($date) : null,
            ];
        })->all();
    }
}
