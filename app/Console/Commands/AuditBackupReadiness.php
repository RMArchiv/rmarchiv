<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

final class AuditBackupReadiness extends Command
{
    protected $signature = 'security:backup-readiness';
    protected $description = 'Check whether backup download authentication is configured without displaying credentials';

    public function handle(): int
    {
        $token = config('services.backup_download.token');
        if (!is_string($token) || strlen($token) < 32) {
            $this->warn('Backup download: not configured or invalid configuration.');
            return self::FAILURE;
        }
        $this->info('Backup download: service credential configured. External client compatibility not verified.');
        return self::SUCCESS;
    }
}
