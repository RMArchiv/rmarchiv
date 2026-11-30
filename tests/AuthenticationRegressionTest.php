<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class AuthenticationRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_token_rejects_non_scalar_and_invalid_credentials(): void
    {
        $this->getJson('/api/v3/users/me?api_token[]=invalid')->assertUnauthorized();
        $this->getJson('/api/v3/users/me')->assertUnauthorized();
        $this->getJson('/api/v3/users/me', ['Authorization' => 'Bearer invalid'])->assertUnauthorized();
    }

    public function test_existing_hashed_api_token_authenticates_the_correct_account(): void
    {
        $user = ArchiveFixtures::account('fixture-api-owner');
        $token = str_repeat('a', 64);
        DB::table('users')->where('id', $user->id)->update(['api_token' => hash('sha256', $token)]);

        $this->getJson('/api/v3/users/me', ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonPath('data.id', $user->id);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'api_token' => hash('sha256', $token)]);
        $this->assertNotNull(DB::table('users')->where('id', $user->id)->value('api_token_last_used_at'));
    }

    public function test_missing_route_returns_json_404(): void
    {
        $this->getJson('/fixture-unknown-route')->assertNotFound();
    }

    public function test_missing_route_returns_html_404(): void
    {
        $this->get('/fixture-unknown-route')->assertNotFound();
    }
}
