<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class PrivateContentPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function permission(string $role, string $permission): void
    {
        $roleId = DB::table('user_roles')->where('name', $role)->value('id');
        $id = DB::table('user_permissions')->where('name', $permission)->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name' => $permission]);
        DB::table('user_permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
    }

    private function token($user): array
    {
        $token = 'private-fixture-'.$user->id;
        DB::table('users')->where('id', $user->id)->update(['api_token' => hash('sha256', $token)]);
        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_banned_session_cannot_access_or_mutate_and_can_logout(): void
    {
        $user = ArchiveFixtures::account('blocked-session', 'member', true);
        $game = ArchiveFixtures::game($user);
        $this->actingAs($user)->get('/')->assertForbidden()->assertSee(__('app.account_suspended'));
        $this->postJson('/savegames/'.$game['file'].'/1', ['data' => 'fixture'])->assertForbidden();
        $this->postJson('/reports/add/game/'.$game['game'], ['msg' => 'Fixture report'])->assertForbidden();
        $this->assertDatabaseMissing('games_savegames', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('user_reports', ['user_id' => $user->id]);
        $this->post('/logout')->assertRedirect();
        $this->assertGuest();
    }

    public function test_reports_require_auth_and_game_moderation_permission(): void
    {
        $reporter = ArchiveFixtures::account('report-owner');
        $other = ArchiveFixtures::account('report-other');
        $mod = ArchiveFixtures::account('report-mod', 'moderator');
        $this->permission('moderator', 'admin-games');
        $game = ArchiveFixtures::game($reporter);
        $id = ArchiveFixtures::report($reporter, $game['game']);
        $this->getJson('/reports')->assertUnauthorized();
        $this->getJson('/reports/close/'.$id)->assertUnauthorized();
        $this->actingAs($other)->getJson('/reports/close/'.$id)->assertForbidden();
        $this->actingAs($reporter)->getJson('/reports/close/'.$id)->assertForbidden();
        $this->assertDatabaseHas('user_reports', ['id' => $id, 'closed' => 0]);
        $this->actingAs($mod)->get('/reports/close/'.$id)->assertRedirect();
        $this->assertDatabaseHas('user_reports', ['id' => $id, 'closed' => 1, 'closed_user_id' => $mod->id]);
        $this->get('/reports/open/'.$id)->assertRedirect();
        $this->assertDatabaseHas('user_reports', ['id' => $id, 'closed' => 0]);
        $this->actingAs($reporter)->postJson('/reports/add/game/999999999', ['msg' => 'Invalid target'])->assertNotFound();
        $this->post('/reports/add/game/'.$game['game'], ['msg' => 'Valid report'])->assertRedirect();
        $this->assertDatabaseHas('user_reports', ['user_id' => $reporter->id, 'reason' => 'Valid report']);
    }

    public function test_report_api_only_returns_own_reports_and_validates_target(): void
    {
        $owner = ArchiveFixtures::account('report-api-owner');
        $other = ArchiveFixtures::account('report-api-other');
        $game = ArchiveFixtures::game($owner);
        ArchiveFixtures::report($owner, $game['game']);
        $headers = $this->token($other);
        $this->getJson('/api/v3/reports', $headers)->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v3/reports', ['type' => 'game', 'id' => 999999999, 'reason' => 'missing'], $headers)->assertNotFound();
        $this->postJson('/api/v3/reports', ['type' => 'game', 'id' => $game['game'], 'reason' => ['invalid']], $headers)->assertUnprocessable();
        $this->postJson('/api/v3/reports', ['type' => 'game', 'id' => $game['game'], 'reason' => 'Valid fixture'], $headers)->assertCreated();
        $this->getJson('/api/v3/reports', $headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', $other->id);
    }

    public function test_savegame_manager_is_owner_only_and_handles_unparseable_data(): void
    {
        $owner = ArchiveFixtures::account('save-owner');
        $other = ArchiveFixtures::account('save-other');
        $game = ArchiveFixtures::game($owner);
        $save = ArchiveFixtures::savegame($owner, $game['file']);
        $this->actingAs($other)->getJson('/savegames/manager/save/'.$save.'/download')->assertNotFound();
        $this->getJson('/savegames/manager/save/'.$save.'/delete')->assertNotFound();
        $this->assertDatabaseHas('games_savegames', ['id' => $save, 'user_id' => $owner->id]);
        $this->actingAs($owner)->get('/savegames/manager')->assertOk();
        $this->get('/savegames/manager/game/'.$game['file'])->assertOk();
        $this->get('/savegames/manager/save/'.$save.'/download')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('synthetic-save-data');
        $this->get('/savegames/manager/save/'.$save.'/delete')->assertRedirect();
        $this->assertDatabaseMissing('games_savegames', ['id' => $save]);
    }

    public function test_web_and_v3_savegame_slots_are_scoped_and_invalid_batches_are_atomic(): void
    {
        $owner = ArchiveFixtures::account('save-api-owner');
        $other = ArchiveFixtures::account('save-api-other');
        $game = ArchiveFixtures::game($owner);
        $save = ArchiveFixtures::savegame($owner, $game['file']);
        $url = '/savegames/'.$game['file'];
        $this->actingAs($other)->getJson($url)->assertOk()->assertExactJson([]);
        $this->postJson($url, [1 => 'valid', 101 => 'invalid'])->assertUnprocessable();
        $this->assertDatabaseMissing('games_savegames', ['user_id' => $other->id]);
        $this->postJson($url, [1 => 'web-save'])->assertOk();
        $this->assertDatabaseHas('games_savegames', ['id' => $save, 'save_data' => 'synthetic-save-data']);
        $headers = $this->token($other);
        $api = '/api/v3/gamefiles/'.$game['file'].'/savegames';
        $this->getJson($api, $headers)->assertOk()->assertJsonPath('data.1', 'web-save');
        $this->putJson($api, ['slots' => [1 => 'valid', 2 => ['bad']]], $headers)->assertUnprocessable();
        $this->putJson($api.'/100', ['save_data' => 'bad slot'], $headers)->assertUnprocessable();
        $this->putJson($api.'/2', ['save_data' => str_repeat('x', 65536)], $headers)->assertUnprocessable();
        $this->putJson($api.'/1', ['save_data' => 'api-save'], $headers)->assertOk();
        $this->assertDatabaseHas('games_savegames', ['user_id' => $other->id, 'gamefile_id' => $game['file'], 'slot_id' => 1, 'save_data' => 'api-save']);
        $this->assertDatabaseHas('games_savegames', ['id' => $save, 'save_data' => 'synthetic-save-data']);
        $this->getJson('/savegames/999999999')->assertNotFound();
    }
}
