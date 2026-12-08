<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Independent deployment epoch + database acknowledgement.
 * Never auto-acknowledge a restored database or generate an epoch inside it.
 */
final class BackupRestoreEpoch
{
    public static function external(): ?string
    {
        $value=config('backup.restore_epoch');
        return is_string($value)&&preg_match('/\A[a-f0-9]{64}\z/',$value)===1?$value:null;
    }

    public function matches(Connection $db,bool $lock=false): bool
    {
        $external=self::external();
        if ($external===null) return false;
        try {
            $query=$db->table('backup_restore_epoch')->useWritePdo()->where('id',1);
            if ($lock) $query->lockForUpdate();
            $row=$query->first(['epoch','cleared_at']);
            return $row!==null && $row->cleared_at!==null && is_string($row->epoch)
                && hash_equals($external,$row->epoch);
        } catch (Throwable) {
            return false;
        }
    }

    public function requireReady(bool $lock=false): void
    {
        abort_unless(config('backup.profile_enabled')===true && $this->matches(DB::connection(),$lock),403);
    }

    /** In a fenced restore, invalidate all credentials and leave the gate closed. */
    public function quarantine(Connection $db): int
    {
        $schema=$db->getSchemaBuilder();
        $columns=array_keys(BackupTokens::emptyMetadata());
        $present=0;
        if ($schema->hasTable('users')) {
            foreach ($columns as $column) $present+=(int)$schema->hasColumn('users',$column);
        }
        $epoch=$schema->hasTable('backup_restore_epoch');
        if (!$present && !$epoch) return 0; // older pre-feature backup
        if ($present!==count($columns)) throw new RuntimeException('Partial Backup credential schema.');
        return $db->transaction(function () use ($db,$epoch) {
            if ($epoch) {
                $row=$db->table('backup_restore_epoch')->where('id',1)->lockForUpdate()->first(['id']);
                if (!$row) throw new RuntimeException('Backup epoch marker missing.');
                // Retain the prior generation so an unchanged deployment value
                // cannot acknowledge the quarantine again.
                $db->table('backup_restore_epoch')->where('id',1)->update(['cleared_at'=>null]);
            }
            return $db->table('users')->where(function ($query) {
                foreach (array_keys(BackupTokens::emptyMetadata()) as $column) $query->orWhereNotNull($column);
            })->update(BackupTokens::emptyMetadata());
        });
    }

    /** Explicit acknowledgement after independent epoch rotation and grant review. */
    public function acknowledge(Connection $db): int
    {
        $external=self::external();
        if (config('backup.profile_enabled')!==false || $external===null
            || !$db->getSchemaBuilder()->hasColumns('users',array_keys(BackupTokens::emptyMetadata()))
            || !$db->getSchemaBuilder()->hasTable('backup_restore_epoch')) {
            throw new RuntimeException('Backup activation prerequisites missing.');
        }
        return $db->transaction(function () use ($db,$external) {
            $row=$db->table('backup_restore_epoch')->where('id',1)->lockForUpdate()->first(['epoch']);
            if (!$row || (is_string($row->epoch)&&hash_equals($external,$row->epoch))) {
                throw new RuntimeException('Fresh external Backup epoch required.');
            }
            $count=$this->quarantine($db);
            $remaining=$db->table('users')->where(function ($query) {
                foreach (array_keys(BackupTokens::emptyMetadata()) as $column) $query->orWhereNotNull($column);
            })->exists();
            if ($remaining) throw new RuntimeException('Backup credential invalidation incomplete.');
            $db->table('backup_restore_epoch')->where('id',1)->update(['epoch'=>$external,'cleared_at'=>now()]);
            return $count;
        });
    }
}
