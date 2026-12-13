<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use RuntimeException;

/** ADR-0019: candidate selection only. No mutation or scheduler authority. */
final class LostGameRetentionPolicy
{
    private function cutoffs(string $date): array
    {
        $zone=config('app.timezone');
        if (!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/',$date)
            || $date<'2000-01-01' || $date>now($zone)->format('Y-m-d')) {
            throw new RuntimeException('Invalid retention policy date.');
        }
        $asOf=CarbonImmutable::createFromFormat('!Y-m-d',$date,$zone);
        if (!$asOf || $asOf->format('Y-m-d')!==$date) throw new RuntimeException('Invalid retention policy date.');
        return [$asOf->subDays(90)->toDateTimeString(),$asOf->subMonthsNoOverflow(12)->toDateTimeString()];
    }

    /** Exact next revision, never an arbitrary later terminal state. */
    private function next(Builder $query,string $event,string $next,bool $left=false): Builder
    {
        $method=$left?'leftJoin':'join';
        return $query->$method('lost_game_search_events as '.$next,fn(JoinClause $join)=>
            $join->on($next.'.game_id','=',$event.'.game_id')
                ->whereRaw($next.'.revision = '.$event.'.revision + 1'));
    }

    private function closedSearch(Builder $query,string $cutoff): Builder
    {
        return $this->next($query,'event','terminal')
            ->join('lost_game_search_events as predecessor',fn(JoinClause $join)=>
                $join->on('predecessor.game_id','=','event.game_id')->whereRaw('predecessor.revision + 1 = event.revision'))
            ->where('predecessor.state','pending')->whereColumn('predecessor.created_at','<=','event.created_at')
            ->where('event.state','searching')->whereIn('terminal.state',['recovered','withdrawn'])
            ->whereColumn('terminal.created_at','>=','event.created_at')
            ->where('terminal.created_at','<',$cutoff);
    }

    /** Internal selection only. IDs are not included in CLI receipts. */
    public function hints(Connection $db,string $cutoff): Builder
    {
        return $this->closedSearch($db->table('lost_game_recovery_hints as hint')
            ->join('lost_game_search_events as event','event.id','=','hint.search_event_id'),$cutoff)
            ->whereColumn('hint.created_at','>=','event.created_at')
            ->whereColumn('hint.created_at','<=','terminal.created_at')
            ->where(fn(Builder $q)=>$q->whereNotNull('hint.submitted_by')->orWhere('hint.hint','<>',''))
            ->select('hint.id');
    }

    public function reviews(Connection $db,string $cutoff,string $column): Builder
    {
        if (!in_array($column,['proposed_by','reviewed_by'],true)) throw new RuntimeException('Unknown retention actor role.');
        $stamp=$column==='proposed_by'?'review.created_at':'review.reviewed_at';
        return $this->closedSearch($db->table('lost_game_recovery_reviews as review')
            ->join('lost_game_search_events as event','event.id','=','review.search_event_id'),$cutoff)
            ->whereNotNull('review.'.$column)
            ->whereColumn($stamp,'>=','event.created_at')->whereColumn($stamp,'<=','terminal.created_at')
            ->select('review.id');
    }

    public function actions(Connection $db,string $cutoff): Builder
    {
        $query=$this->next($db->table('lost_game_search_events as event'),'event','successor',true);
        $query=$this->next($query,'successor','after_search',true)
            ->leftJoin('lost_game_search_events as predecessor',fn(JoinClause $join)=>
                $join->on('predecessor.game_id','=','event.game_id')->whereRaw('predecessor.revision + 1 = event.revision'));
        return $query->whereNotNull('event.actor_id')->where(function(Builder $q) use ($cutoff) {
            $q->where(fn(Builder $q)=>$q->where('event.created_at','<',$cutoff)
                ->whereColumn('predecessor.created_at','<=','event.created_at')
                ->where(fn(Builder $q)=>$q->where(fn(Builder $q)=>$q->where('event.state','rejected')->where('predecessor.state','pending'))
                    ->orWhere(fn(Builder $q)=>$q->where('event.state','recovered')->where('predecessor.state','searching'))
                    ->orWhere(fn(Builder $q)=>$q->where('event.state','withdrawn')->whereIn('predecessor.state',['pending','searching','recovered']))))
                ->orWhere(fn(Builder $q)=>$q->where('event.state','searching')
                    ->where('predecessor.state','pending')->whereColumn('predecessor.created_at','<=','event.created_at')
                    ->whereIn('successor.state',['recovered','withdrawn'])
                    ->whereColumn('successor.created_at','>=','event.created_at')->where('successor.created_at','<',$cutoff))
                ->orWhere(fn(Builder $q)=>$q->where('event.state','pending')
                    ->whereColumn('successor.created_at','>=','event.created_at')
                    ->where(fn(Builder $q)=>$q->where(fn(Builder $q)=>$q
                        ->whereIn('successor.state',['rejected','withdrawn'])->where('successor.created_at','<',$cutoff))
                        ->orWhere(fn(Builder $q)=>$q->where('successor.state','searching')
                            ->whereIn('after_search.state',['recovered','withdrawn'])
                            ->whereColumn('after_search.created_at','>=','successor.created_at')
                            ->where('after_search.created_at','<',$cutoff))));
        })->select('event.id');
    }

    public function assess(Connection $db,string $date): array
    {
        [$hints,$actors]=$this->cutoffs($date);
        $installed=app(LostGamePrivacy::class)->available($db);
        $result=['schema_installed'=>$installed,'as_of'=>$date,'application_timezone'=>config('app.timezone'),
            'hint_terminal_before'=>$hints,'moderation_terminal_before'=>$actors,'cleanup_authorized'=>false,
            'hint_candidates'=>0,'search_actor_candidates'=>0,'proposal_actor_candidates'=>0,'review_actor_candidates'=>0,
            'current_recovery_hint_candidates'=>0];
        if (!$installed) return $result;
        $query=$this->hints($db,$hints);
        $result['hint_candidates']=(clone $query)->count('hint.id');
        $result['search_actor_candidates']=$this->actions($db,$actors)->count('event.id');
        $result['proposal_actor_candidates']=$this->reviews($db,$actors,'proposed_by')->count('review.id');
        $result['review_actor_candidates']=$this->reviews($db,$actors,'reviewed_by')->count('review.id');
        $result['current_recovery_hint_candidates']=$query->whereExists(fn(Builder $q)=>$q
            ->selectRaw('1')->from('lost_game_recovery_reviews as recovery')
            ->whereColumn('recovery.hint_id','hint.id')->whereColumn('recovery.recovered_event_id','terminal.id')
            ->where('recovery.state','approved')->where('terminal.state','recovered')
            ->whereNotExists(fn(Builder $later)=>$later->selectRaw('1')->from('lost_game_search_events as later')
                ->whereColumn('later.game_id','terminal.game_id')->whereColumn('later.revision','>','terminal.revision')))
            ->count('hint.id');
        return $result;
    }
}
