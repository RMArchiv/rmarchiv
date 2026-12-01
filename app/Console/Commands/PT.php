<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Console\Commands;

use Illuminate\Console\Command;

class PT extends Command
{
    protected $signature = 'player:test';
    protected $description = 'Legacy hash indexer (disabled pending safe derivative workflow)';

    public function handle(): int
    {
        $this->error('Legacy hash indexer disabled pending bounded, collision-safe processing (P01-04.13).');
        return self::FAILURE;
    }
}
