<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Preserve metadata audit attribution without retaining a deleted account ID.
 * Domain-separated keyed pseudonyms stay private and are not anonymous data.
 */
final class ResourceMetadataActorPrivacy
{
    public const MIGRATION='2026_12_11_060000_pseudonymize_resource_metadata_actors';
    private const TABLE='resource_metadata_claims';
    private const ACTORS=[
        'recorded_by'=>'recorded_by_pseudonym',
        'reviewed_by'=>'reviewed_by_pseudonym',
        'published_by'=>'published_by_pseudonym',
        'withdrawn_by'=>'withdrawn_by_pseudonym',
    ];

    /** Completely pre-metadata schema is allowed. Partial/older claims schemas require a reviewed migration. */
    public function available(Connection $db): bool
    {
        $schema=$db->getSchemaBuilder();
        $present=$schema->hasTable(self::TABLE);
        $names=['2026_12_11_010000_create_resource_metadata_claims',
            '2026_12_11_020000_extend_resource_metadata_history','2026_12_11_030000_extend_resource_tool_metadata_kinds',self::MIGRATION];
        $ledger=$db->table('migrations')->whereIn('migration',$names)
            ->selectRaw('migration, COUNT(*) AS entries')->groupBy('migration')->pluck('entries','migration')->all();
        if (!$present && !$ledger) return false;
        if (!$present || count($ledger)!==count($names) || array_filter($ledger,fn($count)=>(int)$count!==1)
            || array_diff([...array_keys(self::ACTORS),...array_values(self::ACTORS),'publication_verified_at'],
                $schema->getColumnListing(self::TABLE))
            || $db->table('information_schema.TABLES')->where('TABLE_SCHEMA',$db->getDatabaseName())
                ->where('TABLE_NAME',self::TABLE)->value('ENGINE')!=='InnoDB') {
            throw new RuntimeException('Metadata attribution schema requires review.');
        }
        return true;
    }

    private function key(): string
    {
        $key=config('app.key');
        if (!is_string($key) || $key==='') throw new RuntimeException('Metadata attribution key unavailable.');
        if (str_starts_with($key,'base64:')) $key=base64_decode(substr($key,7),true);
        if (!is_string($key) || strlen($key)<32) throw new RuntimeException('Metadata attribution key invalid.');
        return $key;
    }

    public function pseudonym(int $actorId,?Connection $db=null): string
    {
        $db ??= DB::connection('mysql');
        $created=$db->table('users')->where('id',$actorId)->value('created_at');
        if ($actorId<1 || !is_string($created) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/',$created)
            || substr($created,0,10)==='0000-00-00') throw new RuntimeException('Invalid metadata actor identity.');
        return hash_hmac('sha256',"rmarchiv-resource-metadata-actor-v1\0".$actorId."\0".$created,$this->key());
    }

    public function requireNoRawActor(Connection $db,int $actorId): void
    {
        if (!$this->available($db)) return;
        foreach (array_keys(self::ACTORS) as $column) {
            if ($db->table(self::TABLE)->where($column,$actorId)->exists()) {
                throw new RuntimeException('Unresolved raw metadata actor reference.');
            }
        }
    }

    /** Caller holds the common actor lock in the physical deletion transaction. */
    public function pseudonymize(int $actorId,?Connection $db=null): int
    {
        $db ??= DB::connection('mysql');
        if (!$this->available($db)) return 0;
        if ($db->transactionLevel()<1) throw new RuntimeException('Metadata attribution requires a transaction.');
        $pseudonym=$this->pseudonym($actorId,$db);
        $changed=0;
        foreach (self::ACTORS as $actorColumn=>$pseudonymColumn) {
            $rows=$db->table(self::TABLE)->where($actorColumn,$actorId)
                ->select('id',$pseudonymColumn)->lockForUpdate()->lazyById(100);
            foreach ($rows as $row) {
                if ($row->{$pseudonymColumn}!==null) {
                    throw new RuntimeException('Metadata attribution pseudonym conflict.');
                }
                // Do not change the claim's content revision or timestamps.
                $updated=$db->table(self::TABLE)->where('id',$row->id)->where($actorColumn,$actorId)
                    ->update([$actorColumn=>null,$pseudonymColumn=>$pseudonym]);
                if ($updated!==1) throw new RuntimeException('Metadata attribution changed concurrently.');
                $changed++;
            }
        }
        $this->requireNoRawActor($db,$actorId);
        return $changed;
    }
}
