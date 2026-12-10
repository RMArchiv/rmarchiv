<?php

declare(strict_types=1);

namespace Tests;

use App\Support\GameSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class SearchTermTransportTest extends TestCase
{
    use RefreshDatabase;

    public function test_reserved_and_unicode_terms_keep_literal_matches_and_navigation(): void
    {
        $owner = ArchiveFixtures::account('search-transport');
        $public = ArchiveFixtures::game($owner);
        $private = ArchiveFixtures::game($owner, true);
        $term = 'Über / ? # %_ + %2F & 漢字';
        DB::table('games')->where('id',$public['game'])->update(['title'=>$term,'desc_md'=>'']);
        DB::table('games')->where('id',$private['game'])->update(['title'=>$term.' private']);
        $template = (array) DB::table('games')->where('id',$public['game'])->first();
        unset($template['id']);
        $other=DB::table('games')->insertGetId(array_replace($template,['title'=>'Unrelated game']));
        $url = GameSearch::resultUrl($term);
        $this->post('/search',['term'=>$term])->assertRedirect($url);
        parse_str(parse_url($url, PHP_URL_QUERY),$query);
        $this->assertSame($term,$query['term']);
        $response=$this->get($url)->assertOk()->assertHeader('Cache-Control','no-store, private');
        $this->assertSame($term,$response->viewData('term'));
        $this->assertSame([$public['game']],$response->viewData('games')->pluck('id')->all());
        $response->assertSee(GameSearch::resultUrl($term,'title','asc'))->assertSee(GameSearch::resultUrl($term,'relevance','asc','forum'));
        $this->get(GameSearch::resultUrl($term,'title','asc'))->assertOk()
            ->assertViewHas('games',fn($g)=>$g->pluck('id')->all()===[$public['game']]);
        $this->getJson('/ac_search_new?'.http_build_query(['term'=>$term,'category'=>'games']))->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.id',$public['game'])->assertDontSee('private');
        $this->getJson('/ac_search_new?'.http_build_query(['term'=>$term,'category'=>'all']))->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.id',$public['game']);
        $this->getJson('/ac_search_new?'.http_build_query(['term'=>$term]))->assertOk()->assertJsonPath('0.id',$public['game']);
        $this->get('/search/relevance/asc/Unrelated')->assertOk()->assertViewHas('games',fn($g)=>$g->pluck('id')->all()===[$other]);
        $this->post('/search',['term'=>'Unrelated'])->assertRedirect(route('search.index.sorted',['relevance','asc','Unrelated']));
        foreach (['.','..','%2F','a+b','x/y'] as $literal) {
            $destination=GameSearch::resultUrl($literal);
            $this->post('/search',['term'=>$literal])->assertRedirect($destination);
            $this->get($destination)->assertOk()->assertViewHas('term',$literal);
        }
    }

    public function test_query_pagination_and_ambiguous_inputs(): void
    {
        $owner=ArchiveFixtures::account('search-transport-page');
        $term='Sonderzeichen / #';
        for($i=0;$i<26;$i++){
            DB::table('resources')->insert([
                'type'=>'gfx','cat'=>'tiles','user_id'=>$owner->id,'title'=>sprintf('%s %02d',$term,$i),
                'desc_md'=>'','desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/',
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        $url=GameSearch::resultUrl($term,'relevance','asc','resources');
        $first=$this->get($url)->assertOk()->viewData('results');
        $this->assertSame(26,$first->total());
        parse_str(parse_url($first->nextPageUrl(),PHP_URL_QUERY),$query);
        $this->assertSame($term,$query['term']);
        $this->assertSame('resources',$query['category']);
        $second=$this->get($first->nextPageUrl())->assertOk()->viewData('results');
        $this->assertCount(1,$second);
        $this->assertEmpty(array_intersect($first->pluck('id')->all(),$second->pluck('id')->all()));
        foreach (['/search/relevance/asc/legacy?term=other','/ac_search_new/legacy?term=other','/search?term[]=x','/ac_search_new?term[]=x','/search?term='.str_repeat('a',256),'/ac_search_new?term='.str_repeat('a',256),'/search?term=a%00b','/ac_search_new?term=a%00b'] as $invalid) {
            $this->get($invalid)->assertUnprocessable();
        }
    }
}
