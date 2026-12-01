<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Controllers\RobotsController;
use App\Support\SiteEnvironment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

final class SiteEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_development_pages_and_robots_are_not_indexed_or_tracked(): void
    {
        config(['app.url' => 'https://dev.rmarchiv.de']);

        $response = $this->get('https://dev.rmarchiv.de/login');
        $response->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('<link rel="canonical" href="https://dev.rmarchiv.de/login">', false)
            ->assertDontSee('stats.rmarchiv.de', false)
            ->assertDontSee('matomo.js', false);

        $this->assertSame(1, preg_match_all('/<title(?:\s|>)/i', $response->getContent()));
        $this->assertMatchesRegularExpression('/<html[^>]+lang="(?:de|en|es)"/', $response->getContent());

        $this->get('https://dev.rmarchiv.de/robots.txt')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee("User-agent: *\nDisallow: /\n", false)
            ->assertDontSee('Sitemap:', false);
    }

    public function test_missing_and_forbidden_pages_are_safe_and_not_indexable(): void
    {
        config(['app.url' => 'https://dev.rmarchiv.de']);
        $this->get('https://dev.rmarchiv.de/games/2147483647')
            ->assertNotFound()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertDontSee('TODO: 404_error', false)
            ->assertDontSee('Stack trace', false)
            ->assertSee('404', false);

        Route::middleware('web')->get('/_test-forbidden', function () {
            abort(403, 'internal-fixture-message');
        });
        $this->get('https://dev.rmarchiv.de/_test-forbidden')
            ->assertForbidden()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertDontSee('internal-fixture-message', false)
            ->assertSee('403', false);
    }

    public function test_public_indexing_requires_production_configuration_and_host(): void
    {
        $environment = app()->environment();
        try {
            app()->instance('env', 'production');
            config(['app.url' => 'https://rmarchiv.de', 'app.debug' => false]);
            $public = Request::create('https://rmarchiv.de/games/42');
            $dev = Request::create('https://dev.rmarchiv.de/games/42');

            $this->assertTrue(SiteEnvironment::isPublic($public));
            $this->assertFalse(SiteEnvironment::isPublic($dev));
            $this->assertStringContainsString('Sitemap: https://rmarchiv.de/sitemap',
                (new RobotsController())($public)->getContent());

            config(['app.debug' => true]);
            $this->assertFalse(SiteEnvironment::isPublic($public));

            config(['app.debug' => false, 'app.url' => 'https://dev.rmarchiv.de']);
            $this->assertFalse(SiteEnvironment::isPublic($public));
            $this->assertFalse(SiteEnvironment::isPublic($dev));
            $untrusted = Request::create('https://other.invalid/games/42?token=fixture-only');
            $this->assertSame('https://dev.rmarchiv.de/games/42', SiteEnvironment::canonical($untrusted));

            config(['app.url' => 'invalid-url']);
            $this->assertNull(SiteEnvironment::canonical($public));
            $this->assertFalse(SiteEnvironment::isPublic($public));
        } finally {
            app()->instance('env', $environment);
        }
    }
}
