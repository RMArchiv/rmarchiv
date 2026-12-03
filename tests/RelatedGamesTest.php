<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Game;
use App\Support\RelatedGames;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class RelatedGamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_rank_is_deterministic_bounded_distinct_and_visibility_aware(): void
    {
        $owner=ArchiveFixtures::account('related-owner');
        $source=ArchiveFixtures::game($owner)['game'];
        $base=(array) DB::table('games')->where('id',$source)->first();
        unset($base['id']);
        $make=function ($name,$changes=[])use($base){
            return DB::table('games')->insertGetId(array_replace($base,['title'=>$name],$changes));
        };
        $otherMaker=DB::table('makers')->insertGetId(['title'=>'Other fixture maker','short'=>'other','website_url'=>'','user_id'=>$owner->id]);
        $tag=DB::table('tags')->insertGetId(['title'=>'Shared fixture tag']);
        $dev=DB::table('developer')->insertGetId(['name'=>'Shared fixture developer','short'=>'','website_url'=>'','user_id'=>$owner->id]);
        $deletedDev=DB::table('developer')->insertGetId(['name'=>'Deleted fixture developer','short'=>'','website_url'=>'','user_id'=>$owner->id,'deleted_at'=>now()]);
        $both=$make('Both fixture');
        $team=$make('Team fixture',['maker_id'=>$otherMaker]);
        $tagOnly=$make('Tag fixture',['maker_id'=>$otherMaker]);
        $tie=$make('Tag tie fixture',['maker_id'=>$otherMaker]);
        $makerOnly=$make('Maker fixture');
        $unrelated=$make('Unrelated fixture',['maker_id'=>$otherMaker]);
        $nsfw=$make('Restricted fixture',['nsfw'=>1]);
        $banned=$make('Banned fixture',['is_banned'=>1]);
        $deleted=$make('Deleted fixture',['deleted_at'=>now()]);
        foreach([$source,$both,$tagOnly,$tie,$nsfw,$banned,$deleted] as $id){
            foreach([1,2] as $_)DB::table('tag_relations')->insert(['tag_id'=>$tag,'user_id'=>$owner->id,'content_id'=>$id,'content_type'=>'game']);
        }
        foreach([$source,$both,$team,$nsfw,$banned,$deleted] as $id){
            foreach([1,2] as $_)DB::table('games_developer')->insert(['game_id'=>$id,'developer_id'=>$dev,'user_id'=>$owner->id]);
        }
        foreach([$source,$unrelated] as $id){
            DB::table('games_developer')->insert(['game_id'=>$id,'developer_id'=>$deletedDev,'user_id'=>$owner->id]);
        }
        DB::table('games_developer')->insert(['game_id'=>$unrelated,'developer_id'=>$dev,'user_id'=>$owner->id,'deleted_at'=>now()]);
        DB::table('tag_relations')->insert(['tag_id'=>$tag,'content_id'=>$unrelated,'content_type'=>'resource','user_id'=>$owner->id]);
        DB::table('tag_relations')->insert(['tag_id'=>999999,'content_id'=>$source,'content_type'=>'game','user_id'=>$owner->id]);
        DB::table('tag_relations')->insert(['tag_id'=>999999,'content_id'=>$unrelated,'content_type'=>'game','user_id'=>$owner->id]);
        $model=Game::with('maker')->findOrFail($source);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $result=app(RelatedGames::class)->forVisibleGame($model,null);
            $this->assertCount(1,DB::getQueryLog());
        } finally { DB::disableQueryLog(); DB::flushQueryLog(); }
        $this->assertSame([$both,$team,$tagOnly,$tie,$makerOnly],$result->pluck('id')->all());
        $this->assertSame([12,8,3,3,1],$result->pluck('similarity_score')->map(fn($n)=>(int)$n)->all());
        $this->assertSame(1,(int)$result[0]->shared_tags);
        $this->assertSame(1,(int)$result[0]->shared_developers);
        $page=$this->get('/games/'.$source)->assertOk()->assertSee('data-related-explanation',false);
        foreach([$both,$team,$tagOnly,$tie,$makerOnly] as $id)$page->assertSee('data-related-id="'.$id.'"',false);
        foreach([$source,$unrelated,$nsfw,$banned,$deleted] as $id)$page->assertDontSee('data-related-id="'.$id.'"',false);
        $this->actingAs($owner)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->get('/games/'.$source)->assertOk()->assertSee('data-related-id="'.$nsfw.'"',false)
            ->assertDontSee('data-related-id="'.$banned.'"',false)->assertDontSee('data-related-id="'.$deleted.'"',false);
        $this->post('/user_settings/nsfw',['show_nsfw'=>0])->assertRedirect();
        $this->get('/games/'.$source)->assertOk()->assertDontSee('data-related-id="'.$nsfw.'"',false);
        for($i=0;$i<9;$i++)$make('Additional maker fixture '.$i);
        $this->assertCount(6,app(RelatedGames::class)->forVisibleGame($model,null));
        DB::table('games_developer')->where('game_id',$source)->where('developer_id',$dev)->update(['deleted_at'=>now()]);
        $this->get('/games/'.$source)->assertOk()->assertDontSee('data-related-id="'.$team.'"',false);
    }

    public function test_no_relationship_produces_an_explicit_empty_state(): void
    {
        $owner=ArchiveFixtures::account('related-empty-owner');
        $source=ArchiveFixtures::game($owner)['game'];
        ArchiveFixtures::game($owner);
        $this->get('/games/'.$source)->assertOk()->assertSee('data-related-empty',false)
            ->assertDontSee('data-related-id=',false);
    }
}
