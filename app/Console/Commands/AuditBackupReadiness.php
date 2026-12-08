<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\BackupTokens;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AuditBackupReadiness extends Command
{
    protected $signature = 'security:backup-readiness';
    protected $description = 'Check personal Backup credential readiness without displaying credentials';

    public function handle(): int
    {
        if (config('backup.profile_enabled')!==true) {
            $this->warn('Backup download: disabled.');
            return self::FAILURE;
        }
        if (!BackupTokens::enabled()) {
            $this->warn('Backup download: restore epoch not acknowledged.');
            return self::FAILURE;
        }
        try {
            if (!Schema::hasColumns('users',['backup_token_hash','backup_token_created_at','backup_token_last_used_at'])
                || !Schema::hasTable('backup_permission_audit')) {
                $this->warn('Backup download: schema not ready.');
                return self::FAILURE;
            }
            $ready=DB::table('users')->whereNull('banned_at')
                ->whereNotNull('backup_token_created_at')
                ->whereRaw("BINARY backup_token_hash REGEXP '^[a-f0-9]{64}$'")
                ->whereExists(function ($query) {
                    $query->selectRaw('1')->from('permission_user as pu')
                        ->join('user_permissions as p','p.id','=','pu.permission_id')
                        ->whereColumn('pu.user_id','users.id')->where('pu.user_type',User::class)
                        ->where('p.name','backup');
                })->exists();
        } catch (\Throwable) {
            $this->warn('Backup download: readiness check failed.');
            return self::FAILURE;
        }
        if (!$ready) {
            $this->warn('Backup download: no active authorized credential.');
            return self::FAILURE;
        }
        $this->info('Backup download: active authorized credential exists. External client compatibility not verified.');
        return self::SUCCESS;
    }
}
