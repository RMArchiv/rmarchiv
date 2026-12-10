<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class SearchFuzzyRelevanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_fuzzy_relevance_prioritizes_matching_fields_and_keeps_scope(): void
    {
        $owner=ArchiveFixtures::account('fuzzy-rank-owner');
        $canonical=ArchiveFixtures::game($owner)['game'];
        $template=(array) DB::table('games')->where('id',$canonical)->first();
        unset($template['id']);
        $make=fn($title,$extra=[])=>DB::table('games')->insertGetId(array_replace($template,[
            'title'=>$title,'subtitle'=>'','desc_md'=>'',
        ],$extra));
        DB::table('games')->where('id',$canonical)->update(['title'=>'Wolkenreich','subtitle'=>'','desc_md'=>'']);
        $alias=$make('C Alias');
        $subtitle=$make('B Subtitle',['subtitle'=>'Wolkenreich']);
        $related=$make('A Developer');
        $tie=$make('C Alias');
        $hidden=$make('Wolkenreich private',['nsfw'=>1]);
        $blocked=$make('Wolkenreich blocked',['is_banned'=>1]);
        $qa=$make('Wolkenreich QA',['internal_qa'=>1]);
        $unpublished=$make('D Unpublished');
        $future=$make('E Future');
        DB::table('game_aliases')->insert([
            ['game_id'=>$alias,'name'=>'Wolkenreich','published_at'=>now()],
            ['game_id'=>$tie,'name'=>'Wolkenreich','published_at'=>now()],
            ['game_id'=>$unpublished,'name'=>'Wolkenreich','published_at'=>null],
            ['game_id'=>$future,'name'=>'Wolkenreich','published_at'=>now()->addDay()],
        ]);
        $dev=DB::table('developer')->insertGetId(['name'=>'Wolkenreich','short'=>'','website_url'=>'','user_id'=>$owner->id]);
        DB::table('games_developer')->insert(['game_id'=>$related,'developer_id'=>$dev,'user_id'=>$owner->id]);
        $term='Wolkenriech';
        $url='/search/relevance/asc/'.$term;
        $expected=[$canonical,$alias,$tie,$subtitle,$related];
        $r=$this->get($url)->assertOk()->assertSee('data-search-fuzzy',false);
        $this->assertSame($expected,$r->viewData('games')->pluck('id')->all());
        foreach (['/ac_search/'.$term,'/ac_search_new/'.$term,'/ac_search_new?term='.$term.'&category=games'] as $suggest) {
            $this->assertSame($expected,array_column($this->getJson($suggest)->assertOk()->json(),'id'));
        }
        $this->get('/search/title/asc/'.$term)->assertOk()
            ->assertViewHas('games',fn($g)=>$g->pluck('id')->all()===[$related,$subtitle,$alias,$tie,$canonical]);
        // A visible literal hit must suppress the fuzzy fallback.
        $literal=$make('Wolkenriech');
        $this->get($url)->assertOk()->assertDontSee('data-search-fuzzy',false)
            ->assertViewHas('games',fn($g)=>$g->pluck('id')->all()===[$literal]);
        $this->getJson('/ac_search_new?term='.$term.'&category=games')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id',$literal);
        DB::table('games')->where('id',$literal)->update(['is_banned'=>1]);
        $this->get($url)->assertOk()->assertViewHas('games',fn($g)=>$g->pluck('id')->all()===$expected);
        DB::table('game_aliases')->where('game_id',$alias)->update(['published_at'=>null]);
        $this->getJson('/ac_search_new?term='.$term.'&category=games')->assertOk()->assertJsonCount(4)
            ->assertJsonPath('0.id',$canonical)->assertJsonPath('1.id',$tie);
    }

    public function test_decomposed_input_keeps_field_ranking_and_literal_first(): void
    {
        $owner = ArchiveFixtures::account('unicode-rank-owner');
        $canonical = ArchiveFixtures::game($owner)['game'];
        $alias = ArchiveFixtures::game($owner)['game'];
        $hidden = ArchiveFixtures::game($owner, true)['game'];
        DB::table('games')->where('id', $canonical)->update(['title' => 'Märchenkrone', 'subtitle' => '', 'desc_md' => '']);
        DB::table('games')->where('id', $alias)->update(['title' => 'A Unicode alias fixture', 'subtitle' => '', 'desc_md' => '']);
        DB::table('games')->where('id', $hidden)->update(['title' => 'Märchenkrone geheim', 'subtitle' => '', 'desc_md' => '']);
        DB::table('game_aliases')->insert(['game_id' => $alias, 'name' => 'Märchenkrone', 'published_at' => now()]);
        $term = "Ma\u{0308}rchenkorne";
        $url = '/search?'.http_build_query(['term' => $term, 'category' => 'games']);
        $suggest = '/ac_search_new?'.http_build_query(['term' => $term, 'category' => 'games']);
        $expected = [$canonical, $alias];
        $this->get($url)->assertOk()->assertViewHas('term', $term)->assertSee('data-search-fuzzy', false)
            ->assertViewHas('games', fn ($g) => $g->pluck('id')->all() === $expected);
        $this->assertSame($expected, array_column($this->getJson($suggest)->assertOk()->json(), 'id'));

        $literal = ArchiveFixtures::game($owner)['game'];
        DB::table('games')->where('id', $literal)->update(['title' => $term, 'subtitle' => '', 'desc_md' => '']);
        $this->get($url)->assertOk()->assertDontSee('data-search-fuzzy', false)
            ->assertViewHas('games', fn ($g) => $g->pluck('id')->all() === [$literal]);
        $this->getJson($suggest)->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $literal);
        DB::table('games')->where('id', $literal)->update(['is_banned' => 1]);
        $this->get($url)->assertOk()->assertViewHas('games', fn ($g) => $g->pluck('id')->all() === $expected);
    }

    public function test_ci_ranking_fixture_does_not_create_related_or_year_2000_catalog_hits(): void
    {
        $owner=ArchiveFixtures::account('fuzzy-rank-browser-owner');
        $source=ArchiveFixtures::game($owner)['game'];
        ArchiveFixtures::game($owner, true);
        $this->get('/games/'.$source)->assertOk()->assertSee('data-related-empty',false)
            ->assertDontSee('data-related-id=',false);
        $this->get('/games?year_from=2000&year_to=2000')->assertOk()->assertSee('data-catalog-total="1"',false);

        $canonical=\Tests\Support\FuzzyRankingFixture::create($source);
        $this->get('/games/'.$source)->assertOk()->assertSee('data-related-empty',false)
            ->assertDontSee('data-related-id=',false);
        $this->get('/games?year_from=2000&year_to=2000')->assertOk()->assertSee('data-catalog-total="1"',false);
        $term=\Tests\Support\FuzzyRankingFixture::TERM;
        $this->get('/search/relevance/asc/'.$term)->assertOk()->assertSee('data-search-fuzzy',false)
            ->assertViewHas('games',fn($g)=>$g->pluck('id')->all()===[$canonical,$source]);
        $this->getJson('/ac_search_new?term='.$term.'&category=games')->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.id',$canonical)->assertJsonPath('1.id',$source);
        $this->get('/games/'.$canonical)->assertOk()->assertSee(\Tests\Support\FuzzyRankingFixture::TITLE);
    }

    public function test_developer_name_precedes_alias_and_visibility_is_rechecked(): void
    {
        $owner=ArchiveFixtures::account('fuzzy-rank-developer');
        $game=ArchiveFixtures::game($owner)['game'];
        $restricted=ArchiveFixtures::game($owner,true)['game'];
        $make=fn($name)=>DB::table('developer')->insertGetId(['name'=>$name,'short'=>'','website_url'=>'','user_id'=>$owner->id]);
        $name=$make('Sternenstudio');
        $alias=$make('A Alias');
        $hidden=$make('Sternenstudio hidden');
        $unlinked=$make('B Unlinked');
        foreach ([[$name,$game],[$alias,$game],[$hidden,$restricted]] as [$id,$parent]) {
            DB::table('games_developer')->insert(['game_id'=>$parent,'developer_id'=>$id,'user_id'=>$owner->id]);
        }
        foreach ([$alias,$unlinked] as $id) DB::table('developer_aliases')->insert(['developer_id'=>$id,'name'=>'Sternenstudio','published_at'=>now()]);
        $term='Sternenstudoi';
        $url='/search/relevance/asc/'.$term.'?category=developers';
        $this->get($url)->assertOk()->assertViewHas('results',fn($r)=>$r->pluck('id')->all()===[$name,$alias]);
        $this->getJson('/ac_search_new?term='.$term.'&category=developers')->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.id',$name)->assertJsonPath('1.id',$alias);
        DB::table('games_developer')->where('developer_id',$name)->update(['deleted_at'=>now()]);
        $this->get($url)->assertOk()->assertViewHas('results',fn($r)=>$r->pluck('id')->all()===[$alias]);
        $this->getJson('/ac_search_new?term='.$term.'&category=developers')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id',$alias);
    }
}
