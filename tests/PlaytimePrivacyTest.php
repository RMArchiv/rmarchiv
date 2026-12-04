<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ManualPlaytime;
use App\Services\PlaySessions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class PlaytimePrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const A='00000000-0000-4000-8000-000000000001';
    private const B='00000000-0000-4000-8000-000000000002';

    public function test_export_is_private_and_available_when_collection_disabled(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $owner=ArchiveFixtures::account('privacy-time-owner');
        $other=ArchiveFixtures::account('privacy-time-other','admin');
        $game=ArchiveFixtures::game($owner);
        $manual=app(ManualPlaytime::class);
        $sessions=app(PlaySessions::class);
        $this->freezeSecond();
        $manual->replace($owner,$game['game'],['seconds'=>123,'revision'=>0]);
        $manual->replace($other,$game['game'],['seconds'=>456,'revision'=>0]);
        $sessions->start($owner,$game['game'],$game['file'],self::A);
        $this->travel(15)->seconds();
        $sessions->event($owner,self::A,1,'end');
        DB::table('games')->where('id',$game['game'])->update(['nsfw'=>1]);
        config(['library.enabled'=>false,'playtime.enabled'=>false]);
        $url='/playtime/data/export';
        $this->get($url)->assertUnauthorized()->assertHeader('Cache-Control','no-store, private');
        $response=$this->actingAs($owner)->get($url)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer')
            ->assertDownload('rmarchiv-playtime.json');
        $json=$response->streamedContent();
        $rows=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        $this->assertCount(2,$rows);
        $this->assertSame(['manual','automatic'],array_column($rows,'kind'));
        $this->assertSame([123,15],array_column($rows,'seconds'));
        $this->assertSame($game['file'],$rows[1]['gamefile_id']);
        $this->assertStringNotContainsString(self::A,$json);
        $this->assertStringNotContainsString('title',$json);
        $this->getJson($url.'?user_id='.$other->id)->assertUnprocessable();
        $rows=json_decode($this->actingAs($other)->get($url)->assertOk()->streamedContent(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame([456],array_column($rows,'seconds'));
        $empty=ArchiveFixtures::account('privacy-time-empty');
        $this->assertSame('[]',$this->actingAs($empty)->get($url)->assertOk()->streamedContent());
    }

    public function test_expiration_is_bounded_flagged_idempotent_and_preserves_totals(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $a=ArchiveFixtures::account('expiry-owner-a');
        $b=ArchiveFixtures::account('expiry-owner-b');
        $c=ArchiveFixtures::account('expiry-owner-c');
        $game=ArchiveFixtures::game($a);
        $sessions=app(PlaySessions::class);
        $this->freezeSecond();
        $sessions->start($a,$game['game'],$game['file'],self::A);
        $sessions->start($b,$game['game'],$game['file'],self::B);
        $this->travel(20)->seconds();
        $sessions->event($a,self::A,1,'heartbeat');
        $sessions->event($b,self::B,1,'pause');
        $this->travel(45)->seconds();
        $this->artisan('playtime:expire')->assertExitCode(0);
        config(['playtime.maintenance_enabled'=>true]);
        $this->artisan('playtime:expire',['--limit'=>'0'])->assertExitCode(1);
        $this->artisan('playtime:expire',['--limit'=>'1'])->expectsOutput('Expired sessions: 0')->assertExitCode(0);
        $this->travel(1)->seconds();
        config(['playtime.maintenance_enabled'=>false]);
        $this->artisan('playtime:expire')->expectsOutput('Playtime maintenance is disabled.')->assertExitCode(0);
        $this->assertDatabaseHas('play_sessions',['user_id'=>$a->id,'state'=>'active','seconds'=>20]);
        config(['playtime.maintenance_enabled'=>true]);
        $sessions->start($c,$game['game'],$game['file'],self::A);
        $this->artisan('playtime:expire',['--limit'=>'1'])->expectsOutput('Expired sessions: 1')->assertExitCode(0);
        $this->assertDatabaseHas('play_sessions',['user_id'=>$a->id,'state'=>'expired','seconds'=>20,'last_sequence'=>1]);
        $this->assertDatabaseHas('play_sessions',['user_id'=>$b->id,'state'=>'paused','seconds'=>20]);
        $this->assertDatabaseHas('play_sessions',['user_id'=>$c->id,'state'=>'active','seconds'=>0]);
        $this->artisan('playtime:expire',['--limit'=>'1'])->expectsOutput('Expired sessions: 0')->assertExitCode(0);
        $this->travel(43200)->seconds();
        $this->artisan('playtime:expire',['--limit'=>'1'])->expectsOutput('Expired sessions: 1')->assertExitCode(0);
        $this->assertSame(1,DB::table('play_sessions')->whereIn('state',['active','paused'])->count());
        $this->artisan('playtime:expire',['--limit'=>'1'])->expectsOutput('Expired sessions: 1')->assertExitCode(0);
        $this->assertSame(0,DB::table('play_sessions')->whereIn('state',['active','paused'])->count());
        $this->assertSame(40,(int)DB::table('play_sessions')->sum('seconds'));
        $this->assertDatabaseCount('play_sessions',3);
        $this->assertSame(20,$sessions->totals($a,$game['game'])['automatic_seconds']);
    }
}
