<?php

namespace App\Console\Commands;

use App\Services\StagedUpload;
use Illuminate\Console\Command;

final class AuditStagedUploads extends Command
{
    protected $signature = 'security:staged-uploads {--apply : Remove expired private staged files after retention approval}';
    protected $description = 'Report expired private staged uploads without exposing file names';

    public function handle(StagedUpload $staged): int
    {
        $apply = (bool) $this->option('apply');
        try {
            $stats = $staged->cleanup($apply, now()->subDays(7)->timestamp);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if ($e->getStatusCode() !== 503) {
                throw $e;
            }
            $this->line(json_encode(['mode'=>$apply ? 'apply' : 'report',
                'inventory_complete'=>false, 'removed'=>0, 'errors'=>1,
                'staging_unavailable'=>true], JSON_THROW_ON_ERROR));
            return self::FAILURE;
        }
        $this->line(json_encode(['mode' => $apply ? 'apply' : 'report', ...$stats], JSON_THROW_ON_ERROR));

        return $stats['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
