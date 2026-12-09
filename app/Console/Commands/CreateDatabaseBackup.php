<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class CreateDatabaseBackup extends Command
{
    protected $signature='db:backup
        {--expected-address= : Independently confirmed DEV database IPv4}
        {--expected-hostname= : Independently confirmed DEV database hostname}
        {--preconversion-myisam : Owner-approved DEV first backup only, MyISAM consistency not guaranteed}
        {--row-counts : Read-only current InnoDB table counts and schema fingerprint}
        {--migration-check : Read-only aggregate check of the initial unarmed Backup deployment}
        {--verify= : Verify an existing backup ID}
        {--restore-check : Import only into an empty isolated CI restore service}
        {--restore-media-registry : Recover a missing registry from a verified version 2 bundle}
        {--registry-sha256= : Independently retained current registry SHA-256, never an old backup pin}
        {--prune : Explicitly remove expired verified bundles from this dedicated directory}';
    protected $description='Create or verify a private MariaDB logical backup (explicit DEV exception only for static MyISAM)';

    public function handle(DatabaseBackup $backup): int
    {
        $stage='context';
        try {
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
            \Debugbar::disable();
            $ci=app()->environment('testing') && getenv('GITHUB_ACTIONS')==='true'
                && getenv('RMARCHIV_TEST_ISOLATED')==='1';
            $dev=!app()->environment('production','testing') && config('app.url')==='https://dev.rmarchiv.de'
                && trim((string)@file_get_contents(base_path('.git/HEAD')))==='ref: refs/heads/dev';
            if ($this->option('env')!==null || (!$ci && !$dev) || config('database.default')!=='mysql'
                || config('app.debug')!==false || !app()->runningInConsole()) throw new RuntimeException();
            $db=DB::connection('mysql');
            $host=$db->getConfig('host');
            if ($ci) {
                if ($host!=='127.0.0.1' || $db->getDatabaseName()!=='rmarchiv_test'
                    || $db->getConfig('username')!=='rmarchiv_test' || (int)$db->getConfig('port')!==3306) throw new RuntimeException();
            } else {
                $address=$this->option('expected-address');
                $hostname=$this->option('expected-hostname');
                if (!is_string($host) || !is_string($address) || !filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)
                    || gethostbyname($host)!==$address || !is_string($hostname)
                    || !preg_match('/\A[a-zA-Z0-9-]{1,63}\z/',$hostname)) throw new RuntimeException();
            }
            $db->disableQueryLog();
            $stage='database identity';
            $server=$db->selectOne('SELECT DATABASE() AS db_name, @@hostname AS hostname, VERSION() AS version');
            if ($server->db_name!==$db->getDatabaseName() || !str_contains(strtolower($server->version),'mariadb')
                || (!$ci && $server->hostname!==$hostname) || $db->transactionLevel()!==0) throw new RuntimeException();
            $verify=$this->option('verify');
            $restore=$this->option('restore-check');
            $mediaRestore=(bool)$this->option('restore-media-registry');
            $mediaPin=$this->option('registry-sha256');
            $prune=$this->option('prune');
            $preconversion=(bool)$this->option('preconversion-myisam');
            $counts=(bool)$this->option('row-counts');
            $migrationCheck=(bool)$this->option('migration-check');
            if (($mediaRestore && (!is_string($verify) || $restore || $prune || $preconversion || $counts || $migrationCheck
                    || !is_string($mediaPin) || !preg_match('/\A[0-9a-f]{64}\z/',$mediaPin)))
                || (!$mediaRestore && $mediaPin!==null)
                || ($restore && (!$ci || !is_string($verify))) || ($prune && ($restore || $verify!==null))
                || ($preconversion && ($restore || $prune || $verify!==null))
                || ($counts && ($preconversion || $restore || $prune || $verify!==null))
                || ($migrationCheck && ($counts || $preconversion || $restore || $prune || $verify!==null))) throw new RuntimeException();
            if ($migrationCheck) {
                $stage='read-only initial deployment check';
                $inventory=$backup->inventory($db);
                if (!DatabaseBackup::consistent($inventory)) throw new RuntimeException();
                $receipt=app(\App\Services\BackupDeploymentCheck::class)->inspect($db);
                $this->line(json_encode($receipt,JSON_THROW_ON_ERROR));
                return $receipt['unarmed']?self::SUCCESS:self::FAILURE;
            }
            if ($counts) {
                $stage='read-only count inventory';
                $inventory=$backup->inventory($db);
                if (!DatabaseBackup::consistent($inventory)) throw new RuntimeException();
                $pin=$backup->schemaPin($db,$inventory['tables']);
                $db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $db->statement('SET TRANSACTION READ ONLY');
                $rows=$db->transaction(function () use ($db,$inventory) {
                    $rows=[];
                    foreach ($inventory['tables'] as $table) $rows[$table]=(int)$db->table($table)->count();
                    return $rows;
                });
                if ($inventory!==$backup->inventory($db) || !hash_equals($pin,$backup->schemaPin($db,$inventory['tables']))) throw new RuntimeException();
                $this->line(json_encode(['database'=>$db->getDatabaseName(),'version'=>$server->version,
                    'observed_at'=>gmdate('Y-m-d\\TH:i:s\\Z'),'tables'=>count($rows),
                    'schema_sha256'=>$pin,'rows'=>$rows,'total_rows'=>array_sum($rows)],JSON_THROW_ON_ERROR));
                return self::SUCCESS;
            }
            if ($prune) {
                $stage='retention';
                $this->line(json_encode(['pruned'=>$backup->prune($db->getDatabaseName())],JSON_THROW_ON_ERROR));
                return self::SUCCESS;
            }
            if ($mediaRestore) {
                $stage='private registry recovery';
                $created=$backup->restoreMediaRegistry($verify,$db->getDatabaseName(),$mediaPin);
                $this->line(json_encode(['registry_verified'=>true,'registry_created'=>$created,'promotion_authorized'=>false],JSON_THROW_ON_ERROR));
                return self::SUCCESS;
            }
            if ($verify!==null) {
                $stage='verification';
                $m=$backup->verify((string)$verify);
                if ($m['database']!==$db->getDatabaseName()) throw new RuntimeException();
                if ($restore) {
                    $stage='isolated restore';
                    $config=$db->getConfig();
                    $config['database']='rmarchiv_backup_restore';
                    $config['port']=3307;
                    config(['database.connections.backup_restore_ci'=>$config]);
                    unset($config);
                    $target=DB::connection('backup_restore_ci');
                    try {$backup->restoreCheck((string)$verify,$db,$target);}
                    finally {DB::purge('backup_restore_ci');config(['database.connections.backup_restore_ci'=>null]);}
                }
            } else {
                $stage='engine and object inventory';
                $inventory=$backup->inventory($db);
                if (!$preconversion && !DatabaseBackup::consistent($inventory)) {
                    $this->line(json_encode(['backup_created'=>false,'base_tables'=>count($inventory['tables']),
                        'engines'=>$inventory['engines'],'visible_sql_objects'=>$inventory['objects'],
                        'reason'=>'single-transaction consistency not established'],JSON_THROW_ON_ERROR));
                    return self::FAILURE;
                }
                $stage='private dump and verification';
                $m=$backup->create($db,$inventory,$preconversion);
            }
            unset($m['table_names']);
            $this->line(json_encode($m+['verified'=>true,'isolated_restore_verified'=>(bool)$restore,
                'historical_media_policy_verified'=>$m['version']===2],JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            // Fixed stage only: never print or report a subprocess, SQL exception,
            // connection config, stderr, stack trace or dump contents.
            $this->error('Database backup refused or failed at '.$stage.'.');
            return self::FAILURE;
        }
    }
}
