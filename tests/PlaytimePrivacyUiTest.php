<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Middleware\VerifyCsrfToken;
use App\Services\ManualPlaytime;
use App\Services\PlaySessions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ArchiveFixtures;

final class PlaytimePrivacyUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_native_privacy_form_is_available_without_tracking_and_requires_fresh_confirmation(): void
    {
        $owner=ArchiveFixtures::account('privacy-ui-owner');
        $other=ArchiveFixtures::account('privacy-ui-other','admin');
        $game=ArchiveFixtures::game($owner);
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        app(ManualPlaytime::class)->replace($owner,$game['game'],['seconds'=>123,'revision'=>0]);
        app(ManualPlaytime::class)->replace($other,$game['game'],['seconds'=>456,'revision'=>0]);
        app(PlaySessions::class)->start($owner,$game['game'],$game['file'],'00000000-0000-4000-8000-000000000001');
        config(['library.enabled'=>false,'playtime.enabled'=>false]);
        $path='/playtime/privacy';
        $erase=$path.'/erase';
        $this->get($path)->assertRedirect(route('login'));
        $this->actingAs($owner);
        $this->app->instance(VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests() { return false; }
        });
        $this->withSession(['_token'=>'fixture-privacy-ui']);
        $this->get($path)->assertOk()->assertSee('data-playtime-export',false)
            ->assertSee('data-playtime-erase-form',false)->assertSee('name="generation" value="0"',false)
            ->assertDontSee('rel="canonical"',false)->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeader('X-Robots-Tag','noindex, nofollow');
        $this->get($erase)->assertStatus(405);
        $this->post($erase,['confirm'=>1,'generation'=>0])->assertStatus(419);
        $this->post($erase,['_token'=>'fixture-privacy-ui','generation'=>0])->assertStatus(422)
            ->assertSee('data-playtime-privacy-error',false)->assertSessionMissing('_old_input');
        $this->assertDatabaseHas('user_manual_playtimes',['user_id'=>$owner->id,'seconds'=>123]);
        $input=['_token'=>'fixture-privacy-ui','generation'=>0,'confirm'=>1];
        $this->post($erase,$input)->assertRedirect($path);
        $this->get($path)->assertOk()->assertSee('data-playtime-erased',false)->assertSee('name="generation" value="1"',false);
        $this->assertDatabaseMissing('play_sessions',['user_id'=>$owner->id]);
        $this->assertDatabaseMissing('user_manual_playtimes',['user_id'=>$owner->id]);
        $this->assertDatabaseHas('user_manual_playtimes',['user_id'=>$other->id,'seconds'=>456]);
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        app(ManualPlaytime::class)->replace($owner,$game['game'],['seconds'=>17,'revision'=>0],1);
        $this->post($erase,$input)->assertStatus(409)->assertSee('data-playtime-privacy-error',false);
        $this->assertDatabaseHas('user_manual_playtimes',['user_id'=>$owner->id,'seconds'=>17]);
        $this->assertDatabaseHas('games',['id'=>$game['game']]);
    }
}
