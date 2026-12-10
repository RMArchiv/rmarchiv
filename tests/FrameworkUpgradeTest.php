<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class FrameworkUpgradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_session_serialization_and_maintenance_middleware_are_explicit(): void
    {
        $this->assertSame('php',config('session.serialization'));
        $middleware = app(\Illuminate\Contracts\Http\Kernel::class)->getGlobalMiddleware();
        $this->assertContains(\Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance::class,$middleware);
        $this->assertNotContains(\Illuminate\Foundation\Http\Middleware\CheckForMaintenanceMode::class,$middleware);
    }

    public function test_existing_password_hash_still_authenticates_web_user(): void
    {
        $user = ArchiveFixtures::account('framework-login');
        $originalHash = $user->password;
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'fixture-password-not-for-deployment',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame($originalHash, DB::table('users')->where('id', $user->id)->value('password'));
    }

    public function test_markdown_and_breadcrumbs_remain_available(): void
    {
        $this->assertStringContainsString('<strong>Fixture</strong>', (string) \Markdown::convert('**Fixture**'));
        $breadcrumbs = \Breadcrumbs::generate('games');
        $this->assertGreaterThanOrEqual(2, $breadcrumbs->count());
    }

    public function test_game_catalog_sorting_remains_available(): void
    {
        $owner = ArchiveFixtures::account('framework-sort');
        ArchiveFixtures::game($owner);
        $this->get('/games/index/title/asc')->assertOk()->assertSee('Synthetic Public Game');
    }
}
