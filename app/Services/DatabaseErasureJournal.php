<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Minimal, same-database append-only tombstones. An acknowledged DB erasure
 * and its journal event commit together. The journal must be retained OUTSIDE
 * any older backup that is about to be imported; this is not a freshness oracle.
 */
final class DatabaseErasureJournal
{
    public const TABLE='privacy_erasure_journal';
    public const MAX_ROWS=100000;
    private const ZERO='0000000000000000000000000000000000000000000000000000000000000000';
    private const FIELDS=['sequence','account_ref','identity','scope','generation','recorded_epoch','previous_digest','digest'];

    private function key(): string
    {
        $key=config('app.key');
        if (!is_string($key) || $key==='') throw new RuntimeException('Journal authentication key unavailable.');
        if (str_starts_with($key,'base64:')) $key=base64_decode(substr($key,7),true);
        if (!is_string($key) || strlen($key)<32) throw new RuntimeException('Journal authentication key invalid.');
        return hash_hmac('sha256','rmarchiv-db-erasure-journal-v1',$key,true);
    }

    private function integer(mixed $value,int $min=0): int
    {
        if ((!is_int($value)&&!is_string($value)) || (string)(int)$value!==(string)$value
            || (int)$value<$min || (int)$value>=PHP_INT_MAX) {
            throw new RuntimeException('Invalid journal counter.');
        }
        return (int)$value;
    }

    /** Only the initial migration creates this unique authenticated origin. */
    public function newGenesis(): array
    {
        $row=['sequence'=>0,'account_ref'=>0,'identity'=>bin2hex(random_bytes(32)),'scope'=>'genesis',
            'generation'=>0,'recorded_epoch'=>0,'previous_digest'=>self::ZERO];
        $row['digest']=$this->digest($row);
        return $row;
    }

    public function identity(object $row): string
    {
        $id=$this->integer($row->id,1);
        $created=$row->created_at;
        if (!is_string($created) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/',$created)
            || substr($created,0,10)==='0000-00-00') throw new RuntimeException('Unverified journal account identity.');
        return hash_hmac('sha256',"identity\0".$id."\0".$created,$this->key());
    }

    private function digest(array $row): string
    {
        unset($row['digest']);
        return hash_hmac('sha256',json_encode($row,JSON_THROW_ON_ERROR),$this->key());
    }

    private function normalize(array $row): array
    {
        if (array_keys($row)!==self::FIELDS) throw new RuntimeException('Invalid journal event shape.');
        foreach (['sequence','account_ref','generation','recorded_epoch'] as $name) {
            $row[$name]=$this->integer($row[$name]);
        }
        foreach (['identity','previous_digest','digest'] as $name) {
            if (!is_string($row[$name])||!preg_match('/\A[a-f0-9]{64}\z/',$row[$name])) {
                throw new RuntimeException('Invalid journal digest.');
            }
        }
        if ($row['sequence']===0) {
            if ($row['account_ref']!==0 || $row['identity']===self::ZERO || $row['scope']!=='genesis'
                || $row['generation']!==0 || $row['recorded_epoch']!==0
                || $row['previous_digest']!==self::ZERO || !hash_equals($this->digest($row),$row['digest'])) {
                throw new RuntimeException('Invalid journal genesis.');
            }
        } elseif ((!in_array($row['scope'],['playtime','p04','account'],true) && !LostGameRetentionEvidence::handles($row['scope']))
            || (LostGameRetentionEvidence::handles($row['scope']) && $row['generation']!==1)
            || $row['account_ref']<1 || $row['generation']<1 || $row['recorded_epoch']<1
            || !hash_equals($this->digest($row),$row['digest'])) {
            throw new RuntimeException('Invalid journal event authentication.');
        }
        return $row;
    }

    /** Serialize every append against a permanent genesis lock in the same DB transaction. */
    private function lock(Connection $db): void
    {
        if ($db->getDriverName()!=='mysql'||$db->transactionLevel()<1) {
            throw new RuntimeException('Journal requires a database transaction.');
        }
        $row=$db->table(self::TABLE)->where('sequence',0)->lockForUpdate()->first(self::FIELDS);
        if (!$row||$this->normalize((array)$row)['sequence']!==0) {
            throw new RuntimeException('Journal genesis unavailable.');
        }
    }

