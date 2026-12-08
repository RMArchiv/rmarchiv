<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\InternalQaCommandEnvironment;
use App\Services\PrivacyDatabaseInventory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** Read-only DEV source inspection; never a backup or maintenance authorization. */
final class PlaytimeBackupPreflight extends Command
{
    protected $signature='privacy:backup-preflight
        {--expected-address= : Independently verified DEV database container IPv4}
        {--expected-hostname= : Independently verified DEV database container hostname}
        {--expected-server= : Independently verified DEV server fingerprint}
        {--quiesced-inventory : Operator confirms all source writers are fenced}
        {--expected-table-list= : Independent privileged source table-list SHA-256}
        {--nontransactional : List non-InnoDB table names and aggregate write metadata only}';
    protected $description='Inspect DEV backup consistency and restore identity prerequisites without exposing credentials or rows';

    public function handle(): int
    {
        try {
            if ($this->option('env')!==null || InternalQaCommandEnvironment::refusal()!==null
                || app()->environment('testing') || config('app.url')!=='https://dev.rmarchiv.de'
                || config('database.default')!=='mysql' || DB::transactionLevel()!==0) {
                throw new RuntimeException('Unsupported backup source.');
            }
            $inventoryRequested=$this->option('quiesced-inventory');
            $tablePin=$this->option('expected-table-list');
            if ($inventoryRequested ? (!is_string($tablePin)||!preg_match('/\A[a-f0-9]{64}\z/',$tablePin)||$this->option('expected-server')===null) : $tablePin!==null) {
                throw new RuntimeException('Inventory requires independent source and table pins and external writer fencing.');
            }
            $address=$this->option('expected-address');
            $hostname=$this->option('expected-hostname');
            $host=config('database.connections.mysql.host');
            if (!is_string($address)||filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)===false
                || !is_string($hostname)||!preg_match('/\A[a-zA-Z0-9-]{1,63}\z/',$hostname)
                || !is_string($host)||gethostbyname($host)!==$address) {
                throw new RuntimeException('Unverified DEV network target.');
            }
            $db=DB::connection('mysql');
            $server=$db->selectOne("SELECT DATABASE() AS db_name, @@hostname AS hostname, LOWER(SHA2(CONCAT_WS(':', @@hostname, @@port, @@server_id),256)) AS fingerprint, VERSION() AS version");
            $pin=$this->option('expected-server');
            if ($server->db_name!==$db->getDatabaseName() || $server->hostname!==$hostname
                || !str_contains(strtolower((string)$server->version),'mariadb')
                || ($pin!==null&&(!is_string($pin)||!preg_match('/\A[a-f0-9]{64}\z/',$pin)
                    || !hash_equals($pin,(string)$server->fingerprint)))) {
                throw new RuntimeException('Unverified backup source.');
            }
            $db->statement('SET TRANSACTION READ ONLY');
            $result=$db->transaction(function () use ($db,$server,$inventoryRequested,$tablePin) {
                $rows=$db->select('SELECT ENGINE AS engine, COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_TYPE=? GROUP BY ENGINE ORDER BY ENGINE',[$server->db_name,'BASE TABLE']);
                $engines=[];
                foreach ($rows as $row) {
                    if (!is_string($row->engine)||!preg_match('/\A[A-Za-z0-9_]+\z/',$row->engine)) throw new RuntimeException('Unknown storage engine.');
                    $engines[$row->engine]=(int)$row->n;
                }
                if (!$engines) throw new RuntimeException('Empty application schema.');
                $required=['users','play_sessions','play_session_credits','user_manual_playtimes','playtime_generations','playtime_community_consents'];
                foreach ($required as $table) {
                    if (!(int)$db->selectOne('SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND TABLE_TYPE=?',[$server->db_name,$table,'BASE TABLE'])->n) {
                        throw new RuntimeException('Required privacy table missing.');
                    }
                }
                $invalid=(int)$db->table('users')->whereNull('created_at')
                    ->orWhereRaw("CAST(created_at AS CHAR) LIKE '0000-00-00%'")->count();
                $orphans=0;
                foreach (array_diff($required,['users','play_session_credits']) as $table) {
                    $orphans+=$db->table($table)->whereNotIn('user_id',$db->table('users')->select('id'))->count();
                }
                $orphans+=$db->table('play_session_credits')->whereNotIn('session_id',$db->table('play_sessions')->select('id'))->count();
                $objects=[];
                foreach (['VIEWS'=>'TABLE_SCHEMA','ROUTINES'=>'ROUTINE_SCHEMA','TRIGGERS'=>'TRIGGER_SCHEMA','EVENTS'=>'EVENT_SCHEMA'] as $table=>$column) {
                    $objects[strtolower($table)]=(int)$db->selectOne("SELECT COUNT(*) AS n FROM information_schema.$table WHERE $column=?",[$server->db_name])->n;
                }
                // No SHOW GRANTS output (which may include authentication material).
                $grantee="CONCAT(QUOTE(SUBSTRING_INDEX(CURRENT_USER(),'@',1)),'@',QUOTE(SUBSTRING_INDEX(CURRENT_USER(),'@',-1)))";
                $globalReload=(int)$db->selectOne("SELECT COUNT(*) AS n FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=$grantee AND PRIVILEGE_TYPE='RELOAD'")->n>0;
                $nontransactional=[];
                if ($this->option('nontransactional')) {
                    foreach ($db->select("SELECT TABLE_NAME AS name, ENGINE AS engine, UPDATE_TIME AS updated_at FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_TYPE='BASE TABLE' AND ENGINE<>'InnoDB' ORDER BY TABLE_NAME",[$server->db_name]) as $table) {
                        if (!preg_match('/\A[a-zA-Z0-9_]{1,64}\z/',(string)$table->name)) throw new RuntimeException('Unexpected table identifier.');
                        $nontransactional[]=['table'=>$table->name,'engine'=>$table->engine,'last_update'=>$table->updated_at];
                    }
                }
                return ($this->option('nontransactional')?['nontransactional_tables'=>$nontransactional]:[]) + ['server_fingerprint'=>(string)$server->fingerprint,'base_tables'=>array_sum($engines),'engines'=>$engines,'visible_sql_objects'=>$objects,
                    'application_account_global_reload'=>$globalReload,
                    'unverified_account_identities'=>$invalid,'orphan_playtime_rows'=>$orphans,
                    'single_transaction_sufficient_for_visible_base_tables'=>array_keys($engines)===['InnoDB'],
                    'backup_created'=>false,'promotion_authorized'=>false]
                    + ($inventoryRequested ? app(PrivacyDatabaseInventory::class)->capture($db,$tablePin) : []);
            });
            $this->line(json_encode($result,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Backup preflight refused or failed. No backup or mutation performed.');
            return self::FAILURE;
        }
    }
}
