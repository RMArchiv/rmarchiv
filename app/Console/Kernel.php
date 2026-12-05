<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        Commands\TruncateTables::class,
        Commands\IndexSearch::class,
        Commands\setReldate::class,
        Commands\setVotes::class,
        Commands\PlayerCreateInfo::class,
        Commands\PlayerRar2Zip::class,
        Commands\PlayerVerifyRarDerivative::class,
        Commands\PlayerReviewIndexSample::class,
        Commands\PlayerReviewHashSample::class,
        Commands\PT::class,
        Commands\TestSearch::class,
        Commands\GetMissingGameFilesCommand::class,
        Commands\AuditAccessDefaults::class,
        Commands\IssueRegistrationInvitation::class,
        Commands\AuditBackupReadiness::class,
        Commands\AuditStagedUploads::class,
        Commands\ExpirePlaySessions::class,
        Commands\CheckArchiveFixity::class,
        Commands\BackfillArchiveFixity::class,
        Commands\MarkInternalQaGame::class,
        Commands\UnmarkInternalQaGame::class,
        Commands\QaDuplicateFixture::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param \Illuminate\Console\Scheduling\Schedule $schedule
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('ban:delete-expired')->everyMinute();
        $schedule->command('debug:missingfiles')->everyFiveMinutes();
        if (config('playtime.maintenance_enabled') === true) {
            $schedule->command('playtime:expire')->everyMinute()->withoutOverlapping(5);
        }
    }

    /**
     * Register the Closure based commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        require base_path('routes/console.php');
    }
}
