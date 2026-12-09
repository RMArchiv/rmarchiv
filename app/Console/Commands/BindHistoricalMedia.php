<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\HistoricalMediaBindings;
use App\Services\HistoricalMediaInventory;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class BindHistoricalMedia extends Command
{
    protected $signature='security:bind-historical-media
        {--apply : Publish the individually confirmed initial registry on DEV only}
        {--review-sha256= : Exact SHA-256 of the aggregate review and internal plan}
        {--status : Verify the existing registry and report only aggregate counts}
        {--verify-guest-policy : Check current guest authorization locally without HTTP}
        {--verify-guest-http : Check current restricted bindings by anonymous HEAD against DEV}
        {--limit=1000000 : Bound reference rows for review}';
    protected $description='Review historical media context bindings and explicitly publish the initial private registry';

    public function handle(HistoricalMediaInventory $inventory,HistoricalMediaBindings $registry): int
    {
        try {
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
            \Debugbar::disable();
            DB::connection()->disableQueryLog();
            $dev=!app()->environment('production','testing') && config('app.url')==='https://dev.rmarchiv.de'
                && trim((string)@file_get_contents(base_path('.git/HEAD')))==='ref: refs/heads/dev';
            if (InternalQaCommandEnvironment::refusal()!==null || $this->option('env')!==null
                || (!$dev && !HistoricalMediaBindings::isolatedTest())) {
                throw new \RuntimeException();
            }
            $apply=(bool)$this->option('apply');
            $status=(bool)$this->option('status');
            $guest=(bool)$this->option('verify-guest-http');
            $policy=(bool)$this->option('verify-guest-policy');
            $pin=$this->option('review-sha256');
            $limit=filter_var($this->option('limit'),FILTER_VALIDATE_INT,[
                'options'=>['min_range'=>1,'max_range'=>HistoricalMediaInventory::MAX_ROWS],
            ]);
            if ($limit===false || ($guest && (!$dev || $policy || $apply || $status || $pin!==null))
                || ($policy && ($apply || $status || $pin!==null))
                || ($status && ($apply || $pin!==null))
                || (!$apply && $pin!==null) || ($apply && (!is_string($pin)||!preg_match('/\A[0-9a-f]{64}\z/',$pin)))) {
                throw new \RuntimeException();
            }
            if ($guest || $policy) {
                $summary=app(\App\Services\HistoricalMediaGuestCheck::class)->check($registry,$guest);
                $summary['mode']=$guest?'https-head':'local-policy';
                $this->line(json_encode($summary,JSON_THROW_ON_ERROR));
                return $summary['complete']?self::SUCCESS:self::FAILURE;
            }
            if ($status) {
                $bindings=$registry->read();
                $counts=['message'=>0,'news'=>0];
                foreach ($bindings as $binding) $counts[$binding['kind']]=($counts[$binding['kind']]??0)+1;
                $this->line(json_encode(['registered'=>count($bindings),'by_kind'=>$counts],JSON_THROW_ON_ERROR));
                return self::SUCCESS;
            }
            $review=$inventory->bindingReview($limit);
            $summary=$review['summary'];
            if (!$summary['complete']) {
                $this->line(json_encode($summary,JSON_THROW_ON_ERROR));
                return self::FAILURE;
            }
            $digest=hash('sha256',json_encode($review,JSON_THROW_ON_ERROR));
            if ($apply) {
                if ($limit!==HistoricalMediaInventory::MAX_ROWS || !hash_equals($digest,$pin)
                    || $summary['confirmed']===0) throw new \RuntimeException();
                $summary['created']=$registry->publish($review['bindings']);
                $summary['registered']=count($registry->read());
            }
            $summary['review_sha256']=$digest;
            $this->line(json_encode($summary,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (\Throwable) {
            // No private names, record IDs, request contents, or query errors.
            $this->error('Historical media binding refused.');
            return self::FAILURE;
        }
    }
}
