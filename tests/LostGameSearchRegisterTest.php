<?php

declare(strict_types=1);

namespace Tests;

use App\Services\LostGameSearchRegister;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ArchiveFixtures;

final class LostGameSearchRegisterTest extends TestCase
{
    use RefreshDatabase;

    private function denied(callable $fn, int $status): void
    {
        try {
            $fn();
            $this->fail('Invalid transition accepted');
        } catch (HttpExceptionInterface $error) {
            $this->assertSame($status, $error->getStatusCode());
        }
    }

    private function ids(): array
    {
        $response = $this->get('/missing/lost-games')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertDontSee('PRIVATE-REGISTER-ACTOR')
            ->assertDontSee('actor_id')
            ->assertDontSee('revision');
        return $response->viewData('games')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_default_off_and_explicit_independent_moderation(): void
    {
        $proposer = ArchiveFixtures::account('PRIVATE-REGISTER-ACTOR','admin');
        $reviewer = ArchiveFixtures::account('register-reviewer','owner');
        $member = ArchiveFixtures::account('register-member');
        $banned = ArchiveFixtures::account('register-banned','admin',true);
        $game = ArchiveFixtures::game($proposer);
        $other = ArchiveFixtures::game($proposer,false,true);
        $id = $game['game'];
        $register = app(LostGameSearchRegister::class);
        $this->get('/missing/lost-games')->assertNotFound();
        $this->get('/missing')->assertOk()->assertDontSee(route('missing.lost-games'));
        $this->denied(fn () => $register->transition($proposer,$id,0,'pending'),404);
        config(['preservation.lost_game_register_enabled'=>true]);
        $this->assertSame([], $this->ids());
        $this->get('/missing')->assertOk()->assertSee(route('missing.lost-games'));
        $this->denied(fn () => $register->transition($member,$id,0,'pending'),403);
        $this->denied(fn () => $register->transition($banned,$id,0,'pending'),403);
        $this->denied(fn () => $register->transition($reviewer,$id,0,'searching'),409);
        $this->assertSame(1,$register->transition($proposer,$id,0,'pending'));
        $this->assertSame([], $this->ids());
        $this->denied(fn () => $register->transition($proposer,$id,1,'searching'),403);
        $this->denied(fn () => $register->transition($reviewer,$id,0,'searching'),409);
        $this->assertSame(2,$register->transition($reviewer,$id,1,'searching'));
        $this->assertSame([$id], $this->ids());
        $this->assertSame(3,$register->transition($proposer,$id,2,'withdrawn'));
        $this->assertSame([], $this->ids());
        $this->denied(fn () => $register->transition($reviewer,$id,2,'searching'),409);
        $this->assertSame(4,$register->transition($proposer,$id,3,'pending'));
        $this->assertSame(5,$register->transition($reviewer,$id,4,'rejected'));
        $this->assertSame([], $this->ids());
        $this->assertSame(['pending','searching','withdrawn','pending','rejected'],
            DB::table('lost_game_search_events')->where('game_id',$id)->orderBy('revision')->pluck('state')->all());
        $this->assertDatabaseCount('lost_game_search_events',5);
        // Missing and restricted versions are not automatic lost-game cases.
        $this->get('/games/'.$other['game'])->assertOk();
        $this->get('/missing/lost-games?page[]=1')->assertUnprocessable();
        $this->get('/missing/lost-games?state=pending')->assertUnprocessable();
        $this->post('/missing/lost-games')->assertStatus(405);
        config(['preservation.lost_game_register_enabled'=>false]);
        $this->get('/missing/lost-games')->assertNotFound();
    }

    public function test_latest_state_is_filtered_by_current_public_visibility(): void
    {
        config(['preservation.lost_game_register_enabled'=>true]);
        $admin=ArchiveFixtures::account('register-admin','admin');
        $owner=ArchiveFixtures::account('register-owner','owner');
        $register=app(LostGameSearchRegister::class);
        $ids=[];
        foreach (['public','deleted_at','is_banned','internal_qa','nsfw'] as $state) {
            $id=ArchiveFixtures::game($admin)['game'];
            $register->transition($admin,$id,0,'pending');
            $register->transition($owner,$id,1,'searching');
            $ids[$state]=$id;
            if ($state!=='public') {
                DB::table('games')->where('id',$id)->update([$state=>$state==='deleted_at'?now():1]);
                try {
                    $register->transition($owner,$id,2,'withdrawn');
                    $this->fail('Nonpublic game accepted');
                } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                    $this->assertTrue(true);
                }
            }
        }
        $this->assertSame([$ids['public']],$this->ids());
        $this->actingAs($owner)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->assertSame([$ids['public']],$this->ids());
        // A deleted proposer must not be bypassed as an independent approval.
        $pending=ArchiveFixtures::game($admin)['game'];
        $register->transition($admin,$pending,0,'pending');
        DB::table('lost_game_search_events')->where('game_id',$pending)->update(['actor_id'=>null]);
        $this->denied(fn () => $register->transition($owner,$pending,1,'searching'),403);
    }
}
