<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class SearchPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_pages_fail_privately_before_search_queries(): void
    {
        $paths = [
            '/search?term=PageFixture',
            '/search/relevance/asc/PageFixture?category=games',
            '/search?term=PageFixture&category=developers',
            '/search?term=PageFixture&category=resources',
            '/search?term=PageFixture&category=forum',
            '/board/search?term=PageFixture',
            '/board/search?term=PageFixture&category_id=1',
            '/board/search?game_id=1',
        ];
        foreach ($paths as $path) {
            foreach (['page=0','page=-1','page=1.5','page=1e2','page=abc','page=',
                'page[]=1','page[x]=2','page=1000001','page=9223372036854775807'] as $invalid) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                try {
                    $this->get($path.'&'.$invalid)->assertUnprocessable()
                        ->assertHeader('Cache-Control','no-store, private')
                        ->assertHeader('Referrer-Policy','no-referrer')
                        ->assertHeader('X-Robots-Tag','noindex, nofollow');
                    $queries = DB::getQueryLog();
                } finally {
                    DB::disableQueryLog();
                    DB::flushQueryLog();
                }
                $this->assertFalse(collect($queries)->contains(fn($q)=>
                    preg_match('/\\b(?:from|join)\\s+`(?:games|developer|resources|board_threads|board_cats|board_posts)`/i',$q['query'])===1));
            }
        }
        foreach (['/search?page=0','/board/search?page=0'] as $path) {
            $this->get($path)->assertUnprocessable();
        }
        $this->head('/search?term=PageFixture&page=1000001')->assertUnprocessable()
            ->assertHeader('Referrer-Policy','no-referrer');
    }

    public function test_valid_pages_preserve_order_scope_and_empty_out_of_range_results(): void
    {
        $owner = ArchiveFixtures::account('search-pagination-owner');
        $game = ArchiveFixtures::game($owner)['game'];
        DB::table('games')->where('id',$game)->update(['title'=>'PageFixture 00','subtitle'=>'','desc_md'=>'']);
        $template = (array) DB::table('games')->where('id',$game)->first();
        unset($template['id']);
        $expected = [$game];
        for ($i=1;$i<=20;$i++) {
            $expected[] = DB::table('games')->insertGetId(array_replace($template,['title'=>sprintf('PageFixture %02d',$i)]));
        }
        $dev = DB::table('developer')->insertGetId(['name'=>'PageFixture team','short'=>'','website_url'=>'','user_id'=>$owner->id]);
        DB::table('games_developer')->insert(['game_id'=>$game,'developer_id'=>$dev,'user_id'=>$owner->id]);
        DB::table('resources')->insert([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$owner->id,'title'=>'PageFixture resource',
            'desc_md'=>'','desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $forum = ArchiveFixtures::forumThread($owner,1,now()->toDateTimeString());
        DB::table('board_threads')->where('id',$forum['thread'])->update(['title'=>'PageFixture thread']);
        DB::table('board_posts')->where('id',$forum['posts'][0])->update(['content_md'=>':'.$game.':']);
        $url = '/search?term=PageFixture';
        $first = $this->get($url)->assertOk()->viewData('games');
        $this->assertSame(1,$first->currentPage());
        $this->assertSame(array_slice($expected,0,20),$first->pluck('id')->all());
        $second = $this->get($first->nextPageUrl())->assertOk()->viewData('games');
        $this->assertSame(2,$second->currentPage());
        $this->assertSame(array_slice($expected,20),$second->pluck('id')->all());
        $this->get('/search/title/desc/PageFixture?page=2')->assertOk()
            ->assertViewHas('games',fn($g)=>$g->currentPage()===2 && $g->pluck('id')->all()===[$game]);
        $this->get($url.'&page=1000000')->assertOk()
            ->assertViewHas('games',fn($g)=>$g->currentPage()===1000000 && $g->total()===21 && $g->isEmpty());
        foreach ([
            $url.'&category=developers',$url.'&category=resources',$url.'&category=forum',
            '/board/search?term=PageFixture&category_id='.$forum['cat'],
            '/board/search?game_id='.$game,
        ] as $path) {
            $this->get($path.'&page=1')->assertOk()->assertViewHas('results',fn($r)=>$r->currentPage()===1 && $r->total()===1);
            $this->get($path.'&page=2')->assertOk()->assertViewHas('results',fn($r)=>$r->currentPage()===2 && $r->total()===1 && $r->isEmpty());
        }
        $this->get('/search')->assertOk();
        $this->get('/board/search')->assertOk()->assertViewHas('results',null);
    }
}
