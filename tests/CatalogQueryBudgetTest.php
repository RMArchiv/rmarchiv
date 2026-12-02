<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class CatalogQueryBudgetTest extends TestCase
{
    use RefreshDatabase;

    private function queries(string $path): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->get($path)->assertOk();
            return [$response, DB::getQueryLog()];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    private function countTable(array $queries, string $table): int
    {
        return count(array_filter($queries, fn ($query) =>
            preg_match('/\\b(?:from|join)\s+`'.preg_quote($table, '/').'`/i', $query['query']) === 1));
    }

    public function test_award_pages_are_loaded_in_one_query_regardless_of_category_count(): void
    {
        $owner = ArchiveFixtures::account('query-award-owner');
        for ($i = 1; $i <= 24; $i++) {
            $page = DB::table('award_pages')->insertGetId([
                'title' => 'Fixture award page '.$i, 'short' => 'fixture-'.$i,
                'website_url' => '', 'user_id' => $owner->id,
            ]);
            DB::table('award_cats')->insert([
                'title' => 'Fixture category '.$i, 'award_page_id' => $page,
                'year' => 2020, 'month' => 1, 'user_id' => $owner->id,
            ]);
        }
        [$response, $queries] = $this->queries('/awards');
        $response->assertSee('Fixture award page 24')->assertSee('Fixture category 24');
        $this->assertSame(1, $this->countTable($queries, 'award_pages'));
        $this->assertLessThanOrEqual(10, count($queries));
    }

    public function test_catalog_rows_use_batched_public_developer_labels_and_keep_visibility(): void
    {
        $owner = ArchiveFixtures::account('query-catalog-owner');
        $public = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true);
        $base = (array) DB::table('games')->where('id', $public['game'])->first();
        unset($base['id']);
        $developer = DB::table('developer')->insertGetId([
            'name' => 'Query developer fixture', 'short' => '', 'website_url' => '', 'user_id' => $owner->id,
        ]);
        $deleted = DB::table('developer')->insertGetId([
            'name' => 'Deleted developer fixture', 'short' => '', 'website_url' => '', 'user_id' => $owner->id,
            'deleted_at' => now(),
        ]);
        for ($i = 1; $i <= 12; $i++) {
            $game = DB::table('games')->insertGetId(array_replace($base, ['title' => 'Query fixture '.$i]));
            foreach ([$developer, $deleted] as $dev) {
                DB::table('games_developer')->insert(['game_id' => $game, 'developer_id' => $dev, 'user_id' => $owner->id]);
            }
        }
        [$response, $queries] = $this->queries('/games');
        $response->assertSee('Query developer fixture')->assertDontSee('Deleted developer fixture')
            ->assertDontSee('Synthetic Restricted Game');
        $this->assertSame(1, $this->countTable($queries, 'games_developer'));
        $this->assertLessThanOrEqual(24, count($queries));
        [$response, $queries] = $this->queries('/search/title/asc/Query');
        $response->assertSee('Query fixture 12')->assertSee('Query developer fixture');
        $this->assertSame(1, $this->countTable($queries, 'games_developer'));
        $this->assertLessThanOrEqual(20, count($queries));
        $this->actingAs($owner)->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get('/games')->assertOk()->assertSee('Synthetic Restricted Game');
        $this->get('/users/'.$owner->id)->assertOk();
    }

    public function test_profile_aggregates_visible_games_and_obyx_without_per_row_queries(): void
    {
        $owner = ArchiveFixtures::account('query-profile-owner');
        $public = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true);
        $list = DB::table('user_lists')->insertGetId([
            'user_id' => $owner->id, 'title' => 'Query list fixture', 'desc_md' => '', 'desc_html' => '',
        ]);
        foreach ([$public, $restricted] as $entry) {
            DB::table('user_list_items')->insert([
                'list_id' => $list, 'content_id' => $entry['game'], 'content_type' => 'game', 'user_id' => $owner->id,
            ]);
        }
        for ($i = 1; $i <= 8; $i++) {
            $id = DB::table('obyx')->insertGetId(['value' => $i, 'reason' => 'query-fixture-'.$i, 'reason_visible' => 'Fixture']);
            DB::table('user_obyx')->insert([
                ['user_id' => $owner->id, 'obyx_id' => $id],
                ['user_id' => $owner->id, 'obyx_id' => $id],
            ]);
        }
        [$response, $queries] = $this->queries('/users/'.$owner->id);
        $response->assertSee('Synthetic Public Game')->assertDontSee('Synthetic Restricted Game')
            ->assertViewHas('profileLists', fn ($lists) => (int) $lists->first()->visible_games_count === 1)
            ->assertViewHas('obyxSummary', fn ($summary) => $summary->count() === 8 && (int) $summary->sum('points') === 72);
        $this->assertSame(1, $this->countTable($queries, 'user_obyx'));
        $this->assertLessThanOrEqual(32, count($queries));
        $this->actingAs($owner)->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get('/users/'.$owner->id)->assertOk()->assertSee('Synthetic Restricted Game')
            ->assertViewHas('profileLists', fn ($lists) => (int) $lists->first()->visible_games_count === 2);
    }
}
