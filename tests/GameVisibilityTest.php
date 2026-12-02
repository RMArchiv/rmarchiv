<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class GameVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $owner = ArchiveFixtures::account('visibility-owner');
        $other = ArchiveFixtures::account('visibility-other');
        $public = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true);
        $banned = ArchiveFixtures::game($owner);
        $deleted = ArchiveFixtures::game($owner);
        DB::table('games')->where('id', $banned['game'])->update(['is_banned' => 1, 'title' => 'Visibility Banned Fixture']);
        DB::table('games')->where('id', $deleted['game'])->update(['deleted_at' => now(), 'title' => 'Visibility Deleted Fixture']);
        foreach ([$public, $restricted, $banned, $deleted] as $entry) {
            DB::table('games_files')->where('id', $entry['file'])->update(['filename' => 'games/fixture-'.$entry['file'].'.zip']);
            Storage::disk('local')->put('games/fixture-'.$entry['file'].'.zip', 'fixture');
        }
        return [$owner, $other, $public, $restricted, $banned, $deleted];
    }

    public function test_default_opt_in_revocation_and_account_isolation(): void
    {
        [$owner, $other, $public, $restricted, $banned, $deleted] = $this->fixture();
        $route = '/user_settings/nsfw';
        $this->assertDatabaseHas('user_settings', ['user_id' => $owner->id, 'show_nsfw' => 0]);
        $this->postJson($route, ['show_nsfw' => 1])->assertUnauthorized();
        foreach ([$restricted, $banned, $deleted] as $entry) {
            $this->get('/games/'.$entry['game'])->assertNotFound();
            $this->get('/games/'.$entry['game'].'/screenshot/show/1')->assertNotFound();
            $this->head('/games/download/'.$entry['file'].'/'.time())->assertForbidden();
        }
        $this->get('/games/'.$public['game'])->assertOk();
        $this->get('/games/'.$public['game'].'/screenshot/show/1')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($owner);
        $this->get('/user_settings')->assertOk()->assertSee('name="show_nsfw"', false);
        $this->postJson($route, ['show_nsfw' => ['1']])->assertUnprocessable();
        $this->get('/games/'.$restricted['game'])->assertNotFound();
        $this->post($route, ['show_nsfw' => 1, 'user_id' => $other->id])->assertRedirect('/user_settings');
        $this->assertDatabaseHas('user_settings', ['user_id' => $owner->id, 'show_nsfw' => 1]);
        $this->assertDatabaseHas('user_settings', ['user_id' => $other->id, 'show_nsfw' => 0]);
        $this->get('/games/'.$restricted['game'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/games/'.$restricted['game'].'/screenshot/show/1')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->head('/games/download/'.$restricted['file'].'/'.time())->assertOk();
        $this->get('/games/'.$banned['game'])->assertNotFound();
        $this->get('/games/'.$deleted['game'])->assertNotFound();
        $this->actingAs($other)->get('/games/'.$restricted['game'])->assertNotFound();
        $this->actingAs($owner)->post($route, ['show_nsfw' => 0])->assertRedirect('/user_settings');
        $this->get('/games/'.$restricted['game'])->assertNotFound();
        $this->head('/games/download/'.$restricted['file'].'/'.time())->assertForbidden();
    }

    public function test_catalog_home_and_autocomplete_recheck_visibility_without_stale_results(): void
    {
        [$owner, $other, $public, $restricted, $banned, $deleted] = $this->fixture();
        $title = 'Synthetic Restricted Game';
        $this->actingAs($owner);
        $this->get('/')->assertOk()->assertDontSee($title);
        $this->get('/games')->assertOk()->assertDontSee($title);
        $this->get('/search/title/asc/Synthetic')->assertOk()->assertDontSee($title);
        $this->getJson('/ac_games/Synthetic')->assertOk()->assertDontSee($title);
        $this->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get('/')->assertOk()->assertSee($title);
        $this->get('/games')->assertOk()->assertSee($title);
        $this->get('/search/title/asc/Synthetic')->assertOk()->assertSee($title);
        $this->getJson('/ac_games/Synthetic')->assertOk()->assertSee($title);
        $this->actingAs($other)->get('/')->assertOk()->assertDontSee($title);
        $this->actingAs($owner);
        DB::table('games')->where('id', $restricted['game'])->update(['is_banned' => 1]);
        $this->get('/')->assertOk()->assertDontSee($title);
        $this->get('/games')->assertOk()->assertDontSee($title);
        $this->getJson('/ac_games/Synthetic')->assertOk()->assertDontSee($title);
    }

    public function test_public_api_and_backup_contracts_are_separate(): void
    {
        [$owner, $other, $public, $restricted, $banned, $deleted] = $this->fixture();
        foreach (['/api/games', '/api/v2/games', '/api/v3/games', '/api/v3/games/search?q=Synthetic', '/api/client/games/0'] as $path) {
            $this->getJson($path)->assertOk()->assertSee('Synthetic Public Game')
                ->assertDontSee('Synthetic Restricted Game')->assertDontSee('Visibility Banned Fixture')
                ->assertDontSee('Visibility Deleted Fixture');
        }
        foreach ([$restricted, $banned, $deleted] as $entry) {
            foreach (['/api/games/'.$entry['game'], '/api/v3/games/'.$entry['game'],
                '/api/v3/games/'.$entry['game'].'/screenshots', '/api/v3/games/'.$entry['game'].'/gamefiles',
                '/api/v3/games/'.$entry['game'].'/awards', '/api/v3/games/'.$entry['game'].'/cdcs',
                '/api/v3/comments?type=game&id='.$entry['game'], '/api/client/screenshots/'.$entry['game']] as $path) {
                $this->getJson($path)->assertNotFound();
            }
        }
        $secret = str_repeat('synthetic-backup-token-', 3);
        config(['services.backup_download.token' => $secret]);
        $headers = ['Authorization' => 'Bearer '.$secret];
        $this->postJson('/tako/downlbla', ['id' => $restricted['file']], $headers)->assertOk();
        $this->postJson('/tako/downlbla', ['id' => $banned['file']], $headers)->assertForbidden()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson('/tako/downlbla', ['id' => $deleted['file']], $headers)->assertForbidden()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([$public['game']], Game::catalogVisible()->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_legacy_catalog_archive_gaps_history_and_cdc_follow_visibility(): void
    {
        [$owner, $other, $public, $restricted, $banned, $deleted] = $this->fixture();
        foreach ([$public, $restricted, $banned, $deleted] as $entry) {
            DB::table('games')->where('id', $entry['game'])->update(['desc_md' => '', 'desc_html' => '']);
            DB::table('games_files')->where('id', $entry['file'])->update(['forbidden' => 1]);
            DB::table('games_coupdecoeur')->insert(['game_id' => $entry['game'], 'user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $paths = ['/langeliste', '/cdc', '/missing/notags', '/missing/gamescreens',
            '/missing/gamefiles', '/missing/gamedesc'];
        foreach ($paths as $path) {
            $this->get($path)->assertOk()->assertSee('Synthetic Public Game')
                ->assertDontSee('Synthetic Restricted Game')->assertDontSee('Visibility Banned Fixture')
                ->assertDontSee('Visibility Deleted Fixture');
        }
        $this->get('/history/game/'.$public['game'])->assertOk();
        $this->actingAs($owner);
        $this->get('/reports/add/game/'.$restricted['game'])->assertNotFound();
        $this->get('/history/game/'.$restricted['game'])->assertNotFound();
        $this->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        foreach ($paths as $path) {
            $this->get($path)->assertOk()->assertSee('Synthetic Restricted Game')
                ->assertDontSee('Visibility Banned Fixture')->assertDontSee('Visibility Deleted Fixture');
        }
        $this->get('/reports/add/game/'.$restricted['game'])->assertOk();
        $this->get('/history/game/'.$restricted['game'])->assertOk();
        $this->get('/history/game/'.$banned['game'])->assertNotFound();
        $this->get('/history/game/'.$deleted['game'])->assertNotFound();
        foreach (['developer.name/asc', 'game.release_date/desc', 'release_date/asc', 'invalid/invalid'] as $order) {
            $this->get('/missing/gamefiles/'.$order)->assertOk()
                ->assertSee('Synthetic Public Game')->assertSee('Synthetic Restricted Game');
        }
        $this->actingAs($other)->get('/cdc')->assertOk()->assertDontSee('Synthetic Restricted Game');
    }
}
