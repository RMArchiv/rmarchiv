<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use RuntimeException;

/** Narrow, internal row targets. No account-wide erasure or external output. */
final class LostGameRetentionEvidence
{
    private const TARGETS=[
        'lost_hint'=>['lost_game_recovery_hints','submitted_by'],
        'lost_action'=>['lost_game_search_events','actor_id'],
        'lost_proposer'=>['lost_game_recovery_reviews','proposed_by'],
        'lost_reviewer'=>['lost_game_recovery_reviews','reviewed_by'],
    ];

    public static function handles(string $scope): bool
    {
        return isset(self::TARGETS[$scope]);
    }

    private function target(string $scope): array
    {
        return self::TARGETS[$scope]??throw new RuntimeException('Invalid retention target.');
    }

    public function row(Connection $db,string $scope,int $id,bool $lock=false): ?object
    {
        [$table]=$this->target($scope);
        if (!app(LostGamePrivacy::class)->available($db)) return null;
        $query=$db->table($table)->where('id',$id);
        if ($lock) $query->lockForUpdate();
        return $query->first(['id','retention_nonce']);
    }

    public function eligible(Connection $db,string $scope,int $id,string $date): bool
    {
        $this->target($scope);
        $policy=app(LostGameRetentionPolicy::class);
        [$hints,$actors]=$policy->cutoffs($date);
        [$query,$alias]=match($scope) {
            'lost_hint'=>[$policy->hints($db,$hints),'hint'],
            'lost_action'=>[$policy->actions($db,$actors),'event'],
            'lost_proposer'=>[$policy->reviews($db,$actors,'proposed_by'),'review'],
            'lost_reviewer'=>[$policy->reviews($db,$actors,'reviewed_by'),'review'],
        };
        return $query->where($alias.'.id',$id)->exists();
    }

    /** Caller locks and verifies incarnation before changing exactly these fields. */
    public function redact(Connection $db,string $scope,object $row): void
    {
        if ($db->transactionLevel()<1) throw new RuntimeException('Retention requires a transaction.');
        [$table,$column]=$this->target($scope);
        $values=[$column=>null];
        if ($scope==='lost_hint') $values['hint']='';
        $db->table($table)->where('id',$row->id)->where('retention_nonce',$row->retention_nonce)->update($values);
    }
}
