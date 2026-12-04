<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PlaySessionExpiry;
use Illuminate\Console\Command;

final class ExpirePlaySessions extends Command
{
    protected $signature='playtime:expire {--limit=500 : Maximum records in this run}';
    protected $description='Expire abandoned play sessions without adding time or deleting history';

    public function handle(PlaySessionExpiry $expiry): int
    {
        if (config('playtime.maintenance_enabled') !== true) {
            $this->info('Playtime maintenance is disabled.');
            return self::SUCCESS;
        }
        $limit=$this->option('limit');
        if (!is_string($limit) || !ctype_digit($limit) || (int)$limit<1 || (int)$limit>5000) {
            $this->error('Invalid batch size.');
            return self::FAILURE;
        }
        $this->info('Expired sessions: '.$expiry->expire((int)$limit));
        return self::SUCCESS;
    }
}
