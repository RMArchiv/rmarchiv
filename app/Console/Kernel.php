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
        Commands\PlayerAssessIndexBudget::class,
        Commands\PlayerAssessZipBudget::class,
        Commands\PlayerReviewHashSample::class,
        Commands\PlayerAssessHashMetadata::class,
        Commands\PT::class,
        Commands\TestSearch::class,
        Commands\GetMissingGameFilesCommand::class,
        Commands\AssessArchiveAvailability::class,
        Commands\AuditAccessDefaults::class,
        Commands\AuditResourceLibraryReadiness::class,
        Commands\ManageResourceMediaQaFixtures::class,
        Commands\ManageResourceIngressQaFixture::class,
        Commands\ManageGameCreditQaFixture::class,
        Commands\IssueRegistrationInvitation::class,
        Commands\AuditBackupReadiness::class,
        Commands\PruneBackupPermissionAudit::class,
        Commands\AcknowledgeBackupRestore::class,
        Commands\ActivateDevBackupProfile::class,
        Commands\CreateDatabaseBackup::class,
        Commands\ProfileDatabaseWrites::class,
        Commands\AuditStagedUploads::class,
        Commands\AuditHistoricalMedia::class,
        Commands\BindHistoricalMedia::class,
        Commands\CopyHistoricalMessageMedia::class,
        Commands\DevStagedUploadProbe::class,
        Commands\ExpirePlaySessions::class,
        Commands\CheckArchiveFixity::class,
        Commands\BackfillArchiveFixity::class,
        Commands\RecurringArchiveFixity::class,
        Commands\ArchiveCapacityHealth::class,
        Commands\MarkInternalQaGame::class,
        Commands\UnmarkInternalQaGame::class,
        Commands\QaDuplicateFixture::class,
        Commands\InstallDevMvQaFixture::class,
        Commands\DevPrivacyDeliveryFixture::class,
        Commands\DevArchiveLifecycleFixture::class,
        Commands\RehearseHistoricalQa::class,
        Commands\VerifyHistoricalQaBackup::class,
        Commands\TransferHistoricalQaDev::class,
        Commands\RehearsePlaytimeRestore::class,
        Commands\ReconcileDatabaseJournal::class,
        Commands\RehearseDatabaseJournalFixture::class,
        Commands\RehearseSyntheticRestoreFixture::class,
        Commands\AssessPrivacyRetention::class,
        Commands\AssessLostGameRetention::class,
        Commands\PlaytimeBackupPreflight::class,
        Commands\VerifyPrivacyRestoreInventory::class,
        Commands\PrivacyOfflineInventory::class,
        Commands\PrivacyBackupEnvelopeCommand::class,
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
        // Explicit dedicated DEV worker mode. Invalid context fails closed,
        // never falls through to the ordinary maintenance schedule.
        if (getenv(\App\Support\DevStagedRetentionSchedule::FLAG) !== false) {
            \App\Support\DevStagedRetentionSchedule::register($schedule);
            return;
        }
        // The default web container is not a supported fixity worker.
        if (config('preservation.fixity_recurring_enabled') === true
            && config('preservation.fixity_enabled') === true
            && \App\Services\ArchiveFixity::workerEnvironmentReady()) {
            $schedule->command('archive:recurring-fixity')->everyFiveMinutes()->timezone('UTC');
        }
        $schedule->command('security:prune-backup-audit')->dailyAt('03:15')->timezone('UTC')->withoutOverlapping(60);
        // Owner-approved retention, shared staging mutex also covers uploads and publish.
        $schedule->command('security:staged-uploads --apply --scheduled')->dailyAt('03:30')->timezone('UTC')->withoutOverlapping(60);
        $schedule->command('ban:delete-expired')->everyMinute();
        $schedule->command('debug:missingfiles')->hourly()->withoutOverlapping(60);
        $schedule->command('debug:missingfiles --prune-only')->everyFiveMinutes()->withoutOverlapping(5);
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
