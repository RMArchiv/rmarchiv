<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ArchiveFixtures;

final class EasyRpgPlaytimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_tracking_panel_is_opt_in_flagged_and_bound_to_player_file(): void
    {
        $owner=ArchiveFixtures::account('easyrpg-playtime-owner');
        $game=ArchiveFixtures::game($owner);
        $url='/player/'.$game['file'].'/play';
        $this->get($url)->assertRedirect();
        $this->actingAs($owner)->get($url)->assertOk()->assertDontSee('data-easyrpg-playtime',false);
        config(['library.enabled'=>true,'playtime.enabled'=>true,'playtime.sessions_http_enabled'=>true]);
        $this->get($url)->assertOk()->assertDontSee('data-easyrpg-playtime',false);
        config(['playtime.easyrpg_tracking_enabled'=>true]);
        $this->get($url)->assertOk()->assertSee('data-easyrpg-playtime',false)
            ->assertSee('data-game-id="'.$game['game'].'"',false)->assertSee('data-file-id="'.$game['file'].'"',false)
            ->assertSee('data-start-url="/playtime/data/sessions/start"',false)
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer')
            ->assertDontSee('rel="canonical"',false)->assertDontSee('stats.rmarchiv.de');
        $this->get($url.'?load-game-id=1')->assertOk()->assertSee('data-easyrpg-playtime',false);
        $this->get($url.'?game=other')->assertOk()->assertDontSee('data-easyrpg-playtime',false);
        $this->get($url.'?load-game-id[]=1')->assertOk()->assertDontSee('data-easyrpg-playtime',false);
        $forbidden=ArchiveFixtures::game($owner,false,true);
        $this->get('/player/'.$forbidden['file'].'/play')->assertForbidden();
        $this->assertDatabaseCount('play_sessions',0);
    }
}
