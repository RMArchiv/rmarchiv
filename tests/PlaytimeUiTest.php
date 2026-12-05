<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class PlaytimeUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_form_correction_and_conflict(): void
    {
        $owner=ArchiveFixtures::account('playtime-ui-owner');
        $other=ArchiveFixtures::account('playtime-ui-other','admin');
        $game=ArchiveFixtures::game($owner);
        $path='/playtime/game/'.$game['game'];
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $this->get($path)->assertRedirect(route('login'));
        $this->actingAs($owner);
        $this->app->instance(VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests() { return false; }
        });
        $this->withSession(['_token'=>'fixture-playtime']);
        $this->get($path)->assertOk()->assertSee('data-playtime-form',false)->assertDontSee('rel="canonical"',false)
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer');
        $this->get($path.'/add')->assertOk();
        $this->get('/games/'.$game['game'])->assertOk()->assertSee('data-playtime-link',false);
        $this->get('/library/games/'.$game['game'])->assertOk()->assertSee('data-playtime-link',false);
        $this->post($path.'/store',['hours'=>1,'minutes'=>2,'seconds'=>3,'revision'=>0,'generation'=>0])->assertStatus(419);
        $input=['_token'=>'fixture-playtime','hours'=>1,'minutes'=>2,'seconds'=>3,'revision'=>0,'generation'=>0];
        $this->post($path.'/store',$input)->assertRedirect($path);
        $this->get($path)->assertOk()->assertSee('data-playtime-saved',false);
        $this->assertDatabaseHas('user_manual_playtimes',['user_id'=>$owner->id,'game_id'=>$game['game'],'seconds'=>3723,'revision'=>1]);
        $this->post($path.'/store',$input)->assertRedirect($path);
        $this->post($path.'/store',array_replace($input,['hours'=>2]))->assertStatus(409)->assertSee('data-playtime-error',false);
        $this->post($path.'/store',array_replace($input,['minutes'=>60,'revision'=>1]))->assertStatus(422)->assertSee('role="alert"',false)->assertSee('value="60"',false)
            ->assertSee('id="playtime-minutes-error"',false)->assertSessionMissing('_old_input');
        $this->assertDatabaseHas('user_manual_playtimes',['user_id'=>$owner->id,'seconds'=>3723,'revision'=>1]);
        $this->actingAs($other)->get($path)->assertOk()->assertDontSee('value="1"',false);
        $this->assertDatabaseCount('user_manual_playtimes',1);
        $this->actingAs($owner)->post($path.'/store',array_replace($input,['hours'=>0,'minutes'=>0,'seconds'=>0,'revision'=>1]))->assertRedirect($path);
        $this->assertDatabaseHas('user_manual_playtimes',['user_id'=>$owner->id,'seconds'=>0,'revision'=>2]);
        config(['playtime.enabled'=>false]);
        $this->get($path)->assertStatus(501);
        $this->get('/games/'.$game['game'])->assertOk()->assertDontSee('data-playtime-link',false);
    }

    public function test_incomplete_manual_playtime_routes_fail_closed_for_each_disabled_parent_flag(): void
    {
        $owner=ArchiveFixtures::account('playtime-gate-owner');
        $game=ArchiveFixtures::game($owner);
        $path='/playtime/game/'.$game['game'];
        $routes=[
            ['GET','/playtime'],
            ['GET',$path],
            ['GET',$path.'/add'],
            ['POST',$path.'/store'],
        ];

        foreach ($routes as [$method,$url]) {
            $response=$method==='POST'
                ? $this->post($url,['hours'=>0,'minutes'=>0,'seconds'=>0,'revision'=>0,'generation'=>0])
                : $this->get($url);
            $response->assertRedirect(route('login'));
        }

        $this->actingAs($owner);
        foreach ([
            ['library.enabled'=>false,'playtime.enabled'=>true],
            ['library.enabled'=>true,'playtime.enabled'=>false],
        ] as $flags) {
            config($flags);
            foreach ($routes as [$method,$url]) {
                $response=$method==='POST'
                    ? $this->post($url,['hours'=>0,'minutes'=>0,'seconds'=>0,'revision'=>0,'generation'=>0])
                    : $this->get($url);
                $response->assertStatus(501);
            }
        }

        $this->assertDatabaseCount('user_manual_playtimes',0);
        $this->assertDatabaseCount('play_sessions',0);
    }
}
