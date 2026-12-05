<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class PlaytimeHttpTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\EasyRpgTrackingHeaders;

    private const KEY='00000000-0000-4000-8000-000000000001';
    private const START='/playtime/data/sessions/start';
    private const EVENT='/playtime/data/sessions/event';

    private function enable(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true,'playtime.sessions_http_enabled'=>true,'playtime.easyrpg_tracking_enabled'=>true]);
    }

    private function csrf(): void
    {
        $this->app->instance(VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests() { return false; }
        });
        $this->withSession(['_token'=>'fixture-playtime-csrf'])->withHeader('X-CSRF-TOKEN','fixture-playtime-csrf');
    }

    public function test_private_http_contract_and_session_lifecycle(): void
    {
        $owner=ArchiveFixtures::account('playtime-http-owner');
        $other=ArchiveFixtures::account('playtime-http-other','admin');
        $game=ArchiveFixtures::game($owner);
        $url='/playtime/data/games/'.$game['game'];
        $start=['game_id'=>$game['game'],'gamefile_id'=>$game['file'],'session_key'=>self::KEY,'generation'=>0];
        $this->enable();
        $this->csrf();
        $this->get($url)->assertUnauthorized()->assertHeader('Cache-Control','no-store, private');
        $this->postJson(self::START,$start)->assertUnauthorized();
        $this->actingAs($owner);
        $headers=$this->trackingHeaders($game);
        $this->withHeaders($headers);
        $this->get($url)->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertJsonPath('data.manual.seconds',0)->assertJsonPath('data.automatic_seconds',0);
        $this->postJson($url.'/manual',['seconds'=>120,'revision'=>0,'generation'=>0])->assertOk()->assertJsonPath('data.revision',1);
        $this->postJson($url.'/manual',['seconds'=>120,'revision'=>0,'generation'=>0])->assertOk()->assertJsonPath('data.revision',1);
        $this->postJson($url.'/manual',['seconds'=>300,'revision'=>0,'generation'=>0])->assertConflict()->assertHeader('Cache-Control','no-store, private');
        $this->freezeSecond();
        $this->postJson(self::START,$start)->assertOk()->assertJsonPath('data.sequence',0);
        $this->travel(20)->seconds();
        $event=['session_key'=>self::KEY,'sequence'=>1,'event'=>'heartbeat','generation'=>0];
        $this->postJson(self::EVENT,$event)->assertOk()->assertJsonPath('data.seconds',20);
        $this->postJson(self::EVENT,$event)->assertOk()->assertJsonPath('data.seconds',20);
        $this->getJson($url)->assertOk()->assertJsonPath('data.manual.seconds',120)
            ->assertJsonPath('data.automatic_seconds',20)->assertJsonPath('data.files.'.$game['file'],20);
        $this->actingAs($other)->getJson($url)->assertOk()->assertJsonPath('data.manual.seconds',0)->assertJsonPath('data.automatic_seconds',0);
        $this->postJson(self::EVENT,$event)->assertNotFound(); // Stolen launch capability.
        $this->withHeaders($this->trackingHeaders($game));
        $this->postJson(self::EVENT,$event)->assertNotFound()->assertDontSee(self::KEY);
        $this->assertDatabaseCount('play_sessions',1);
        $this->assertDatabaseCount('user_manual_playtimes',1);
    }

    public function test_native_close_beacon_keeps_csrf_launch_and_generation_guards(): void
    {
        $owner=ArchiveFixtures::account('playtime-beacon-owner');
        $other=ArchiveFixtures::account('playtime-beacon-other');
        $game=ArchiveFixtures::game($owner);
        $close='/playtime/data/sessions/close';
        $this->enable();
        $this->actingAs($owner);
        $this->csrf();
        $headers=$this->trackingHeaders($game);
        $this->freezeSecond();
        $this->postJson(self::START,['game_id'=>$game['game'],'gamefile_id'=>$game['file'],'session_key'=>self::KEY,'generation'=>0],$headers)->assertOk();
        $this->travel(15)->seconds();
        $this->postJson(self::EVENT,['session_key'=>self::KEY,'sequence'=>1,'event'=>'heartbeat','generation'=>0],$headers)->assertOk()->assertJsonPath('data.seconds',15);
        $this->travel(5)->seconds();
        $this->flushHeaders();
        $body=['session_key'=>self::KEY,'generation'=>0,'_token'=>'fixture-playtime-csrf','launch'=>$headers['X-RM-Playtime-Launch']];
        $this->postJson($close,array_replace($body,['_token'=>'wrong']))->assertStatus(419);
        $this->postJson($close,array_replace($body,['launch'=>'invalid']))->assertNotFound();
        $this->postJson($close,$body+['seconds'=>99])->assertUnprocessable();
        $this->postJson($close,array_replace($body,['generation'=>1]))->assertConflict();
        $this->actingAs($other)->postJson($close,$body)->assertNotFound();
        $this->actingAs($owner);
        config(['playtime.easyrpg_tracking_enabled'=>false]);
        $this->postJson($close,$body)->assertNotFound();
        config(['playtime.easyrpg_tracking_enabled'=>true]);
        $terminal=$this->postJson($close,$body)->assertOk()->assertJsonPath('data.seconds',15)->assertJsonPath('data.state','ended')->json('data');
        $this->postJson($close,$body)->assertOk()->assertJsonPath('data',$terminal);
        $this->assertDatabaseCount('play_sessions',1);
    }

    public function test_feature_flags_csrf_validation_and_rate_limits(): void
    {
        $owner=ArchiveFixtures::account('playtime-http-validation');
        $banned=ArchiveFixtures::account('playtime-http-banned','member',true);
        $game=ArchiveFixtures::game($owner);
        $url='/playtime/data/games/'.$game['game'];
        $start=['game_id'=>$game['game'],'gamefile_id'=>$game['file'],'session_key'=>self::KEY,'generation'=>0];
        $this->actingAs($owner);
        $this->csrf();
        $this->getJson($url)->assertNotFound();
        $this->postJson(self::START,$start)->assertNotFound();
        $this->enable();
        config(['playtime.sessions_http_enabled'=>false]);
        $this->postJson(self::START,$start)->assertNotFound();
        $this->getJson($url)->assertOk();
        config(['playtime.sessions_http_enabled'=>true]);
        $this->withHeaders($this->trackingHeaders($game));
        config(['playtime.easyrpg_tracking_enabled'=>false]);
        $this->postJson(self::START,$start)->assertNotFound();
        $this->postJson(self::EVENT,['session_key'=>self::KEY,'sequence'=>1,'event'=>'end','generation'=>0])->assertNotFound();
        $this->postJson('/playtime/data/sessions/close',['session_key'=>self::KEY,'generation'=>0])->assertNotFound();
        config(['playtime.easyrpg_tracking_enabled'=>true]);
        foreach ([$url.'/manual',self::START,self::EVENT,'/playtime/data/sessions/close'] as $path) {
            $this->getJson($path)->assertStatus(405);
            $this->postJson($path,[],['X-CSRF-TOKEN'=>'wrong'])->assertStatus(419);
        }
        foreach ([['seconds'=>true,'revision'=>0,'generation'=>0],['seconds'=>'12','revision'=>0,'generation'=>0],['seconds'=>-1,'revision'=>0,'generation'=>0],['seconds'=>12,'revision'=>0,'generation'=>0,'user_id'=>$owner->id]] as $input) {
            $this->postJson($url.'/manual',$input)->assertUnprocessable()->assertHeader('Cache-Control','no-store, private');
        }
        $this->postJson($url.'/manual?seconds=12',['seconds'=>12,'revision'=>0,'generation'=>0])->assertUnprocessable();
        $this->post($url.'/manual',['seconds'=>12,'revision'=>0,'generation'=>0])->assertStatus(415);
        $this->call('POST',$url.'/manual',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_X_CSRF_TOKEN'=>'fixture-playtime-csrf'],'{')->assertUnprocessable();
        $this->postJson(self::EVENT,['session_key'=>str_repeat('x',5000),'sequence'=>1,'event'=>'end'])->assertStatus(413);
        $this->getJson('/playtime/data/games/99999999999999999999999')->assertNotFound();
        $this->actingAs($banned)->postJson(self::START,$start)->assertForbidden();
        $this->actingAs($owner);
        // Two prior start attempts consumed the same user's start bucket.
        $limited=false;
        for($i=0;$i<13;$i++) {
            $response=$this->postJson(self::START,$start+['unexpected'=>1]);
            if($response->status()===429) {
                $response->assertHeader('Cache-Control','no-store, private');
                $limited=true;
                break;
            }
            $response->assertUnprocessable();
        }
        $this->assertTrue($limited);
        $this->assertDatabaseCount('play_sessions',0);
        $this->assertDatabaseCount('user_manual_playtimes',0);
    }
}
