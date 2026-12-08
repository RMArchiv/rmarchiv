<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\DevRestoreRehearsalTarget;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Offline reconciliation candidate for disposable CI/DEV-clone commands only.
 * Both databases must be quiescent; the checkpoint digest must come from an
 * independently trusted latest source, never the restored backup.
 */
final class PlaytimeRestoreBarrier
{
    private const MAX_ACCOUNTS = 100000;
    private const MAX_BYTES = 32 * 1024 * 1024;
    private ?DevRestoreRehearsalTarget $devTarget=null;

    public static function forDevRehearsal(DevRestoreRehearsalTarget $target): self
    {
        $service=new self();
        $service->devTarget=$target;
        return $service;
    }

    private function database(): Connection
    {
        if ($this->devTarget!==null) {
            $this->devTarget->assertSyntheticAccounts();
            return $this->devTarget->connection();
        }
        $db=DB::connection('mysql');
        if (!app()->runningInConsole() || !app()->environment('testing')
            || getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1'
            || config('database.default')!=='mysql'
            || $db->getDatabaseName()!=='rmarchiv_test'
            || $db->getConfig('username')!=='rmarchiv_test' || $db->getConfig('host')!=='127.0.0.1') {
            throw new RuntimeException('Restore reconciliation is restricted to disposable CI.');
        }
        return $db;
    }

    private function scope(string $scope): void
    {
        if (!preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/',$scope)) {
            throw new RuntimeException('Invalid checkpoint scope.');
        }
    }

    private function number(mixed $value, int $min=0): int
    {
        if ((!is_int($value) && !is_string($value))
            || (string)(int)$value!==(string)$value || (int)$value<$min || (int)$value>=PHP_INT_MAX) {
            throw new RuntimeException('Invalid checkpoint counter.');
        }
        return (int)$value;
    }

    private function noOrphans(Connection $db): void
    {
        // SQL dump imports can temporarily disable foreign-key checks.
        foreach (['play_sessions','user_manual_playtimes','playtime_generations','playtime_community_consents'] as $table) {
            if ($db->table($table)->whereNotIn('user_id',$db->table('users')->select('id'))->exists()) {
                throw new RuntimeException('Orphan playtime ownership. Restore remains quarantined.');
            }
        }
        if ($db->table('play_session_credits')->whereNotIn('session_id',$db->table('play_sessions')->select('id'))->exists()) {
            throw new RuntimeException('Orphan playtime credit. Restore remains quarantined.');
        }
    }

    private function accounts(Connection $db): array
    {
        $rows=$db->table('users as u')
            ->leftJoin('playtime_generations as g','g.user_id','=','u.id')
            ->leftJoin('playtime_community_consents as c','c.user_id','=','u.id')
            ->select('u.id','u.created_at','u.banned_at','g.generation','c.revision as consent_revision')
            ->orderBy('u.id')->limit(self::MAX_ACCOUNTS+1)->lockForUpdate()->get();
        if ($rows->count()>self::MAX_ACCOUNTS) throw new RuntimeException('Checkpoint account limit exceeded.');
        $accounts=[];
        foreach ($rows as $row) {
            $id=$this->number($row->id,1);
            // Existing IDs must never be reused. Unknown legacy identity is a blocker,
            // not permission to guess ownership or silently delete another account.
            if (!is_string($row->created_at) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/',$row->created_at)
                || substr($row->created_at,0,10)==='0000-00-00') {
                throw new RuntimeException('Unverified account identity. Restore remains quarantined.');
            }
            $accounts[$id]=[
                'id'=>$id,
                'identity'=>hash('sha256',"rmarchiv-playtime-restore-v1\0".$id."\0".$row->created_at),
                'generation'=>$this->number($row->generation??0),
                'consent_revision'=>$row->consent_revision===null?null:$this->number($row->consent_revision),
                'suspended'=>$row->banned_at!==null,
            ];
        }
        return $accounts;
    }

    /** Read current state only after stopping all writers. Never includes play history. */
    public function capture(string $scope): string
    {
        $this->scope($scope);
        $db=$this->database();
        return $db->transaction(function () use ($db,$scope) {
            $this->noOrphans($db);
            return json_encode(['version'=>2,'scope'=>$scope,'accounts'=>array_values($this->accounts($db))],JSON_THROW_ON_ERROR);
        });
    }

