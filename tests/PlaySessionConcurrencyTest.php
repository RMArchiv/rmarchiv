<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PlaySessions;
use App\Services\PlaytimePrivacy;
use App\Services\ManualPlaytime;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\ArchiveFixtures;

final class PlaySessionConcurrencyTest extends TestCase
{
    private const A='00000000-0000-4000-8000-000000000001';
    private const B='00000000-0000-4000-8000-000000000002';
    private const C='00000000-0000-4000-8000-000000000003';

    public function test_parallel_session_mutations_serialize_and_do_not_double_count(): void
    {
        $this->artisan('migrate:fresh')->assertExitCode(0);
        RefreshDatabaseState::$migrated=false;
        try {
            config(['library.enabled'=>true,'playtime.enabled'=>true]);
            $owner=ArchiveFixtures::account('play-session-concurrency-fixture');
            $a=ArchiveFixtures::game($owner);
            $b=ArchiveFixtures::game($owner);
            $t=1800000000;
            $start=fn($key,$game,$time)=>['start',$key,(string)$game['game'],(string)$game['file'],'0',(string)$time];
            $event=fn($key,$intent,$seq,$time)=>['event',$key,$intent,'-',(string)$seq,(string)$time];
            $r=$this->overlap($owner->id,[$start(self::A,$a,$t),$start(self::A,$a,$t)]);
            $this->assertSame([200,200],array_column($r,'status'));
            $this->assertSame($r[0]['data'],$r[1]['data']);
            $this->assertDatabaseCount('play_sessions',1);
            $r=$this->overlap($owner->id,[$event(self::A,'heartbeat',1,$t+20),$event(self::A,'heartbeat',1,$t+20)]);
            $this->assertSame([200,200],array_column($r,'status'));
            $this->assertSame([20,20],array_column(array_column($r,'data'),'seconds'));
            $this->assertDatabaseHas('play_sessions',['session_key'=>self::A,'seconds'=>20,'last_sequence'=>1]);
            $this->assertDatabaseCount('play_session_credits',1);
            $this->assertDatabaseHas('play_session_credits',['start_epoch'=>$t,'end_epoch'=>$t+20,'sequence'=>1]);

            $r=$this->overlap($owner->id,[$start(self::B,$a,$t+25),$start(self::C,$b,$t+25)]);
            $this->assertSame([200,200],array_column($r,'status'));
            $this->assertDatabaseCount('play_sessions',3);
            $active=DB::table('play_sessions')->where('user_id',$owner->id)->where('state','active')->get();
            $this->assertCount(1,$active);
            $this->assertDatabaseHas('play_sessions',['session_key'=>self::A,'state'=>'superseded','seconds'=>20]);
            $this->assertSame(2,DB::table('play_sessions')->where('state','superseded')->count());
            $key=$active->first()->session_key;

            $r=$this->overlap($owner->id,[$event($key,'heartbeat',1,$t+40),$event($key,'end',1,$t+40)]);
            $statuses=array_column($r,'status');
            sort($statuses);
            $this->assertSame([200,409],$statuses);
            $this->assertDatabaseHas('play_sessions',['session_key'=>$key,'seconds'=>15,'last_sequence'=>1]);
            $this->assertSame(35,(int)DB::table('play_sessions')->sum('seconds'));
            $this->assertDatabaseCount('play_session_credits',2);
            $this->assertSame(35,(int)DB::table('play_session_credits')->selectRaw('SUM(end_epoch-start_epoch) AS total')->value('total'));
        } finally {
            $this->artisan('migrate:fresh')->assertExitCode(0);
            RefreshDatabaseState::$migrated=false;
        }
    }

