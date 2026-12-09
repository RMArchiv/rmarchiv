<?php

namespace App\Console\Commands;

use App\Services\StagedUpload;
use Illuminate\Console\Command;

final class AuditStagedUploads extends Command
{
    public const RETENTION_DAYS = 30;

    protected $signature = 'security:staged-uploads {--apply : Remove unpublished private staged files older than 30 days}
        {--scheduled : Record a private receipt of the scheduled apply}
        {--last-run : Read the last scheduled receipt without running cleanup}';
    protected $description = 'Report expired private staged uploads without exposing file names';

    public function handle(StagedUpload $staged, \App\Services\StagedRetentionReceipt $receipt): int
    {
        $apply = (bool) $this->option('apply');
        $scheduled = (bool) $this->option('scheduled');
        if ($this->option('last-run')) {
            if ($apply || $scheduled) return self::FAILURE;
            try {
                $last = $receipt->read();
                $this->line(json_encode($last ?? ['scheduled'=>false,'reason'=>'no-receipt'], JSON_THROW_ON_ERROR));
                return ($last['success']??false) ? self::SUCCESS : self::FAILURE;
            } catch (\Throwable) {
                $this->error('Scheduled staging receipt unavailable.');
                return self::FAILURE;
            }
        }
        if ($scheduled && !$apply) return self::FAILURE;
        try {
            $stats = $staged->cleanup($apply, now('UTC')->subDays(self::RETENTION_DAYS)->timestamp);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if ($e->getStatusCode() !== 503) {
                throw $e;
            }
            $stats = ['mode'=>$apply ? 'apply' : 'report',
                'inventory_complete'=>false, 'removed'=>0, 'errors'=>1,
                'staging_unavailable'=>true];
            $this->line(json_encode($stats, JSON_THROW_ON_ERROR));
            if ($apply) {
                \Illuminate\Support\Facades\Log::warning('Staged upload cleanup', $stats);
            }
            if ($scheduled) $this->recordReceipt($receipt,$stats);
            return self::FAILURE;
        }
        $stats = ['mode' => $apply ? 'apply' : 'report', ...$stats];
        $this->line(json_encode($stats, JSON_THROW_ON_ERROR));
        if ($apply) {
            // Aggregate counts only. Never log file names, UUIDs or user IDs.
            \Illuminate\Support\Facades\Log::log($stats['errors'] === 0 ? 'info' : 'warning',
                'Staged upload cleanup', $stats);
        }

        if ($scheduled && !$this->recordReceipt($receipt,$stats)) return self::FAILURE;
        return $stats['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function recordReceipt(\App\Services\StagedRetentionReceipt $receipt,array $stats): bool
    {
        try {
            $receipt->write($stats);
            return true;
        } catch (\Throwable) {
            $this->error('Scheduled staging receipt write failed.');
            return false;
        }
    }
}