    private function decode(string $bytes,string $expectedDigest,string $scope): array
    {
        $this->scope($scope);
        if ($bytes==='' || strlen($bytes)>self::MAX_BYTES
            || !preg_match('/\A[0-9a-f]{64}\z/',$expectedDigest)
            || !hash_equals($expectedDigest,hash('sha256',$bytes))) {
            throw new RuntimeException('Missing or invalid independently trusted checkpoint.');
        }
        try {
            $data=json_decode($bytes,true,8,JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new RuntimeException('Invalid checkpoint format.');
        }
        if (!is_array($data) || array_keys($data)!==['version','scope','accounts']
            || $data['version']!==2 || $data['scope']!==$scope
            || !is_array($data['accounts']) || !array_is_list($data['accounts'])
            || count($data['accounts'])>self::MAX_ACCOUNTS) {
            throw new RuntimeException('Invalid checkpoint scope or version.');
        }
        $accounts=[];
        $last=0;
        foreach ($data['accounts'] as $row) {
            if (!is_array($row) || array_keys($row)!==['id','identity','generation','consent_revision','suspended']
                || !is_int($row['id']) || $row['id']<=$last || !is_string($row['identity'])
                || !preg_match('/\A[0-9a-f]{64}\z/',$row['identity'])
                || !is_int($row['generation']) || !is_bool($row['suspended'])
                || ($row['consent_revision']!==null && !is_int($row['consent_revision']))) {
                throw new RuntimeException('Invalid checkpoint account record.');
            }
            $last=$this->number($row['id'],1);
            $this->number($row['generation']);
            if ($row['consent_revision']!==null) $this->number($row['consent_revision']);
            $accounts[$last]=$row;
        }
        return $accounts;
    }

    /** A sealed deletion checkpoint must actually advance or remove an identity. */
    public function tombstones(string $before,string $after,string $scope): int
    {
        $old=$this->decode($before,hash('sha256',$before),$scope);
        $new=$this->decode($after,hash('sha256',$after),$scope);
        $erased=array_keys(array_diff_key($old,$new));
        foreach ($new as $id=>$row) {
            $previous=$old[$id]??null;
            if ($previous===null || !hash_equals($previous['identity'],$row['identity'])
                || $previous['generation']>$row['generation']
                || $previous['suspended']!==$row['suspended']
                || ($previous['consent_revision']!==null && ($row['consent_revision']===null
                    || $previous['consent_revision']>$row['consent_revision']))) {
                throw new RuntimeException('Divergent checkpoint transition. Restore remains quarantined.');
            }
            if ($row['generation']>$previous['generation']) $erased[]=$id;
        }
        if ($erased===[]) throw new RuntimeException('No verified erasure tombstone in checkpoint transition.');
        // A counter alone is not proof of actual erasure. The quiesced
        // source clone must no longer contain the affected time or consent.
        $db=$this->database();
        $this->noOrphans($db);
        foreach (array_chunk($erased,500) as $ids) {
            if ($db->table('play_sessions')->whereIn('user_id',$ids)->exists()
                || $db->table('user_manual_playtimes')->whereIn('user_id',$ids)->exists()
                || $db->table('playtime_community_consents')->whereIn('user_id',$ids)->where('enabled',true)->exists()) {
                throw new RuntimeException('Erasure tombstone has surviving source data. Restore remains quarantined.');
            }
        }
        return count($erased);
    }

    /**
     * Reconcile a quarantined restored copy in a single transaction.
     * The receipt is NOT permission to promote a restored database.
     */
    public function reconcile(string $bytes,string $expectedDigest,string $scope): array
    {
        $db=$this->database();
        $current=$this->decode($bytes,$expectedDigest,$scope);
        return $db->transaction(function () use ($db,$current) {
            $this->noOrphans($db);
            $restored=$this->accounts($db);
            $receipt=['purged_accounts'=>0,'missing_accounts'=>0,'preserved_accounts'=>0,
                'revoked_consents'=>0,'closed_sessions'=>0,'promotion_authorized'=>false];
            foreach ($restored as $id=>$old) {
                $latest=$current[$id]??null;
                if ($latest!==null && (!hash_equals($latest['identity'],$old['identity'])
                    || $old['generation']>$latest['generation']
                    || ($old['consent_revision']!==null && ($latest['consent_revision']===null
                        || $old['consent_revision']>$latest['consent_revision'])))) {
                    throw new RuntimeException('Divergent identity or stale checkpoint. Restore remains quarantined.');
                }
                // Never silently reinstate access or remove a current suspension on restore.
                // The ban history and its operator review are outside this service.
                if ($latest!==null && $latest['suspended']!==$old['suspended']) {
                    throw new RuntimeException('Suspension differs from current evidence. Restore remains quarantined.');
                }
                $missing=$latest===null;
                if ($missing || $old['generation']<$latest['generation']) {
                    $db->table('play_sessions')->where('user_id',$id)->delete(); // credit cascade
                    $db->table('user_manual_playtimes')->where('user_id',$id)->delete();
                    $receipt['purged_accounts']++;
                    if ($missing) $receipt['missing_accounts']++;
                } else {
                    $receipt['preserved_accounts']++;
                    $receipt['closed_sessions']+=$db->table('play_sessions')->where('user_id',$id)
                        ->whereIn('state',['active','paused'])->update(['state'=>'superseded','updated_at'=>now()]);
                }
                // Invalidate pre-restore capabilities, including clients which knew
                // the latest generation. No history or duration is reconstructed.
                $generation=$this->number(($latest['generation']??$old['generation'])+1);
                $db->table('playtime_generations')->updateOrInsert(['user_id'=>$id],['generation'=>$generation]);
                $consent=$db->table('playtime_community_consents')->where('user_id',$id);
                if ($missing) {
                    $consent->delete();
                } elseif ($old['consent_revision']!==null || $latest['consent_revision']!==null) {
                    // Restored consent is never sufficient to re-enable publication.
                    $revision=$this->number(max($old['consent_revision']??0,$latest['consent_revision']??0)+1);
                    $db->table('playtime_community_consents')->updateOrInsert(['user_id'=>$id],[
                        'enabled'=>false,'policy_version'=>CommunityPlaytimeConsent::POLICY_VERSION,
                        'revision'=>$revision,'changed_at'=>now(),
                    ]);
                    $receipt['revoked_consents']++;
                }
            }
            app(BackupRestoreEpoch::class)->quarantine($db);
            $this->noOrphans($db);
            return $receipt;
        });
    }
}
