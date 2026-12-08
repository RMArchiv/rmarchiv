<?php

namespace App\Console\Commands;

use App\Services\MissingArchiveReport;
use Illuminate\Console\Command;

final class GetMissingGameFilesCommand extends Command
{
    protected $signature = 'debug:missingfiles {--prune-only : Remove expired private report without scanning}';
    protected $description = 'Maintain a short-lived private aggregate archive availability report';

    public function handle(MissingArchiveReport $report): int
    {
        try {
            $result = $report->run((bool) $this->option('prune-only'));
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (\Throwable) {
            // Do not emit database values, paths or exceptions.
            $this->error('Private archive availability report could not be maintained.');
            return self::FAILURE;
        }
    }
}
