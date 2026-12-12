<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class LostGameModerationHttpTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_http_workflow_and_public_projection(): void
    {
        $admin = ArchiveFixtures::account('lost-http-admin', 'admin');
        $owner = ArchiveFixtures::account('lost-http-owner', 'owner');
        $member = ArchiveFixtures::account('lost-http-member');
        $banned = ArchiveFixtures::account('lost-http-banned', 'admin', true);
        $game = ArchiveFixtures::game($admin)['game'];
        $base = '/preservation/lost-games';
        $path = $base.'/'.$game;
        $payload = ['revision'=>0, 'state'=>'pending', 'confirm'=>'1'];

        $this->get($base)->assertRedirect(route('login'));
        $this->actingAs($admin)->get($base)->assertNotFound();
        $this->get($path)->assertNotFound();
        $this->post($path, $payload)->assertNotFound();
        config(['preservation.lost_game_register_enabled'=>true]);
        $this->actingAs($member)->get($base)->assertForbidden();
        $this->get($path)->assertForbidden();
        $this->post($path, $payload)->assertForbidden();
        $this->actingAs($banned)->get($base)->assertForbidden();
        $this->post($path, $payload)->assertForbidden();

        $this->actingAs($admin)->get($path)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer')
            ->assertHeader('X-Robots-Tag','noindex, nofollow')->assertDontSee('rel="canonical"',false)
            ->assertSee('data-current-state="none"',false)->assertSee('value="pending"',false);
        $this->post($path, array_diff_key($payload,['confirm'=>true]))->assertUnprocessable();
        $this->post($path, $payload+['actor_id'=>$owner->id])->assertUnprocessable();
        $this->post($path.'?state=searching', $payload)->assertUnprocessable();
        $this->post($path, $payload)->assertRedirect($path);
        $this->get($path)->assertOk()->assertSee('data-current-state="pending"',false)
            ->assertDontSee('value="searching"',false)->assertSee('value="withdrawn"',false);
        $this->get($base)->assertOk()->assertSee('data-lost-game-review="'.$game.'"',false);
        $this->get('/missing/lost-games')->assertOk()->assertDontSee('data-lost-game="'.$game.'"',false);
        $this->post($path,['revision'=>1,'state'=>'searching','confirm'=>'1'])->assertForbidden();

        $this->actingAs($owner)->get($path)->assertOk()->assertSee('value="searching"',false);
        $this->post($path,['revision'=>0,'state'=>'searching','confirm'=>'1'])->assertConflict();
        $this->post($path,['revision'=>1,'state'=>'searching','confirm'=>'1'])->assertRedirect($path);
        $this->get($path)->assertOk()->assertSee('data-current-state="searching"',false)
            ->assertSee('#1')->assertSee('#2')->assertDontSee('value="searching"',false);
        $this->get($base.'?state=searching')->assertOk()->assertSee('data-lost-game-review="'.$game.'"',false);
        $this->get($base)->assertOk()->assertDontSee('data-lost-game-review="'.$game.'"',false);
        $this->get('/missing/lost-games')->assertOk()->assertSee('data-lost-game="'.$game.'"',false)
            ->assertDontSee('data-lost-game-moderation',false)->assertDontSee('actor_id');
        $this->post($path,['revision'=>2,'state'=>'withdrawn','confirm'=>'1'])->assertRedirect($path);
        $this->get('/missing/lost-games')->assertOk()->assertDontSee('data-lost-game="'.$game.'"',false);
        $this->assertSame(['pending','searching','withdrawn'],DB::table('lost_game_search_events')->orderBy('revision')->pluck('state')->all());
        $this->assertDatabaseCount('lost_game_search_events',3);
        foreach (['?state[]=pending','?state=unknown','?page=0','?actor=1'] as $query) {
            $this->get($base.$query)->assertUnprocessable();
        }
        $this->get($path.'?page[]=1')->assertUnprocessable();
        DB::table('games')->where('id',$game)->update(['internal_qa'=>1]);
        $this->get($path)->assertNotFound();
        $this->get($base.'?state=withdrawn')->assertOk()->assertDontSee('data-lost-game-review="'.$game.'"',false);
        $this->post($path,['revision'=>3,'state'=>'pending','confirm'=>'1'])->assertNotFound();
    }
}
