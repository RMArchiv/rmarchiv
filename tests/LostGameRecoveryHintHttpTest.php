<?php

declare(strict_types=1);

namespace Tests;

use App\Services\LostGameSearchRegister;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class LostGameRecoveryHintHttpTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_submission_is_bound_to_current_search_and_never_changes_status(): void
    {
        $admin = ArchiveFixtures::account('hint-admin', 'admin');
        $owner = ArchiveFixtures::account('hint-owner', 'owner');
        $member = ArchiveFixtures::account('hint-member');
        $other = ArchiveFixtures::account('hint-other');
        $banned = ArchiveFixtures::account('hint-banned', 'admin', true);
        $game = ArchiveFixtures::game($admin)['game'];
        $path = '/preservation/lost-games/'.$game.'/hint';
        $queue = '/preservation/lost-games/'.$game.'/hints';
        $hint = 'PRIVATE-HINT-CANARY <script>alert(1)</script>';
        $data = ['generation'=>0,'revision'=>2,'hint'=>$hint,'confirm'=>'1'];

        $this->get($path)->assertRedirect(route('login'));
        $this->actingAs($member)->get($path)->assertNotFound();
        $this->post($path,$data)->assertNotFound();
        config(['preservation.lost_game_register_enabled'=>true]);
        $register = app(LostGameSearchRegister::class);
        $this->get($path)->assertNotFound();
        $register->transition($admin,$game,0,'pending');
        $this->get($path)->assertNotFound();
        $register->transition($owner,$game,1,'searching');

        $this->actingAs($banned)->get($path)->assertForbidden();
        $this->post($path,$data)->assertForbidden();
        $this->actingAs($member)->get($path)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeader('Referrer-Policy','no-referrer')
            ->assertSee('name="hint"',false)->assertDontSee('PRIVATE-HINT-CANARY');
        $this->get($queue)->assertForbidden();
        $this->post($path,$data)->assertRedirect($path);
        $this->get($path)->assertOk()->assertDontSee('name="hint"',false)->assertDontSee('PRIVATE-HINT-CANARY');
        $this->post($path,$data)->assertRedirect($path);
        $this->post($path,array_replace($data,['hint'=>'A different hint']))->assertConflict();
        $this->assertDatabaseCount('lost_game_recovery_hints',1);
        $this->assertDatabaseCount('lost_game_search_events',2);

        $this->actingAs($other)->get($path)->assertOk()->assertSee('name="hint"',false)->assertDontSee('PRIVATE-HINT-CANARY');
        $this->get($queue)->assertForbidden();
        $this->actingAs($owner)->get($queue)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertSee($hint)->assertDontSee($hint,false);
        $this->get('/missing/lost-games')->assertOk()->assertSee('data-lost-game="'.$game.'"',false)
            ->assertDontSee('PRIVATE-HINT-CANARY');

        $register->transition($owner,$game,2,'withdrawn');
        $this->actingAs($other)->get($path)->assertNotFound();
        $this->post($path,$data)->assertNotFound();
        $register->transition($admin,$game,3,'pending');
        $register->transition($owner,$game,4,'searching');
        $this->post($path,$data)->assertConflict();
        $this->post($path,array_replace($data,['revision'=>5]))->assertRedirect($path);
        $this->assertDatabaseCount('lost_game_recovery_hints',2);
        $this->assertDatabaseCount('lost_game_search_events',5);
        app(\App\Services\LostGameVisibilityGuard::class)->change($owner,$game,['internal_qa'=>1]);
        $this->get($path)->assertNotFound();
        $this->actingAs($owner)->get($queue)->assertNotFound();
    }

    public function test_submission_validates_explicit_confirmation_and_input_boundary(): void
    {
        config(['preservation.lost_game_register_enabled'=>true]);
        $admin = ArchiveFixtures::account('hint-validation-admin','admin');
        $owner = ArchiveFixtures::account('hint-validation-owner','owner');
        $member = ArchiveFixtures::account('hint-validation-member');
        $game = ArchiveFixtures::game($admin)['game'];
        $register = app(LostGameSearchRegister::class);
        $register->transition($admin,$game,0,'pending');
        $register->transition($owner,$game,1,'searching');
        $path = '/preservation/lost-games/'.$game.'/hint';
        $data = ['generation'=>0,'revision'=>2,'hint'=>'Potential recovery source','confirm'=>'1'];
        $this->actingAs($member);
        foreach ([
            array_diff_key($data,['confirm'=>true]),
            array_replace($data,['hint'=>str_repeat('a',1001)]),
            array_replace($data,['hint'=>['not a string']]),
            $data+['submitted_by'=>$owner->id],
        ] as $invalid) {
            $this->post($path,$invalid)->assertUnprocessable();
        }
        $this->post($path.'?hint=private',$data)->assertUnprocessable();
        $this->assertDatabaseCount('lost_game_recovery_hints',0);
        $this->assertDatabaseCount('lost_game_search_events',2);
    }
}
