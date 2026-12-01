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

        $this->head('/api/v3/users/me', ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('api_token_last_used_at'));
        $this->getJson('/api/v3/users/me', ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonPath('data.id', $user->id);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'api_token' => hash('sha256', $token)]);
        $this->assertNotNull(DB::table('users')->where('id', $user->id)->value('api_token_last_used_at'));
    }

    public function test_private_download_log_is_only_for_token_owner(): void
    {
        $owner = ArchiveFixtures::account('download-log-owner');
        $other = ArchiveFixtures::account('download-log-other');
        $banned = ArchiveFixtures::account('download-log-banned', 'member', true);
        $game = ArchiveFixtures::game($owner);
        $second = ArchiveFixtures::game($other);
        DB::table('user_download_log')->insert([
            ['user_id' => $owner->id, 'gamefile_id' => $game['file'], 'created_at' => now()],
            ['user_id' => $other->id, 'gamefile_id' => $second['file'], 'created_at' => now()],
        ]);
        $path = '/api/v3/users/me/downloads';
        $this->getJson($path)->assertUnauthorized();
        foreach ([$owner, $other, $banned] as $user) {
            $token = str_repeat((string) $user->id, 64);
            DB::table('users')->where('id', $user->id)->update(['api_token' => hash('sha256', $token)]);
        }
        $this->getJson($path.'?user_id='.$other->id, ['Authorization' => 'Bearer '.str_repeat((string) $owner->id, 64)])
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', $owner->id)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($path, ['Authorization' => 'Bearer '.str_repeat((string) $banned->id, 64)])->assertForbidden();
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
