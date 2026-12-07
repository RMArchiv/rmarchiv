<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\HistoricalQaBackupEvidence;
use DomainException;
use Illuminate\Console\Command;
use Throwable;

final class VerifyHistoricalQaBackup extends Command
{
    protected $signature = 'qa:verify-historical-backup {directory : Canonical private evidence directory outside the repository}
        {--expected-source=} {--expected-database=} {--expected-owner=} {--expected-revision=} {--receipt-sha256=}';
    protected $description = 'Verify fresh historical QA backup/restore evidence offline without authorizing any write';

    public function handle(HistoricalQaBackupEvidence $verifier): int
    {
        $owner = $this->option('expected-owner');
        if ($this->option('env') !== null || !is_string($owner) || !ctype_digit($owner)
            || (int)$owner < 1 || (string)(int)$owner !== $owner) {
            $this->error('Independent numeric owner and default environment required.');
            return self::INVALID;
        }
        try {
            $result = $verifier->verify((string)$this->argument('directory'), (string)$this->option('expected-source'),
                (string)$this->option('expected-database'), (int)$owner, (string)$this->option('expected-revision'),
                (string)$this->option('receipt-sha256'));
            $this->line(json_encode($result,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (DomainException $error) {
            $this->error('Backup evidence rejected: '.$error->getMessage());
        } catch (Throwable) {
            $this->error('Backup evidence rejected: unreadable or invalid artifact.');
        }
        return self::FAILURE;
    }
}
