<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\LostGameRetentionAssessment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class AssessLostGameRetention extends Command
{
    protected $signature='privacy:lost-register-retention-assess {--before= : Exclusive calendar date YYYY-MM-DD in application timezone}';
    protected $description='Read-only aggregate lost-register retention assessment, never cleanup';

    public function handle(LostGameRetentionAssessment $assessment): int
    {
        try {
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
            \Debugbar::disable();
            $db=DB::connection();
            $db->disableQueryLog();
            $receipt=$assessment->assess($db,(string)$this->option('before'));
            $this->line(json_encode($receipt,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Lost-register retention assessment refused or failed. No cleanup authorized.');
            return self::FAILURE;
        }
    }
}
