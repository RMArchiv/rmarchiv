<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PlaySessions;
use App\Services\ManualPlaytime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ArchiveFixtures;

final class PlaySessionsTest extends TestCase
{
    use RefreshDatabase;

    private const A='00000000-0000-4000-8000-000000000001';
    private const B='00000000-0000-4000-8000-000000000002';
    private const C='00000000-0000-4000-8000-000000000003';

    private function failure(int $status,callable $call): void
    {
        try {
            $call();
            $this->fail('Expected failure '.$status);
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status,$e->getStatusCode());
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->assertSame(404,$status);
        }
    }

    public function test_server_time_pause_resume_retry_timeout_and_manual_separation(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $owner=ArchiveFixtures::account('session-owner');
        $game=ArchiveFixtures::game($owner);
        $service=app(PlaySessions::class);
        $this->freezeSecond();
        $start=$service->start($owner,$game['game'],$game['file'],self::A);
        $this->assertSame(['session_key'=>self::A,'state'=>'active','seconds'=>0,'sequence'=>0],$start);
        $this->travel(15)->seconds();
        $this->assertSame($start,$service->start($owner,$game['game'],$game['file'],self::A));
        $first=$service->event($owner,self::A,1,'heartbeat');
        $this->assertSame(15,$first['seconds']);
        $this->travel(5)->seconds();
        $this->assertSame($first,$service->event($owner,self::A,1,'heartbeat'));
        $this->failure(409,fn()=>$service->event($owner,self::A,1,'end'));
        $this->failure(409,fn()=>$service->event($owner,self::A,3,'heartbeat'));
        $pause=$service->event($owner,self::A,2,'pause');
        $this->assertSame(20,$pause['seconds']);
        $this->assertSame('paused',$pause['state']);
        $this->travel(120)->seconds();
        $this->failure(409,fn()=>$service->event($owner,self::A,3,'heartbeat'));
        $resume=$service->event($owner,self::A,3,'resume');
        $this->assertSame(20,$resume['seconds']);
        $this->travel(45)->seconds();
        $this->assertSame(65,$service->event($owner,self::A,4,'heartbeat')['seconds']);
        $this->travel(46)->seconds();
        $expired=$service->event($owner,self::A,5,'heartbeat');
        $this->assertSame('expired',$expired['state']);
        $this->assertSame(65,$expired['seconds']);
        $this->assertSame($expired,$service->event($owner,self::A,5,'heartbeat'));
        $this->failure(409,fn()=>$service->event($owner,self::A,6,'resume'));
        $service->start($owner,$game['game'],$game['file'],self::B);
        $this->travel(10)->seconds();
        $end=$service->event($owner,self::B,1,'end');
        $this->assertSame(10,$end['seconds']);
        $this->assertSame('ended',$end['state']);
        $this->assertSame($end,$service->event($owner,self::B,1,'end'));
        app(ManualPlaytime::class)->replace($owner,$game['game'],['seconds'=>300,'revision'=>0]);
        $this->assertSame(['automatic_seconds'=>75,'files'=>[$game['file']=>75]],$service->totals($owner,$game['game']));
        $this->assertSame(300,app(ManualPlaytime::class)->get($owner,$game['game'])['seconds']);
    }

    public function test_single_user_slot_and_file_owner_permissions(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $owner=ArchiveFixtures::account('session-tabs-owner');
        $other=ArchiveFixtures::account('session-tabs-other','admin');
        $banned=ArchiveFixtures::account('session-tabs-banned','member',true);
        $a=ArchiveFixtures::game($owner);
        $b=ArchiveFixtures::game($owner);
        $service=app(PlaySessions::class);
        $this->freezeSecond();
        $service->start($owner,$a['game'],$a['file'],self::A);
        $this->travel(10)->seconds();
        $service->event($owner,self::A,1,'heartbeat');
        $this->travel(5)->seconds();
        $service->start($owner,$b['game'],$b['file'],self::B);
        $this->assertSame('superseded',$service->start($owner,$a['game'],$a['file'],self::A)['state']);
        $this->failure(409,fn()=>$service->event($owner,self::A,2,'heartbeat'));
        $this->failure(409,fn()=>$service->start($owner,$b['game'],$b['file'],self::A));
        $this->failure(404,fn()=>$service->event($other,self::B,1,'heartbeat'));
        $this->failure(404,fn()=>$service->start($owner,$a['game'],$b['file'],self::C));
        $this->failure(403,fn()=>$service->start($banned,$a['game'],$a['file'],self::C));
        $this->failure(422,fn()=>$service->start($owner,$a['game'],$a['file'],'invalid'));
        $this->travel(10)->seconds();
        $this->assertSame(10,$service->event($owner,self::B,1,'heartbeat')['seconds']);
        $this->assertSame(10,$service->totals($owner,$a['game'])['automatic_seconds']);
        $this->assertSame(0,$service->totals($other,$b['game'])['automatic_seconds']);
        DB::table('games_files')->where('id',$b['file'])->update(['forbidden'=>1]);
        $this->failure(403,fn()=>$service->event($owner,self::B,2,'heartbeat'));
        $this->assertSame(['automatic_seconds'=>10,'files'=>[]],$service->totals($owner,$b['game']));
        config(['playtime.enabled'=>false]);
        $this->failure(404,fn()=>$service->totals($owner,$a['game']));
        $this->assertDatabaseCount('play_sessions',2);
    }

    public function test_teardown_is_idempotent_terminal_and_never_credits_unconfirmed_tail(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $owner=ArchiveFixtures::account('close-session-owner');
        $other=ArchiveFixtures::account('close-session-other','admin');
        $game=ArchiveFixtures::game($owner);
        $service=app(PlaySessions::class);
        $this->freezeSecond();
        $service->start($owner,$game['game'],$game['file'],self::A);
        $this->travel(15)->seconds();
        $service->event($owner,self::A,1,'heartbeat');
        $this->travel(12)->seconds();
        $this->failure(404,fn()=>$service->abandon($other,self::A,0,$game['file']));
        $this->failure(404,fn()=>$service->abandon($owner,self::A,0,$game['file']+1));
        $this->failure(409,fn()=>$service->abandon($owner,self::A,1,$game['file']));
        $closed=$service->abandon($owner,self::A,0,$game['file']);
        $this->assertSame(['session_key'=>self::A,'state'=>'ended','seconds'=>15,'sequence'=>2],$closed);
        $this->travel(10)->seconds();
        $this->assertSame($closed,$service->abandon($owner,self::A,0,$game['file']));
        $this->assertSame($closed,$service->start($owner,$game['game'],$game['file'],self::A));
        $this->failure(409,fn()=>$service->event($owner,self::A,2,'heartbeat'));
        $this->failure(409,fn()=>$service->event($owner,self::A,3,'resume'));
        $this->assertSame(15,$service->totals($owner,$game['game'])['automatic_seconds']);
    }

    public function test_multiple_files_of_one_game_have_separate_totals(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $owner=ArchiveFixtures::account('session-file-totals');
        $game=ArchiveFixtures::game($owner);
        $copy=(array)DB::table('games_files')->where('id',$game['file'])->first();
        unset($copy['id']);
        $copy['filename']='fixtures/synthetic-second-release.zip';
        $second=DB::table('games_files')->insertGetId($copy);
        $service=app(PlaySessions::class);
        $this->freezeSecond();
        $service->start($owner,$game['game'],$game['file'],self::A);
        $this->travel(15)->seconds();
        $service->event($owner,self::A,1,'end');
        $service->start($owner,$game['game'],$second,self::B);
        $this->travel(25)->seconds();
        $service->event($owner,self::B,1,'end');
        $this->assertSame(['automatic_seconds'=>40,'files'=>[$game['file']=>15,$second=>25]],$service->totals($owner,$game['game']));
        DB::table('games_files')->where('id',$second)->update(['deleted_at'=>now()]);
        $this->assertSame(['automatic_seconds'=>40,'files'=>[$game['file']=>15]],$service->totals($owner,$game['game']));
    }

    public function test_clock_rollback_and_max_lifetime_never_credit_unverified_time(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $owner=ArchiveFixtures::account('session-clock-owner');
        $game=ArchiveFixtures::game($owner);
        $service=app(PlaySessions::class);
        $this->freezeSecond();
        $service->start($owner,$game['game'],$game['file'],self::A);
        $this->travel(20)->seconds();
        $this->assertSame(20,$service->event($owner,self::A,1,'heartbeat')['seconds']);
        $this->travel(-10)->seconds();
        $this->assertSame(20,$service->event($owner,self::A,2,'heartbeat')['seconds']);
        $this->travel(10)->seconds();
        $this->assertSame(20,$service->event($owner,self::A,3,'pause')['seconds']);
        $this->travel(43200)->seconds();
        $result=$service->event($owner,self::A,4,'resume');
        $this->assertSame('expired',$result['state']);
        $this->assertSame(20,$result['seconds']);
    }
}
