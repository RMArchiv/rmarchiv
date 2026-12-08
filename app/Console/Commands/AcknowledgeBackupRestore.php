<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BackupRestoreEpoch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class AcknowledgeBackupRestore extends Command
{
    protected $signature='security:backup-reset-after-restore
        {--expected-address= : Independently confirmed DEV database IPv4}
        {--expected-hostname= : Independently confirmed DEV database hostname}
        {--writers-fenced : Operator confirms all writers are stopped or fenced}
        {--grants-reviewed : Operator confirms current direct grants and account status reviewed}';
    protected $description='Invalidate all Backup credentials and acknowledge a fresh external restore epoch';

    public function handle(BackupRestoreEpoch $epochs): int
    {
        try {
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
            \Debugbar::disable();
            $ci=app()->environment('testing') && getenv('GITHUB_ACTIONS')==='true'
                && getenv('RMARCHIV_TEST_ISOLATED')==='1';
            $dev=!app()->environment('production','testing') && config('app.url')==='https://dev.rmarchiv.de'
                && trim((string)@file_get_contents(base_path('.git/HEAD')))==='ref: refs/heads/dev';
            if ($this->option('env')!==null || (!$ci && !$dev) || !app()->runningInConsole()
                || config('app.debug')!==false || config('database.default')!=='mysql'
                || config('backup.profile_enabled')!==false || !$this->option('writers-fenced')
                || !$this->option('grants-reviewed')) throw new RuntimeException();
            $db=DB::connection('mysql');
            $host=$db->getConfig('host');
            if ($ci) {
                if ($host!=='127.0.0.1' || (int)$db->getConfig('port')!==3306
                    || $db->getDatabaseName()!=='rmarchiv_test' || $db->getConfig('username')!=='rmarchiv_test') {
                    throw new RuntimeException();
                }
            } else {
                $address=$this->option('expected-address');
                $hostname=$this->option('expected-hostname');
                if (!is_string($host) || !is_string($address) || !filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)
                    || gethostbyname($host)!==$address || !is_string($hostname)
                    || !preg_match('/\A[a-zA-Z0-9-]{1,63}\z/',$hostname)) throw new RuntimeException();
            }
            $db->disableQueryLog();
            $server=$db->selectOne('SELECT DATABASE() AS db_name, @@hostname AS hostname, VERSION() AS version');
            if ($server->db_name!==$db->getDatabaseName() || !str_contains(strtolower($server->version),'mariadb')
                || (!$ci && $server->hostname!==$hostname) || $db->transactionLevel()!==0) throw new RuntimeException();
            $engines=$db->select("SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME IN ('users','backup_restore_epoch')",[$server->db_name]);
            if (count($engines)!==2 || array_filter($engines,fn($row)=>$row->engine!=='InnoDB')) throw new RuntimeException();
            $count=$epochs->acknowledge($db);
            $this->line(json_encode(['credentials_invalidated'=>$count,'epoch_acknowledged'=>true,
                'profile_enabled'=>false,'promotion_authorized'=>false],JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Backup restore acknowledgement refused or failed. Keep the feature disabled.');
            return self::FAILURE;
        }
    }
}
