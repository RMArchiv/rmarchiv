<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Bounded candidate. No runtime entry point until operational acceptance. */
final class LostGameRetentionBatch
{
    public const MAX_TARGETS=10;

    public function run(string $date,int $limit,int $sequence,string $digest): array
    {
        if (config('preservation.lost_game_retention_enabled')!==true
            || $limit<1 || $limit>self::MAX_TARGETS || $sequence<0
            || !preg_match('/\A[a-f0-9]{64}\z/',$digest)) {
            throw new RuntimeException('Retention batch prerequisites missing.');
        }
        $db=DB::connection('mysql');
        $policy=app(LostGameRetentionPolicy::class);
        [$hints,$actors]=$policy->cutoffs($date);
        if (!app(LostGamePrivacy::class)->available($db)) {
            throw new RuntimeException('Retention schema not installed.');
        }
        $journal=app(DatabaseErasureJournal::class);
        $journal->requireTransactionalScope('account',$db);
        return $db->transaction(function () use ($db,$journal,$policy,$date,$limit,$sequence,$digest,$hints,$actors) {
            // Serialize batches with the independent restore marker. The
            // journal lock also fences concurrent account erasure appends.
            if (!app(BackupRestoreEpoch::class)->matches($db,true)) {
                throw new RuntimeException('Retention restore gate closed.');
            }
            $head=$journal->head($journal->snapshot());
            if ($head!==['sequence'=>$sequence,'digest'=>$digest]) {
                throw new RuntimeException('Retention journal head changed.');
            }
            $queries=[
                'lost_hint'=>[$policy->hints($db,$hints),'hint.id'],
                'lost_action'=>[$policy->actions($db,$actors),'event.id'],
                'lost_proposer'=>[$policy->reviews($db,$actors,'proposed_by'),'review.id'],
                'lost_reviewer'=>[$policy->reviews($db,$actors,'reviewed_by'),'review.id'],
            ];
            $counts=array_fill_keys(array_keys($queries),0);
            $remaining=$limit;
            foreach ($queries as $scope=>[$query,$column]) {
                if ($remaining===0) break;
                $ids=$query->orderBy($column)->limit($remaining)->pluck($column);
                foreach ($ids as $id) {
                    // Recheck the exact candidate under its row lock.
                    if (!$journal->redactRetention($scope,(int)$id,$date)) {
                        throw new RuntimeException('Retention candidate changed.');
                    }
                    $counts[$scope]++;
                    $remaining--;
                }
            }
            $newHead=$journal->head($journal->snapshot());
            if ($newHead['sequence']!==$sequence+$limit-$remaining) {
                throw new RuntimeException('Retention journal batch mismatch.');
            }
            return ['as_of'=>$date,'limit'=>$limit,'redacted'=>$limit-$remaining,
                'scopes'=>$counts,'head'=>$newHead,'promotion_authorized'=>false];
        },3);
    }
}
