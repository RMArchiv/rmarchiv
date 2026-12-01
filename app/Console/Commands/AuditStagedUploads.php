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
        $stats = $staged->cleanup($apply, now()->subDays(7)->timestamp);
        $this->line(json_encode(['mode' => $apply ? 'apply' : 'report', ...$stats], JSON_THROW_ON_ERROR));

        return $stats['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
