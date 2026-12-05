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
    public const TIMEZONE='Europe/Berlin';

    public function forYear(User $actor,int $year): array
    {
        $actor=User::findOrFail($actor->id);
        Gate::forUser($actor)->authorize('viewAny',UserGameState::class);
        $timezone=self::TIMEZONE;
        $now=now('UTC')->setTimezone($timezone);
        $currentYear=$now->year;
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

        // One grouped row per owned, visible session. All credits (including outside
        // this year) are needed to distinguish recorded intervals from legacy residuals.
        // Epoch arithmetic avoids SQL/session timezone and DST assumptions.
        $sessions=$visible(DB::table('play_sessions as s')->join('games','games.id','=','s.game_id')
            ->leftJoin('play_session_credits as c','c.session_id','=','s.id')
            ->where('s.user_id',$actor->id)->where('s.seconds','>',0))
            ->where('s.started_at_epoch','<',$end->timestamp)->where('s.last_seen_epoch','>',$start->timestamp)
            ->groupBy('s.id','s.game_id','games.title','s.seconds','s.started_at_epoch','s.last_seen_epoch')
            ->select('s.id as session_id','s.game_id','games.title','s.seconds','s.started_at_epoch','s.last_seen_epoch')
            ->selectRaw('COALESCE(SUM(c.end_epoch-c.start_epoch),0) AS credited');

        $months=[];
        for ($i=1;$i<=12;$i++) {
            $first=$start->addMonths($i-1);
            $last=$first->addMonth();
            $months[$i]=['from'=>$first->timestamp,'until'=>$last->timestamp,
                'label'=>$first->locale(app()->getLocale())->translatedFormat('F'),
                'seconds'=>0,'unallocated'=>0];
            // Half-open intervals: no unsigned subtraction unless the intersection is positive.
            $sessions->selectRaw("COALESCE(SUM(CASE WHEN c.start_epoch < ? AND c.end_epoch > ? THEN LEAST(c.end_epoch,?)-GREATEST(c.start_epoch,?) ELSE 0 END),0) AS month_$i",
                [$last->timestamp,$first->timestamp,$last->timestamp,$first->timestamp]);
        }

        $unallocated=0;
        $byGame=[];
        foreach ($sessions->lazyById(200,'s.id','session_id') as $row) {
            $residual=(int)$row->seconds-(int)$row->credited;
            if ($residual<0) throw new \LogicException('Inconsistent playtime credit history.');
            $yearSeconds=0;
            foreach ($months as $i=>&$month) {
                $known=(int)$row->{'month_'.$i};
                $yearSeconds+=$known;
                $month['seconds']+=$known;
                if ($residual>0 && $row->started_at_epoch<$month['until'] && $row->last_seen_epoch>$month['from']) {
                    if ($row->started_at_epoch>=$month['from'] && $row->last_seen_epoch<=$month['until']) {
                        $month['seconds']+=$residual;
                    } else {
                        $month['unallocated']++;
                    }
                }
            }
            unset($month);
            // Old cumulative values are assignable only when the entire session
            // envelope is in the requested period. Never estimate a split.
            if ($residual>0) {
                if ($row->started_at_epoch>=$start->timestamp && $row->last_seen_epoch<=$end->timestamp) {
                    $yearSeconds+=$residual;
                } else {
                    $unallocated++;
                }
            }
            if ($yearSeconds>0) {
                $id=(int)$row->game_id;
                $byGame[$id]??=(object)['id'=>$id,'title'=>$row->title,'seconds'=>0];
                $byGame[$id]->seconds+=$yearSeconds;
            }
        }

        foreach ($months as &$month) {
            $month['status']=match(true) {
                $month['unallocated']>0=>'partial',
                $month['from']>$now->timestamp=>'future',
                $month['until']>$now->timestamp=>'ongoing',
                $month['seconds']===0=>'none',
                default=>'recorded',
            };
        }
        unset($month);
        $summary=(object)['games'=>count($byGame),'seconds'=>array_sum(array_column($byGame,'seconds'))];
        $top=collect($byGame)->sort(fn($a,$b)=>($b->seconds<=>$a->seconds) ?: ($a->id<=>$b->id))->take(5)->values();

        return compact('year','currentYear','timezone','added','saved','summary','unallocated','top','months');
    }
}
