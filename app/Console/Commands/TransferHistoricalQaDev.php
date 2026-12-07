<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\VerifiedHistoricalQaTransfer;
use App\Support\InternalQaCommandEnvironment;
use DomainException;
use Illuminate\Console\Command;
use Throwable;

/** One narrow, explicitly approved DEV maintenance operation. No persistent flag. */
final class TransferHistoricalQaDev extends Command
{
    protected $signature = 'qa:transfer-historical-dev {directory : Verified private evidence}
        {--expected-source=} {--expected-database=} {--expected-revision=} {--receipt-sha256=}
        {--expect=} {--expect-state= : Prior full committed state for a strictly read-only repeat}
        {--approval= : Exact separate DEV maintenance approval}';
    protected $description = 'Apply only the four historical QA classifications inside an isolated DEV maintenance namespace';

    public function handle(VerifiedHistoricalQaTransfer $transfer): int
    {
        $revision=(string)$this->option('expected-revision');
        $interfaces=function_exists('net_get_interfaces')?net_get_interfaces():false;
        // The normal networked DEV web container is deliberately not eligible.
        // Operator also independently verifies the same DEV datadir/image and
        // source server fingerprint. No test/production environment override.
        if ($this->option('env')!==null || InternalQaCommandEnvironment::refusal()!==null
            || app()->environment('testing') || config('app.url')!=='https://dev.rmarchiv.de'
            || config('database.default')!=='mysql' || config('database.connections.mysql.host')!=='127.0.0.1'
            || !is_array($interfaces) || array_keys($interfaces)!==['lo']
            || $this->option('approval')!=='617-2026-12-07T00:45:00+01:00'
            || !preg_match('/\A[a-f0-9]{40}\z/',$revision)
            || trim((string)@file_get_contents(base_path('.git/HEAD')))!=='ref: refs/heads/dev'
            || trim((string)@file_get_contents(base_path('.git/refs/heads/dev')))!==$revision) {
            $this->error('DEV transfer refused: explicit approval, exact checked-out dev revision and loopback-only maintenance namespace required.');
            return self::FAILURE;
        }
        try {
            $result=$transfer->execute((string)$this->argument('directory'),(string)$this->option('expected-database'),
                (string)$this->option('expected-source'),282,$revision,(string)$this->option('receipt-sha256'),
                (string)$this->option('expect'),$this->option('expect-state'));
            $this->line(json_encode($result,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (DomainException $error) {
            $this->error('DEV transfer refused: '.$error->getMessage());
        } catch (Throwable) {
            $this->error('DEV transfer failed. Stop and verify database state before any further action.');
        }
        return self::FAILURE;
    }
}
