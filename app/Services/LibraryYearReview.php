<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\UserGameState;
use App\Support\GameVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class LibraryYearReview
{
    public const FIRST_YEAR=2000;

    public function forYear(User $actor,int $year): array
    {
        $actor=User::findOrFail($actor->id);
        Gate::forUser($actor)->authorize('viewAny',UserGameState::class);
        $timezone=config('app.timezone');
        $currentYear=now()->setTimezone($timezone)->year;
        abort_unless($year>=self::FIRST_YEAR && $year<=$currentYear,422);
        $start=CarbonImmutable::create($year,1,1,0,0,0,$timezone);
        $end=$start->addYear();
        $from=$start->format('Y-m-d H:i:s');
        $until=$end->format('Y-m-d H:i:s');
        $visible=fn($q)=>GameVisibility::apply($q,GameVisibility::allowsNsfw($actor));
        $added=$visible(DB::table('user_game_states as l')->join('games','games.id','=','l.game_id')
            ->where('l.user_id',$actor->id))
            ->where('l.created_at','>=',$from)->where('l.created_at','<',$until)->count();
        // Last recorded save update, not a count of historical saving events.
        $slots=$visible(DB::table('games_savegames as s')->join('games_files as f','f.id','=','s.gamefile_id')
            ->join('games','games.id','=','f.game_id')->where('s.user_id',$actor->id)
            ->whereNull('f.deleted_at')->where('f.forbidden',0))
            ->groupBy('s.gamefile_id','s.slot_id')
            ->selectRaw('s.gamefile_id,s.slot_id,MAX(s.updated_at) AS saved_at');
        $saved=DB::query()->fromSub($slots,'slots')->where('saved_at','>=',$from)->where('saved_at','<',$until)->count();

        $sessions=$visible(DB::table('play_sessions as s')->join('games','games.id','=','s.game_id')
            ->where('s.user_id',$actor->id)->where('s.seconds','>',0))
            ->where('s.started_at_epoch','<',$end->timestamp)->where('s.last_seen_epoch','>',$start->timestamp);
        // Existing session rows contain only a cumulative duration. Only fully
        // contained intervals can be assigned without inventing time at a boundary.
        $inside=(clone $sessions)->where('s.started_at_epoch','>=',$start->timestamp)
            ->where('s.last_seen_epoch','<=',$end->timestamp);
        $summary=(clone $inside)->selectRaw('COUNT(DISTINCT s.game_id) AS games, COALESCE(SUM(s.seconds),0) AS seconds')->first();
        $unallocated=(clone $sessions)->where(fn($q)=>$q->where('s.started_at_epoch','<',$start->timestamp)
            ->orWhere('s.last_seen_epoch','>',$end->timestamp))->count();
        $top=(clone $inside)->groupBy('games.id','games.title')
            ->select(['games.id','games.title'])->selectRaw('SUM(s.seconds) AS seconds')
            ->orderByDesc('seconds')->orderBy('games.id')->limit(5)->get();

        return compact('year','currentYear','timezone','added','saved','summary','unallocated','top');
    }
}
