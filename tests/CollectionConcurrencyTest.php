<?php

declare(strict_types=1);

namespace Tests;

use App\Services\CollectionItems;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\ArchiveFixtures;

final class CollectionConcurrencyTest extends TestCase
{
    /** No surrounding RefreshDatabase transaction: independent sessions need committed fixtures. */
    public function test_parallel_adds_and_moves_serialize_on_the_same_parent(): void
    {
        $this->artisan('migrate:fresh')->assertExitCode(0);
        RefreshDatabaseState::$migrated = false;
        try {
            $owner = ArchiveFixtures::account('collection-concurrency-fixture');
            $a = ArchiveFixtures::game($owner)['game'];
            $b = ArchiveFixtures::game($owner)['game'];
            $id = DB::table('user_lists')->insertGetId([
                'user_id'=>$owner->id,'title'=>'Synthetic concurrency fixture',
                'desc_md'=>'Fixture','desc_html'=>'Fixture','is_public'=>0,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            $service = app(CollectionItems::class);
            $service->add($owner,$id,$a);
            $this->assertSame([200,200],$this->overlap('add',$owner->id,$id,$b,'-'));
            $rows = DB::table('user_list_items')->where('list_id',$id);
            $this->assertSame(2,$rows->count());
            $this->assertSame(1,(clone $rows)->where('content_id',$b)->count());
            $originalIds = (clone $rows)->orderBy('id')->pluck('id')->all();

            $this->assertSame([200,409],$this->overlap('move',$owner->id,$id,$b,CollectionItems::revision([$a,$b])));
            $this->assertSame([$b,$a],CollectionItems::ordered(clone $rows)->pluck('content_id')->map(fn ($value)=>(int)$value)->all());
            $this->assertSame($originalIds,(clone $rows)->orderBy('id')->pluck('id')->all());
        } finally {
            // Leave no committed fixtures for other tests or the isolated browser suite.
            $this->artisan('migrate:fresh')->assertExitCode(0);
            RefreshDatabaseState::$migrated = false;
        }
    }

    /** Hold the parent lock until BOTH separate sessions are observed executing the lock query. */
    private function overlap(string $operation,int $actor,int $list,int $game,string $revision): array
    {
        $workers = [];
        DB::beginTransaction();
        try {
            DB::table('user_lists')->where('id',$list)->lockForUpdate()->first();
            for ($i=0;$i<2;$i++) {
                $process = new Process([PHP_BINARY,__DIR__.'/Support/collection-concurrency-worker.php',
                    $operation,(string)$actor,(string)$list,(string)$game,$revision],dirname(__DIR__));
                $process->setTimeout(25);
                $workers[] = $process;
                $process->start();
            }
            $deadline = microtime(true)+8;
            $waiting = 0;
            do {
                $ids = [];
                foreach ($workers as $worker) {
                    if (preg_match('/connection:(\d+)/',$worker->getOutput(),$match)) $ids[]=(int)$match[1];
                }
                if (count(array_unique($ids)) === 2) {
                    $waiting = DB::table('information_schema.PROCESSLIST')->whereIn('ID',$ids)
                        ->whereRaw('LOWER(INFO) LIKE ?', ['%user_lists%for update%'])->count();
                }
                if ($waiting === 2) break;
                usleep(20000);
            } while (microtime(true)<$deadline);
            $this->assertSame(2,$waiting,'Both independent DB sessions must reach the held list lock.');
            foreach ($workers as $worker) $this->assertTrue($worker->isRunning());
            DB::commit();

            $results=[];
            foreach ($workers as $worker) {
                $this->assertSame(0,$worker->wait(),'Isolated worker must exit successfully.');
                $this->assertMatchesRegularExpression('/result:(200|409)/',$worker->getOutput());
                preg_match('/result:(\d+)/',$worker->getOutput(),$match);
                $results[]=(int)$match[1];
            }
            sort($results);
            return $results;
        } finally {
            if (DB::transactionLevel()>0) DB::rollBack();
            foreach ($workers as $worker) if ($worker->isRunning()) $worker->stop(1);
        }
    }
}
