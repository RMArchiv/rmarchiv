<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class SearchAliasesTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_aliases_rank_and_share_current_visibility(): void
    {
        $owner = ArchiveFixtures::account('alias-fixture-owner');
        $public = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true);
        $blocked = ArchiveFixtures::game($owner);
        DB::table('games')->where('id', $blocked['game'])->update(['is_banned'=>1]);
        $exact = ArchiveFixtures::game($owner);
        DB::table('games')->where('id', $exact['game'])->update(['title'=>'AliasNeedle']);
        $insert = fn ($table,$fk,$id,$name,$published) => DB::table($table)->insert([
            $fk=>$id,'name'=>$name,'published_at'=>$published,'created_at'=>now(),'updated_at'=>now(),
        ]);
        foreach ([$public['game'],$restricted['game'],$blocked['game']] as $id) {
            $insert('game_aliases','game_id',$id,'AliasNeedle',now());
        }
        $insert('game_aliases','game_id',$public['game'],'AliasNeedle secondary',now());
        $insert('game_aliases','game_id',$public['game'],'UnpublishedNeedle',null);
        $insert('game_aliases','game_id',$public['game'],'FutureNeedle',now()->addDay());
        $insert('game_aliases','game_id',$public['game'],'Über100%_Alias',now());
        $dev = DB::table('developer')->insertGetId(['name'=>'Canonical Team','short'=>'','website_url'=>'','user_id'=>$owner->id]);
        $private = DB::table('developer')->insertGetId(['name'=>'Restricted Team','short'=>'','website_url'=>'','user_id'=>$owner->id]);
        $deleted = DB::table('developer')->insertGetId(['name'=>'Deleted Team','short'=>'','website_url'=>'','user_id'=>$owner->id,'deleted_at'=>now()]);
        foreach ([[$dev,$public['game']],[$dev,$public['game']],[$private,$restricted['game']],[$deleted,$public['game']]] as [$developer,$game]) {
            DB::table('games_developer')->insert(['developer_id'=>$developer,'game_id'=>$game,'user_id'=>$owner->id]);
            if (!DB::table('developer_aliases')->where('developer_id',$developer)->exists()) {
                $insert('developer_aliases','developer_id',$developer,'TeamNeedle',now());
            }
        }
        $expected=[$exact['game'],$public['game']];
        $response=$this->get('/search/relevance/asc/AliasNeedle')->assertOk()->assertHeader('Cache-Control','no-store, private');
        $this->assertSame($expected,$response->viewData('games')->pluck('id')->all());
        foreach (['/ac_search/AliasNeedle','/ac_search_new/AliasNeedle','/ac_search_new/AliasNeedle?category=games'] as $url) {
            $this->assertSame($expected,array_column($this->getJson($url)->assertOk()->json(),'id'));
        }
        foreach (['UnpublishedNeedle','FutureNeedle'] as $term) {
            $this->getJson('/ac_search_new/'.$term.'?category=all')->assertOk()->assertExactJson([]);
        }
        $this->getJson('/ac_search_new/'.rawurlencode('Über100%_Alias').'?category=games')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id',$public['game']);
        $this->getJson('/ac_search_new/TeamNeedle?category=developers')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id',$dev);
        $this->getJson('/ac_search_new/TeamNeedle?category=games')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id',$public['game']);
        $this->get('/search/relevance/asc/TeamNeedle?category=developers')->assertOk()->assertViewHas('results',fn($r)=>$r->total()===1);
        $this->actingAs($owner)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->getJson('/ac_search_new/AliasNeedle?category=games')->assertOk()->assertJsonCount(3);
        $this->getJson('/ac_search_new/TeamNeedle?category=developers')->assertOk()->assertJsonCount(2);
        DB::table('game_aliases')->where('game_id',$public['game'])->where('name','like','AliasNeedle%')->update(['published_at'=>null]);
        $this->getJson('/ac_search_new/AliasNeedle?category=games')->assertOk()->assertJsonCount(2);
        DB::table('games')->where('id',$restricted['game'])->update(['deleted_at'=>now()]);
        $this->getJson('/ac_search_new/TeamNeedle?category=developers')->assertOk()->assertJsonCount(1);
        $this->getJson('/ac_search_new/AliasNeedle?category=games')->assertOk()->assertJsonCount(1);
    }

    public function test_duplicate_alias_for_same_parent_is_rejected(): void
    {
        $owner=ArchiveFixtures::account('alias-unique-owner');
        $game=ArchiveFixtures::game($owner);
        $row=['game_id'=>$game['game'],'name'=>'Unique alias','published_at'=>now()];
        DB::table('game_aliases')->insert($row);
        $this->expectException(QueryException::class);
        DB::table('game_aliases')->insert($row);
    }
}
