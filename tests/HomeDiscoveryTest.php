<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\Support\ArchiveFixtures;

final class HomeDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_release_fixtures_do_not_allocate_the_reserved_unknown_type(): void
    {
        $owner = ArchiveFixtures::account('home-release-fixture-owner');
        // Explicit high ID advances MariaDB's next auto-increment value to 99.
        // The shared full-version fixture must not depend on that counter.
        DB::table('games_files_types')->insert(['id'=>98, 'title'=>'Synthetic other type','short'=>'other']);
        $first = ArchiveFixtures::game($owner);
        $second = ArchiveFixtures::game($owner);
        $types = DB::table('games_files')->whereIn('id', [$first['file'], $second['file']])
            ->orderBy('id')->pluck('release_type')->map(fn ($id) => (int)$id)->all();
        $this->assertSame([1,1], $types);
        $this->assertDatabaseMissing('games_files_types', ['id'=>99]);
        $this->assertDatabaseCount('games_files_types', 2);
    }

    public function test_home_discovery_keeps_public_links_visibility_and_widget_preferences(): void
    {
        $owner = ArchiveFixtures::account('home-discovery-owner');
        $other = ArchiveFixtures::account('home-discovery-other');
        $public = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true);
        $hidden = ArchiveFixtures::game($owner);
        foreach ([$public, $restricted, $hidden] as $entry) {
            DB::table('games')->where('id', $entry['game'])->update([
                'release_type' => DB::table('games_files')->where('id', $entry['file'])->value('release_type'),
            ]);
        }
        DB::table('games')->where('id', $hidden['game'])->update([
            'title' => 'Home Hidden Fixture', 'invisible_on_start_page' => 1,
        ]);
        DB::table('games_coupdecoeur')->insert([
            'game_id' => $public['game'], 'user_id' => $owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $image = UploadedFile::fake()->image('home-title.png', 320, 240);
        Storage::disk('local')->put('screenshots/home-title.png', file_get_contents($image->getRealPath()));
        DB::table('screenshots')->insert([
            'game_id' => $public['game'], 'user_id' => $owner->id, 'screenshot_id' => 1,
            'filename' => 'screenshots/home-title.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->get('/')->assertOk()
            ->assertSee('id="rm-home-title"', false)
            ->assertSee('href="#rm-global-term"', false)
            ->assertSee('id="rm-home-featured"', false)
            ->assertSee('id="rm-home-added"', false)
            ->assertSee('id="rm-home-releases"', false)
            ->assertDontSee('id="rm-home-random"', false)
            ->assertSee('data-home-random-action', false)
            ->assertSee('class="rm-home-game-card rm-landing-game-card"', false)
            ->assertSee('/games/'.$public['game'].'/screenshot/preview/1/240', false)
            ->assertSee('Synthetic Public Game')
            ->assertDontSee('Synthetic Restricted Game')
            ->assertDontSee('Home Hidden Fixture');

        Storage::disk('local')->delete('screenshots/home-title.png');
        $this->get('/')->assertOk()
            ->assertDontSee('/games/'.$public['game'].'/screenshot/preview/1/240', false)
            ->assertSee('rm-landing-placeholder', false);
        foreach (['disable_widget_cdc', 'disable_widget_gamesadded', 'disable_widget_gamesreleased', 'disable_widget_alltimetop'] as $setting) {
            $this->actingAs($owner)->post('/user_settings/change/'.$setting.'/1')->assertRedirect(route('user-settings'));
        }
        $this->get('/')->assertOk()
            ->assertDontSee('id="rm-home-featured"', false)
            ->assertDontSee('id="rm-home-added"', false)
            ->assertDontSee('id="rm-home-releases"', false)
            ->assertDontSee('id="rm-home-classics"', false)
            ->assertSee('id="rm-home-random"', false);
        $this->actingAs($other)->get('/')->assertOk()
            ->assertSee('id="rm-home-featured"', false)
            ->assertSee('id="rm-home-added"', false)
            ->assertSee('id="rm-home-releases"', false)
            ->assertDontSee('Synthetic Restricted Game');
        $this->get('/user_settings')->assertOk()
            ->assertSee('/user_settings/change/disable_widget_news/', false)
            ->assertDontSee('/user_settings/change/disable_widget_obyx/', false)
            ->assertDontSee('/user_settings/change/disable_widget_topmonth/', false);
        $this->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get('/')->assertOk()->assertSee('Synthetic Restricted Game')->assertDontSee('Home Hidden Fixture');
    }

    public function test_news_teasers_are_bounded_plain_text_and_preserve_full_article_links(): void
    {
        $owner = ArchiveFixtures::account('home-news-owner');
        $body = '**Visible introduction** ' . str_repeat('Long article paragraph. ', 40) . 'Unique end of full article';
        $id = DB::table('news')->insertGetId([
            'title' => 'Teaser fixture', 'news_md' => $body,
            'news_html' => '<script>alert(1)</script>', 'news_category' => 'General',
            'user_id' => $owner->id, 'approved' => 1, 'created_at' => now(),
        ]);
        DB::table('news')->insert([
            'title' => 'Private draft fixture', 'news_md' => 'Draft', 'news_html' => '',
            'news_category' => 'General', 'user_id' => $owner->id, 'approved' => 0, 'created_at' => now(),
        ]);
        $response = $this->get('/')->assertOk()
            ->assertSee('id="rm-home-news"', false)->assertSee('Teaser fixture')
            ->assertSee('Visible introduction')->assertSee(url('/news/'.$id))
            ->assertDontSee('Unique end of full article')->assertDontSee('Private draft fixture')
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->get('/news/'.$id)->assertOk()->assertSee('Unique end of full article');
        $this->actingAs($owner)->post('/user_settings/change/disable_widget_news/1')->assertRedirect(route('user-settings'));
        $this->get('/')->assertOk()->assertDontSee('id="rm-home-news"', false)->assertDontSee('Teaser fixture');
    }

    public function test_history_uses_real_anniversaries_and_an_explicit_fallback(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 12:00:00'));
        $owner = ArchiveFixtures::account('history-owner');
        $viewer = ArchiveFixtures::account('history-viewer');
        $make = function (string $title, string $date, array $extra = []) use ($owner): int {
            $entry = ArchiveFixtures::game($owner);
            DB::table('games')->where('id', $entry['game'])->update([
                'title'=>$title, 'release_date'=>$date,
                'release_type'=>DB::table('games_files')->where('id', $entry['file'])->value('release_type'),
                ...$extra,
            ]);
            return $entry['game'];
        };
        $fallback = $make('Dated archive find', '1999-03-05');
        $this->get('/')->assertOk()->assertViewHas('historical', fn ($h) => !$h['anniversary'] && $h['game']->id === $fallback)
            ->assertSee('id="rm-home-history"', false)->assertSee('datetime="1999-03-05"', false);
        $match = $make('Real anniversary', '2005-12-02');
        $make('Hidden anniversary', '1998-12-02', ['invisible_on_start_page'=>1]);
        $restricted = $make('Restricted anniversary', '1997-12-02', ['nsfw'=>1]);
        $make('Deleted anniversary', '1996-12-02', ['deleted_at'=>now()]);
        $make('Banned anniversary', '1995-12-02', ['is_banned'=>1]);
        $make('Unknown release', '1994-12-02', ['release_type'=>99]);
        $make('Current year release', '2026-12-02');
        $make('Future release', '2027-12-02');
        $this->get('/')->assertOk()
            ->assertViewHas('historical', fn ($h) => $h['anniversary'] && $h['years'] === 21 && $h['game']->id === $match)
            ->assertSee('datetime="2005-12-02"', false)
            ->assertDontSee('Hidden anniversary')->assertDontSee('Restricted anniversary')->assertDontSee('Deleted anniversary')->assertDontSee('Banned anniversary');
        $this->actingAs($viewer)->post('/user_settings/nsfw', ['show_nsfw'=>1])->assertRedirect();
        $this->get('/')->assertOk()
            ->assertViewHas('historical', fn ($h) => $h['game']->id === $restricted && $h['years'] === 29);
        $this->post('/user_settings/change/disable_widget_gamesreleased/1')->assertRedirect(route('user-settings'));
        $this->get('/')->assertOk()->assertViewHas('historical', null)
            ->assertDontSee('id="rm-home-history"', false);
        $this->travelBack();
    }

    public function test_random_route_rechecks_visibility_and_never_uses_hidden_or_stale_games(): void
    {
        $owner = ArchiveFixtures::account('random-owner');
        $public = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true);
        $hidden = ArchiveFixtures::game($owner);
        $banned = ArchiveFixtures::game($owner);
        $deleted = ArchiveFixtures::game($owner);
        DB::table('games')->where('id', $hidden['game'])->update(['invisible_on_start_page'=>1]);
        DB::table('games')->where('id', $banned['game'])->update(['is_banned'=>1]);
        DB::table('games')->where('id', $deleted['game'])->update(['deleted_at'=>now()]);
        $path = route('home.random');
        $this->get($path)->assertRedirect(route('games.show', $public['game']))
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        DB::table('games')->where('id', $public['game'])->update(['is_banned'=>1]);
        $this->get($path)->assertRedirect(url('/games'));
        $this->actingAs($owner)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->get($path)->assertRedirect(route('games.show',$restricted['game']));
        DB::table('games')->where('id', $restricted['game'])->update(['invisible_on_start_page'=>1]);
        $this->get($path)->assertRedirect(url('/games'));
    }

    public function test_hidden_gems_are_based_on_recorded_votes_and_respect_visibility_and_preferences(): void
    {
        $owner = ArchiveFixtures::account('gems-owner');
        $make = function (string $title, int $up, int $down, array $extra = []) use ($owner): int {
            $entry = ArchiveFixtures::game($owner);
            DB::table('games')->where('id',$entry['game'])->update([
                'title'=>$title, 'voteup'=>$up, 'votedown'=>$down,
                'avg'=>(string) (($up-$down)/max(1,$up+$down)), ...$extra,
            ]);
            return $entry['game'];
        };
        $top = $make('Top rated fixture',10,0);
        for($i=0;$i<3;$i++) $make('Top fixture '.$i,10,0);
        $positive = $make('Eligible gem fixture',3,2);
        $make('No votes fixture',0,0);
        $make('Too many votes fixture',5,1);
        $make('Negative balance fixture',1,2);
        $make('Hidden gem fixture',2,0,['invisible_on_start_page'=>1]);
        $make('Banned gem fixture',2,0,['is_banned'=>1]);
        $make('Deleted gem fixture',2,0,['deleted_at'=>now()]);
        $restricted = $make('Restricted gem fixture',2,0,['nsfw'=>1]);
        DB::table('games_coupdecoeur')->insert(['game_id'=>$top,'user_id'=>$owner->id,'created_at'=>now(),'updated_at'=>now()]);
        $this->get('/')->assertOk()->assertViewHas('hiddenGems',fn($gems)=>$gems->pluck('id')->all()===[$positive])
            ->assertSee('id="rm-home-hidden-gems"',false)->assertSee('+3 / −2');
        $this->actingAs($owner)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->get('/')->assertOk()->assertViewHas('hiddenGems',fn($gems)=>$gems->pluck('id')->all()===[$positive,$restricted]);
        $this->post('/user_settings/change/disable_widget_alltimetop/1')->assertRedirect(route('user-settings'));
        $this->get('/')->assertOk()->assertViewHas('hiddenGems',fn($gems)=>$gems->isEmpty())
            ->assertDontSee('id="rm-home-hidden-gems"',false)->assertSee('data-home-random-action',false);
    }

    public function test_empty_catalog_omits_empty_discovery_sections(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('id="rm-home-title"', false)
            ->assertDontSee('id="rm-home-added"', false)
            ->assertDontSee('id="rm-home-releases"', false)
            ->assertDontSee('id="rm-home-featured"', false)
            ->assertDontSee('id="rm-home-random"', false)
            ->assertDontSee('id="rm-home-classics"', false)
            ->assertDontSee('id="rm-home-month"', false)
            ->assertDontSee('id="rm-home-history"', false)
            ->assertDontSee('data-home-random-action',false)
            ->assertDontSee('id="rm-home-hidden-gems"',false);
        $this->get(route('home.random'))->assertRedirect(url('/games'));
        foreach (['en', 'es'] as $locale) {
            $this->assertSame(array_keys(require lang_path('de/home.php')), array_keys(require lang_path($locale.'/home.php')));
        }
    }
}
