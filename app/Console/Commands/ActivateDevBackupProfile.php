<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BackupDeploymentCheck;
use App\Services\BackupProfileFlagFile;
use App\Services\BackupRestoreEpoch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class ActivateDevBackupProfile extends Command
{
    protected $signature='security:dev-backup-profile
        {--expected-address= : Independently confirmed DEV database IPv4}
        {--expected-hostname= : Independently confirmed DEV database hostname}
        {--enable : Explicit initial activation after operator epoch acknowledgement}
        {--grant= : Grant Backup exclusively to this exact DEV username}
        {--revoke= : Revoke Backup from this exact DEV username}';
    protected $description='Inspect, initially enable or manage the sole DEV Backup grant without credential output';

    public function handle(BackupRestoreEpoch $epochs,BackupDeploymentCheck $check): int
    {
        try {
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
            \Debugbar::disable();
            $address=$this->option('expected-address');
            $hostname=$this->option('expected-hostname');
            if ($this->option('env')!==null || app()->environment('production','testing')
                || !app()->runningInConsole() || base_path()!=='/var/www'
                || app()->environmentFilePath()!=='/var/www/.env' || app()->configurationIsCached()
                || config('app.url')!=='https://dev.rmarchiv.de' || config('app.debug')!==false
                || config('database.default')!=='mysql'
                || trim((string)@file_get_contents(base_path('.git/HEAD')))!=='ref: refs/heads/dev'
                || !is_string($address) || !filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)
                || !is_string($hostname) || !preg_match('/\A[a-zA-Z0-9-]{1,63}\z/',$hostname)) throw new RuntimeException();
            $db=DB::connection('mysql');
            $host=$db->getConfig('host');
            if (!is_string($host) || gethostbyname($host)!==$address || $db->transactionLevel()!==0) throw new RuntimeException();
            $db->disableQueryLog();
            $server=$db->selectOne('SELECT DATABASE() AS db_name, @@hostname AS hostname, VERSION() AS version');
            if ($server->db_name!==$db->getDatabaseName() || $server->hostname!==$hostname
                || !str_contains(strtolower($server->version),'mariadb')) throw new RuntimeException();
            $grant=$this->option('grant');
            $revoke=$this->option('revoke');
            if ((int)(bool)$this->option('enable')+(int)($grant!==null)+(int)($revoke!==null)>1) throw new RuntimeException();
            if ($grant!==null || $revoke!==null) {
                $name=$grant??$revoke;
                if (!is_string($name)) throw new RuntimeException();
                $result=app(\App\Services\DevBackupGrant::class)->change($name,$grant!==null);
                $this->line(json_encode($result,JSON_THROW_ON_ERROR));
                return self::SUCCESS;
            }
            $receipt=$check->inspect($db);
            $matches=$epochs->matches($db);
            $enabled=config('backup.profile_enabled')===true;
            if ($this->option('enable')) {
                if (!BackupDeploymentCheck::allowsInitialActivation($receipt,
                    config('backup.profile_enabled')===false,$matches)) throw new RuntimeException();
                BackupProfileFlagFile::enable(app()->environmentFilePath());
                $this->line(json_encode(['flag_file_updated'=>true,'reload_required'=>true,
                    'epoch_acknowledged'=>true,'promotion_authorized'=>false],JSON_THROW_ON_ERROR));
                return self::SUCCESS;
            }
            // Exact named DEV target, only counts/booleans are returned.
            $targets=\App\Models\User::query()->where('name','ryg')->get(['id','name','banned_at']);
            $target=$targets->count()===1 && $targets->first()->name==='ryg'?$targets->first():null;
            $permission=app(\App\Services\BackupPermission::class);
            $assigned=$target!==null && $permission->assigned($target);
            $lastAudit=$target!==null && ($receipt['schema_complete']??false)
                ? $db->table('backup_permission_audit')->where('target_user_id',$target->id)
                    ->orderByDesc('id')->first(['granted','actor_id']) : null;
            $this->line(json_encode(['profile_enabled'=>$enabled,'epoch_acknowledged'=>$matches,
                'profile_ready'=>$enabled && $matches,'deployment'=>$receipt,
                'ryg_unique_exact'=>$target!==null,'ryg_unbanned'=>$target!==null && !$target->isBanned(),
                'ryg_direct_backup'=>$assigned,
                'ryg_latest_grant_audited'=>$lastAudit!==null && (bool)$lastAudit->granted,
                'only_ryg_granted'=>$assigned
                    && ($receipt['direct_grants']??null)===1 && ($receipt['role_grants']??null)===0,
            ],JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('DEV Backup profile operation refused or failed. Verify state without displaying configuration.');
            return self::FAILURE;
        }
    }
}
