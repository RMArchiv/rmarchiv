<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use RuntimeException;
use Throwable;

/** Forward-only, narrowly scoped legacy engine migration. No row contents in receipts. */
final class PlayerInnoDBConversion
{
    private const TABLES=['player_file_gamefile_rel','player_file_hashes'];

    private static function require(bool $ok): void
    {
        if (!$ok) throw new RuntimeException('Player engine conversion validation failed.');
    }

    private function inspect(Connection $db,string $table): array
    {
        $meta=$db->selectOne('SELECT ENGINE AS engine, DATA_LENGTH AS data_bytes, INDEX_LENGTH AS index_bytes, UPDATE_TIME AS updated_at FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND TABLE_TYPE=?',[$db->getDatabaseName(),$table,'BASE TABLE']);
        self::require($meta!==null && in_array($meta->engine,['MyISAM','InnoDB'],true));
        $indexes=array_map(fn($r)=>(array)$r,$db->select('SELECT INDEX_NAME AS name, NON_UNIQUE AS non_unique, SEQ_IN_INDEX AS sequence_no, COLUMN_NAME AS column_name, SUB_PART AS prefix_length, COLLATION AS direction, INDEX_TYPE AS type FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX',[$db->getDatabaseName(),$table]));
        $columns=array_map(fn($r)=>(array)$r,$db->select('SELECT COLUMN_NAME AS name, COLUMN_TYPE AS type, IS_NULLABLE AS nullable, COLUMN_DEFAULT AS default_value, EXTRA AS extra, CHARACTER_SET_NAME AS charset, COLLATION_NAME AS collation_name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$db->getDatabaseName(),$table]));
        $primary=array_values(array_filter($indexes,fn($i)=>strtoupper($i['name'])==='PRIMARY'));
        self::require(count($primary)===1 && $primary[0]['column_name']==='id'
            && array_reduce($indexes,fn($ok,$i)=>$ok&&$i['type']==='BTREE',true));
        // Bound memory and operational scope. Existing DEV tables total ~160 KiB.
        $bytes=(int)$meta->data_bytes+(int)$meta->index_bytes;
        $count=(int)$db->table($table)->count();
        self::require($bytes<=16777216 && $count<=100000);
        $hash=hash_init('sha256');$seen=0;
        foreach ($db->table($table)->orderBy('id')->cursor() as $row) {
            hash_update($hash,serialize((array)$row)."\0");
            $seen++;
        }
        self::require($seen===$count);
        return ['engine'=>$meta->engine,'bytes'=>$bytes,'rows'=>$count,'last_update'=>$meta->updated_at,
            'columns'=>$columns,'indexes'=>$indexes,'content_sha256'=>hash_final($hash)];
    }

    private function devReceipt(Connection $db,array $before): void
    {
        $address=getenv('RMARCHIV_ENGINE_EXPECTED_ADDRESS');
        $host=getenv('RMARCHIV_ENGINE_EXPECTED_HOSTNAME');
        $id=getenv('RMARCHIV_ENGINE_BACKUP_ID');
        $sha=getenv('RMARCHIV_ENGINE_BACKUP_SHA256');
        $server=$db->selectOne('SELECT DATABASE() AS db_name, @@hostname AS hostname, VERSION() AS version');
        self::require(!app()->environment('production','testing') && config('app.url')==='https://dev.rmarchiv.de'
            && config('app.debug')===false
            && trim((string)@file_get_contents(base_path('.git/HEAD')))==='ref: refs/heads/dev'
            && is_string($address) && filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)!==false
            && is_string($db->getConfig('host')) && gethostbyname($db->getConfig('host'))===$address
            && is_string($host) && $server->hostname===$host && $server->db_name===$db->getDatabaseName()
            && str_contains(strtolower($server->version),'mariadb')
            && is_string($id) && is_string($sha) && preg_match('/\A[a-f0-9]{64}\z/',$sha)===1);
        $m=app(DatabaseBackup::class)->verify($id);
        $end=strtotime($m['completed_at']??'');
        self::require($m['database']===$db->getDatabaseName() && hash_equals($sha,$m['sha256'])
            && $m['consistency']==='single-transaction-innodb-myisam-assumed-static'
            && $m['tables']===92 && $end!==false && $end<=time() && $end>=time()-3600
            && app(DatabaseBackup::class)->inventory($db)===['tables'=>$m['table_names'],'engines'=>['InnoDB'=>90,'MyISAM'=>2],'objects'=>0]
            && hash_equals($m['schema_sha256'],app(DatabaseBackup::class)->schemaPin($db,$m['table_names'])));
        foreach ($m['nontransactional_tables'] as $row) {
            self::require($before[$row['table']]['rows']===$row['rows']
                && $before[$row['table']]['last_update']===$row['last_update']);
        }
    }

    public function run(Connection $db): array
    {
        try {
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
            \Debugbar::disable();
            $db->disableQueryLog();
            self::require($db->getDriverName()==='mysql' && $db->transactionLevel()===0);
            $before=[];
            foreach (self::TABLES as $table) $before[$table]=$this->inspect($db,$table);
            $engines=array_column($before,'engine');
            if ($engines===['InnoDB','InnoDB']) return ['state'=>'already-innodb'];
            // Mixed partial DDL is never automatically resumed or reversed.
            self::require($engines===['MyISAM','MyISAM']);
            $ci=app()->environment('testing') && getenv('GITHUB_ACTIONS')==='true'
                && getenv('RMARCHIV_TEST_ISOLATED')==='1' && $db->getDatabaseName()==='rmarchiv_test'
                && $db->getConfig('host')==='127.0.0.1' && (int)$db->getConfig('port')===3306
                && $db->getConfig('username')==='rmarchiv_test';
            if (!$ci) $this->devReceipt($db,$before);
            $previous=(int)$db->selectOne('SELECT @@SESSION.lock_wait_timeout AS seconds')->seconds;
            self::require($previous>0);
            $db->statement('SET SESSION lock_wait_timeout=5');
            try {
                $report=[];
                foreach (self::TABLES as $table) {
                    self::require($this->inspect($db,$table)===$before[$table]);
                    $db->statement('ALTER TABLE '.$table.' ENGINE=InnoDB');
                    $after=$this->inspect($db,$table);
                    foreach (['rows','columns','indexes','content_sha256'] as $key) {
                        self::require($before[$table][$key]===$after[$key]);
                    }
                    self::require($after['engine']==='InnoDB');
                    $report[$table]=['before_engine'=>'MyISAM','after_engine'=>'InnoDB',
                        'before_rows'=>$before[$table]['rows'],'after_rows'=>$after['rows'],
                        'before_bytes'=>$before[$table]['bytes'],'after_bytes'=>$after['bytes'],
                        'btree_indexes'=>count(array_unique(array_column($after['indexes'],'name'))),
                        'columns_indexes_content_unchanged'=>true];
                }
                return ['state'=>'converted','tables'=>$report];
            } finally {
                $db->statement('SET SESSION lock_wait_timeout='.$previous);
            }
        } catch (Throwable) {
            // DDL may have partially applied. Never retry automatically.
            throw new RuntimeException('Player engine conversion refused or failed. Inspect actual engines before any retry.');
        }
    }
}
