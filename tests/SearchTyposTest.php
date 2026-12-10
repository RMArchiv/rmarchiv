<?php

declare(strict_types=1);

namespace Tests;

use App\Support\SearchTypos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class SearchTyposTest extends TestCase
{
    use RefreshDatabase;

    private function searchIds(string $term, string $category): array
    {
        $url = rawurlencode($term);
        $result = $this->get('/search/relevance/asc/'.$url.'?category='.$category)->assertOk();
        $ids = $result->viewData($category === 'games' ? 'games' : 'results')->pluck('id')->map(fn ($id) => (int)$id)->all();
        $suggestions = $this->getJson('/ac_search_new/'.$url.'?category='.$category)->assertOk()->json();
        $this->assertSame(array_slice($ids,0,8),array_column($suggestions,'id'));
        if ($ids) $result->assertSee('data-search-fuzzy', false);
        return $ids;
    }

    public function test_bounded_literal_pattern(): void
    {
        foreach (['abcd','12345','abc.*','100%_','word  word',str_repeat('a',33)] as $term) {
            $this->assertNull(SearchTypos::pattern($term));
        }
        $this->assertLessThan(6000,strlen(SearchTypos::pattern(str_repeat('ü',32))));
        $this->assertNotNull(SearchTypos::pattern('Übermorgen'));
        $this->assertSame(SearchTypos::pattern('Übermrogen'), SearchTypos::pattern("U\u{0308}bermrogen"));
        $this->assertNull(SearchTypos::pattern(str_repeat("u\u{0308}", 17)));
        $this->assertNull(SearchTypos::pattern("u\u{0308}ber"));
        $this->assertNull(SearchTypos::pattern("U\u{0308}ber.*"));
        $this->assertNull(SearchTypos::pattern("a\u{0301}\u{0301}bcdef"));
        $this->assertNull(SearchTypos::pattern("\xffinvalid"));
    }

    public function test_game_typo_operations_aliases_and_current_visibility(): void
    {
        $owner=ArchiveFixtures::account('typo-owner');
        $public=ArchiveFixtures::game($owner)['game'];
        $hidden=ArchiveFixtures::game($owner,true)['game'];
        $blocked=ArchiveFixtures::game($owner)['game'];
        DB::table('games')->where('id',$public)->update(['title'=>'Wolkenreich','subtitle'=>'Abendstern','desc_md'=>'']);
        DB::table('games')->where('id',$hidden)->update(['title'=>'Wolkenreich geheim','desc_md'=>'']);
        DB::table('games')->where('id',$blocked)->update(['title'=>'Wolkenreich gesperrt','is_banned'=>1]);
        foreach (['Wolkenreih','Wolkkenreich','Wolkenreicx','Wolkenriech','wolkenriech','Abendstren'] as $term) {
            $this->assertSame([$public],$this->searchIds($term,'games'));
        }
        foreach (['Wolkenxxx','Wolx','Wolkenreic.*'] as $term) {
            $this->assertSame([],$this->searchIds($term,'games'));
        }
        $this->get('/search/relevance/asc/Wolkenreich')->assertOk()->assertDontSee('data-search-fuzzy',false);
        DB::table('game_aliases')->insert([
            ['game_id'=>$public,'name'=>'Übermorgen','published_at'=>now()],
            ['game_id'=>$public,'name'=>'Geheimname','published_at'=>null],
            ['game_id'=>$public,'name'=>'Zukunftsname','published_at'=>now()->addDay()],
        ]);
        $this->assertSame([$public],$this->searchIds('Übermrogen','games'));
        $this->assertSame([$public],$this->searchIds("U\u{0308}bermrogen",'games'));
        $this->getJson('/ac_search_new?'.http_build_query(['term'=>"U\u{0308}bermrogen",'category'=>'games']))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id',$public);
        $this->assertSame([],$this->searchIds('Gehiemname','games'));
        $this->assertSame([],$this->searchIds('Zuknftsname','games'));
        $this->actingAs($owner)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->assertSame([$public,$hidden],$this->searchIds('Wolkenriech','games'));
        DB::table('games')->where('id',$public)->update(['deleted_at'=>now()]);
        $this->assertSame([$hidden],$this->searchIds('Wolkenriech','games'));
    }

    public function test_other_categories_and_related_aliases(): void
    {
        $owner=ArchiveFixtures::account('typo-category-owner');
        $game=ArchiveFixtures::game($owner)['game'];
        $dev=DB::table('developer')->insertGetId(['name'=>'Sternenstudio','short'=>'','website_url'=>'','user_id'=>$owner->id]);
        DB::table('games_developer')->insert(['game_id'=>$game,'developer_id'=>$dev,'user_id'=>$owner->id]);
        DB::table('developer_aliases')->insert(['developer_id'=>$dev,'name'=>'Mondschmiede','published_at'=>now()]);
        $this->assertSame([$dev],$this->searchIds('Sternenstudoi','developers'));
        DB::table('developer_aliases')->insert(['developer_id'=>$dev,'name'=>'Märchenstudio','published_at'=>now()]);
        $this->assertSame([$dev],$this->searchIds("Ma\u{0308}rchenstudoi",'developers'));
        $this->assertSame([$game],$this->searchIds("Ma\u{0308}rchenstudoi",'games'));
        $this->assertSame([$dev],$this->searchIds('Mondschmeide','developers'));
        $this->assertSame([$game],$this->searchIds('Mondschmeide','games'));
        $resource=DB::table('resources')->insertGetId(['type'=>'gfx','cat'=>'tiles','user_id'=>$owner->id,'title'=>'Kristallfliesen','desc_md'=>'','desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/']);
        $this->assertSame([$resource],$this->searchIds('Kristallfliesne','resources'));
        DB::table('resources')->where('id',$resource)->update(['title'=>'Märchenfliesen']);
        $this->assertSame([$resource],$this->searchIds("Ma\u{0308}rchenfliesne",'resources'));
        $cat=DB::table('board_cats')->insertGetId(['order'=>1,'title'=>'Fixture','desc'=>'Fixture','last_user_id'=>$owner->id,'last_created_at'=>now()]);
        $thread=DB::table('board_threads')->insertGetId(['cat_id'=>$cat,'user_id'=>$owner->id,'title'=>'Werkstattgespräch','closed'=>0,'pinned'=>0,'last_user_id'=>$owner->id,'last_created_at'=>now()]);
        DB::table('board_posts')->insert(['cat_id'=>$cat,'thread_id'=>$thread,'user_id'=>$owner->id,'content_md'=>'Fixture','content_html'=>'<p>Fixture</p>','created_at'=>now()]);
        $this->assertSame([$thread],$this->searchIds('Werkstattgesprcäh','forum'));
        $this->assertSame([$thread],$this->searchIds("Werkstattgesprca\u{0308}h",'forum'));
        DB::table('board_posts')->where('thread_id',$thread)->delete();
        $this->assertSame([],$this->searchIds('Werkstattgesprcäh','forum'));
        DB::table('games_developer')->where('developer_id',$dev)->update(['deleted_at'=>now()]);
        $this->assertSame([],$this->searchIds('Mondschmeide','developers'));
        $this->assertSame([],$this->searchIds('Mondschmeide','games'));
        $this->assertSame([],$this->searchIds("Ma\u{0308}rchenstudoi",'developers'));
        $this->assertSame([],$this->searchIds("Ma\u{0308}rchenstudoi",'games'));
    }
}
