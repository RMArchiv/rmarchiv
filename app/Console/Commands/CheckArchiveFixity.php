<?php

namespace App\Console\Commands;

use App\Services\ArchiveFixity;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class CheckArchiveFixity extends Command
{
    protected $signature='archive:check-fixity {file} {request-key}';
    protected $description='Record one bounded internal SHA-256 observation (explicit file and UUIDv4)';

    public function handle(ArchiveFixity $fixity): int
    {
        if (config('preservation.fixity_enabled')!==true) {
            $this->warn('Archive fixity checks are disabled.');
            return self::FAILURE;
        }
        $file=$this->argument('file');
        if (!is_string($file) || !preg_match('/\\A[1-9][0-9]{0,9}\\z/',$file) || (int)$file>4294967295) return self::INVALID;
        try {
            $result=$fixity->check((int)$file,$this->argument('request-key'));
        } catch (HttpExceptionInterface|\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->error('Archive check rejected.');
            return self::FAILURE;
        }
        $this->line(json_encode($result,JSON_THROW_ON_ERROR));
        return in_array($result['status'],['reference','matched'],true)?self::SUCCESS:self::FAILURE;
    }
}
