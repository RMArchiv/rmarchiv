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
        [$grid, $gridQueries] = $this->queries('/games?view=grid');
        $grid->assertSee('data-catalog-layout="grid"',false)->assertDontSee('Synthetic Restricted Game');
        $this->assertSame($response->viewData('games')->pluck('id')->all(),$grid->viewData('games')->pluck('id')->all());
        $this->assertSame(1,$this->countTable($gridQueries,'games_developer'));
        $this->assertLessThanOrEqual(24,count($gridQueries));
        [$response, $queries] = $this->queries('/search/title/asc/Query');
        $response->assertSee('Query fixture 12')->assertSee('Query developer fixture');
        // EXISTS matching in count/results is not per-row eager loading.
        $this->assertCount(1, array_filter($queries, fn ($q) => str_contains($q['query'], 'laravel_through_key')));
        $this->assertLessThanOrEqual(20, count($queries));
        [$suggestions, $suggestionQueries] = $this->queries('/ac_search_new/Query');
        $this->assertCount(12, $suggestions->json());
        $this->assertCount(12, array_unique(array_column($suggestions->json(), 'id')));
        $this->assertCount(1, array_filter($suggestionQueries, fn ($q) => str_contains($q['query'], 'laravel_through_key')));
        $this->assertLessThanOrEqual(20, count($suggestionQueries));
        $this->actingAs($owner)->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get('/games')->assertOk()->assertSee('Synthetic Restricted Game');
        $this->get('/users/'.$owner->id)->assertOk();
    }

    public function test_catalog_filters_keep_bounded_queries_and_html_with_large_tag_sets(): void
    {
        $owner = ArchiveFixtures::account('query-filter-owner');
        $entry = ArchiveFixtures::game($owner);
        $root = DB::table('tags')->insertGetId(['title'=>'genre']);
        $genre = DB::table('tags')->insertGetId(['title'=>'AAA genre fixture','parent_id'=>$root]);
        $ids = [];
        for ($i=0; $i<180; $i++) {
            $id = DB::table('tags')->insertGetId(['title'=>sprintf('Budget tag %03d',$i),'parent_id'=>$genre]);
            $ids[] = $id;
            DB::table('tag_relations')->insert(['tag_id'=>$id,'content_id'=>$entry['game'],'content_type'=>'game','user_id'=>$owner->id]);
        }
        [$base,$baseQueries] = $this->queries('/games');
        $base->assertViewHas('tags',fn($tags)=>$tags->count()===60);
        [$selected,$selectedQueries] = $this->queries('/games?tag='.$ids[0]);
        $selected->assertViewHas('games',fn($games)=>$games->total()===1);
        $this->assertCount(count($baseQueries),$selectedQueries);
        [$missing,$missingQueries] = $this->queries('/games?tag='.$ids[179]);
        $missing->assertViewHas('tags',fn($tags)=>$tags->count()===61&&$tags->contains('id',$ids[179]));
        $this->assertLessThanOrEqual(count($baseQueries)+1,count($missingQueries));
        [$hierarchy,$hierarchyQueries] = $this->queries('/games?genre='.$genre.'&tag='.$genre.'&include_subtags=1&tag_q=Budget');
        $hierarchy->assertViewHas('games',fn($games)=>$games->total()===1)
            ->assertViewHas('tags',fn($tags)=>$tags->count()<=61&&$tags->contains('id',$genre));
        foreach ([[$base,$baseQueries],[$selected,$selectedQueries],[$missing,$missingQueries],[$hierarchy,$hierarchyQueries]] as [$response,$queries]) {
            $this->assertLessThanOrEqual(24,count($queries));
            // Bounded fixture: 180 real tag relations, one game, and at most 61 choices.
            $this->assertLessThanOrEqual(150000,strlen($response->getContent()));
            $this->assertSame(1,$this->countTable($queries,'games_developer'));
        }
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

    public function test_detail_votes_use_latest_visible_vote_per_user_without_repeated_queries(): void
    {
        $owner = ArchiveFixtures::account('query-detail-owner');
        $other = ArchiveFixtures::account('query-detail-other');
        $game = ArchiveFixtures::game($owner);
        $stamp = '2020-01-01 10:00:00';
        foreach ([
            [$owner->id, 1, 0, 0, null, 'Earlier positive'],
            [$owner->id, 0, 1, 0, null, 'Latest negative'],
            [$owner->id, 1, 0, 1, null, 'Moderated fixture vote'],
            [$owner->id, 1, 0, 0, now(), 'Deleted fixture vote'],
            [$other->id, 1, 0, 0, null, 'Other positive'],
            [$other->id, 0, 0, 0, null, 'Nonvoting comment'],
        ] as [$user, $up, $down, $deleted, $deletedAt, $body]) {
            DB::table('comments')->insert([
                'user_id' => $user, 'content_id' => $game['game'], 'content_type' => 'game',
                'comment_md' => $body, 'comment_html' => '<p>'.$body.'</p>',
                'vote_up' => $up, 'vote_down' => $down, 'deleted' => $deleted,
                'delete_reason' => '', 'deleted_at' => $deletedAt, 'created_at' => $stamp, 'updated_at' => $stamp,
            ]);
        }
        [$response, $queries] = $this->queries('/games/'.$game['game']);
        $response->assertSee('Latest negative')->assertDontSee('Moderated fixture vote')->assertDontSee('Deleted fixture vote')
            ->assertViewHas('gameVotes', fn ($votes) => $votes['up'] == 1 && $votes['down'] == 1 && $votes['avg'] == 0)
            ->assertViewHas('visibleComments', fn ($comments) => $comments->count() === 4);
        $this->assertSame(1, $this->countTable($queries, 'comments'));
        $this->assertLessThanOrEqual(26, count($queries));
        $legacy = Game::withCatalogRows()->findOrFail($game['game']);
        $legacy->release_date = null;
        $this->assertSame('2000-01-01', $legacy->catalogReleaseDate());
        DB::table('games')->where('id', $game['game'])->update(['nsfw' => 1]);
        $this->get('/games/'.$game['game'])->assertNotFound();
    }

    public function test_forum_counts_and_read_markers_are_batched_and_isolated(): void
    {
        $owner = ArchiveFixtures::account('query-forum-owner');
        $other = ArchiveFixtures::account('query-forum-reader');
        $stamp = '2020-01-01 10:00:00';
        $cat = DB::table('board_cats')->insertGetId([
            'order' => 1, 'title' => 'Query forum fixture', 'desc' => 'Fixture',
            'last_user_id' => $owner->id, 'last_created_at' => $stamp, 'created_at' => $stamp,
        ]);
        $ids = [];
        for ($i = 1; $i <= 12; $i++) {
            $id = DB::table('board_threads')->insertGetId([
                'cat_id' => $cat, 'user_id' => $owner->id, 'title' => 'Query topic '.$i,
                'closed' => 0, 'pinned' => 0, 'last_user_id' => $owner->id,
                'last_created_at' => $stamp, 'created_at' => $stamp,
            ]);
            $ids[] = $id;
            DB::table('board_posts')->insert([
                'cat_id' => $cat, 'thread_id' => $id, 'user_id' => $owner->id,
                'content_md' => 'Query post', 'content_html' => '<p>Query post</p>', 'created_at' => $stamp,
            ]);
        }
        DB::table('board_poll')->insert(['thread_id' => $ids[0], 'user_id' => $owner->id, 'title' => 'Query poll']);
        DB::table('board_threads_tracker')->insert([
            ['thread_id' => $ids[0], 'user_id' => $owner->id, 'last_read' => '2020-01-02 10:00:00'],
            ['thread_id' => $ids[1], 'user_id' => $owner->id, 'last_read' => '2019-01-01 10:00:00'],
        ]);
        [$response, $queries] = $this->queries('/board');
        $response->assertViewHas('cats', fn ($cats) => (int) $cats->find($cat)->posts_count === 12);
        $this->assertSame(1, $this->countTable($queries, 'board_posts'));
        $this->assertLessThanOrEqual(10, count($queries));
        $path = '/board/cat/'.$cat;
        [$response, $queries] = $this->queries($path);
        $response->assertSee('Query topic 12')->assertViewHas('unreadThreadIds', [])
            ->assertViewHas('threads', fn ($threads) => $threads->getCollection()->every(fn ($thread) => (int) $thread->posts_count === 1)
                && $threads->getCollection()->find($ids[0])->votes_exists);
        $this->assertSame(1, $this->countTable($queries, 'board_poll'));
        $this->assertSame(0, $this->countTable($queries, 'board_threads_tracker'));
        $this->actingAs($owner);
        [$response, $queries] = $this->queries($path);
        $response->assertViewHas('unreadThreadIds', fn ($unread) => count($unread) === 11 && !in_array($ids[0], $unread) && in_array($ids[1], $unread));
        $this->assertSame(1, $this->countTable($queries, 'board_threads_tracker'));
        $this->actingAs($other)->get($path)->assertOk()->assertViewHas('unreadThreadIds', fn ($unread) => count($unread) === 12);
        $this->assertDatabaseCount('board_threads_tracker', 2);
        ArchiveFixtures::game($owner);
        ArchiveFixtures::game($owner, true);
        $blocked = ArchiveFixtures::game($owner, false, true);
        DB::table('games')->where('id', $blocked['game'])->update(['is_banned' => 1]);
        $this->get('/board/thread/'.$ids[0].'?page=1')->assertOk()
            ->assertViewHas('postUserStats', fn ($stats) => $stats[$owner->id]['games'] === 1
                && $stats[$owner->id]['gamefiles'] === 1);
    }
}
