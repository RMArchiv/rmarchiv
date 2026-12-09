<?php

namespace App\Console\Commands;

use App\Services\StagedUpload;
use Illuminate\Console\Command;

final class AuditStagedUploads extends Command
{
    public const RETENTION_DAYS = 30;

    protected $signature = 'security:staged-uploads {--apply : Remove unpublished private staged files older than 30 days}';
    protected $description = 'Report expired private staged uploads without exposing file names';

    public function handle(StagedUpload $staged): int
    {
        $apply = (bool) $this->option('apply');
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
            return self::FAILURE;
        }
        $stats = ['mode' => $apply ? 'apply' : 'report', ...$stats];
        $this->line(json_encode($stats, JSON_THROW_ON_ERROR));
        if ($apply) {
            // Aggregate counts only. Never log file names, UUIDs or user IDs.
            \Illuminate\Support\Facades\Log::log($stats['errors'] === 0 ? 'info' : 'warning',
                'Staged upload cleanup', $stats);
        }

        return $stats['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
