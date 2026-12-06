<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Developer;
use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Scout\EngineManager;
use Tests\Support\ArchiveFixtures;

final class LegacyCatalogIndexTest extends TestCase
{
    use RefreshDatabase;

    private function fixtureGameData(): array
    {
        $owner = ArchiveFixtures::account('legacy-index-fixture');
        $fixture = ArchiveFixtures::game($owner);
        $data = (array) DB::table('games')->where('id', $fixture['game'])->first();
        unset($data['id']);
        $data['title'] = 'Synthetischer Indexausfall';
        return $data;
    }

    public function test_create_update_and_delete_never_touch_the_disabled_legacy_index(): void
    {
        $this->assertFalse(config('scout.legacy_catalog_sync'));
        config(['scout.driver' => 'tntsearch']);
        $storage = Storage::disk('local');
        // Real invalid index files, only in the isolated fake storage.
        foreach (['games.index', 'developer.index'] as $name) {
            $storage->put($name, 'synthetic corrupt SQLite index');
        }
        config(['scout.tntsearch.storage' => $storage->path('')]);
        $this->mock(EngineManager::class, function ($mock) {
            $mock->shouldReceive('engine')->never();
            $mock->shouldReceive('driver')->never();
        });
        $data = $this->fixtureGameData();
        $game = DB::transaction(fn () => Game::forceCreate($data));
        $dev = DB::transaction(fn () => Developer::create([
            'name' => 'Synthetisches Indexteam', 'short' => '', 'website_url' => '', 'user_id' => $data['user_id'],
        ]));
        DB::table('games_developer')->insert(['game_id'=>$game->id, 'developer_id'=>$dev->id, 'user_id'=>$data['user_id']]);
        $this->getJson('/ac_search_new/Indexausfall?category=games')->assertOk()->assertJsonPath('0.id',$game->id);
        $this->getJson('/ac_search_new/Indexteam?category=developers')->assertOk()->assertJsonPath('0.id',$dev->id);
        DB::transaction(function () use ($game,$dev) {
            $game->title = 'Synthetische Katalogrevision';
            $game->save();
            $dev->name = 'Synthetische Teamrevision';
            $dev->save();
        });
        $this->getJson('/ac_search_new/Katalogrevision?category=games')->assertOk()->assertJsonPath('0.id',$game->id);
        $this->getJson('/ac_search_new/Teamrevision?category=developers')->assertOk()->assertJsonPath('0.id',$dev->id);
        DB::transaction(function () use ($game,$dev) {
            DB::table('games_developer')->where('game_id',$game->id)->delete();
            $dev->delete();
            $game->delete();
        });
        $this->assertDatabaseMissing('games',['id'=>$game->id]);
        $this->assertDatabaseMissing('developer',['id'=>$dev->id]);
        $this->getJson('/ac_search_new/Katalogrevision?category=all')->assertOk()->assertExactJson([]);
        foreach (['games.index','developer.index'] as $name) {
            $this->assertSame('synthetic corrupt SQLite index', $storage->get($name));
        }
    }

    public function test_classified_title_edit_stays_staff_only_when_legacy_index_is_disabled(): void
    {
        $owner = ArchiveFixtures::account('qa-legacy-edit-owner','owner');
        $gameId = ArchiveFixtures::game($owner)['game'];
        DB::table('games')->where('id',$gameId)->update(['internal_qa'=>1,'title'=>'Classified original synthetic game']);
        $this->assertFalse(config('scout.legacy_catalog_sync'));
        config(['scout.driver'=>'tntsearch']);
        $this->mock(EngineManager::class,function ($mock) {
            $mock->shouldReceive('engine')->never();
            $mock->shouldReceive('driver')->never();
        });
        $game=Game::findOrFail($gameId);
        $this->actingAs($owner);
        foreach (['Qaxor Revised Synthetic Game','Classified original synthetic game'] as $title) {
            $game->title=$title;
            $game->save();
            $this->assertTrue($game->fresh()->internal_qa);
            $this->get('/staff/archive?q='.rawurlencode($title))->assertOk()->assertSee('data-staff-game="'.$gameId.'"',false);
            $this->getJson('/ac_search_new/'.rawurlencode($title).'?category=games')->assertOk()->assertExactJson([]);
            $this->get('/games')->assertOk()->assertDontSee($title);
        }
    }

    public function test_explicit_import_is_available_without_automatic_sync(): void
    {
        $data = $this->fixtureGameData();
        $game = Game::forceCreate($data);
        $dev = Developer::create(['name'=>'Manual fixture team','short'=>'','website_url'=>'','user_id'=>$data['user_id']]);
        $storage = Storage::disk('local');
        // The legacy configuration uses a separate connection; override only in this isolated test.
        $db = config('database.connections.mysql');
        config(['scout.driver'=>'tntsearch', 'scout.prefix'=>'qa_manual_', 'scout.tntsearch.storage'=>$storage->path(''),
            'scout.tntsearch.host'=>$db['host'], 'scout.tntsearch.database'=>$db['database'],
            'scout.tntsearch.username'=>$db['username'], 'scout.tntsearch.password'=>$db['password']]);
        $this->assertFalse($storage->exists($game->searchableAs().'.index'));
        Game::makeAllSearchable(500);
        // Separate engine instances, as in separate operator CLI invocations.
        app(EngineManager::class)->forgetDrivers();
        Developer::makeAllSearchable(500);
        app(EngineManager::class)->forgetDrivers();
        $this->assertTrue($storage->exists($game->searchableAs().'.index'));
        $this->assertTrue($storage->exists($dev->searchableAs().'.index'));
        $this->assertContains($game->id, array_map('intval', Game::search('Indexausfall')->raw()['ids']));
        app(EngineManager::class)->forgetDrivers();
        $this->assertContains($dev->id, array_map('intval', Developer::search('Manual fixture team')->raw()['ids']));
    }

    public function test_opt_in_restores_legacy_observer_on_model_boot(): void
    {
        config(['scout.legacy_catalog_sync'=>true, 'scout.after_commit'=>false]);
        $data = $this->fixtureGameData();
        $engine = \Mockery::mock(\Laravel\Scout\Engines\Engine::class);
        $engine->shouldReceive('update')->times(4);
        $engine->shouldReceive('delete')->twice();
        $this->mock(EngineManager::class, fn ($mock) => $mock->shouldReceive('engine')->andReturn($engine));
        $game = Game::forceCreate($data);
        $dev = Developer::create(['name'=>'Opt in fixture team','short'=>'','website_url'=>'','user_id'=>$data['user_id']]);
        $game->title = 'Opt in game update';
        $game->save();
        $dev->name = 'Opt in team update';
        $dev->save();
        $game->delete();
        $dev->delete();
        $this->assertDatabaseMissing('games',['id'=>$game->id]);
        $this->assertDatabaseMissing('developer',['id'=>$dev->id]);
    }
}
