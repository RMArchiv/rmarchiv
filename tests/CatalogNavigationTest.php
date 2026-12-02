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
