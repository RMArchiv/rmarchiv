<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class PruneBackupPermissionAudit extends Command
{
    protected $signature='security:prune-backup-audit';
    protected $description='Delete only expired Backup permission audit events';

    public function handle(): int
    {
        $days=config('backup.audit_retention_days');
        // Validate before touching the database; never silently coerce invalid
        // configuration or permit a zero-day accidental purge.
        if ((!is_int($days) && (!is_string($days) || !ctype_digit($days)))
            || (int)$days<1 || (int)$days>3650) {
            $this->error('Invalid Backup audit retention.');
            return self::FAILURE;
        }
        try {
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
            \Debugbar::disable();
            if (!Schema::hasTable('backup_permission_audit')) {
                $this->info('Backup audit schema not installed; no changes.');
                return self::SUCCESS;
            }
            // Match the application-local timestamp convention of recordChange.
            // Exactly 90 days old (at the default) is retained until older.
            $cutoff=now()->subDays((int)$days);
            $removed=0;
            do {
                $ids=DB::table('backup_permission_audit')->where('created_at','<',$cutoff)
                    ->orderBy('id')->limit(1000)->pluck('id');
                if ($ids->isEmpty()) break;
                $removed+=DB::table('backup_permission_audit')->whereIn('id',$ids)
                    ->where('created_at','<',$cutoff)->delete();
            } while ($ids->count()===1000);
            $this->info('Expired Backup audit events removed: '.$removed);
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Backup audit cleanup failed.');
            return self::FAILURE;
        }
    }
}
