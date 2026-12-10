<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class GameSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_ordered_query_preserves_legacy_limits_and_modern_sql_bound(): void
    {
        $owner = ArchiveFixtures::account('search-bound-owner');
        $base = ArchiveFixtures::game($owner)['game'];
        $template = (array) DB::table('games')->where('id', $base)->first();
        unset($template['id']);
        DB::table('games')->where('id', $base)->update(['title'=>'BoundFixture','subtitle'=>'','desc_md'=>'']);
        $expected = [$base];
        for ($i=1; $i<=14; $i++) {
            $expected[] = DB::table('games')->insertGetId(array_replace($template, [
                'title'=>sprintf('BoundFixture %02d',$i),'subtitle'=>'','desc_md'=>'',
            ]));
        }
        foreach ([['nsfw'=>1], ['internal_qa'=>1], ['is_banned'=>1], ['deleted_at'=>now()]] as $extra) {
            DB::table('games')->insert(array_replace($template, [
                'title'=>'BoundFixture hidden','subtitle'=>'','desc_md'=>'Private bound fixture',
            ],$extra));
        }

        $query = \App\Support\ArchiveSearch::resultQuery('games','BoundFixture',null,$fuzzy);
        $this->assertFalse($fuzzy);
        $this->assertSame($expected,$query->get()->pluck('id')->all());
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $actual = \App\Support\ArchiveSearch::gameSuggestions('BoundFixture',null);
            $sql = array_column(DB::getQueryLog(),'query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame(array_slice($expected,0,8),$actual->pluck('id')->all());
        $this->assertTrue(collect($sql)->contains(fn($q)=>preg_match('/from `games`.*limit 8$/is',$q)===1));
        $this->assertFalse(collect($sql)->contains(fn($q)=>preg_match('/from `games`.*limit 12$/is',$q)===1));

        foreach (['/ac_search/BoundFixture','/ac_search_new/BoundFixture'] as $url) {
            $response = $this->getJson($url)->assertOk()->assertJsonCount(12)->assertDontSee('Private bound fixture');
            $this->assertSame(array_slice($expected,0,12),array_column($response->json(),'id'));
        }
        foreach (['games','all'] as $category) {
            $response = $this->getJson('/ac_search_new?term=BoundFixture&category='.$category)
                ->assertOk()->assertJsonCount(8)->assertDontSee('Private bound fixture');
            $this->assertSame(array_slice($expected,0,8),array_column($response->json(),'id'));
        }
        $this->get('/search?term=BoundFixture')->assertOk()
            ->assertViewHas('games',fn($g)=>$g->total()===15 && $g->pluck('id')->all()===$expected);
        $this->get('/search/title/desc/BoundFixture')->assertOk()
            ->assertViewHas('games',fn($g)=>$g->pluck('id')->all()===array_reverse($expected));
        $this->get('/search?term=B')->assertOk()
            ->assertViewHas('games',fn($g)=>$g->total()===15);
        $this->getJson('/ac_search_new?term=B&category=games')->assertExactJson([]);
    }

    public function test_modern_suggestions_load_only_display_fields_and_batched_labels(): void
    {
        $owner = ArchiveFixtures::account('search-projection-owner');
        $game = ArchiveFixtures::game($owner)['game'];
        DB::table('games')->where('id',$game)->update([
            'title'=>'ProjectionFixture','subtitle'=>'Visible subtitle',
            'desc_md'=>'Description only fixture',
        ]);
        $dev = DB::table('developer')->insertGetId([
            'name'=>'Visible team','short'=>'','website_url'=>'','user_id'=>$owner->id,
        ]);
        $hidden = DB::table('developer')->insertGetId([
            'name'=>'Hidden QA team','short'=>'','website_url'=>'','user_id'=>$owner->id,'internal_qa'=>1,
        ]);
        foreach ([$dev,$dev,$hidden] as $id) {
            DB::table('games_developer')->insert(['game_id'=>$game,'developer_id'=>$id,'user_id'=>$owner->id]);
        }
        $measure = function () {
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $rows = \App\Support\ArchiveSearch::suggestions('games','ProjectionFixture',null);
                return [$rows,array_column(DB::getQueryLog(),'query')];
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        };
        [$rows,$sql] = $measure();
        $this->assertSame([[
            'category'=>'games','id'=>$game,'title'=>'ProjectionFixture','subtitle'=>'Visible subtitle',
            'detail'=>'Fixture Maker · Visible team','url'=>route('games.show',[$game],false),
        ]],$rows);
        $this->assertCount(4,$sql); // literal existence, projected rows, maker and developer labels
        $select = collect($sql)->first(fn($q)=>preg_match('/from `games`.*limit 8$/is',$q)===1);
        $this->assertNotNull($select);
        $this->assertStringStartsWith('select `games`.`id`, `games`.`title`, `games`.`subtitle`, `games`.`maker_id` from',$select);
        $this->assertCount(1,array_filter($sql,fn($q)=>str_contains($q,'laravel_through_key')));
        foreach (['games_files','games_files_types','languages','games_coupdecoeurs','tag_relations'] as $table) {
            $this->assertFalse(collect($sql)->contains(fn($q)=>preg_match('/^select [^()]*? from `'.preg_quote($table,'/').'`(?:\s|$)/i',$q)===1),$table);
        }
        $template = (array) DB::table('games')->where('id',$game)->first();
        unset($template['id']);
        for ($i=1;$i<=7;$i++) {
            $id = DB::table('games')->insertGetId(array_replace($template,['title'=>'ProjectionFixture '.$i]));
            DB::table('games_developer')->insert(['game_id'=>$id,'developer_id'=>$dev,'user_id'=>$owner->id]);
        }
        [$many,$manySql] = $measure();
        $this->assertCount(8,$many);
        $this->assertCount(count($sql),$manySql);
        $this->getJson('/ac_search_new/ProjectionFixture')->assertOk()->assertJsonCount(8)
            ->assertJsonPath('0.description','Description only fixture')
            ->assertJsonPath('0.makerShort','fixture')
            ->assertJsonPath('0.language','English')
            ->assertJsonPath('0.gameTypeShort','full')
            ->assertJsonPath('0.developers','Visible team')->assertDontSee('Hidden QA team');
        $this->getJson('/ac_search_new/ProjectionFixture?category=games')->assertOk()
            ->assertExactJson($many)->assertDontSee('Description only fixture');
        $this->get('/search?term=ProjectionFixture')->assertOk()
            ->assertViewHas('games',fn($g)=>$g->first()->relationLoaded('gamefiles') && $g->total()===8);
    }

    public function test_relevance_and_suggestions_share_visible_literal_matches(): void
    {
        $owner = ArchiveFixtures::account('search-fixture-owner');
        $base = ArchiveFixtures::game($owner);
        $template = (array) DB::table('games')->where('id',$base['game'])->first();
        unset($template['id']);
        $make = fn ($title,$extra=[]) => DB::table('games')->insertGetId(array_replace($template, [
            'title'=>$title, 'subtitle'=>'', 'desc_md'=>'',
        ],$extra));
        DB::table('games')->where('id',$base['game'])->update(['title'=>'Mond','desc_md'=>'']);
        $prefix = $make('Mondlicht');
        $substring = $make('Am Mond');
        $subtitle = $make('Abenteuer',['subtitle'=>'Mond']);
        $developer = $make('Chronik');
        $tagged = $make('Das Archiv');
        $description = $make('Erinnerungen',['desc_md'=>'Ein Mond am Himmel']);
        $restricted = $make('Mond geheim',['nsfw'=>1,'desc_md'=>'Private snippet fixture']);
        $make('Mond gesperrt',['is_banned'=>1]);
        $make('Mond gelöscht',['deleted_at'=>now()]);
        $deletedDevGame = $make('Entfernt');
        $dev = DB::table('developer')->insertGetId(['name'=>'Mond Team','short'=>'','website_url'=>'','user_id'=>$owner->id]);
        $deletedDev = DB::table('developer')->insertGetId(['name'=>'Mond Deleted','short'=>'','website_url'=>'','user_id'=>$owner->id,'deleted_at'=>now()]);
        foreach ([[$developer,$dev],[$developer,$dev],[$deletedDevGame,$deletedDev]] as [$game,$id]) {
            DB::table('games_developer')->insert(['game_id'=>$game,'developer_id'=>$id,'user_id'=>$owner->id]);
        }
        $tag = DB::table('tags')->insertGetId(['title'=>'Mond Tag']);
        foreach ([$tagged,$tagged] as $game) DB::table('tag_relations')->insert(['tag_id'=>$tag,'content_id'=>$game,'content_type'=>'game','user_id'=>$owner->id]);
        $expected = [$base['game'],$prefix,$substring,$subtitle,$developer,$tagged,$description];
        $response = $this->get('/search/relevance/asc/Mond')->assertOk()->assertHeader('Cache-Control','no-store, private');
        $this->assertSame($expected,$response->viewData('games')->pluck('id')->all());
        foreach (['/ac_search/Mond','/ac_search_new/Mond'] as $url) {
            $result = $this->getJson($url)->assertOk()->assertHeader('Cache-Control','no-store, private')->assertDontSee('Private snippet fixture');
            $this->assertSame($expected,array_column($result->json(),'id'));
        }
        $category=$this->getJson('/ac_search_new/Mond?category=games')->assertOk()->assertJsonCount(7)
            ->assertJsonPath('0.url',route('games.show',[$base['game']],false))->assertDontSee('Private snippet fixture')->json();
        $this->assertSame($expected,array_column($category,'id'));
        $mixed=$this->getJson('/ac_search_new/Mond?category=all')->assertOk()->assertJsonCount(8)
            ->assertJsonPath('0.category','games')->assertJsonPath('1.category','developers')
            ->assertJsonPath('1.id',$dev)->assertDontSee('Mond Deleted')->assertDontSee('Mond geheim')->json();
        $this->assertSame($expected,array_column(array_values(array_filter($mixed,fn($row)=>$row['category']==='games')),'id'));
        $this->get('/search/title/asc/Mond')->assertOk()->assertViewHas('games',fn($g)=>$g->total()===7);
        $literal = $make('100%_Spiel');
        $make('100XXSpiel');
        $this->getJson('/ac_search_new/100%25_')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id',$literal);
        $unicode = $make('Über den Wolken');
        $this->getJson('/ac_search_new/'.rawurlencode('Über'))->assertOk()->assertJsonPath('0.id',$unicode);
        $this->getJson('/ac_search_new/M')->assertOk()->assertExactJson([]);
        $this->actingAs($owner)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->getJson('/ac_search_new/Mond')->assertOk()->assertSee('Private snippet fixture');
        $this->getJson('/ac_search_new/Mond?category=games')->assertOk()->assertSee('Mond geheim')->assertDontSee('Private snippet fixture');
        DB::table('games')->where('id',$restricted)->update(['is_banned'=>1]);
        $this->getJson('/ac_search_new/Mond')->assertOk()->assertDontSee('Private snippet fixture');
        $this->getJson('/ac_search_new/Mond?category=all')->assertOk()->assertDontSee('Mond geheim');
        $this->getJson('/ac_search_new/'.str_repeat('a',256))->assertUnprocessable();
    }
}