    /** Check the real schema before any destructive operation, not after deleting rows. */
    public function requireTransactionalScope(string $scope,?\Illuminate\Database\Connection $connection=null): void
    {
        $db=$connection ?? DB::connection('mysql');
        $tables=[self::TABLE,'users','play_sessions','play_session_credits','user_manual_playtimes',
            'playtime_generations','playtime_community_consents'];
        if (in_array($scope,['p04','account'],true)) {
            array_push($tables,'user_game_states','games_savegames','revisions','content_attachments','user_list_items','user_lists');
            if (app(LostGamePrivacy::class)->available($db)) {
                $tables[]='lost_game_recovery_hints';
                if ($scope==='account') array_push($tables,'lost_game_search_events','lost_game_recovery_reviews');
            }
        }
        if ($scope==='account') {
            array_push($tables,'user_settings','user_role_user','permission_user','sessions','user_online','password_resets','backup_permission_audit');
            if (app(ResourceMetadataActorPrivacy::class)->available($db)) $tables[]='resource_metadata_claims';
        }
        $engines=$db->table('information_schema.TABLES')->where('TABLE_SCHEMA',$db->getDatabaseName())
            ->whereIn('TABLE_NAME',$tables)->pluck('ENGINE','TABLE_NAME')->all();
        foreach ($tables as $table) {
            if (($engines[$table]??null)!=='InnoDB') {
                throw new RuntimeException('Erasure journal requires transactional scope tables.');
            }
        }
    }

    /** Genesis consumes one row; no append may make a snapshot oversized. */
    private function requireAppendCapacity(int $sequence): void
    {
        if ($sequence>=self::MAX_ROWS-1) throw new RuntimeException('Journal capacity exceeded.');
    }

    /** Caller holds the common account lock and is performing an actual erasure. */
    public function append(User $actor,string $scope,int $generation): void
    {
        $db=DB::connection('mysql');
        $this->lock($db);
        if (!in_array($scope,['playtime','p04','account'],true)||$generation<1) {
            throw new RuntimeException('Invalid journal erasure event.');
        }
        $account=$db->table('users')->where('id',$actor->id)->lockForUpdate()->first(['id','created_at']);
        if (!$account) throw new RuntimeException('Journal subject missing.');
        $last=$this->normalize((array)$db->table(self::TABLE)->orderByDesc('sequence')->lockForUpdate()->first(self::FIELDS));
        $this->requireAppendCapacity($last['sequence']);
        $row=['sequence'=>$this->integer($last['sequence']+1,1),'account_ref'=>(int)$account->id,
            'identity'=>$this->identity($account),'scope'=>$scope,'generation'=>$this->integer($generation,1),
            'recorded_epoch'=>$this->integer(now()->timestamp,1),'previous_digest'=>$last['digest']];
        $row['digest']=$this->digest($row);
        $db->table(self::TABLE)->insert($row);
    }

    private function retentionIdentity(string $scope,object $row): string
    {
        $id=$this->integer($row->id,1);
        $nonce=$row->retention_nonce;
        if (!LostGameRetentionEvidence::handles($scope) || !is_string($nonce)
            || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/',$nonce)) {
            throw new RuntimeException('Unverified retention row identity.');
        }
        return hash_hmac('sha256',"retention-row-v1\0".$scope."\0".$id."\0".$nonce,$this->key());
    }

    /** Internal candidate primitive. No scheduled or runtime entry point. */
    public function redactRetention(string $scope,int $id,string $date): bool
    {
        $db=DB::connection('mysql');
        $this->requireTransactionalScope('account',$db);
        $evidence=app(LostGameRetentionEvidence::class);
        return $db->transaction(function () use ($db,$evidence,$scope,$id,$date) {
            $target=$evidence->row($db,$scope,$id,true);
            if (!$target || !$evidence->eligible($db,$scope,$id,$date)) return false;
            // Authenticate the full retained chain before irreversible redaction.
            $chain=$this->snapshot();
            $last=$chain[array_key_last($chain)];
            $this->requireAppendCapacity($last['sequence']);
            // For these four scopes account_ref is strictly a register row ID,
            // not a user ID. generation=1 is a fixed format discriminator.
            $row=['sequence'=>$this->integer($last['sequence']+1,1),'account_ref'=>$this->integer($id,1),
                'identity'=>$this->retentionIdentity($scope,$target),'scope'=>$scope,'generation'=>1,
                'recorded_epoch'=>$this->integer(now()->timestamp,1),'previous_digest'=>$last['digest']];
            $row['digest']=$this->digest($row);
            $evidence->redact($db,$scope,$target);
            $db->table(self::TABLE)->insert($row);
            return true;
        },3);
    }

    /** Exact incarnation check before any offline replay writes. */
    private function retentionTarget(Connection $db,array $event,bool $lock=false): ?object
    {
        $row=app(LostGameRetentionEvidence::class)->row($db,$event['scope'],$event['account_ref'],$lock);
        if ($row && !hash_equals($this->retentionIdentity($event['scope'],$row),$event['identity'])) {
            throw new RuntimeException('Restore retention identity mismatch or reuse.');
        }
        return $row;
    }

