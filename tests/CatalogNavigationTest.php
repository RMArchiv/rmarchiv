<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class CatalogNavigationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $owner = ArchiveFixtures::account('catalog-owner');
        $first = ArchiveFixtures::game($owner);
        $second = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true);
        $deleted = ArchiveFixtures::game($owner);
        $maker = DB::table('games')->where('id', $first['game'])->value('maker_id');
        $language = DB::table('games')->where('id', $first['game'])->value('lang_id');
        foreach ([$first, $second, $restricted, $deleted] as $entry) {
            DB::table('games')->where('id', $entry['game'])->update([
                'maker_id' => $maker, 'lang_id' => $language,
                'title' => 'Navigation Fixture '.$entry['game'],
            ]);
        }
        DB::table('games')->where('id', $deleted['game'])->update(['deleted_at' => now()]);
        $developers = [];
        foreach (['Alpha Fixture', 'Beta Fixture'] as $name) {
            $developers[] = DB::table('developer')->insertGetId([
                'name' => $name, 'short' => '', 'website_url' => '', 'user_id' => $owner->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $tag = DB::table('tags')->insertGetId(['title' => 'Navigation Tag']);
        foreach ([$first, $second, $restricted, $deleted] as $entry) {
            DB::table('games_developer')->insert([
                'game_id' => $entry['game'], 'developer_id' => $developers[0], 'user_id' => $owner->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('tag_relations')->insert([
                'tag_id' => $tag, 'user_id' => $owner->id, 'content_id' => $entry['game'],
                'content_type' => 'game', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        // A game with multiple developers, a duplicate relation, and
        // a duplicate tag must still occur only once in the catalog.
        foreach ([$developers[0], $developers[1]] as $developer) {
            DB::table('games_developer')->insert([
                'game_id' => $first['game'], 'developer_id' => $developer, 'user_id' => $owner->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('tag_relations')->insert([
            'tag_id' => $tag, 'user_id' => $owner->id, 'content_id' => $first['game'],
            'content_type' => 'game', 'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$first['game'], $second['game'], $maker, $language, $tag, $developers[0], $deleted['game']];
    }

    public function test_sorted_lists_preserve_unique_visible_results_and_links(): void
    {
        [$first, $second, $maker, $language, $tag, $developer, $deleted] = $this->fixture();
        foreach ([
            '/games/index/developer.name/asc?maker='.$maker.'&language='.$language.'&tag='.$tag,
            '/maker/'.$maker.'/developer.name/asc',
            '/developer/'.$developer.'/developer.name/asc',
            '/tags/game/'.$tag.'/developer.name/asc',
            '/search/developer.name/asc/Navigation%20Fixture',
        ] as $path) {
            $response = $this->get($path)->assertOk();
            $this->assertSame([$first, $second], array_map('intval', $response->viewData('games')->pluck('id')->all()), $path);
            $this->assertSame(2, $response->viewData('games')->total(), $path);
        }
        $this->get('/search/title/asc/Navigation%20Fixture')->assertOk()
            ->assertSee('/search/voteup/asc/Navigation%20Fixture', false);
        $this->get('/developer/'.$developer)->assertOk()
            ->assertSee('/developer/'.$developer.'/voteup/asc', false);
        $this->get('/games?maker='.$maker)->assertOk()
            ->assertSee('/games/index/voteup/asc?maker='.$maker, false);
        $this->get('/games/'.$deleted)->assertNotFound();
    }

    public function test_editorial_directories_filter_before_pagination_and_keep_visible_counts(): void
    {
        $this->get('/developer')->assertOk()->assertSee('data-state="empty"', false);
        $this->get('/makers')->assertOk()->assertSee('data-state="empty"', false);
        [$first, $second, $maker, $language, $tag, $developer, $deleted] = $this->fixture();
        $owner = DB::table('games')->where('id', $first)->value('user_id');
        $hidden = DB::table('games')->where('nsfw', 1)->value('id');
        $empty = DB::table('developer')->insertGetId([
            'name'=>'A hidden only fixture', 'short'=>'', 'website_url'=>'', 'user_id'=>$owner,
            'created_at'=>now(), 'updated_at'=>now(),
        ]);
        DB::table('games_developer')->insert(['game_id'=>$hidden, 'developer_id'=>$empty, 'user_id'=>$owner]);
        config(['app.rows_per_page_developer'=>1]);
        $directory = $this->get('/developer/index/gamecount/desc')->assertOk()
            ->assertSee('rm-directory', false)->assertSee('aria-sort="descending"', false)
            ->assertSee('Alpha Fixture')->assertDontSee('A hidden only fixture');
        $this->assertSame(2, $directory->viewData('developer')->total());
        $this->assertSame(2, (int) $directory->viewData('developer')->first()->gamecount);
        $this->get('/developer/index/gamecount/desc?page=2')->assertOk()->assertSee('Beta Fixture');
        $makers = $this->get('/makers')->assertOk()->assertSee('rm-directory', false);
        $this->assertSame(1, $makers->viewData('makers')->total());
        $this->assertSame(2, (int) $makers->viewData('makers')->first()->games_count);
        $this->get('/developer/'.$developer)->assertOk()->assertSee('rm-page-heading', false)
            ->assertSee('Alpha Fixture')->assertDontSee('Navigation Fixture '.$deleted);
        $this->get('/maker/'.$maker)->assertOk()->assertSee('rm-page-heading', false)
            ->assertDontSee('Navigation Fixture '.$deleted);
        $this->get('/developer/'.$empty)->assertOk()->assertSee('data-state="empty"', false);
    }

    public function test_invalid_parameters_and_missing_relations_do_not_break_catalog(): void
    {
        [$first, $second, $maker, $language, $tag, $developer] = $this->fixture();
        foreach (['/games/index/unknown/invalid', '/maker/'.$maker.'/unknown/invalid',
            '/developer/'.$developer.'/unknown/invalid', '/tags/game/'.$tag.'/unknown/invalid',
            '/search/unknown/invalid/Navigation%20Fixture', '/makers/unknown/invalid',
            '/developer/index/unknown/invalid'] as $path) {
            $this->get($path)->assertOk();
        }
        foreach (['/maker/2147483647', '/developer/2147483647', '/tags/game/2147483647'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->get('/games?tag=2147483647')->assertOk()->assertViewHas('games', fn ($games) => $games->total() === 0);
        foreach (['maker[]=2', 'language=bad', 'tag=-1', 'tag=4294967296'] as $query) {
            $this->getJson('/games?'.$query)->assertUnprocessable();
        }
        $this->postJson('/search', ['term' => ['invalid']])->assertUnprocessable();
        DB::table('games')->where('id', $first)->update(['maker_id' => 2147483647, 'lang_id' => 2147483647]);
        DB::table('tag_relations')->insert([
            'tag_id' => 2147483647, 'user_id' => DB::table('games')->where('id', $first)->value('user_id'), 'content_id' => $first, 'content_type' => 'game',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->get('/games')->assertOk()->assertSee('Navigation Fixture '.$first);
    }

    public function test_combined_catalog_filters_preserve_scope_count_and_pagination(): void
    {
        [$first, $second, $maker, $language, $tag] = $this->fixture();
        DB::table('games')->where('id', $first)->update(['title'=>'A combined fixture','release_type'=>1,'voteup'=>3,'votedown'=>1]);
        DB::table('games')->where('id', $second)->update(['title'=>'B combined fixture','release_type'=>1,'voteup'=>2,'votedown'=>0]);
        DB::table('games')->where('nsfw',1)->update(['release_type'=>1,'voteup'=>4,'votedown'=>0]);
        config(['app.rows_per_page_games'=>1]);
        $query = http_build_query(['maker'=>$maker,'language'=>$language,'tag'=>$tag,'file_type'=>1,
            'year_from'=>2000,'year_to'=>2000,'file_available'=>1,'min_rating'=>50]);
        $response = $this->get('/games/index/title/asc?'.$query.'&unrelated=ignored')->assertOk();
        $response->assertSee('data-catalog-total="2"',false);
        $games = $response->viewData('games');
        $this->assertSame(2,$games->total());
        $this->assertSame($first,(int)$games->first()->id);
        $this->assertStringContainsString('min_rating=50',$games->nextPageUrl());
        $this->assertStringNotContainsString('unrelated',$games->nextPageUrl());
        $response->assertDontSee('unrelated=ignored',false);
        $this->get('/games/index/title/asc?'.$query.'&page=2')->assertOk()
            ->assertViewHas('games',fn($games)=>(int)$games->first()->id===$second);
        DB::table('games_files')->where('game_id',$second)->update(['forbidden'=>1]);
        $this->get('/games?'.$query)->assertOk()->assertViewHas('games',fn($games)=>$games->total()===1);
        DB::table('games_files')->where('game_id',$first)->update(['deleted_at'=>now()]);
        $this->get('/games?'.$query)->assertOk()->assertViewHas('games',fn($games)=>$games->total()===0);
        $this->get('/games?file_available=0')->assertOk()->assertViewHas('games',fn($games)=>$games->total()===2);
        $owner = \App\Models\User::findOrFail(DB::table('games')->where('id',$first)->value('user_id'));
        $this->actingAs($owner)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->get('/games?'.$query)->assertOk()->assertViewHas('games',fn($games)=>$games->total()===1);
    }

    public function test_catalog_year_rating_and_file_filters_reject_invalid_values_and_unknown_metadata(): void
    {
        [$first,$second] = $this->fixture();
        DB::table('games')->where('id',$first)->update(['release_type'=>99,'voteup'=>0,'votedown'=>0]);
        DB::table('games')->where('id',$second)->update(['release_type'=>1,'voteup'=>1,'votedown'=>2]);
        $this->get('/games?year_from=2000&year_to=2000')->assertOk()
            ->assertViewHas('games',fn($games)=>$games->total()===1&&(int)$games->first()->id===$second);
        $this->get('/games?min_rating=0')->assertOk()->assertViewHas('games',fn($games)=>$games->total()===0);
        foreach (['year_from=1899','year_to=10000','year_from=2020&year_to=2000','min_rating=101','min_rating[]=50',
            'file_type=0','file_type=4294967296','file_available=2','file_available[]=1'] as $query) {
            $this->getJson('/games?'.$query)->assertUnprocessable();
        }
    }

    public function test_multiple_tags_and_alphabet_preserve_visibility_and_deduplicate(): void
    {
        [$first,$second,$maker,$language,$tag] = $this->fixture();
        $owner = DB::table('games')->where('id',$first)->value('user_id');
        $restricted = DB::table('games')->where('nsfw',1)->value('id');
        $otherTag = DB::table('tags')->insertGetId(['title'=>'Other tag fixture']);
        $hiddenTag = DB::table('tags')->insertGetId(['title'=>'Private-only tag fixture']);
        foreach ([[$otherTag,$first],[$otherTag,$first],[$hiddenTag,$restricted]] as [$id,$game]) {
            DB::table('tag_relations')->insert(['tag_id'=>$id,'content_id'=>$game,'content_type'=>'game','user_id'=>$owner]);
        }
        DB::table('games')->where('id',$first)->update(['title'=>'Alpha fixture']);
        DB::table('games')->where('id',$second)->update(['title'=>'123 fixture']);
        $query = http_build_query(['tag'=>$tag,'tags'=>[$otherTag,$otherTag],'maker'=>$maker]);
        $this->get('/games?'.$query)->assertOk()
            ->assertViewHas('games',fn($g)=>$g->total()===1&&(int)$g->first()->id===$first)
            ->assertViewHas('filters',fn($f)=>$f['tags']===[$otherTag]);
        $this->get('/games?'.$query.'&tag_mode=any')->assertOk()->assertViewHas('games',fn($g)=>$g->total()===2);
        $this->get('/games?'.$query.'&tag_mode=any&letter=a')->assertOk()
            ->assertViewHas('games',fn($g)=>$g->total()===1&&(int)$g->first()->id===$first);
        $this->get('/games?'.$query.'&tag_mode=any&letter=%23')->assertOk()
            ->assertViewHas('games',fn($g)=>$g->total()===1&&(int)$g->first()->id===$second);
        $this->get('/games?tags%5B%5D='.$hiddenTag.'&tag_q=Private-only')->assertOk()
            ->assertViewHas('games',fn($g)=>$g->total()===0)->assertDontSee('Private-only tag fixture')
            ->assertViewHas('tags',fn($tags)=>$tags->isEmpty());
        $this->get('/games?'.$query.'&tag_q=Nonexistent')->assertOk()
            ->assertViewHas('tags',fn($tags)=>$tags->pluck('id')->sort()->values()->all()===collect([$tag,$otherTag])->sort()->values()->all())
            ->assertViewHas('games',fn($g)=>$g->total()===1);
        $this->actingAs(\App\Models\User::findOrFail($owner))->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->get('/games?tags%5B%5D='.$hiddenTag.'&tag_q=Private-only')->assertOk()
            ->assertViewHas('games',fn($g)=>$g->total()===1)->assertSee('Private-only tag fixture');
    }

    public function test_tag_choices_are_bounded_and_search_does_not_filter_games(): void
    {
        [$first,$second] = $this->fixture();
        $owner = DB::table('games')->where('id',$first)->value('user_id');
        $last = null;
        for($i=0;$i<65;$i++){
            $last=DB::table('tags')->insertGetId(['title'=>sprintf('ZZ fixture tag %02d',$i)]);
            DB::table('tag_relations')->insert(['tag_id'=>$last,'content_id'=>$first,'content_type'=>'game','user_id'=>$owner]);
        }
        $this->get('/games')->assertOk()->assertViewHas('tags',fn($tags)=>$tags->count()===60)
            ->assertViewHas('moreTags',true)
            ->assertViewHas('tags',fn($tags)=>!$tags->contains('id',$last));
        $this->get('/games?tag_q=ZZ%20fixture%20tag%2064')->assertOk()
            ->assertViewHas('tags',fn($tags)=>$tags->count()===1&&(int)$tags->first()->id===$last)
            ->assertViewHas('games',fn($g)=>$g->total()===2);
        $this->get('/games?tag='.$last.'&tag_q=%25')->assertOk()
            ->assertViewHas('tags',fn($tags)=>$tags->count()===1&&(int)$tags->first()->id===$last);
        foreach (['tags=1','tags[bad]=1','tags[][]=1','tags[]=0','tags[]=4294967296','tag_mode=bad',
            'letter=AB','letter[]=A','tag_q[]=abc',http_build_query(['tags'=>range(1,11)])] as $query) {
            $this->getJson('/games?'.$query)->assertUnprocessable();
        }
    }

    public function test_hierarchy_uses_real_descendants_and_visible_genres(): void
    {
        [$first,$second,$maker,$language,$tag] = $this->fixture();
        $owner = DB::table('games')->where('id',$first)->value('user_id');
        $restricted = DB::table('games')->where('nsfw',1)->value('id');
        $root = DB::table('tags')->insertGetId(['title'=>'genre']);
        $genre = DB::table('tags')->insertGetId(['title'=>'Genre fixture','parent_id'=>$root]);
        $child = DB::table('tags')->insertGetId(['title'=>'Child fixture','parent_id'=>$genre]);
        $grandchild = DB::table('tags')->insertGetId(['title'=>'Grandchild fixture','parent_id'=>$child]);
        $private = DB::table('tags')->insertGetId(['title'=>'Private genre fixture','parent_id'=>$root]);
        $unrelated = DB::table('tags')->insertGetId(['title'=>'Non-genre fixture']);
        $cycleA = DB::table('tags')->insertGetId(['title'=>'Cycle A fixture']);
        $cycleB = DB::table('tags')->insertGetId(['title'=>'Cycle B fixture','parent_id'=>$cycleA]);
        DB::table('tags')->where('id',$cycleA)->update(['parent_id'=>$cycleB]);
        foreach ([[$grandchild,$first],[$grandchild,$first],[$private,$restricted],[$unrelated,$second],[$cycleB,$second]] as [$id,$game]) {
            DB::table('tag_relations')->insert(['tag_id'=>$id,'content_id'=>$game,'content_type'=>'game','user_id'=>$owner]);
        }
        $this->get('/games?tag='.$genre)->assertOk()->assertViewHas('games',fn($g)=>$g->total()===0);
        $this->get('/games?tag='.$genre.'&include_subtags=1')->assertOk()
            ->assertViewHas('games',fn($g)=>$g->total()===1&&(int)$g->first()->id===$first)
            ->assertViewHas('tags',fn($t)=>$t->contains('id',$genre)&&!$t->contains('id',$private));
        $this->get('/games?'.http_build_query(['tag'=>$genre,'tags'=>[$unrelated],'include_subtags'=>1]))
            ->assertOk()->assertViewHas('games',fn($g)=>$g->total()===0);
        $this->get('/games?'.http_build_query(['tag'=>$genre,'tags'=>[$unrelated],'include_subtags'=>1,'tag_mode'=>'any']))
            ->assertOk()->assertViewHas('games',fn($g)=>$g->total()===2);
        $this->get('/games?tag='.$cycleA.'&include_subtags=1')->assertOk()
            ->assertViewHas('games',fn($g)=>$g->total()===1&&(int)$g->first()->id===$second);
        $this->get('/games?genre='.$genre.'&maker='.$maker)->assertOk()
            ->assertViewHas('games',fn($g)=>$g->total()===1&&(int)$g->first()->id===$first)
            ->assertViewHas('genres',fn($g)=>$g->pluck('id')->all()===[$genre])
            ->assertDontSee('Private genre fixture');
        foreach ([$root,$child,$unrelated,$private,4294967295] as $id) {
            $this->get('/games?genre='.$id)->assertOk()->assertViewHas('games',fn($g)=>$g->total()===0);
        }
        $this->actingAs(\App\Models\User::findOrFail($owner))->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->get('/games?genre='.$private)->assertOk()
            ->assertViewHas('games',fn($g)=>$g->total()===1&&(int)$g->first()->id===$restricted)
            ->assertSee('Private genre fixture');
        foreach (['genre[]=1','genre=0','include_subtags=2','include_subtags[]=1'] as $query) {
            $this->getJson('/games?'.$query)->assertUnprocessable();
        }
    }

    public function test_catalog_view_modes_share_the_same_paginated_visible_results(): void
    {
        [$first,$second,$maker,$language,$tag] = $this->fixture();
        $owner = DB::table('games')->where('id',$first)->value('user_id');
        DB::table('screenshots')->insert(['game_id'=>$first,'user_id'=>$owner,'screenshot_id'=>3,'filename'=>'screenshots/fixture-grid.png']);
        DB::table('games_files')->where('game_id',$second)->update(['forbidden'=>1,'release_version'=>'Forbidden fixture version']);
        config(['app.rows_per_page_games'=>1]);
        $path = '/games/index/developer.name/asc?maker='.$maker.'&tag='.$tag;
        $list = $this->get($path)->assertOk()->assertSee('data-catalog-layout="list"',false);
        $grid = $this->get($path.'&view=grid')->assertOk()->assertSee('data-catalog-layout="grid"',false)
            ->assertHeader('Cache-Control','no-store, private')->assertCookie('rm_catalog_view','grid')
            ->assertSee(route('screenshot.preview',[$first,3,240]),false)
            ->assertSee(route('screenshot.preview',[$first,3,480]),false)
            ->assertSee('data-catalog-file-state="recorded"',false)
            ->assertSee(route('games.show',$first).'#game-downloads',false);
        $this->assertSame($list->viewData('games')->pluck('id')->all(),$grid->viewData('games')->pluck('id')->all());
        $this->assertSame(2,$grid->viewData('games')->total());
        $this->assertStringContainsString('view=grid',$grid->viewData('games')->nextPageUrl());
        $this->get($path.'&view=grid&page=2')->assertOk()->assertSee('data-catalog-game="'.$second.'"',false)
            ->assertSee('data-catalog-file-state="missing"',false)->assertDontSee('Forbidden fixture version')
            ->assertSee('rm-catalog-tile-placeholder',false)->assertSee('view=list&amp;page=2',false);
        $this->withCookie('rm_catalog_view','grid')->get($path)->assertOk()->assertSee('data-catalog-layout="grid"',false);
        $this->get($path.'&view=list')->assertOk()->assertSee('data-catalog-layout="list"',false)->assertCookie('rm_catalog_view','list');
        $this->get('/games?view=grid&maker=4294967295')->assertOk()->assertSee('data-state="empty"',false);
        $this->head('/games?view=list')->assertOk()->assertCookieMissing('rm_catalog_view');
        $this->get('/games?view=bad')->assertUnprocessable();
        $this->get('/games?view[]=grid')->assertUnprocessable();
        $this->actingAs(\App\Models\User::findOrFail($owner))->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->get('/games?view=grid')->assertOk()->assertViewHas('games',fn($games)=>$games->total()===3);
    }

    public function test_random_catalog_selection_reuses_all_filters_and_current_visibility(): void
    {
        [$first,$second,$maker,$language,$tag,$developer,$deleted] = $this->fixture();
        $owner = DB::table('games')->where('id',$first)->value('user_id');
        $restricted = DB::table('games')->where('nsfw',1)->value('id');
        DB::table('games')->where('id',$first)->update(['title'=>'Alpha fixture','release_type'=>1]);
        DB::table('games')->where('id',$second)->update(['title'=>'Beta fixture','release_type'=>1]);
        DB::table('games')->where('id',$restricted)->update(['title'=>'Alpha restricted fixture','release_type'=>1]);
        DB::table('games')->where('id',$deleted)->update(['title'=>'Alpha deleted fixture','release_type'=>1]);
        config(['app.rows_per_page_games'=>1]);
        $params = ['maker'=>$maker,'language'=>$language,'tag'=>$tag,
            'year_from'=>2000,'year_to'=>2000,'file_available'=>1,'letter'=>'A','view'=>'grid'];
        $query = http_build_query($params);
        $random = '/games/random/title/desc?'.$query;
        $catalog = '/games/index/title/desc?'.$query;
        $this->get($catalog)->assertOk()->assertViewHas('games',fn($g)=>$g->total()===1)
            ->assertSee('data-catalog-random',false);
        // Page and unknown parameters cannot affect the chosen game.
        $this->get($random.'&page=9999&unrelated=ignored')->assertRedirect(route('games.show',$first))
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertCookieMissing('rm_catalog_view');
        DB::table('games')->where('id',$first)->update(['invisible_on_start_page'=>1]);
        $this->get($random)->assertRedirect(route('games.show',$first));
        DB::table('games')->where('id',$first)->update(['is_banned'=>1]);
        $this->get($random)->assertRedirect(route('games.index.sorted',array_merge(['title','desc'],$params)));
        $this->get($catalog)->assertOk()->assertDontSee('data-catalog-random',false);
        $this->actingAs(\App\Models\User::findOrFail($owner))->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->get($random)->assertRedirect(route('games.show',$restricted));
        DB::table('games_files')->where('game_id',$restricted)->update(['forbidden'=>1]);
        $this->get($random)->assertRedirect(route('games.index.sorted',array_merge(['title','desc'],$params)));
        foreach (['view=bad','tags[]=0','year_from=2026&year_to=2000','letter[]=A'] as $invalid) {
            $this->get('/games/random?'.$invalid)->assertUnprocessable();
        }
    }

    public function test_saved_filter_link_contains_only_applied_catalog_parameters(): void
    {
        [$first,$second,$maker,$language,$tag] = $this->fixture();
        $path = '/games/index/voteup/desc?'.http_build_query(['maker'=>$maker,'language'=>$language,'tag'=>$tag,'view'=>'grid','tag_q'=>'fixture','page'=>1,'unrelated'=>'ignored']);
        $saved = route('games.index.sorted', ['voteup','desc','maker'=>$maker,'language'=>$language,'tag'=>$tag,'view'=>'grid'], false);
        $this->get($path)->assertOk()
            ->assertSee('data-catalog-presets',false)
            ->assertSee('data-current-path="'.e($saved).'"',false)
            ->assertSee('data-preset-controls hidden',false)
            ->assertSee('data-preset-fallback',false);
        $this->get($saved)->assertOk()->assertViewHas('games',fn($g)=>$g->total()===2);
        DB::table('games')->where('id',$first)->update(['is_banned'=>1]);
        $this->get($saved)->assertOk()->assertViewHas('games',fn($g)=>$g->total()===1&&(int)$g->first()->id===$second);
    }

    public function test_mobile_filter_summary_counts_applied_constraints_not_presentation_parameters(): void
    {
        [$first,$second,$maker,$language,$tag] = $this->fixture();
        $params = http_build_query(['maker'=>$maker,'language'=>$language,'tag'=>$tag,'tags'=>[$tag],
            'year_from'=>2000,'year_to'=>2026,'min_rating'=>0,'letter'=>'N','tag_q'=>'fixture','view'=>'grid','include_subtags'=>1]);
        $this->get('/games?'.$params)->assertOk()
            ->assertSee('data-catalog-filter-drawer',false)
            ->assertSee('data-catalog-keep-open',false)
            ->assertSee('data-catalog-active-count="7"',false)
            ->assertSee('data-catalog-mobile-reset',false)
            ->assertSee('href="#catalog-results"',false)
            ->assertSee('id="catalog-results" tabindex="-1"',false);
        $this->get('/games?view=grid')->assertOk()
            ->assertSee('data-catalog-active-count="0"',false)
            ->assertDontSee('data-catalog-mobile-reset',false);
    }

    public function test_pagination_uses_configured_https_origin_and_filters(): void
    {
        config(['app.url' => 'https://dev.rmarchiv.de', 'app.rows_per_page_games' => 1]);
        [$first, $second, $maker] = $this->fixture();
        $response = $this->get('http://dev.rmarchiv.de/games?maker='.$maker)->assertOk();
        $this->assertSame('https://dev.rmarchiv.de/games?maker='.$maker.'&page=2',
            $response->viewData('games')->nextPageUrl());
        $this->assertSame(9999, \App\Support\GameListOrder::pageSize('9999'));
        $this->assertSame(20, \App\Support\GameListOrder::pageSize('invalid'));
    }
}
