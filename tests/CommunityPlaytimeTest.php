<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Middleware\VerifyCsrfToken;
use App\Services\CommunityPlaytime;
use App\Services\CommunityPlaytimeConsent;
use App\Services\PlaytimePrivacy;
use App\Services\ManualPlaytime;
use App\Services\PlaySessions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class CommunityPlaytimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_consent_requires_confirmation_csrf_and_current_revision(): void
    {
        $owner=ArchiveFixtures::account('community-owner');
        $other=ArchiveFixtures::account('community-other','admin');
        $path='/playtime/privacy/community';
        $input=['intent'=>'enable','confirm'=>'1','revision'=>'0','policy_version'=>'1','generation'=>'0'];
        $this->get($path)->assertStatus(405);
        $this->post($path,$input)->assertRedirect(route('login'));
        $this->actingAs($owner)->get('/playtime/privacy')->assertOk()
            ->assertSee('data-community-status="disabled"',false)->assertSee('data-community-unavailable',false)
            ->assertDontSee('data-community-form',false);
        $this->app->instance(VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->withSession(['_token'=>'fixture-community']);
        $this->post($path,$input)->assertStatus(419);
        $input['_token']='fixture-community';
        $this->post($path,$input)->assertNotFound();
        config(['playtime.community_consent_enabled'=>true]);
        $this->get('/playtime/privacy')->assertOk()->assertSee('data-community-form',false)
            ->assertSee('id="community-confirm"',false)->assertHeader('Cache-Control','no-store, private');
        $this->post($path,array_diff_key($input,['confirm'=>true]))->assertUnprocessable();
        $this->post($path,$input+['user_id'=>$other->id])->assertUnprocessable();
        $this->post($path,$input)->assertRedirect('/playtime/privacy');
        $this->get('/playtime/privacy')->assertOk()->assertSee('data-community-status="enabled"',false);
        $this->assertDatabaseHas('playtime_community_consents',['user_id'=>$owner->id,'enabled'=>1,'revision'=>1]);
        $this->assertDatabaseMissing('playtime_community_consents',['user_id'=>$other->id]);
        config(['playtime.community_consent_enabled'=>false]);
        $this->get('/playtime/privacy')->assertOk()->assertSee('value="revoke"',false);
        $this->post($path,array_replace($input,['intent'=>'revoke','revision'=>'1']))->assertRedirect('/playtime/privacy');
        $this->assertDatabaseHas('playtime_community_consents',['user_id'=>$owner->id,'enabled'=>0,'revision'=>2]);
        $rows=json_decode($this->get('/playtime/data/export')->assertOk()->streamedContent(),true,512,JSON_THROW_ON_ERROR);
        $this->assertCount(1,$rows);
        $this->assertSame('community_consent',$rows[0]['kind']);
        $this->assertFalse($rows[0]['enabled']);
        $this->assertArrayNotHasKey('user_id',$rows[0]);
    }

    public function test_erasure_and_revocation_reject_stale_grants(): void
    {
        $owner=ArchiveFixtures::account('community-erase');
        $other=ArchiveFixtures::account('community-erase-empty');
        config(['playtime.community_consent_enabled'=>true]);
        $service=app(CommunityPlaytimeConsent::class);
        $this->assertFalse($service->get($owner)['enabled']);
        $service->replace($owner,true,0,1,0);
        app(PlaytimePrivacy::class)->erase($owner,0);
        app(PlaytimePrivacy::class)->erase($other,0);
        foreach ([$owner,$other] as $actor) {
            try {
                $service->replace($actor,true,0,1,0);
                $this->fail('Stale grant accepted');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                $this->assertSame(409,$e->getStatusCode());
            }
            $this->assertFalse($service->get($actor)['enabled']);
        }
        $this->assertDatabaseHas('playtime_community_consents',['user_id'=>$owner->id,'enabled'=>0,'revision'=>2]);
        $this->assertDatabaseMissing('playtime_community_consents',['user_id'=>$other->id]);
        $service->replace($owner,true,2,1,1);
        $service->replace($owner,false,3,1,1);
        foreach ([[3,1],[4,2]] as [$revision,$policy]) {
            try {
                $service->replace($owner,true,$revision,$policy,1);
                $this->fail('Stale revision or policy accepted');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                $this->assertSame(409,$e->getStatusCode());
            }
        }
        $this->assertFalse($service->get($owner)['enabled']);
    }

    public function test_internal_candidate_counts_distinct_consented_accounts_only(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true,'playtime.community_consent_enabled'=>true]);
        $first=ArchiveFixtures::account('community-aggregate-0');
        $game=ArchiveFixtures::game($first);
        $id=$game['game'];
        $service=app(CommunityPlaytimeConsent::class);
        $aggregate=app(CommunityPlaytime::class);
        $this->assertNull($aggregate->candidate($id));
        config(['playtime.community_aggregation_enabled'=>true]);
        $this->assertNull($aggregate->candidate($id));
        $actors=[];
        for($i=0;$i<20;$i++) {
            $actor=$i===0?$first:ArchiveFixtures::account('community-aggregate-'.$i);
            $actors[]=$actor;
            $service->replace($actor,true,0,1,0);
            DB::table('play_sessions')->insert([
                'user_id'=>$actor->id,'game_id'=>$id,'gamefile_id'=>$game['file'],
                'session_key'=>sprintf('00000000-0000-4000-8000-%012d',$i+1),
                'state'=>'ended','seconds'=>1800,'last_sequence'=>1,'last_event'=>'end',
                'started_at_epoch'=>1800000000,'last_seen_epoch'=>1800001800,'created_at'=>now(),'updated_at'=>now(),
            ]);
            if ($i===0) {
                $extra=(array)DB::table('play_sessions')->where('user_id',$first->id)->first();
                unset($extra['id']);
                DB::table('play_sessions')->insert(array_replace($extra,[
                    'session_key'=>'00000000-0000-4000-8000-000000000098','state'=>'active',
                    'seconds'=>43200,'last_seen_epoch'=>1800043200,
                ]));
            }
            if($i<19) $this->assertNull($aggregate->candidate($id));
        }
        $this->assertSame(['average_minutes'=>30],$aggregate->candidate($id));
        $this->assertNull($aggregate->forPublicGame($id));
        $url='/games/'.$id;
        $this->get($url)->assertOk()->assertDontSee('data-community-playtime',false);
        config(['playtime.community_public_enabled'=>true]);
        foreach (['library.enabled','playtime.enabled','playtime.community_consent_enabled','playtime.community_aggregation_enabled'] as $flag) {
            config([$flag=>false]);
            $this->assertNull($aggregate->forPublicGame($id));
            $this->get($url)->assertOk()->assertDontSee('data-community-playtime',false);
            config([$flag=>true]);
        }
        $this->withHeader('Accept-Language','en-US')->get($url)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')
            ->assertViewHas('communityPlaytime',['average_minutes'=>30])
            ->assertSee('data-community-playtime',false)->assertSee('Approx. 30 minutes average playtime');
        // Extra session for one account affects its total, not the sample size.
        $extra=(array)DB::table('play_sessions')->where('user_id',$first->id)->where('state','ended')->first();
        unset($extra['id']);
        DB::table('play_sessions')->insert(array_replace($extra,['session_key'=>'00000000-0000-4000-8000-000000000099','seconds'=>28800,'last_seen_epoch'=>1800028800]));
        $outsider=ArchiveFixtures::account('community-no-consent');
        DB::table('play_sessions')->insert(array_replace($extra,['user_id'=>$outsider->id,'seconds'=>43200]));
        app(ManualPlaytime::class)->replace($first,$id,['seconds'=>999999,'revision'=>0]);
        $this->assertSame(['average_minutes'=>60],$aggregate->candidate($id));
        $service->replace($actors[19],false,1,1,0);
        $this->assertNull($aggregate->candidate($id));
        $this->get($url)->assertOk()->assertDontSee('data-community-playtime',false);
        $service->replace($actors[19],true,2,1,0);
        DB::table('users')->where('id',$actors[19]->id)->update(['banned_at'=>now()]);
        $this->assertNull($aggregate->candidate($id));
        DB::table('users')->where('id',$actors[19]->id)->update(['banned_at'=>null]);
        DB::table('playtime_community_consents')->where('user_id',$actors[19]->id)->update(['policy_version'=>2]);
        $this->assertNull($aggregate->candidate($id));
        DB::table('playtime_community_consents')->where('user_id',$actors[19]->id)->update(['policy_version'=>1]);
        $this->assertSame(['average_minutes'=>60],$aggregate->candidate($id));
        DB::table('games')->where('id',$id)->update(['nsfw'=>1]);
        $this->assertNull($aggregate->candidate($id));
        DB::table('games')->where('id',$id)->update(['nsfw'=>0]);
        DB::table('games_files')->where('id',$game['file'])->update(['forbidden'=>1]);
        $this->assertNull($aggregate->candidate($id));
        DB::table('games_files')->where('id',$game['file'])->update(['forbidden'=>0]);
        $this->assertSame(['average_minutes'=>60],$aggregate->forPublicGame($id));
        app(PlaytimePrivacy::class)->erase($actors[19],0);
        $this->assertNull($aggregate->candidate($id));
        $this->get($url)->assertOk()->assertDontSee('data-community-playtime',false);
        // Restore only synthetic consent/session in isolation to test catalog removal with a full cohort.
        $service->replace($actors[19],true,4,1,1);
        DB::table('play_sessions')->insert(array_replace($extra,['user_id'=>$actors[19]->id,'seconds'=>1800]));
        $this->assertSame(['average_minutes'=>60],$aggregate->forPublicGame($id));
        DB::table('games_files')->where('id',$game['file'])->delete();
        $this->assertDatabaseHas('play_sessions',['user_id'=>$first->id,'gamefile_id'=>$game['file']]);
        $this->assertNull($aggregate->forPublicGame($id));
    }
}
