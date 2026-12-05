<?php

namespace App\Console\Commands;

use App\Services\ArchiveFixity;
use App\Services\ArchiveFixitySweepLock;
use App\Services\FixitySweepBusy;
use Illuminate\Console\Command;

final class CheckArchiveFixity extends Command
{
    protected $signature='archive:check-fixity {file} {request-key}';
    protected $description='Record one bounded internal SHA-256 observation (explicit file and UUIDv4)';

    public function handle(ArchiveFixity $fixity, ArchiveFixitySweepLock $lock): int
    {
        if (config('preservation.fixity_enabled')!==true) {
            $this->warn('Archive fixity checks are disabled.');
            return self::FAILURE;
        }
        $file=$this->argument('file');
        if (!is_string($file) || !preg_match('/\\A[1-9][0-9]{0,9}\\z/',$file) || (int)$file>4294967295) return self::INVALID;
        if (!ArchiveFixity::workerEnvironmentReady()) {
            $this->error('Fixity requires a Linux CLI context with an init reaper.');
            return self::FAILURE;
        }
        try {
            $result=$lock->run(function (callable $assertOwned) use ($fixity, $file): array {
                $assertOwned();
                $receipt=$fixity->check((int)$file,$this->argument('request-key'));
                $assertOwned();
                return $receipt;
            });
        } catch (FixitySweepBusy $e) {
            $this->warn('Another fixity sweep is active.');
            return self::FAILURE;
        } catch (\Throwable $e) {
            $this->error('Archive check rejected.');
            return self::FAILURE;
        }
        $this->line(json_encode($result,JSON_THROW_ON_ERROR));
        return in_array($result['status'],['reference','matched'],true)?self::SUCCESS:self::FAILURE;
    }
}
