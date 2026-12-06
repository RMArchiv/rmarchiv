<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class DeveloperQaPublicSurfaceTest extends TestCase
{
    use RefreshDatabase;

    private function grant($user, string $permission): void
    {
        $permissionId = DB::table('user_permissions')->where('name', $permission)->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name' => $permission]);
        $roleId = DB::table('user_role_user')->where('user_id', $user->id)->value('role_id');
        DB::table('user_permission_role')->insertOrIgnore([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
        ]);
    }

    private function fixture(): array
    {
        $creator = ArchiveFixtures::account('developer-qa-surface-creator');
        $game = ArchiveFixtures::game($creator);
        $public = DB::table('developer')->insertGetId([
            'name' => 'Public Surface Studio', 'short' => '', 'website_url' => '', 'user_id' => $creator->id,
        ]);
        $qa = DB::table('developer')->insertGetId([
            'name' => 'Private Surface Studio', 'short' => '', 'website_url' => '',
            'user_id' => $creator->id, 'internal_qa' => 1,
        ]);
        foreach ([$public, $qa] as $developer) {
            DB::table('games_developer')->insert([
                'game_id' => $game['game'], 'developer_id' => $developer, 'user_id' => $creator->id,
            ]);
        }
        DB::table('developer_aliases')->insert([
            'developer_id' => $qa, 'name' => 'Private Surface Alias',
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$game['game'], $public, $qa];
    }

    public function test_public_game_details_and_all_game_list_and_detail_apis_filter_internal_developer_names(): void
    {
        [$game, $public, $qa] = $this->fixture();
        $member = ArchiveFixtures::account('developer-qa-surface-member');
        $admin = ArchiveFixtures::account('developer-qa-surface-admin', 'admin');
        $owner = ArchiveFixtures::account('developer-qa-surface-owner', 'owner');

        $cases = [
            [null, false],
            [$member, false],
            [$admin, true],
            [$owner, true],
        ];

        foreach ($cases as [$actor, $canSeeQa]) {
            if ($actor) {
                $this->actingAs($actor);
            } else {
                auth()->logout();
            }

            $detail = $this->get('/games/'.$game)->assertOk();
            $editName = $canSeeQa ? 'Private Surface Studio' : 'Public Surface Studio';
            $detail->assertSee($editName);
            if ($canSeeQa) $detail->assertSee('Private Surface Studio');
            else self::assertStringNotContainsString('Private Surface Studio', $detail->getContent(), 'Unexpected QA developer exposure for '.($actor?->name ?? 'guest'));

            foreach ([
                '/api/games',
                '/api/v3/games',
                '/api/client/games/0',
            ] as $path) {
                $response = $this->getJson($path)->assertOk()->assertSee('Public Surface Studio');
                if ($canSeeQa) $response->assertSee('Private Surface Studio');
                else $response->assertDontSee('Private Surface Studio');
            }

            foreach ([
                '/api/games/'.$game,
                '/api/v3/games/'.$game,
            ] as $path) {
                $response = $this->getJson($path)->assertOk()->assertSee('Public Surface Studio');
                if ($canSeeQa) $response->assertSee('Private Surface Studio');
                else $response->assertDontSee('Private Surface Studio');
            }
        }

        $this->assertDatabaseHas('games_developer', ['game_id' => $game, 'developer_id' => $qa]);
        $this->assertDatabaseHas('developer', ['id' => $qa, 'internal_qa' => 1]);
    }

    public function test_developer_alias_search_and_management_follow_visibility_and_owner_only_curation(): void
    {
        [$game, $public, $qa] = $this->fixture();
        $member = ArchiveFixtures::account('developer-qa-alias-member');
        $admin = ArchiveFixtures::account('developer-qa-alias-admin', 'admin');
        $owner = ArchiveFixtures::account('developer-qa-alias-owner', 'owner');
        $this->grant($admin, 'admin-games');
        $this->grant($owner, 'admin-games');
        $url = '/archive-aliases/developer/'.$qa;
        auth()->logout();
        $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=developers')->assertOk()->assertExactJson([]);
        $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=games')->assertOk()->assertExactJson([]);
        foreach (['Private Surface Studio','Privat Surface Studio'] as $term) {
            $this->getJson('/ac_search_new/'.rawurlencode($term).'?category=games')->assertOk()->assertExactJson([]);
        }
        $this->get($url)->assertNotFound();
        $this->postJson($url, ['action' => 'create', 'name' => 'Guest blocked alias', 'source_note' => 'Fixture'])->assertNotFound();

        foreach ([$member] as $actor) {
            if ($actor) $this->actingAs($actor);
            else auth()->logout();

            $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=developers')->assertOk()->assertExactJson([]);
            $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=games')->assertOk()->assertExactJson([]);
            if ($actor) {
                $this->get($url)->assertNotFound();
                $this->postJson($url, ['action' => 'create', 'name' => 'Blocked alias', 'source_note' => 'Fixture'])->assertNotFound();
            }
        }

        $this->actingAs($admin);
        $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=developers')->assertOk()
            ->assertJsonFragment(['id' => $qa, 'title' => 'Private Surface Studio']);
        $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=games')->assertOk()->assertJsonFragment(['id' => $game]);
        $this->get($url)->assertNotFound();
        $this->postJson($url, ['action' => 'create', 'name' => 'Blocked alias', 'source_note' => 'Fixture'])->assertNotFound();

        $this->actingAs($owner);
        $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=developers')
            ->assertOk()->assertJsonFragment(['id' => $qa, 'title' => 'Private Surface Studio']);
        $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=games')
            ->assertOk()->assertJsonFragment(['id' => $game]);
        $this->get($url)->assertOk()->assertSee('Private Surface Alias');
        $this->assertDatabaseHas('developer_aliases', ['developer_id' => $qa, 'name' => 'Private Surface Alias']);
    }

    public function test_game_editor_assignment_autocomplete_and_existing_relation_are_owner_only_for_internal_developers(): void
    {
        [$game, $public, $qa] = $this->fixture();
        $member = ArchiveFixtures::account('developer-qa-editor-member');
        $admin = ArchiveFixtures::account('developer-qa-editor-admin', 'admin');
        $owner = ArchiveFixtures::account('developer-qa-editor-owner', 'owner');
        foreach ([$member, $admin, $owner] as $user) $this->grant($user, 'create-games');

        foreach ([null, $member, $admin] as $actor) {
            if ($actor) $this->actingAs($actor);
            else auth()->logout();

            $this->getJson('/ac_developer/Private')->assertOk()->assertJsonMissing(['id' => $qa]);
            if ($actor) {
                $this->get('/games/'.$game.'/edit')->assertOk()->assertDontSee('Private Surface Studio');
                $this->post('/games/'.$game.'/developer', ['developer' => 'Private Surface Studio'])->assertNotFound();
            }
        }

        $this->actingAs($owner);
        $this->getJson('/ac_developer/Private')->assertOk()->assertJsonFragment(['id' => $qa, 'value' => 'Private Surface Studio']);
        $this->get('/games/'.$game.'/edit')->assertOk()->assertSee('Private Surface Studio');
        $this->post('/games/'.$game.'/developer', ['developer' => 'Private Surface Studio'])->assertRedirect();
        $this->assertDatabaseHas('games_developer', ['game_id' => $game, 'developer_id' => $qa]);
    }
}
