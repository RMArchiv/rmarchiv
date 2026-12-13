<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use RuntimeException;

/** Aggregate-only planning evidence; no retention policy or deletion authority. */
final class LostGameRetentionAssessment
{
    public function assess(Connection $db,string $date): array
    {
        $zone=new DateTimeZone((string)config('app.timezone'));
        $cutoff=DateTimeImmutable::createFromFormat('!Y-m-d',$date,$zone);
        if (!$cutoff || $cutoff->format('Y-m-d')!==$date
            || $date>now($zone)->format('Y-m-d') || $date<'2000-01-01') {
            throw new RuntimeException('Invalid retention assessment cutoff.');
        }
        // Match the wall-clock convention of the existing now() writers.
        // Date-only midnight avoids ambiguous DST overlap hours.
        $stamp=$cutoff->format('Y-m-d H:i:s');
        $installed=app(LostGamePrivacy::class)->available($db);
        $receipt=['schema_installed'=>$installed,'cutoff_exclusive'=>$date,
            'application_timezone'=>$zone->getName(),'cleanup_authorized'=>false,
            'hints'=>['total'=>0,'older'=>0,'older_attributed'=>0,'older_redacted'=>0,
                'older_inconsistent'=>0,'older_linked_review'=>0,'older_current_search'=>0,
                'older_current_recovery'=>0],
            'older_actor_references'=>['search'=>0,'proposal'=>0,'review'=>0]];
        if (!$installed) return $receipt;
        $hints=$db->table('lost_game_recovery_hints as hint');
        $older=(clone $hints)->where('hint.created_at','<',$stamp);
        $latest=static fn(Builder $query)=>$query->selectRaw('MAX(last.revision)')
            ->from('lost_game_search_events as last')->whereColumn('last.game_id','event.game_id');
        $linked=static fn(Builder $query)=>$query->selectRaw('1')->from('lost_game_recovery_reviews as review')
            ->whereColumn('review.hint_id','hint.id');
        $receipt['hints']=[
            'total'=>$hints->count(),
            'older'=>(clone $older)->count(),
            'older_attributed'=>(clone $older)->whereNotNull('hint.submitted_by')->where('hint.hint','<>','')->count(),
            'older_redacted'=>(clone $older)->whereNull('hint.submitted_by')->where('hint.hint','')->count(),
            'older_inconsistent'=>(clone $older)->where(fn(Builder $q)=>$q
                ->where(fn(Builder $q)=>$q->whereNull('hint.submitted_by')->where('hint.hint','<>',''))
                ->orWhere(fn(Builder $q)=>$q->whereNotNull('hint.submitted_by')->where('hint.hint','')))->count(),
            'older_linked_review'=>(clone $older)->whereExists($linked)->count(),
            'older_current_search'=>(clone $older)->whereExists(fn(Builder $q)=>$q->selectRaw('1')
                ->from('lost_game_search_events as event')->whereColumn('event.id','hint.search_event_id')
                ->where('event.state','searching')->where('event.revision','=',$latest))->count(),
            'older_current_recovery'=>(clone $older)->whereExists(fn(Builder $q)=>$q->selectRaw('1')
                ->from('lost_game_recovery_reviews as review')
                ->join('lost_game_search_events as event','event.id','=','review.recovered_event_id')
                ->whereColumn('review.hint_id','hint.id')->where('review.state','approved')
                ->where('event.state','recovered')->where('event.revision','=',$latest))->count(),
        ];
        $receipt['older_actor_references']=[
            'search'=>$db->table('lost_game_search_events')->where('created_at','<',$stamp)->whereNotNull('actor_id')->count(),
            'proposal'=>$db->table('lost_game_recovery_reviews')->where('created_at','<',$stamp)->whereNotNull('proposed_by')->count(),
            'review'=>$db->table('lost_game_recovery_reviews')->where('reviewed_at','<',$stamp)->whereNotNull('reviewed_by')->count(),
        ];
        return $receipt;
    }
}