    /** Validate every authenticated link, including the immutable genesis. */
    public function validate(array $rows): array
    {
        if (!array_is_list($rows)||count($rows)<1||count($rows)>self::MAX_ROWS) {
            throw new RuntimeException('Invalid or oversized journal chain.');
        }
        $previous=self::ZERO;
        $normalized=[];
        foreach ($rows as $sequence=>$raw) {
            if (!is_array($raw)) throw new RuntimeException('Invalid journal record.');
            $row=$this->normalize($raw);
            if ($row['sequence']!==$sequence||!hash_equals($previous,$row['previous_digest'])) {
                throw new RuntimeException('Journal sequence or ancestry mismatch.');
            }
            $normalized[]=$row;
            $previous=$row['digest'];
        }
        return $normalized;
    }

    /** Capture under the append lock; callers must separately fence all writers before restore. */
    public function snapshot(): array
    {
        $db=DB::connection('mysql');
        return $db->transaction(function () use ($db) {
            $this->lock($db);
            return $this->validate($db->table(self::TABLE)->orderBy('sequence')->limit(self::MAX_ROWS+1)
                ->lockForUpdate()->get(self::FIELDS)->map(fn($row)=>(array)$row)->all());
        });
    }

    public function head(array $rows): array
    {
        $last=$rows[array_key_last($rows)];
        return ['sequence'=>$last['sequence'],'digest'=>$last['digest']];
    }

    /** No mutation: the older restored journal must be an exact prefix of the separately retained latest chain. */
    public function plan(array $older,array $latest,int $sequence,string $digest): array
    {
        $older=$this->validate($older);
        $latest=$this->validate($latest);
        $head=$this->head($latest);
        if ($sequence<1||$head!==['sequence'=>$sequence,'digest'=>$digest]||count($older)>=count($latest)) {
            throw new RuntimeException('Latest independent journal evidence missing, stale or not newer.');
        }
        foreach ($older as $index=>$row) {
            if ($row!==$latest[$index]) throw new RuntimeException('Restored journal is not a prefix of current evidence.');
        }
        return array_slice($latest,count($older));
    }

