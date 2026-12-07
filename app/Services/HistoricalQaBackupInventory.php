<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Read-only evidence for a quiesced application database or its isolated restore.
 * Not a backup producer or proof of operator identity/writer quiescence.
 */
final class HistoricalQaBackupInventory
{
    public function identify(string $expectedDatabase, string $expectedServer): object
    {
        if (DB::transactionLevel()!==1 || DB::connection()->getDriverName()!=='mysql') {
            throw new DomainException('Backup inventory requires a dedicated MariaDB read-only transaction.');
        }
        $server=DB::selectOne("SELECT DATABASE() AS db_name, LOWER(SHA2(CONCAT_WS(':', @@hostname, @@port, @@server_id),256)) AS fingerprint, VERSION() AS server_version");
        $database=(string)$server->db_name;
        if ($database!==config('database.connections.mysql.database') || $database!==$expectedDatabase
            || !preg_match('/\A[a-zA-Z0-9_]{1,64}\z/',$database)
            || !hash_equals($expectedServer,(string)$server->fingerprint)
            || !str_contains(strtolower((string)$server->server_version),'mariadb')) {
            throw new DomainException('Backup inventory target differs from independently verified database identity.');
        }
        return $server;
    }

    public function capture(int $owner, array $preview, object $server, bool $allowClassified = false): array
    {
        if (DB::transactionLevel()!==1 || ($preview['changes']!==['games'=>2,'developers'=>2]
                && !($allowClassified && $preview['changes']===['games'=>0,'developers'=>0]))) {
            throw new DomainException('Backup inventory requires the unclassified baseline in a dedicated read-only transaction.');
        }
        $database=(string)$server->db_name;

        // The known application schema consists of base tables. Unknown SQL
        // objects require explicit reconciliation, not a weaker partial receipt.
        $objects=DB::select('SELECT TABLE_NAME AS table_name, TABLE_TYPE AS table_type FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME',[$database]);
        foreach (['ROUTINES'=>'ROUTINE_SCHEMA','TRIGGERS'=>'TRIGGER_SCHEMA','EVENTS'=>'EVENT_SCHEMA'] as $table=>$column) {
            if ((int)DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.$table WHERE $column = ?",[$database])->n!==0) {
                throw new DomainException('Additional database objects require a separately reviewed backup contract.');
            }
        }
        $tables=[];
        foreach ($objects as $object) {
            $name=(string)$object->table_name;
            if ($object->table_type!=='BASE TABLE' || !preg_match('/\A[a-zA-Z0-9_]{1,64}\z/',$name)) {
                throw new DomainException('Unsupported application database object.');
            }
            $identifier='`'.$name.'`';
            $definition=(array)DB::selectOne('SHOW CREATE TABLE '.$identifier);
            $checksum=(array)DB::selectOne('CHECKSUM TABLE '.$identifier.' EXTENDED');
            $value=(string)($checksum['Checksum']??'');
            $sql=$definition['Create Table']??null;
            if (!is_string($sql) || $sql==='' || !preg_match('/\A[0-9]{1,20}\z/',$value)) {
                throw new DomainException('Unable to verify a complete application table.');
            }
            $tables[$name]=[
                'schema_sha256'=>hash('sha256',$sql),
                'checksum'=>$value,
                'rows'=>(int)DB::selectOne('SELECT COUNT(*) AS n FROM '.$identifier)->n,
            ];
        }
        foreach (['migrations','games','developer','games_files','screenshots','internal_qa_audit','internal_qa_developer_audit','qa_duplicate_fixture_events'] as $required) {
            if (!isset($tables[$required])) throw new DomainException('Required application table is missing.');
        }
        foreach (['2026_12_05_010000_create_qa_duplicate_fixture_events_table','2026_12_06_170000_create_internal_qa_developer_audit_table'] as $migration) {
            if (!DB::table('migrations')->where('migration',$migration)->exists()) {
                throw new DomainException('Required audit migration has not run.');
            }
        }

        return [
            'version'=>1,
            'mode'=>'historical-backup-inventory',
            'captured_at'=>now('UTC')->format('Y-m-d\TH:i:s\Z'),
            'database'=>$database,
            'server_fingerprint'=>(string)$server->fingerprint,
            'server_version'=>(string)$server->server_version,
            'owner'=>$owner,
            'preview'=>$preview,
            'tables'=>$tables,
            'media'=>$this->media(),
        ];
    }

    /** Read known originals only. This is a byte comparison, not a media backup. */
    private function media(): array
    {
        $media=[];
        foreach ([
            ['games_files','games','file',HistoricalQaInventory::FILES],
            ['screenshots','screenshots','screenshot',[18673,18674]],
        ] as [$table,$folder,$kind,$ids]) {
            $rows=DB::table($table)->whereIn('id',$ids)->orderBy('id')->get(['id','filename']);
            if ($rows->map(fn ($row)=>(int)$row->id)->all()!==$ids) {
                throw new DomainException('Historical media inventory changed.');
            }
            foreach ($rows as $row) {
                $id=(int)$row->id;
                $path=app(ArchiveDownload::class)->pathOrMissing($row->filename,$folder);
                if ($path===null) {
                    if ($kind!=='file' || $id!==5119) throw new DomainException('Unexpected missing historical original.');
                    $media[$kind.':'.$id]=null;
                    continue;
                }
                if ($kind==='file' && $id===5119) throw new DomainException('Previously missing original requires reconciliation.');
                $media[$kind.':'.$id]=$this->hashOriginal($path);
            }
        }
        return $media;
    }

    private function hashOriginal(string $path): array
    {
        clearstatcache(true,$path);
        $before=lstat($path);
        if (!$before || ($before['mode'] & 0170000)!==0100000
            || $before['size']<=0 || $before['size']>2147483648) {
            throw new DomainException('Historical original is not a supported regular file.');
        }
        $handle=fopen($path,'rb');
        if (!$handle) throw new DomainException('Unable to read historical original.');
        try {
            $opened=fstat($handle);
            $hash=hash_init('sha256');
            $bytes=hash_update_stream($hash,$handle,$before['size']);
            $after=fstat($handle);
            clearstatcache(true,$path);
            $current=lstat($path);
            foreach (['dev','ino','size','mtime','ctime','mode'] as $key) {
                if (!$opened || !$after || !$current || $opened[$key]!==$before[$key]
                    || $after[$key]!==$before[$key] || $current[$key]!==$before[$key]) {
                    throw new DomainException('Historical original changed while reading.');
                }
            }
            if ($bytes!==$before['size']) throw new DomainException('Historical original read incomplete.');
            return ['bytes'=>$bytes,'sha256'=>hash_final($hash)];
        } finally { fclose($handle); }
    }
}
