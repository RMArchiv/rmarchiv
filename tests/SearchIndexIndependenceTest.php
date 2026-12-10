<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Composer\InstalledVersions;
use Tests\Support\ArchiveFixtures;

final class SearchIndexIndependenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_reads_do_not_resolve_any_index_driver(): void
    {
        $owner=ArchiveFixtures::account('search-index-owner');
        $public=ArchiveFixtures::game($owner)['game'];
        $restricted=ArchiveFixtures::game($owner,true)['game'];
        DB::table('games')->where('id',$public)->update(['title'=>'Indexfreies Archiv']);
        DB::table('games')->where('id',$restricted)->update(['title'=>'Indexfreies Archiv geheim']);
        $dev=DB::table('developer')->insertGetId(['name'=>'Indexfreies Studio','short'=>'','website_url'=>'','user_id'=>$owner->id]);
        DB::table('games_developer')->insert(['game_id'=>$public,'developer_id'=>$dev,'user_id'=>$owner->id]);
        DB::table('game_aliases')->insert(['game_id'=>$public,'name'=>'Historisches Testspiel','published_at'=>now()]);
        $this->assertFalse(InstalledVersions::isInstalled('laravel/scout'));
        $this->assertFalse(InstalledVersions::isInstalled('teamtnt/tntsearch'));
        // Stale deployment flags cannot reactivate the retired index.
        config(['scout.driver'=>'tntsearch', 'scout.legacy_catalog_sync'=>true]);
        foreach (['/ac_search/Indexfreies','/ac_search_new/Indexfreies','/ac_search_new/Indexfreies?category=games','/ac_search_new/Indexfreies?category=all'] as $url) {
            $this->getJson($url)->assertOk()->assertDontSee('geheim');
        }
        $this->getJson('/ac_search_new/Indexfreiees?category=games')->assertOk()->assertJsonPath('0.id',$public)->assertDontSee('geheim');
        $this->getJson('/ac_search_new/Indexfreies?category=developers')->assertOk()->assertJsonPath('0.id',$dev);
        $this->get('/search/relevance/asc/Historisches%20Testspiel')->assertOk()->assertSee('Indexfreies Archiv')->assertDontSee('geheim');
        DB::table('game_aliases')->where('game_id',$public)->update(['published_at'=>null]);
        $this->getJson('/ac_search_new/Historisches%20Testspiel?category=games')->assertOk()->assertExactJson([]);
        DB::table('games')->where('id',$public)->update(['is_banned'=>1]);
        $this->getJson('/ac_search_new/Indexfreies?category=all')->assertOk()->assertExactJson([]);
    }
}
