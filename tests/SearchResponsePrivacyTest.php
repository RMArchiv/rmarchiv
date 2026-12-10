<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class SearchResponsePrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function assertPrivate($response, int $status): void
    {
        $response->assertStatus($status)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeaderMissing('ETag')->assertHeaderMissing('Last-Modified');
    }

    public function test_search_pages_exclude_tracking_and_public_metadata_even_in_production_mode(): void
    {
        $owner = ArchiveFixtures::account('search-privacy');
        $game = ArchiveFixtures::game($owner)['game'];
        DB::table('games')->where('id', $game)->update(['title' => 'FixturePrivateSearch']);
        $environment = app()->environment();
        try {
            // Simulate public rendering only, after the isolated database guard.
            app()->instance('env', 'production');
            config(['app.url' => 'https://rmarchiv.de', 'app.debug' => false]);
            $origin = 'https://rmarchiv.de';
            $this->actingAs($owner);
            $this->get($origin.'/games/'.$game)->assertOk()
                ->assertSee('rel="canonical"', false)->assertSee('stats.rmarchiv.de', false);
            $presence = (array) DB::table('user_online')->where('user_id', $owner->id)->first();
            $this->assertNotEmpty($presence);

            foreach (['/search', '/search/relevance/asc/FixturePrivateSearch',
                '/search?term=FixturePrivateSearch', '/board/search?term=FixturePrivateSearch'] as $path) {
                $response = $this->get($origin.$path);
                $this->assertPrivate($response, 200);
                $response->assertSee('name="robots" content="noindex, nofollow"', false)
                    ->assertDontSee('rel="canonical"', false)->assertDontSee('property="og:url"', false)
                    ->assertDontSee('stats.rmarchiv.de', false)->assertDontSee('matomo.js', false);
            }
            $this->assertSame($presence, (array) DB::table('user_online')->where('user_id', $owner->id)->first());

            foreach (['/ac_search/FixturePrivateSearch', '/ac_search_new/FixturePrivateSearch',
                '/ac_search_new?term=FixturePrivateSearch&category=games'] as $path) {
                $response = $this->getJson($origin.$path);
                $this->assertPrivate($response, 200);
                $response->assertJsonPath('0.id', $game);
            }
            $this->assertPrivate($this->post($origin.'/search', ['term' => 'FixturePrivateSearch']), 419);
            $this->withSession(['_token' => 'synthetic-search-csrf']);
            $this->assertPrivate($this->post($origin.'/search', ['term' => 'FixturePrivateSearch', '_token' => 'synthetic-search-csrf']), 302);
            $this->assertPrivate($this->head($origin.'/search?term=FixturePrivateSearch'), 200);
            foreach (['/search?term[]=x', '/ac_search_new?term[]=x', '/board/search?term[]=x'] as $path) {
                $this->assertPrivate($this->getJson($origin.$path), 422);
            }
            $this->assertPrivate($this->get($origin.'/ac_search'), 404);
            $this->assertPrivate($this->get($origin.'/board/search?category_id=4294967295'), 404);
            $this->assertSame($presence, (array) DB::table('user_online')->where('user_id', $owner->id)->first());
        } finally {
            app()->instance('env', $environment);
        }
    }
}
