<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class GameVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $owner = ArchiveFixtures::account('visibility-owner');
        $other = ArchiveFixtures::account('visibility-other');
        $public = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true);
        $banned = ArchiveFixtures::game($owner);
        $deleted = ArchiveFixtures::game($owner);
        DB::table('games')->where('id', $banned['game'])->update(['is_banned' => 1, 'title' => 'Visibility Banned Fixture']);
        DB::table('games')->where('id', $deleted['game'])->update(['deleted_at' => now(), 'title' => 'Visibility Deleted Fixture']);
        foreach ([$public, $restricted, $banned, $deleted] as $entry) {
            DB::table('games_files')->where('id', $entry['file'])->update(['filename' => 'games/fixture-'.$entry['file'].'.zip']);
            Storage::disk('local')->put('games/fixture-'.$entry['file'].'.zip', 'fixture');
        }
        return [$owner, $other, $public, $restricted, $banned, $deleted];
    }

    public function test_default_opt_in_revocation_and_account_isolation(): void
    {
        [$owner, $other, $public, $restricted, $banned, $deleted] = $this->fixture();
        $route = '/user_settings/nsfw';
        $this->assertDatabaseHas('user_settings', ['user_id' => $owner->id, 'show_nsfw' => 0]);
        $this->postJson($route, ['show_nsfw' => 1])->assertUnauthorized();
        foreach ([$restricted, $banned, $deleted] as $entry) {
            $this->get('/games/'.$entry['game'])->assertNotFound();
            $this->get('/games/'.$entry['game'].'/screenshot/show/1')->assertNotFound();
            $this->head('/games/download/'.$entry['file'].'/'.time())->assertForbidden();
        }
        $this->get('/games/'.$public['game'])->assertOk();
        $this->get('/games/'.$public['game'].'/screenshot/show/1')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($owner);
        $this->get('/user_settings')->assertOk()->assertSee('name="show_nsfw"', false);
        $this->postJson($route, ['show_nsfw' => ['1']])->assertUnprocessable();
        $this->get('/games/'.$restricted['game'])->assertNotFound();
        $this->post($route, ['show_nsfw' => 1, 'user_id' => $other->id])->assertRedirect('/user_settings');
        $this->assertDatabaseHas('user_settings', ['user_id' => $owner->id, 'show_nsfw' => 1]);
        $this->assertDatabaseHas('user_settings', ['user_id' => $other->id, 'show_nsfw' => 0]);
        $this->get('/games/'.$restricted['game'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/games/'.$restricted['game'].'/screenshot/show/1')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->head('/games/download/'.$restricted['file'].'/'.time())->assertOk();
        $this->get('/games/'.$banned['game'])->assertNotFound();
        $this->get('/games/'.$deleted['game'])->assertNotFound();
        $this->actingAs($other)->get('/games/'.$restricted['game'])->assertNotFound();
        $this->actingAs($owner)->post($route, ['show_nsfw' => 0])->assertRedirect('/user_settings');
        $this->get('/games/'.$restricted['game'])->assertNotFound();
        $this->head('/games/download/'.$restricted['file'].'/'.time())->assertForbidden();
    }

    public function test_catalog_home_and_autocomplete_recheck_visibility_without_stale_results(): void
    {
        [$owner, $other, $public, $restricted, $banned, $deleted] = $this->fixture();
        $title = 'Synthetic Restricted Game';
        $this->actingAs($owner);
        $this->get('/')->assertOk()->assertDontSee($title);
        $this->get('/games')->assertOk()->assertDontSee($title);
        $this->get('/search')->assertOk()->assertSee('id="rm-page-term"',false)->assertSee('for="rm-page-term"',false);
        $this->post('/search',['term'=>'Synthetic'])->assertRedirect(route('search.index.sorted',['relevance','asc','Synthetic']));
        $this->get('/search/title/asc/Synthetic')->assertOk()->assertDontSee($title)
            ->assertSee('data-search-count',false)->assertSee('value="Synthetic"',false);
        $this->get('/search/title/asc/absent-fixture-123')->assertOk()->assertSee(__('app.search_nothing_found'));
        $this->from('/search')->post('/search',['term'=>['invalid']])->assertRedirect('/search')->assertSessionHasErrors('term');
        $this->get('/search')->assertOk()->assertSee('rm-page-term-error',false);
        $this->getJson('/ac_games/Synthetic')->assertOk()->assertDontSee($title);
        $this->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get('/')->assertOk()->assertSee($title);
        $this->get('/games')->assertOk()->assertSee($title);
        $this->get('/search/title/asc/Synthetic')->assertOk()->assertSee($title);
        $this->getJson('/ac_games/Synthetic')->assertOk()->assertSee($title);
        $this->actingAs($other)->get('/')->assertOk()->assertDontSee($title);
        $this->actingAs($owner);
        DB::table('games')->where('id', $restricted['game'])->update(['is_banned' => 1]);
        $this->get('/')->assertOk()->assertDontSee($title);
        $this->get('/games')->assertOk()->assertDontSee($title);
        $this->getJson('/ac_games/Synthetic')->assertOk()->assertDontSee($title);
    }

    public function test_public_api_and_backup_contracts_are_separate(): void
    {
        [$owner, $other, $public, $restricted, $banned, $deleted] = $this->fixture();
        foreach (['/api/games', '/api/v2/games', '/api/v3/games', '/api/v3/games/search?q=Synthetic', '/api/client/games/0'] as $path) {
            $this->getJson($path)->assertOk()->assertSee('Synthetic Public Game')
                ->assertDontSee('Synthetic Restricted Game')->assertDontSee('Visibility Banned Fixture')
                ->assertDontSee('Visibility Deleted Fixture');
        }
        foreach ([$restricted, $banned, $deleted] as $entry) {
            foreach (['/api/games/'.$entry['game'], '/api/v3/games/'.$entry['game'],
                '/api/v3/games/'.$entry['game'].'/screenshots', '/api/v3/games/'.$entry['game'].'/gamefiles',
                '/api/v3/games/'.$entry['game'].'/awards', '/api/v3/games/'.$entry['game'].'/cdcs',
                '/api/v3/comments?type=game&id='.$entry['game'], '/api/client/screenshots/'.$entry['game']] as $path) {
                $this->getJson($path)->assertNotFound();
            }
        }
        $secret = str_repeat('synthetic-backup-token-', 3);
        config(['services.backup_download.token' => $secret]);
        $headers = ['Authorization' => 'Bearer '.$secret];
        $this->postJson('/tako/downlbla', ['id' => $restricted['file']], $headers)->assertOk();
        $this->postJson('/tako/downlbla', ['id' => $banned['file']], $headers)->assertForbidden()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson('/tako/downlbla', ['id' => $deleted['file']], $headers)->assertForbidden()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([$public['game']], Game::catalogVisible()->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_legacy_catalog_archive_gaps_history_and_cdc_follow_visibility(): void
    {
        [$owner, $other, $public, $restricted, $banned, $deleted] = $this->fixture();
        foreach ([$public, $restricted, $banned, $deleted] as $entry) {
            DB::table('games')->where('id', $entry['game'])->update(['desc_md' => '', 'desc_html' => '']);
            DB::table('games_files')->where('id', $entry['file'])->update(['forbidden' => 1]);
            DB::table('games_coupdecoeur')->insert(['game_id' => $entry['game'], 'user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $paths = ['/langeliste', '/cdc', '/missing/notags', '/missing/gamescreens',
            '/missing/gamefiles', '/missing/gamedesc'];
        foreach ($paths as $path) {
            $this->get($path)->assertOk()->assertSee('Synthetic Public Game')
                ->assertDontSee('Synthetic Restricted Game')->assertDontSee('Visibility Banned Fixture')
                ->assertDontSee('Visibility Deleted Fixture');
        }
        foreach (['notags','gamescreens','gamefiles','gamedesc'] as $kind) {
            $response = $this->get('/missing/'.$kind)->assertOk()
                ->assertSee('rm-gap-navigation', false)->assertSee('aria-current="page"', false)
                ->assertSee(trans_choice('contribute.results', 1, ['count'=>1]));
            $this->assertSame(1, $response->viewData('games')->total());
        }
        $this->get('/history/game/'.$public['game'])->assertOk();
        $this->actingAs($owner);
        $this->get('/reports/add/game/'.$restricted['game'])->assertNotFound();
        $this->get('/history/game/'.$restricted['game'])->assertNotFound();
        $this->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        foreach ($paths as $path) {
            $this->get($path)->assertOk()->assertSee('Synthetic Restricted Game')
                ->assertDontSee('Visibility Banned Fixture')->assertDontSee('Visibility Deleted Fixture');
        }
        $this->get('/reports/add/game/'.$restricted['game'])->assertOk();
        $this->get('/history/game/'.$restricted['game'])->assertOk();
        $this->get('/history/game/'.$banned['game'])->assertNotFound();
        $this->get('/history/game/'.$deleted['game'])->assertNotFound();
        foreach (['developer.name/asc', 'game.release_date/desc', 'release_date/asc', 'invalid/invalid'] as $order) {
            $this->get('/missing/gamefiles/'.$order)->assertOk()
                ->assertSee('Synthetic Public Game')->assertSee('Synthetic Restricted Game');
        }
        $this->actingAs($other)->get('/cdc')->assertOk()->assertDontSee('Synthetic Restricted Game');
    }

    public function test_history_pages_are_ordered_safe_and_handle_legacy_entries(): void
    {
        [$owner, $other, $public, $restricted] = $this->fixture();
        $path = '/history/game/'.$public['game'];
        $this->get($path)->assertOk()->assertSee(__('history_ui.empty'));
        $base = ['subject_type'=>Game::class,'subject_id'=>$public['game'],'description'=>'created',
            'created_at'=>now(),'updated_at'=>now()];
        $first = DB::table('activity_log')->insertGetId($base);
        for ($i=0; $i<24; $i++) {
            DB::table('activity_log')->insert($base);
        }
        $latest = DB::table('activity_log')->insertGetId(array_replace($base, [
            'description'=>'updated','causer_type'=>\App\Models\User::class,'causer_id'=>$owner->id,
            'properties'=>json_encode(['old'=>['title'=>'OLD_PRIVATE_FIXTURE_VALUE','subtitle'=>'unchanged'],
                'attributes'=>['title'=>'NEW_PRIVATE_FIXTURE_VALUE','subtitle'=>'unchanged','website_url'=>'PRIVATE_URL_FIXTURE']]),
        ]));
        $legacy = DB::table('activity_log')->insertGetId(array_replace($base, [
            'description'=>'updated','causer_type'=>'Legacy\\MissingActor','causer_id'=>123,
            'properties'=>json_encode(['old'=>null,'attributes'=>['title'=>'LEGACY_PRIVATE_FIXTURE']]),
        ]));
        DB::table('activity_log')->insert(array_replace($base, ['subject_id'=>$restricted['game'],'description'=>'UNRELATED_PRIVATE_FIXTURE']));
        $response = $this->get($path)->assertOk()
            ->assertSee('data-history-entry="'.$legacy.'"', false)
            ->assertSee('data-history-entry="'.$latest.'"', false)
            ->assertDontSee('data-history-entry="'.$first.'"', false)
            ->assertSee(__('history_ui.fields.title'))->assertSee(__('history_ui.fields.website_url'))
            ->assertSee(__('history_ui.fields_unavailable'))->assertSee(__('app.user_not_found'))
            ->assertSee($owner->name)->assertDontSee('OLD_PRIVATE_FIXTURE_VALUE')
            ->assertDontSee('NEW_PRIVATE_FIXTURE_VALUE')->assertDontSee('PRIVATE_URL_FIXTURE')
            ->assertDontSee('LEGACY_PRIVATE_FIXTURE')->assertDontSee('UNRELATED_PRIVATE_FIXTURE');
        $this->assertSame(27, $response->viewData('activity')->total());
        $this->assertSame([$legacy,$latest], $response->viewData('activity')->pluck('id')->take(2)->map(fn ($id)=>(int)$id)->all());
        $this->actingAs($other)->get($path.'?page=2')->assertOk()->assertSee('data-history-entry="'.$first.'"', false)
            ->assertDontSee('data-history-entry="'.$latest.'"', false);
        $this->get('/history/game/'.$restricted['game'])->assertNotFound();
    }

    public function test_public_aggregates_and_tag_facets_recheck_visibility_after_cache_warmup(): void
    {
        [$owner, $other, $public, $restricted, $banned, $deleted] = $this->fixture();
        $tags = [];
        foreach (['Public', 'Restricted', 'Banned', 'Deleted'] as $index => $label) {
            $entry = [$public, $restricted, $banned, $deleted][$index];
            $tags[$label] = DB::table('tags')->insertGetId(['title' => 'Visibility '.$label.' Tag']);
            DB::table('tag_relations')->insert(['tag_id' => $tags[$label], 'content_type' => 'game', 'content_id' => $entry['game']]);
            DB::table('games_files')->where('id', $entry['file'])->update(['downloadcount' => 3 + $index, 'release_year' => 2000 + $index]);
        }
        // A separate forbidden version of a visible game must not count.
        $file = DB::table('games_files')->where('id', $public['file'])->first();
        $copy = (array) $file;
        unset($copy['id']);
        $copy['forbidden'] = 1;
        $copy['filename'] = 'games/fixture-forbidden.zip';
        DB::table('games_files')->insert($copy);
        Storage::disk('local')->put($copy['filename'], 'fixture');
        Storage::disk('local')->put('games/unregistered.zip', 'unregistered');

        \Cache::put('home.stats', ['stats_gamecount' => 999, 'stats_filecount' => 999], 600);
        $this->get('/')->assertOk()->assertViewHas('stats_gamecount', 1)
            ->assertViewHas('stats_filecount', 1)->assertViewHas('stats_downloadcount', 3)
            ->assertViewHas('stats_totalsize', 12);
        $this->get('/stats')->assertOk()
            ->assertSee('data-stat-data open',false)->assertSee('id="releasePerYear"',false)->assertSee(__('stats_ui.show_data'))
            ->assertViewHas('releasesYear', fn ($value) => $value[1] == [[2000, 1]])
            ->assertViewHas('files', fn ($files) => $files['games'] === ['size' => 7, 'count' => 1]);
        foreach (['/tags', '/games'] as $path) {
            $this->get($path)->assertOk()->assertSee('Visibility Public Tag')->assertDontSee('Visibility Restricted Tag')
                ->assertDontSee('Visibility Banned Tag')->assertDontSee('Visibility Deleted Tag');
        }

        $this->actingAs($owner)->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get('/tags')->assertOk()->assertSee('Visibility Restricted Tag');
        $this->get('/games')->assertOk()->assertSee('Visibility Restricted Tag');
        $this->get('/')->assertOk()->assertViewHas('stats_gamecount', 1)->assertViewHas('stats_filecount', 1);
        $this->get('/stats')->assertOk()->assertViewHas('releasesYear', fn ($value) => $value[1] == [[2000, 1]]);
        $this->actingAs($other)->get('/tags')->assertOk()->assertDontSee('Visibility Restricted Tag');

        DB::table('games')->where('id', $public['game'])->update(['is_banned' => 1]);
        $this->get('/')->assertOk()->assertViewHas('stats_gamecount', 0)->assertViewHas('stats_filecount', 0);
        $this->get('/stats')->assertOk()->assertSee(__('stats_ui.no_data'))->assertDontSee('id="releasePerYear"',false)
            ->assertViewHas('releasesYear', fn ($value) => $value[1] === [])
            ->assertViewHas('files', fn ($files) => $files['games'] === ['size' => 0, 'count' => 0]);
        $this->get('/tags')->assertOk()->assertDontSee('Visibility Public Tag');
    }

    public function test_home_news_is_revalidated_and_only_public_comments_count(): void
    {
        [$owner, $other, $public, $restricted] = $this->fixture();
        $news = DB::table('news')->insertGetId(['title' => 'Visibility published news', 'news_md' => 'Fixture',
            'news_html' => '<p>Fixture</p>', 'news_category' => 'General', 'user_id' => $owner->id, 'approved' => 1]);
        foreach ([['game', $public['game'], 0], ['game', $restricted['game'], 0], ['news', $news, 0],
            ['game', $public['game'], 1], ['event', 999, 0]] as [$type, $id, $deleted]) {
            DB::table('comments')->insert(['user_id' => $owner->id, 'content_id' => $id,
                'content_type' => $type, 'comment_md' => 'Fixture', 'comment_html' => '<p>Fixture</p>',
                'vote_up' => 0, 'vote_down' => 0, 'deleted' => $deleted, 'delete_reason' => '',
                'created_at' => now(), 'updated_at' => now()]);
        }
        $this->get('/')->assertOk()->assertSee('Visibility published news')->assertViewHas('stats_commentcount', 2);
        \Cache::put('home.news', \App\Models\News::whereKey($news)->get(), 600);
        DB::table('news')->where('id', $news)->update(['approved' => 0]);
        $this->get('/')->assertOk()->assertDontSee('Visibility published news')->assertViewHas('stats_commentcount', 1);
    }
}
