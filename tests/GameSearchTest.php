<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class GameSearchTest extends TestCase
{
    use RefreshDatabase;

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