    /**
     * Apply the authenticated suffix in a fenced restore. The entire identity
     * and generation plan is checked before any write. P04 media cleanup is
     * intentionally not an SQL transaction; a partial failure requires a
     * fresh restore of the original pinned backup, never promotion.
     */
    public function reapply(\App\Support\JournalRestoreContext $context,array $latest,int $sequence,string $digest): array
    {
        $db=$context->connection();
        $context->configureStorage();
        if ($db->transactionLevel()!==0) throw new RuntimeException('Dedicated restore connection required.');
        $this->requireTransactionalScope('account',$db);
        // Preflight optional favorite storage before applying any journal event.
        // An older schema may omit both migration and table; an inconsistent
        // table must not be discovered after a preceding playtime mutation.
        $hasFavorites=ResourceFavoriteSchema::available($db);
        $hasCollections=ResourceCollectionSchema::available($db);
        if ($hasCollections && $db->table(ResourceCollectionSchema::ITEMS)
            ->whereNotIn('collection_id',$db->table(ResourceCollectionSchema::COLLECTIONS)->select('id'))->exists()) {
            throw new RuntimeException('Unresolved orphan resource collection membership.');
        }
        $older=$this->snapshot();
        $suffix=$this->plan($older,$latest,$sequence,$digest);
        $generations=[];
        $missing=[];
        $removed=[];
        foreach ($suffix as $event) {
            if (LostGameRetentionEvidence::handles($event['scope'])) {
                $this->retentionTarget($db,$event);
                continue;
            }
            $id=$event['account_ref'];
            $row=$db->table('users')->where('id',$id)->first(['id','created_at']);
            if (!$row) {
                foreach (['play_sessions','user_manual_playtimes','playtime_generations','playtime_community_consents',
                    'user_game_states','games_savegames','user_lists','user_list_items','content_attachments',
                    ...($hasFavorites?[ResourceFavoriteSchema::TABLE]:[]),
                    ...($hasCollections?[ResourceCollectionSchema::COLLECTIONS]:[])] as $table) {
                    if ($db->table($table)->where('user_id',$id)->exists()) {
                        throw new RuntimeException('Unresolved orphan restore ownership.');
                    }
                }
                app(ResourceMetadataActorPrivacy::class)->requireNoRawActor($db,$id);
                app(LostGamePrivacy::class)->requireNoRawActor($db,$id);
                $missing[$id]=true;
                continue;
            }
            if (!hash_equals($this->identity($row),$event['identity'])||isset($removed[$id])) {
                throw new RuntimeException('Restore identity mismatch or reuse.');
            }
            $current=$generations[$id]??(int)($db->table('playtime_generations')->where('user_id',$id)->value('generation')??0);
            if ($event['scope']==='account') {
                if ($current>$event['generation']) throw new RuntimeException('Divergent restore account generation.');
                $removed[$id]=true;
            } elseif ($current>=$event['generation']) {
                throw new RuntimeException('Divergent restore generation.');
            }
            $generations[$id]=$event['generation'];
        }
        $receipt=['journal_events'=>count($suffix),'playtime'=>0,'p04'=>0,'accounts'=>0,'absent'=>0,'promotion_authorized'=>false];
        foreach ($suffix as $event) {
            if (LostGameRetentionEvidence::handles($event['scope'])) {
                $db->transaction(function () use ($db,$event) {
                    $target=$this->retentionTarget($db,$event,true);
                    if ($target) app(LostGameRetentionEvidence::class)->redact($db,$event['scope'],$target);
                });
                $receipt['retention']=($receipt['retention']??0)+1;
                continue;
            }
            $id=$event['account_ref'];
            if (isset($missing[$id])) {$receipt['absent']++;continue;}
            $actor=User::findOrFail($id);
            $current=app(PlaytimeGeneration::class)->current($actor);
            if ($event['scope']==='account') {
                app(IsolatedAccountErasure::class)->replayErasure($actor,$current,$context);
                $receipt['accounts']++;
                continue;
            }
            if ($event['scope']==='p04') {
                app(P04Privacy::class)->replayErasure($actor,$current,$context);
            } else {
                $db->transaction(function () use ($db,$actor,$context,$current) {
                    $fresh=User::query()->lockForUpdate()->findOrFail($actor->id);
                    $context->actor($fresh);
                    app(PlaytimeGeneration::class)->advance($fresh,$current);
                    app(CommunityPlaytimeConsent::class)->revokeForErasure($fresh);
                    $db->table('play_sessions')->where('user_id',$fresh->id)->delete();
                    $db->table('user_manual_playtimes')->where('user_id',$fresh->id)->delete();
                });
            }
            $db->table('playtime_generations')->where('user_id',$id)->update(['generation'=>$event['generation']]);
            $receipt[$event['scope']]++;
        }
        // A backup may have been taken after the DB part of P04 erasure but
        // before attachment cleanup. Only the original owned pending rows
        // are eligible; do not erase data created after a prior tombstone.
        foreach ($latest as $event) {
            if ($event['scope']!=='p04') continue;
            $row=$db->table('users')->where('id',$event['account_ref'])->first(['id','created_at']);
            if ($row && hash_equals($this->identity($row),$event['identity'])) {
                app(P04Privacy::class)->replayPendingCleanup(User::findOrFail($row->id),$context);
            }
        }
        // Invalidate all pre-restore playtime clients and restored public
        // consent, including accounts not affected by the deletion events.
        $db->transaction(function () use ($db,$context,$latest,$sequence,$digest) {
            foreach ($db->table('users')->orderBy('id')->lockForUpdate()->get(['id']) as $row) {
                $actor=User::findOrFail($row->id);
                $context->actor($actor);
                $current=app(PlaytimeGeneration::class)->current($actor);
                app(PlaytimeGeneration::class)->advance($actor,$current);
                app(CommunityPlaytimeConsent::class)->revokeForErasure($actor);
                $db->table('play_sessions')->where('user_id',$row->id)->whereIn('state',['active','paused'])
                    ->update(['state'=>'superseded','updated_at'=>now()]);
            }
            app(BackupRestoreEpoch::class)->quarantine($db);
            $this->install($context,$latest,$sequence,$digest);
        });
        if ($this->head($this->snapshot())!==['sequence'=>$sequence,'digest'=>$digest]) {
            throw new RuntimeException('Restored journal head differs from current evidence.');
        }
        return $receipt;
    }

    /**
     * Install the retained suffix only AFTER successful offline replay.
     * Exact prefix and head are rechecked with the append lock. Caller uses a
     * verified isolated restore context; this method never replaces rows.
     */
    private function install(\App\Support\JournalRestoreContext $context,array $latest,int $sequence,string $digest): void
    {
        $db=$context->connection();
        $db->transaction(function () use ($db,$latest,$sequence,$digest) {
            $this->lock($db);
            $older=$this->validate($db->table(self::TABLE)->orderBy('sequence')->limit(self::MAX_ROWS+1)
                ->get(self::FIELDS)->map(fn($row)=>(array)$row)->all());
            $suffix=$this->plan($older,$latest,$sequence,$digest);
            foreach (array_chunk($suffix,200) as $chunk) $db->table(self::TABLE)->insert($chunk);
        });
    }
}
