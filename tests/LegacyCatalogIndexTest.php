<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Developer;
use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\Artisan;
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

    public function test_create_update_and_delete_never_touch_the_retired_legacy_index(): void
    {
        $storage = Storage::disk('local');
        // Real invalid index files, only in the isolated fake storage.
        foreach (['games.index', 'developer.index'] as $name) {
            $storage->put($name, 'synthetic corrupt SQLite index');
        }
        config(['scout.tntsearch.storage' => $storage->path('')]);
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

    public function test_classified_title_edit_stays_staff_only_after_legacy_index_retirement(): void
    {
        $owner = ArchiveFixtures::account('qa-legacy-edit-owner','owner');
        $gameId = ArchiveFixtures::game($owner)['game'];
        DB::table('games')->where('id',$gameId)->update(['internal_qa'=>1,'title'=>'Classified original synthetic game']);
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

    public function test_legacy_index_commands_are_retired_without_touching_historical_files(): void
    {
        $storage = Storage::disk('local');
        $names = ['games.index', 'developer.index', 'database/searchdb.sqlite'];
        foreach ($names as $name) {
            $storage->put($name, 'synthetic historical index');
        }
        // Old deployment settings cannot re-enable the removed runtime.
        config(['scout.driver'=>'tntsearch', 'scout.legacy_catalog_sync'=>true,
            'scout.tntsearch.storage'=>$storage->path('')]);
        $this->artisan('search:index')->expectsOutputToContain('Legacy search indexing is retired')
            ->assertExitCode(1);
        $commands = Artisan::all();
        foreach (['scout:import','scout:flush','scout:index','scout:delete-index'] as $name) {
            $this->assertArrayNotHasKey($name, $commands);
        }
        foreach ($names as $name) {
            $this->assertSame('synthetic historical index', $storage->get($name));
        }
    }

    public function test_retired_packages_and_model_observers_cannot_be_loaded(): void
    {
        foreach (['predis/predis', 'laravel/scout', 'teamtnt/tntsearch',
            'teamtnt/laravel-scout-tntsearch-driver'] as $package) {
            $this->assertFalse(InstalledVersions::isInstalled($package), $package);
        }
        $this->assertFalse(class_exists(\Predis\Client::class));
        $this->assertFalse(class_exists(\Laravel\Scout\EngineManager::class));
        $this->assertFalse(class_exists(\TeamTNT\TNTSearch\TNTSearch::class));
        $this->assertSame('phpredis', config('database.redis.client'));
        config(['scout.driver'=>'tntsearch', 'scout.legacy_catalog_sync'=>true]);
        $data = $this->fixtureGameData();
        $game = Game::forceCreate($data);
        $dev = Developer::create(['name'=>'Retired observer fixture team','short'=>'','website_url'=>'','user_id'=>$data['user_id']]);
        $game->title = 'Retired observer fixture game';
        $game->save();
        $dev->name = 'Retired observer update';
        $dev->save();
        $this->assertSame('Retired observer fixture game', $game->fresh()->title);
        $this->assertSame('Retired observer update', $dev->fresh()->name);
        $game->delete();
        $dev->delete();
        $this->assertDatabaseMissing('games',['id'=>$game->id]);
        $this->assertDatabaseMissing('developer',['id'=>$dev->id]);
    }
}
