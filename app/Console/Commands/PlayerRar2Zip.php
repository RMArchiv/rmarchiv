<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 *
 * Get all rar gamefiles and repack with zip
 */

namespace App\Console\Commands;

use Illuminate\Console\Command;

class PlayerRar2Zip extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'player:rar2zip';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Legacy RAR conversion (disabled to preserve original archives)';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle(): int
    {
        $this->error('Legacy RAR conversion is disabled pending a non-destructive derivative workflow (P01-04.10).');
        return self::FAILURE;
    }
}
