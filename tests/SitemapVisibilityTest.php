<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class SitemapVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_development_sitemaps_are_unavailable(): void
    {
        config(['app.url' => 'https://dev.rmarchiv.de']);
        foreach (['', '/users', '/games', '/developer', '/board', '/news'] as $suffix) {
            $this->get('https://dev.rmarchiv.de/sitemap'.$suffix)->assertNotFound()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_public_game_sitemap_excludes_restricted_entries(): void
    {
        $this->app->instance('env', 'production');
        config(['app.url' => 'https://rmarchiv.de', 'app.debug' => false]);
        $owner = ArchiveFixtures::account('sitemap-game-fixture');
        $visible = ArchiveFixtures::game($owner)['game'];
        $excluded = [];
        foreach ([
            ['nsfw' => 1], ['is_banned' => 1], ['client_visible' => 0],
            ['invisible_on_start_page' => 1], ['deleted_at' => now()],
        ] as $attributes) {
            $id = ArchiveFixtures::game($owner)['game'];
            DB::table('games')->where('id', $id)->update($attributes);
            $excluded[] = $id;
        }
        $response = $this->get('https://www.rmarchiv.de/sitemap/games')->assertOk()
            ->assertSee('https://rmarchiv.de/games/'.$visible.'</loc>', false)
            ->assertDontSee('https://www.rmarchiv.de/games/', false);
        foreach ($excluded as $id) {
            $response->assertDontSee('https://rmarchiv.de/games/'.$id.'</loc>', false);
        }
    }

    public function test_public_news_sitemap_excludes_unapproved_and_deleted_news(): void
    {
        $this->app->instance('env', 'production');
        config(['app.url' => 'https://rmarchiv.de', 'app.debug' => false]);
        $owner = ArchiveFixtures::account('sitemap-news-fixture');
        $base = ['title' => 'Fixture', 'news_md' => 'Body', 'news_html' => '<p>Body</p>',
            'news_category' => 'General', 'user_id' => $owner->id, 'created_at' => now(), 'approved' => 1];
        $published = DB::table('news')->insertGetId($base);
        $draft = DB::table('news')->insertGetId([...$base, 'approved' => 0]);
        $deleted = DB::table('news')->insertGetId([...$base, 'deleted_at' => now()]);
        $this->get('https://rmarchiv.de/sitemap/news')->assertOk()
            ->assertSee('https://rmarchiv.de/news/'.$published.'</loc>', false)
            ->assertDontSee('https://rmarchiv.de/news/'.$draft.'</loc>', false)
            ->assertDontSee('https://rmarchiv.de/news/'.$deleted.'</loc>', false);
    }

    public function test_public_sitemap_index_uses_configured_https_origin(): void
    {
        $this->app->instance('env', 'production');
        config(['app.url' => 'https://rmarchiv.de', 'app.debug' => false]);
        $response = $this->get('https://www.rmarchiv.de/sitemap')->assertOk();
        foreach (['users', 'games', 'developer', 'board', 'news'] as $name) {
            $response->assertSee('https://rmarchiv.de/sitemap/'.$name.'</loc>', false);
        }
    }

    public function test_public_developer_sitemap_excludes_deleted_developers(): void
    {
        $this->app->instance('env', 'production');
        config(['app.url' => 'https://rmarchiv.de', 'app.debug' => false]);
        $owner = ArchiveFixtures::account('sitemap-developer-fixture');
        $base = ['name' => 'Fixture developer', 'short' => '', 'website_url' => '', 'user_id' => $owner->id, 'created_at' => now()];
        $visible = DB::table('developer')->insertGetId($base);
        $deleted = DB::table('developer')->insertGetId([...$base, 'deleted_at' => now()]);
        $qa = DB::table('developer')->insertGetId([...$base, 'internal_qa' => 1]);
        $this->get('https://rmarchiv.de/sitemap/developer')->assertOk()
            ->assertSee('https://rmarchiv.de/developer/'.$visible.'</loc>', false)
            ->assertDontSee('https://rmarchiv.de/developer/'.$deleted.'</loc>', false)
            ->assertDontSee('https://rmarchiv.de/developer/'.$qa.'</loc>', false);
    }

    public function test_public_user_sitemap_excludes_banned_accounts(): void
    {
        $this->app->instance('env', 'production');
        config(['app.url' => 'https://rmarchiv.de', 'app.debug' => false]);
        $visible = ArchiveFixtures::account('sitemap-visible-user');
        $banned = ArchiveFixtures::account('sitemap-banned-user', 'member', true);
        $this->get('https://rmarchiv.de/sitemap/users')->assertOk()
            ->assertSee('https://rmarchiv.de/users/'.$visible->id.'</loc>', false)
            ->assertDontSee('https://rmarchiv.de/users/'.$banned->id.'</loc>', false);
    }

    public function test_public_board_sitemap_excludes_empty_and_orphan_threads(): void
    {
        $this->app->instance('env', 'production');
        config(['app.url' => 'https://rmarchiv.de', 'app.debug' => false]);
        $owner = ArchiveFixtures::account('sitemap-board-fixture');
        $cat = DB::table('board_cats')->insertGetId(['order' => 1, 'title' => 'Fixture', 'desc' => 'Fixture', 'last_user_id' => $owner->id, 'last_created_at' => now(), 'created_at' => now()]);
        $base = ['cat_id' => $cat, 'user_id' => $owner->id, 'title' => 'Fixture thread', 'closed' => 0, 'pinned' => 0, 'last_user_id' => $owner->id, 'last_created_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        $visible = DB::table('board_threads')->insertGetId($base);
        $empty = DB::table('board_threads')->insertGetId($base);
        $orphan = DB::table('board_threads')->insertGetId([...$base, 'cat_id' => 999999]);
        foreach ([$visible, $orphan] as $thread) {
            DB::table('board_posts')->insert(['cat_id' => $cat, 'thread_id' => $thread, 'user_id' => $owner->id, 'content_md' => 'Fixture', 'content_html' => '<p>Fixture</p>', 'created_at' => now()]);
        }
        $this->get('https://rmarchiv.de/sitemap/board')->assertOk()
            ->assertSee('https://rmarchiv.de/board/thread/'.$visible.'?page=1</loc>', false)
            ->assertDontSee('https://rmarchiv.de/board/thread/'.$empty.'?', false)
            ->assertDontSee('https://rmarchiv.de/board/thread/'.$orphan.'?', false);
    }
}