    public function test_parallel_erasure_and_stale_mutations_cannot_restore_history(): void
    {
        $this->artisan('migrate:fresh')->assertExitCode(0);
        RefreshDatabaseState::$migrated=false;
        try {
            config(['library.enabled'=>true,'playtime.enabled'=>true]);
            $other=ArchiveFixtures::account('parallel-erase-other');
            $game=ArchiveFixtures::game($other);
            $manual=app(ManualPlaytime::class);
            $sessions=app(PlaySessions::class);
            $manual->replace($other,$game['game'],['seconds'=>456,'revision'=>0]);
            $t=1800000000;
            // Each scenario gets a separate explicitly allowlisted synthetic actor.
            $this->travelTo(\Illuminate\Support\Carbon::createFromTimestamp($t-20));
            foreach (['start','manual','event','erase'] as $operation) {
                $owner=ArchiveFixtures::account('play-session-concurrency-fixture-'.$operation);
                $manual->replace($owner,$game['game'],['seconds'=>123,'revision'=>0]);
                $sessions->start($owner,$game['game'],$game['file'],self::A);
                $erase=['erase','-', '0','-','0',(string)$t];
                $mutation=match($operation) {
                    'start'=>['start',self::B,(string)$game['game'],(string)$game['file'],'0',(string)$t],
                    'manual'=>['manual','-',(string)$game['game'],'321','1',(string)$t],
                    'event'=>['event',self::A,'heartbeat','-','1',(string)$t],
                    'erase'=>$erase,
                };
                $r=$this->overlap($owner->id,[$erase,$mutation]);
                $this->assertSame(1,(int)DB::table('playtime_generations')->where('user_id',$owner->id)->value('generation'));
                if ($operation==='erase') {
                    $statuses=array_column($r,'status');
                    sort($statuses);
                    $this->assertSame([200,409],$statuses);
                } else {
                    $this->assertSame(200,$r[0]['status']);
                    $this->assertContains($r[1]['status'],[200,409]);
                }
                $this->assertDatabaseMissing('play_sessions',['user_id'=>$owner->id]);
                $this->assertDatabaseCount('play_session_credits',0);
                $this->assertDatabaseMissing('user_manual_playtimes',['user_id'=>$owner->id]);
                $this->assertDatabaseHas('user_manual_playtimes',['user_id'=>$other->id,'seconds'=>456]);
                // A fresh explicit write is allowed; the old erasure must not remove it.
                $manual->replace($owner,$game['game'],['seconds'=>17,'revision'=>0],1);
                try {
                    app(PlaytimePrivacy::class)->erase($owner,0);
                    $this->fail('Stale erasure accepted');
                } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                    $this->assertSame(409,$e->getStatusCode());
                }
                $this->assertDatabaseHas('user_manual_playtimes',['user_id'=>$owner->id,'seconds'=>17]);
                $this->assertDatabaseHas('games',['id'=>$game['game']]);
            }
        } finally {
            $this->artisan('migrate:fresh')->assertExitCode(0);
            RefreshDatabaseState::$migrated=false;
        }
    }

    public function test_parallel_legacy_save_cannot_restore_data_erased_by_p04(): void
    {
        if (getenv('GITHUB_ACTIONS')!=='true') $this->markTestSkipped('Disposable CI only.');
        $this->artisan('migrate:fresh')->assertExitCode(0);
        RefreshDatabaseState::$migrated=false;
        try {
            $owner=ArchiveFixtures::account('play-session-concurrency-fixture-p04-save');
            $other=ArchiveFixtures::account('parallel-p04-other');
            $game=ArchiveFixtures::game($other);
            ArchiveFixtures::savegame($owner,$game['file']);
            ArchiveFixtures::savegame($other,$game['file']);
            $r=$this->overlap($owner->id,[
                ['p04-erase','-','0','-','0','1800000000'],
                ['p04-save','-', (string)$game['file'],'-','0','1800000000'],
            ]);
            $this->assertSame(200,$r[0]['status']);
            $this->assertContains($r[1]['status'],[200,409]);
            $this->assertDatabaseMissing('games_savegames',['user_id'=>$owner->id]);
            $this->assertDatabaseHas('games_savegames',['user_id'=>$other->id]);
            $this->assertDatabaseHas('playtime_generations',['user_id'=>$owner->id,'generation'=>1]);
            app(\App\Services\SavegameWrites::class)->store($owner,$game['file'],[1=>'fresh explicit upload']);
            $this->assertDatabaseHas('games_savegames',['user_id'=>$owner->id,'save_data'=>'fresh explicit upload']);
        } finally {
            $this->artisan('migrate:fresh')->assertExitCode(0);
            RefreshDatabaseState::$migrated=false;
        }
    }

    private function overlap(int $actor,array $commands): array
    {
        $workers=[];
        DB::beginTransaction();
        try {
            DB::table('users')->where('id',$actor)->lockForUpdate()->first();
            foreach($commands as $args) {
                [$operation,$key,$target,$file,$sequence,$time]=$args;
                $process=new Process([PHP_BINARY,__DIR__.'/Support/play-session-concurrency-worker.php',
                    $operation,(string)$actor,$key,$target,$file,$sequence,$time],dirname(__DIR__));
                $process->setTimeout(25);
                $workers[]=$process;
                $process->start();
            }
            $deadline=microtime(true)+8;
            $waiting=0;
            do {
                $ids=[];
                foreach($workers as $worker) {
                    if(preg_match('/connection:(\d+)/',$worker->getOutput(),$m)) $ids[]=(int)$m[1];
                }
                if(count(array_unique($ids))===2) {
                    $waiting=DB::table('information_schema.PROCESSLIST')->whereIn('ID',$ids)
                        ->whereRaw('LOWER(INFO) LIKE ?',['%users%for update%'])->count();
                }
                if($waiting===2) break;
                usleep(20000);
            } while(microtime(true)<$deadline);
            $this->assertSame(2,$waiting,'Both independent sessions must reach the held user lock.');
            foreach($workers as $worker) $this->assertTrue($worker->isRunning());
            DB::commit();
            $results=[];
            foreach($workers as $worker) {
                $this->assertSame(0,$worker->wait());
                $this->assertMatchesRegularExpression('/result:(200|409):/',$worker->getOutput());
                preg_match('/result:(\d+):([^\r\n]+)/',$worker->getOutput(),$m);
                $results[]=['status'=>(int)$m[1],'data'=>json_decode($m[2],true,512,JSON_THROW_ON_ERROR)];
            }
            return $results;
        } finally {
            if(DB::transactionLevel()>0) DB::rollBack();
            foreach($workers as $worker) if($worker->isRunning()) $worker->stop(1);
        }
    }
}
