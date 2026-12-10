<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ArchiveFixtures;

final class SearchRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_results_share_a_limit_across_routes_and_recover_after_expiry(): void
    {
        $this->freezeTime();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        for ($i = 0; $i < 119; $i++) {
            $this->post('/search', ['term' => ''])->assertRedirect();
        }
        $this->get('/search')->assertOk()->assertHeader('X-RateLimit-Limit', '120')
            ->assertHeader('X-RateLimit-Remaining', '0');
        foreach (['/search', '/search/relevance/asc/Fixture'] as $url) {
            $this->get($url)->assertStatus(429)->assertHeader('Retry-After')
                ->assertHeader('X-RateLimit-Remaining', '0')->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        $this->post('/search', ['term' => 'Fixture'])->assertStatus(429);
        // The autocomplete budget is independent.
        $this->getJson('/ac_search_new?term=a&category=all')->assertExactJson([])
            ->assertHeader('X-RateLimit-Remaining', '239');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11']);
        $this->get('/search')->assertOk()->assertHeader('X-RateLimit-Remaining', '119');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->travel(61)->seconds();
        $this->get('/search')->assertOk()->assertHeader('X-RateLimit-Remaining', '119');
        $this->travelBack();
    }

    public function test_suggestions_share_a_limit_across_legacy_and_modern_routes(): void
    {
        $this->freezeTime();
        $owner = ArchiveFixtures::account('search-rate-owner');
        $other = ArchiveFixtures::account('search-rate-other');
        $this->actingAs($owner);
        for ($i = 0; $i < 239; $i++) {
            $url = $i % 2 === 0 ? '/ac_search/a' : '/ac_search_new?term=a&category=all';
            $this->getJson($url)->assertOk()->assertExactJson([]);
        }
        $this->getJson('/ac_search_new/a')->assertOk()->assertExactJson([])
            ->assertHeader('X-RateLimit-Limit', '240')->assertHeader('X-RateLimit-Remaining', '0');
        foreach (['/ac_search/a', '/ac_search_new/a', '/ac_search_new?term=a&category=games'] as $url) {
            $this->getJson($url)->assertStatus(429)->assertHeader('Retry-After')
                ->assertHeader('X-RateLimit-Remaining', '0')->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        $this->get('/search')->assertOk()->assertHeader('X-RateLimit-Remaining', '119');
        $this->actingAs($other)->getJson('/ac_search_new/a')->assertOk()
            ->assertHeader('X-RateLimit-Remaining', '239');
        $this->actingAs($owner);
        $this->travel(61)->seconds();
        $this->getJson('/ac_search/a')->assertOk()->assertHeader('X-RateLimit-Remaining', '239');
        $this->travelBack();
    }
}
