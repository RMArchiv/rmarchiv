<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\HistoricalMediaInventory;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;

final class AuditHistoricalMedia extends Command
{
    protected $signature = 'security:audit-historical-media {--limit=1000000 : Maximum total rows to scan}
        {--check-files : Reconcile flat attachment directory metadata without opening files}
        {--mixed-review : Individually review mixed candidates without changing delivery}';
    protected $description = 'Read-only aggregate inventory of historical attachment reference candidates (DEV or isolated tests)';

    public function handle(HistoricalMediaInventory $inventory): int
    {
        $limit=filter_var($this->option('limit'), FILTER_VALIDATE_INT, [
            'options'=>['min_range'=>1,'max_range'=>HistoricalMediaInventory::MAX_ROWS],
        ]);
        if ($limit===false || InternalQaCommandEnvironment::refusal()!==null
            || app()->environment('production') || $this->option('env')!==null
            || (!app()->environment('testing') && config('app.url')!=='https://dev.rmarchiv.de')) {
            $this->error('Historical media inventory refused.');
            return self::FAILURE;
        }
        try {
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
            \Debugbar::disable();
            \DB::connection()->disableQueryLog();
            if ($this->option('mixed-review')) {
                $report=$inventory->mixedReview($limit);
                $this->line(json_encode($report,JSON_THROW_ON_ERROR));
                return $report['complete']?self::SUCCESS:self::FAILURE;
            }
            $report=$inventory->report($limit,(bool)$this->option('check-files'));
            $this->line(json_encode($report,JSON_THROW_ON_ERROR));
            return $report['scan_complete'] && ($report['files']['complete']??true) ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable) {
            // Never disclose actual text, candidate names, IDs, queries or paths.
            $this->error('Historical media inventory incomplete.');
            return self::FAILURE;
        }
    }
}
