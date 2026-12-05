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

    public function test_stopped_hash_reader_times_out_and_parent_kill_releases_reader(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        RefreshDatabaseState::$migrated=false;
        $workers=[];
        $root=storage_path('framework/testing/disks/fixity-process/games');
        if (!is_dir($root)) mkdir($root,0775,true);
        $path=$root.'/synthetic-process-'.bin2hex(random_bytes(8)).'.zip';
        $bytes=256*1024*1024;
        $handle=fopen($path,'xb');
        $this->assertIsResource($handle);
        $this->assertTrue(ftruncate($handle,$bytes));
        fclose($handle);
        $abortRun='44444444-4444-4444-8444-444444444444';
        $reader=0;
        try {
            $owner=ArchiveFixtures::account('fixity-reader-fixture','owner');
            $file=ArchiveFixtures::game($owner)['file'];
            DB::table('games_files')->where('id',$file)->update(['filename'=>'games/'.basename($path)]);
            $this->assertSame(20,\App\Services\ArchiveFixity::timeoutForBytes(100*1024*1024));
            $this->assertSame(26,\App\Services\ArchiveFixity::timeoutForBytes($bytes));
            $this->assertSame(138,\App\Services\ArchiveFixity::timeoutForBytes(2147483648));

            $first=$this->worker();
            $workers[]=$first;
            $start=microtime(true);
            $first->start();
            [$reader,$watchdog]=$this->stopReader($first,$path);
            $this->assertSame(0,$first->wait(),$first->getErrorOutput());
            $this->assertGreaterThanOrEqual(24,microtime(true)-$start);
            $this->assertLessThan(35,microtime(true)-$start);
            $this->assertDatabaseHas('archive_file_checks',['gamefile_id'=>$file,'status'=>'limit','sha256'=>null,'byte_size'=>null]);
            $this->assertDatabaseCount('archive_file_checks',1);
            $this->waitForExit($reader,$watchdog);
            $reader=0;

            $second=$this->worker($abortRun);
            $workers[]=$second;
            $second->start();
            [$reader,$watchdog]=$this->stopReader($second,$path);
            $this->assertDatabaseCount('archive_file_checks',1);
            $second->stop(0,9);
            $this->waitForExit($reader,$watchdog);
            $reader=0;
            $this->assertDatabaseCount('archive_file_checks',1);

            $resume=$this->worker($abortRun);
            $workers[]=$resume;
            $this->assertSame(0,$resume->run(),$resume->getErrorOutput());
            $this->assertDatabaseHas('archive_file_checks',['gamefile_id'=>$file,'status'=>'reference','byte_size'=>$bytes,'sha256'=>hash_file('sha256',$path)]);
            $this->assertDatabaseCount('archive_file_checks',2);
            $retry=$this->worker($abortRun);
            $workers[]=$retry;
            $this->assertSame(0,$retry->run());
            $this->assertDatabaseCount('archive_file_checks',2);
            $this->assertSame($bytes,filesize($path));
        } finally {
            if ($reader>0 && $this->live($reader)) posix_kill($reader,SIGKILL);
            foreach ($workers as $worker) if ($worker->isRunning()) $worker->stop(0,9);
            unlink($path);
            $this->artisan('migrate:fresh')->assertSuccessful();
            RefreshDatabaseState::$migrated=false;
        }
    }

    public function test_atomic_path_replacement_during_real_read_is_changed_without_hash(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        RefreshDatabaseState::$migrated=false;
        $root=storage_path('framework/testing/disks/fixity-process/games');
        if (!is_dir($root)) mkdir($root,0775,true);
        $path=$root.'/synthetic-race-'.bin2hex(random_bytes(8)).'.zip';
        $replacement=$path.'.replacement';
        $worker=null;
        $reader=0;
        try {
            $fp=fopen($path,'xb');
            $this->assertIsResource($fp);
            $this->assertTrue(ftruncate($fp,256*1024*1024));
            fclose($fp);
            $fp=fopen($replacement,'xb');
            $this->assertIsResource($fp);
            $this->assertTrue(ftruncate($fp,256*1024*1024));
            $this->assertSame(1,fwrite($fp,'X'));
            fclose($fp);
            $file=ArchiveFixtures::game(ArchiveFixtures::account('fixity-race-owner','owner'))['file'];
            DB::table('games_files')->where('id',$file)->update(['filename'=>'games/'.basename($path)]);
            $worker=$this->worker();
            $worker->start();
            [$reader,$watchdog]=$this->stopReader($worker,$path);
            $this->assertTrue(rename($replacement,$path));
            $this->assertTrue(posix_kill($reader,SIGCONT));
            $this->assertSame(0,$worker->wait(),$worker->getErrorOutput());
            $this->waitForExit($reader,$watchdog);
            $reader=0;
            $this->assertDatabaseCount('archive_file_checks',1);
            $this->assertDatabaseHas('archive_file_checks',['gamefile_id'=>$file,'status'=>'changed','sha256'=>null,'byte_size'=>null,'snapshot'=>null]);
            $this->assertSame('X',file_get_contents($path,false,null,0,1));
            $retry=$this->worker('66666666-6666-4666-8666-666666666666');
            $this->assertSame(0,$retry->run(),$retry->getErrorOutput());
            $this->assertDatabaseHas('archive_file_checks',['gamefile_id'=>$file,'status'=>'reference','sha256'=>hash_file('sha256',$path)]);
        } finally {
            if ($reader>0 && $this->live($reader)) posix_kill($reader,SIGKILL);
            if ($worker && $worker->isRunning()) $worker->stop(0,9);
            if (is_file($path)) unlink($path);
            if (is_file($replacement)) unlink($replacement);
            $this->artisan('migrate:fresh')->assertSuccessful();
            RefreshDatabaseState::$migrated=false;
        }
    }

    private function children(int $pid): array
    {
        $raw=@file_get_contents('/proc/'.$pid.'/task/'.$pid.'/children');
        return $raw===false || trim($raw)==='' ? [] : array_map('intval',preg_split('/\\s+/',trim($raw)));
    }

    private function live(int $pid): bool
    {
        $status=@file_get_contents('/proc/'.$pid.'/status');
        return is_string($status) && !preg_match('/^State:\\s*[ZX]/m',$status);
    }

    private function stopReader(Process $parent,string $path): array
    {
        $deadline=microtime(true)+8;
        do {
            $pid=$parent->getPid();
            if ($pid!==null) {
                foreach ($this->children($pid) as $reader) {
                    $cmd=@file_get_contents('/proc/'.$reader.'/cmdline');
                    if (!is_string($cmd) || !str_contains($cmd,'scripts/fixity-read.php')) continue;
                    // Observe the actual synthetic archive opened by the hash reader before stopping it.
                    $opened=false;
                    foreach (glob('/proc/'.$reader.'/fd/*') ?: [] as $fd) {
                        if (@readlink($fd)===$path) { $opened=true; break; }
                    }
                    if (!$opened) continue;
                    foreach ($this->children($reader) as $watchdog) {
                        if ($this->live($watchdog) && posix_kill($reader,SIGSTOP)) {
                            $status=@file_get_contents('/proc/'.$reader.'/status');
                            if (is_string($status) && preg_match('/^State:\\s*T/m',$status)) return [$reader,$watchdog];
                        }
                    }
                }
            }
            usleep(1000);
        } while (microtime(true)<$deadline && $parent->isRunning());
        $this->fail('Real hash reader and watchdog did not reach stopped state.');
    }

    private function waitForExit(int $reader,int $watchdog): void
    {
        $deadline=microtime(true)+5;
        do {
            clearstatcache(true);
            if (!is_dir('/proc/'.$reader) && !is_dir('/proc/'.$watchdog)) break;
            usleep(20000);
        } while (microtime(true)<$deadline);
        clearstatcache(true);
        $this->assertFalse(is_dir('/proc/'.$reader),'Reader still present (including zombie).');
        $this->assertFalse(is_dir('/proc/'.$watchdog),'Watchdog still present (including zombie).');
    }

    private function worker(string $run=self::RUN): Process
    {
        $p=new Process([PHP_BINARY,__DIR__.'/Support/fixity-backfill-worker.php',$run],dirname(__DIR__));
        $p->setTimeout(45);
        return $p;
    }
}
