<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PrivacyDatabaseInventory;
use App\Support\DevRestoreRehearsalTarget;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/** Read-only comparison before any synthetic tombstone mutation. */
final class VerifyPrivacyRestoreInventory extends Command
{
    protected $signature = 'privacy:restore-inventory
        {--expected-database= : Separately named disposable DEV clone}
        {--expected-server= : Independently identified clone fingerprint}
        {--source-server= : Independently identified original DEV fingerprint}
        {--expected-revision= : Exact tested dev revision}
        {--expected-table-list= : Independent privileged source table-list SHA-256}
        {--expected-inventory= : Independently retained source inventory SHA-256}
        {--writers-fenced : Operator confirms all clone writers are fenced}';

    protected $description = 'Compare a quarantined disposable DEV clone against independently retained source table evidence';

    public function handle(PrivacyDatabaseInventory $inventory): int
    {
        try {
            if ($this->option('env') !== null || !$this->option('writers-fenced')) {
                throw new RuntimeException('Writer fence required.');
            }
            $target = DevRestoreRehearsalTarget::open(
                (string) $this->option('expected-database'),
                (string) $this->option('expected-server'),
                (string) $this->option('source-server'),
                (string) $this->option('expected-revision'),
            );
            $db = $target->connection();
            if ($db->transactionLevel() !== 0) {
                throw new RuntimeException('Dedicated transaction required.');
            }
            $db->statement('SET TRANSACTION READ ONLY');
            $receipt = $db->transaction(fn () => $inventory->verify(
                $db, (string) $this->option('expected-table-list'),
                (string) $this->option('expected-inventory'),
            ));
            $this->line(json_encode($receipt, JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Restore inventory refused or failed. Keep the restore quarantined.');
            return self::FAILURE;
        }
    }
}
