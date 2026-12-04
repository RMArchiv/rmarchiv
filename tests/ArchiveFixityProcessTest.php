<?php
declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\ArchiveFixtures;

final class ArchiveFixityProcessTest extends TestCase
{
    private const RUN='33333333-3333-4333-8333-333333333333';

    public function test_overlap_abort_and_database_disconnect_resume(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        RefreshDatabaseState::$migrated=false;
        $workers=[];
        try {
            $owner=ArchiveFixtures::account('fixity-process-fixture','owner');
            $file=ArchiveFixtures::game($owner)['file'];
            DB::table('games_files')->where('id',$file)->update(['filename'=>'games/synthetic-missing.zip']);
            foreach (['abort','disconnect'] as $mode) {
                DB::beginTransaction();
                DB::table('games_files')->where('id',$file)->lockForUpdate()->first();
                $first=$this->worker();
                $workers[]=$first;
                $first->start();
                $deadline=microtime(true)+8;
                $id=0;
                do {
                    if (preg_match('/connection:(\d+)/',$first->getOutput(),$m)) {
                        $id=(int)$m[1];
                        if (DB::table('information_schema.PROCESSLIST')->where('ID',$id)->whereRaw('LOWER(INFO) LIKE ?',['%games_files%for update%'])->exists()) break;
                    }
                    usleep(20000);
                } while (microtime(true)<$deadline && $first->isRunning());
                $this->assertGreaterThan(0,$id);
                $this->assertTrue(DB::table('information_schema.PROCESSLIST')->where('ID',$id)->whereRaw('LOWER(INFO) LIKE ?',['%games_files%for update%'])->exists());
                $second=$this->worker();
                $workers[]=$second;
                $this->assertSame(1,$second->run());
                $this->assertStringContainsString('Another fixity sweep is active.',$second->getOutput());
                if ($mode==='abort') {
                    $first->stop(0,9);
                } else {
                    DB::statement('KILL CONNECTION '.(int)$id);
                    $this->assertNotSame(0,$first->wait(),$first->getOutput().$first->getErrorOutput());
                }
                DB::rollBack();
                $this->assertDatabaseCount('archive_file_checks',0);
            }
            $resume=$this->worker();
            $workers[]=$resume;
            $this->assertSame(0,$resume->run());
            $this->assertDatabaseCount('archive_file_checks',1);
            $retry=$this->worker();
            $workers[]=$retry;
            $this->assertSame(0,$retry->run());
            $this->assertDatabaseCount('archive_file_checks',1);
        } finally {
            foreach ($workers as $worker) if ($worker->isRunning()) $worker->stop(0,9);
            if (DB::transactionLevel()>0) DB::rollBack();
            $this->artisan('migrate:fresh')->assertSuccessful();
            RefreshDatabaseState::$migrated=false;
        }
    }

    private function worker(): Process
    {
        $p=new Process([PHP_BINARY,__DIR__.'/Support/fixity-backfill-worker.php',self::RUN],dirname(__DIR__));
        $p->setTimeout(25);
        return $p;
    }
}
