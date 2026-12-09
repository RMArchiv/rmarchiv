<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\HistoricalMediaBindings;
use App\Services\HistoricalMediaInventory;
use App\Services\HistoricalMessageCopy;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class CopyHistoricalMessageMedia extends Command
{
    protected $signature='security:copy-historical-message-media
        {--apply : Apply the one owner-approved mixed forum/message split}
        {--review-sha256= : Exact fresh plan digest}';
    protected $description='Review or apply the single approved historical message copy without changing the public original';

    public function handle(HistoricalMediaInventory $inventory,HistoricalMediaBindings $registry,HistoricalMessageCopy $copy): int
    {
        try {
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
            \Debugbar::disable();
            DB::connection()->disableQueryLog();
            $dev=!app()->environment('production','testing') && config('app.url')==='https://dev.rmarchiv.de'
                && trim((string)@file_get_contents(base_path('.git/HEAD')))==='ref: refs/heads/dev';
            if (InternalQaCommandEnvironment::refusal()!==null || $this->option('env')!==null
                || (!$dev && !HistoricalMediaBindings::isolatedTest())) throw new \RuntimeException();
            $apply=(bool)$this->option('apply');
            $pin=$this->option('review-sha256');
            if ($apply!==is_string($pin)) throw new \RuntimeException();
            $plan=$copy->plan($inventory,$registry);
            $receipt=['confirmed'=>1,'copy_bytes'=>$plan['bytes'],'review_sha256'=>$plan['plan_sha256']];
            if ($apply) {
                if (!hash_equals($plan['plan_sha256'],$pin)) throw new \RuntimeException();
                $receipt['created']=$registry->addMessageCopy($plan['key'],$plan['binding']);
                $receipt['registered']=count($registry->read(true));
            }
            $this->line(json_encode($receipt,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Historical message copy refused.');
            return self::FAILURE;
        }
    }
}
