<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ArchiveSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_suggestions_do_not_select_unused_resource_descriptions_or_forum_excerpts(): void
    {
        $owner = ArchiveFixtures::account('search-text-projection');
        $resource = DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$owner->id,'title'=>'Visible resource',
            'desc_md'=>'ProjectionNeedle '.str_repeat('Resource description ',80),
            'desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $forum = ArchiveFixtures::forumThread($owner,2,now()->toDateTimeString());
        DB::table('board_posts')->where('id',$forum['posts'][1])->update([
            'content_md'=>'ProjectionNeedle '.str_repeat('Forum excerpt ',80),
        ]);
        $measure = function (string $category) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $rows = \App\Support\ArchiveSearch::suggestions($category,'ProjectionNeedle',null);
                return [$rows,array_column(DB::getQueryLog(),'query')];
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        };
        [$resources,$resourceSql] = $measure('resources');
        $this->assertSame([[
            'category'=>'resources','id'=>$resource,'title'=>'Visible resource','detail'=>'gfx · tiles',
            'url'=>route('resources.show',['gfx','tiles',$resource],false),
        ]],$resources);
        $this->assertCount(2,$resourceSql);
        $this->assertStringStartsWith('select `id`, `title`, `type`, `cat` from `resources`',$resourceSql[1]);
        $this->assertStringContainsString('LOCATE(?, desc_md)',$resourceSql[1]);
        $this->assertStringEndsWith('limit 8',$resourceSql[1]);

        [$threads,$forumSql] = $measure('forum');
        $title = DB::table('board_threads')->where('id',$forum['thread'])->value('title');
        $categoryTitle = DB::table('board_cats')->where('id',$forum['cat'])->value('title');
        $this->assertSame([[
            'category'=>'forum','id'=>$forum['thread'],'title'=>$title,'detail'=>$categoryTitle,
            'url'=>route('board.thread.show',[$forum['thread'],'post'=>$forum['posts'][1]],false),
        ]],$threads);
        $this->assertCount(2,$forumSql);
        $this->assertStringNotContainsString('matched_excerpt',implode(' ',$forumSql));
        $this->assertStringNotContainsString('SUBSTRING(bp.content_md',implode(' ',$forumSql));
        $this->assertStringContainsString('matched_post_id',$forumSql[1]);
        $this->assertStringContainsString('LOCATE(?, bp.content_md)',$forumSql[1]);
        $this->assertStringEndsWith('limit 8',$forumSql[1]);

        $this->getJson('/ac_search_new?term=ProjectionNeedle&category=all')->assertOk()
            ->assertExactJson(array_merge($resources,$threads));
        $this->get('/search?term=ProjectionNeedle&category=resources')->assertOk()
            ->assertViewHas('results',fn($r)=>str_contains($r->first()->desc_md,'Resource description'));
        $this->get('/search?term=ProjectionNeedle&category=forum')->assertOk()
            ->assertViewHas('results',fn($r)=>(int)$r->first()->matched_post_id===$forum['posts'][1]
                && str_contains($r->first()->matched_excerpt,'Forum excerpt'));
        $this->get('/board/search?term=ProjectionNeedle&category_id='.$forum['cat'])->assertOk()
            ->assertViewHas('results',fn($r)=>str_contains($r->first()->matched_excerpt,'Forum excerpt'));
    }

    public function test_developers_require_current_visible_games_and_are_paginated(): void
    {
        $owner = ArchiveFixtures::account('archive-search-owner');
        $public = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner,true);
        $make = fn ($name,$extra=[]) => DB::table('developer')->insertGetId(array_replace([
            'name'=>$name,'short'=>'','website_url'=>'','user_id'=>$owner->id,
        ],$extra));
        $exact = $make('FixtureTeam');
        $private = $make('FixtureTeam restricted');
        $deleted = $make('FixtureTeam deleted',['deleted_at'=>now()]);
        $unlinked = $make('FixtureTeam unlinked');
        foreach ([[$exact,$public['game']],[$exact,$public['game']],[$private,$restricted['game']],[$deleted,$public['game']]] as [$dev,$game]) {
            DB::table('games_developer')->insert(['developer_id'=>$dev,'game_id'=>$game,'user_id'=>$owner->id]);
        }
        for($i=0;$i<26;$i++){
            $id=$make(sprintf('FixtureTeam %02d',$i));
            DB::table('games_developer')->insert(['developer_id'=>$id,'game_id'=>$public['game'],'user_id'=>$owner->id]);
        }
        $url='/search/relevance/asc/FixtureTeam?category=developers';
        $first=$this->get($url)->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertDontSee('FixtureTeam restricted')->assertDontSee('FixtureTeam deleted')->assertDontSee('FixtureTeam unlinked')
            ->viewData('results');
        $this->assertSame(27,$first->total());
        $suggestions=$this->getJson('/ac_search_new/FixtureTeam?category=developers')->assertOk()
            ->assertHeader('Cache-Control','no-store, private')->assertJsonCount(8)->json();
        $this->assertSame($first->pluck('id')->take(8)->map(fn($id)=>(int)$id)->all(),array_column($suggestions,'id'));
        $this->assertSame('developers',$suggestions[0]['category']);
        $this->assertSame(route('developer.show.sorted',[$exact],false),$suggestions[0]['url']);
        $this->getJson('/ac_search_new/FixtureTeam?category=all')->assertOk()->assertDontSee('FixtureTeam restricted')->assertDontSee('FixtureTeam deleted')->assertDontSee('FixtureTeam unlinked');
        $this->getJson('/ac_search_new/F?category=all')->assertExactJson([]);
        $this->getJson('/ac_search_new/FixtureTeam?category=messages')->assertUnprocessable();
        $this->getJson('/ac_search_new/FixtureTeam?category[]=games')->assertUnprocessable();
        $this->assertSame($exact,(int)$first->first()->id);
        $this->assertStringContainsString('category=developers',$first->nextPageUrl());
        $second=$this->get($first->nextPageUrl())->assertOk()->viewData('results');
        $this->assertCount(2,$second);
        $this->assertEmpty(array_intersect($first->pluck('id')->all(),$second->pluck('id')->all()));
        $this->actingAs($owner)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->get($url)->assertOk()->assertViewHas('results',fn($r)=>$r->total()===28);
        DB::table('games')->where('id',$restricted['game'])->update(['is_banned'=>1]);
        $this->get($url)->assertOk()->assertViewHas('results',fn($r)=>$r->total()===27);
    }

    public function test_resources_match_title_description_and_only_resource_tags(): void
    {
        $owner=ArchiveFixtures::account('search-resource-owner');
        $make=fn($title,$desc='')=>DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$owner->id,'title'=>$title,'desc_md'=>$desc,
            'desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $exact=$make('TileFixture');
        $prefix=$make('TileFixture extra');
        $substring=$make('Z TileFixture');
        $desc=$make('A description fixture','TileFixture <script>escaped</script>');
        $tagged=$make('B tag fixture');
        $taggedTie=$make('B tag fixture');
        $wrong=$make('Wrong relation');
        $tag=DB::table('tags')->insertGetId(['title'=>'TileFixture']);
        foreach ([[$tagged,'resource'],[$tagged,'resource'],[$taggedTie,'resource'],[$wrong,'game']] as [$id,$type]) {
            DB::table('tag_relations')->insert(['tag_id'=>$tag,'content_id'=>$id,'content_type'=>$type,'user_id'=>$owner->id]);
        }
        $response=$this->get('/search/relevance/asc/TileFixture?category=resources')->assertOk()
            ->assertDontSee('Wrong relation')->assertDontSee('<script>escaped</script>',false)
            ->assertSee(route('resources.show',['gfx','tiles',$exact]),false);
        $expected=[$exact,$prefix,$substring,$tagged,$taggedTie,$desc];
        $this->assertSame($expected,array_map('intval',$response->viewData('results')->pluck('id')->all()));
        foreach (['resources','all'] as $mode) {
            $suggestions=$this->getJson('/ac_search_new/TileFixture?category='.$mode)->assertOk()->assertJsonCount(6)
                ->assertJsonPath('0.url',route('resources.show',['gfx','tiles',$exact],false))
                ->assertDontSee('escaped')->assertDontSee('Wrong relation')->json();
            $this->assertSame($expected,array_column($suggestions,'id'));
        }
        DB::table('resources')->where('id',$exact)->delete();
        $this->get('/search/relevance/asc/TileFixture?category=resources')->assertOk()->assertViewHas('results',fn($r)=>$r->total()===5);
        DB::table('tag_relations')->where('tag_id',$tag)->where('content_id',$tagged)->where('content_type','resource')->delete();
        $this->get('/search/relevance/asc/TileFixture?category=resources')->assertOk()->assertViewHas('results',fn($r)=>$r->total()===4);
    }

    public function test_forum_returns_only_existing_public_threads_and_matching_posts(): void
    {
        $owner=ArchiveFixtures::account('search-forum-owner');
        $cat=DB::table('board_cats')->insertGetId(['order'=>1,'title'=>'Forum fixture','desc'=>'Fixture','last_user_id'=>$owner->id,'last_created_at'=>now(),'created_at'=>now()]);
        $make=fn($title,$category)=>DB::table('board_threads')->insertGetId([
            'cat_id'=>$category,'user_id'=>$owner->id,'title'=>$title,'closed'=>0,'pinned'=>0,
            'last_user_id'=>$owner->id,'last_created_at'=>now(),'created_at'=>now(),
        ]);
        $exact=$make('ForumNeedle',$cat);
        $body=$make('Public discussion',$cat);
        $empty=$make('ForumNeedle empty',$cat);
        $orphan=$make('ForumNeedle orphan',999999);
        foreach ([[$exact,$cat,'Initial'],[$body,$cat,'ForumNeedle reply'],[$body,$cat,'ForumNeedle duplicate'],[$orphan,999999,'ForumNeedle orphan post']] as [$thread,$category,$message]){
            DB::table('board_posts')->insert(['cat_id'=>$category,'thread_id'=>$thread,'user_id'=>$owner->id,
                'content_md'=>$message,'content_html'=>'<p>Fixture</p>','created_at'=>now()]);
        }
        $url='/search/relevance/asc/ForumNeedle?category=forum';
        $r=$this->get($url)->assertOk()->assertDontSee('ForumNeedle empty')->assertDontSee('ForumNeedle orphan')
            ->assertSee(route('board.thread.show',[$exact]),false)->viewData('results');
        $this->assertSame([$exact,$body],array_map('intval',$r->pluck('id')->all()));
        $this->getJson('/ac_search_new/ForumNeedle?category=forum')->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.id',$exact)->assertJsonPath('1.id',$body)
            ->assertJsonPath('0.url',route('board.thread.show',[$exact],false))
            ->assertDontSee('ForumNeedle reply')->assertDontSee('ForumNeedle orphan');
        DB::table('board_posts')->where('thread_id',$body)->delete();
        $this->get($url)->assertOk()->assertViewHas('results',fn($r)=>$r->total()===1);
        $this->post('/search',['term'=>'ForumNeedle','category'=>'forum'])->assertRedirect(route('search.index.sorted',['relevance','asc','ForumNeedle','category'=>'forum']));
        $this->get('/search?category[]=forum')->assertUnprocessable();
        $this->get('/search/relevance/asc/ForumNeedle?category=messages')->assertUnprocessable();
        $this->postJson('/search',['term'=>'ForumNeedle','category'=>'messages'])->assertUnprocessable();
    }
}
