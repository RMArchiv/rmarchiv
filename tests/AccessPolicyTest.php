<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class AccessPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function grant($user, string $role, string ...$permissions): void
    {
        $roleId = DB::table('user_roles')->where('name', $role)->value('id');
        foreach ($permissions as $permission) {
            $id = DB::table('user_permissions')->where('name', $permission)->value('id')
                ?: DB::table('user_permissions')->insertGetId(['name' => $permission]);
            DB::table('user_permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
        }
    }

    private function listFor($user): int
    {
        return DB::table('user_lists')->insertGetId([
            'user_id' => $user->id, 'title' => 'Fixture list', 'desc_md' => '', 'desc_html' => '',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_list_mutations_require_owner_and_existing_game(): void
    {
        $owner = ArchiveFixtures::account('list-owner');
        $other = ArchiveFixtures::account('list-other');
        $game = ArchiveFixtures::game($owner);
        $list = $this->listFor($owner);
        $path = '/lists/'.$list.'/add_game/'.$game['game'];
        $this->post($path)->assertRedirect(route('login'));
        $this->actingAs($other)->postJson($path)->assertForbidden();
        $this->assertDatabaseMissing('user_list_items', ['list_id' => $list]);
        $this->actingAs($owner)->get($path)->assertStatus(405);
        $this->assertDatabaseMissing('user_list_items', ['list_id' => $list]);
        $this->post($path)->assertRedirect();
        $this->post($path)->assertRedirect();
        $this->assertSame(1, DB::table('user_list_items')->where('list_id', $list)->count());
        $detail = '/lists/'.$owner->id.'/show/'.$list;
        $remove = route('lists.delete_game', [$list, $game['game']]);
        $this->get($detail)->assertOk()->assertSee('rm-user-list-games', false)
            ->assertSee('action="'.$remove.'"', false);
        $this->actingAs($other)->get($detail)->assertOk()->assertDontSee('action="'.$remove.'"', false);
        $this->actingAs($owner);
        $this->postJson('/lists/'.$list.'/add_game/999999999')->assertNotFound();
        $this->actingAs($other)->postJson('/lists/'.$list.'/delete/game/'.$game['game'])->assertForbidden();
        $this->postJson('/lists/delete/'.$list)->assertForbidden();
        $this->getJson('/lists/'.$other->id.'/show/'.$list)->assertNotFound();
        $this->actingAs($owner)->post('/lists/'.$list.'/delete/game/'.$game['game'])->assertRedirect();
        $this->assertDatabaseMissing('user_list_items', ['list_id' => $list]);
    }

    public function test_list_creation_form_retains_title_and_announces_validation_error(): void
    {
        $owner = ArchiveFixtures::account('editorial-list-owner');
        $this->actingAs($owner)->get('/lists/create')->assertOk()
            ->assertSee('rm-editorial-form', false)->assertSee('for="desc"', false);
        $this->from('/lists/create')->post('/lists/create', ['title' => 'Retained list title', 'desc' => ''])
            ->assertStatus(422)
            ->assertSee('value="Retained list title"', false)
            ->assertSee('role="alert"', false)
            ->assertSee('id="desc-error"', false)
            ->assertSessionMissing('_old_input.title');
        $this->get('/lists/create')->assertOk()->assertDontSee('Retained list title');
        $this->assertDatabaseMissing('user_lists', ['user_id' => $owner->id, 'title' => 'Retained list title']);
    }

    public function test_api_list_ownership_and_banned_token(): void
    {
        $owner = ArchiveFixtures::account('api-list-owner');
        $other = ArchiveFixtures::account('api-list-other');
        $banned = ArchiveFixtures::account('api-list-banned', 'member', true);
        $list = $this->listFor($owner);
        $game = ArchiveFixtures::game($owner);
        foreach ([$owner, $other, $banned] as $user) {
            DB::table('users')->where('id', $user->id)->update(['api_token' => hash('sha256', 'fixture-'.$user->id)]);
        }
        $url = '/api/v3/users/me/lists/'.$list.'/items';
        $this->postJson($url, ['game_id' => $game['game']], ['Authorization' => 'Bearer fixture-'.$other->id])->assertForbidden();
        $this->postJson($url, ['game_id' => $game['game']], ['Authorization' => 'Bearer fixture-'.$banned->id])->assertForbidden();
        $this->postJson($url, ['game_id' => ['invalid']], ['Authorization' => 'Bearer fixture-'.$owner->id])->assertUnprocessable();
        $this->postJson($url, ['game_id' => 999999999], ['Authorization' => 'Bearer fixture-'.$owner->id])->assertNotFound();
        $this->postJson($url, ['game_id' => $game['game']], ['Authorization' => 'Bearer fixture-'.$owner->id])->assertOk();
        $this->assertDatabaseHas('user_list_items', ['list_id' => $list, 'content_id' => $game['game'], 'user_id' => $owner->id]);
    }

    public function test_game_management_permissions_and_visibility(): void
    {
        $owner = ArchiveFixtures::account('game-owner');
        $editor = ArchiveFixtures::account('game-editor', 'editor');
        $moderator = ArchiveFixtures::account('game-moderator', 'moderator');
        $banned = ArchiveFixtures::account('game-banned', 'editor', true);
        $this->grant($editor, 'editor', 'create-games');
        $this->grant($moderator, 'moderator', 'delete-games');
        $game = ArchiveFixtures::game($owner);
        $id = $game['game'];
        $this->postJson('/games', [])->assertForbidden();
        $this->actingAs($owner)->putJson('/games/'.$id, [])->assertForbidden();
        $this->actingAs($editor)->putJson('/games/'.$id, [])->assertUnprocessable();
        $this->postJson('/games/'.$id.'/visibility', ['invisible' => 1])->assertForbidden();
        $this->actingAs($banned)->putJson('/games/'.$id, [])->assertForbidden();
        $this->actingAs($moderator)->postJson('/games/'.$id.'/visibility', ['invisible' => 1])->assertRedirect();
        $this->assertDatabaseHas('games', ['id' => $id, 'invisible_on_start_page' => 1]);
    }

    public function test_game_file_scope_and_moderation(): void
    {
        $owner = ArchiveFixtures::account('file-owner');
        $editor = ArchiveFixtures::account('file-editor', 'editor');
        $admin = ArchiveFixtures::account('file-admin', 'admin');
        $this->grant($editor, 'editor', 'create-games');
        $this->grant($admin, 'admin', 'create-games', 'admin-games');
        $first = ArchiveFixtures::game($owner);
        $second = ArchiveFixtures::game($owner, false, true);
        $this->postJson('/games/restoregamefile/'.$second['file'])->assertForbidden();
        $this->actingAs($editor)->postJson('/games/restoregamefile/'.$second['file'])->assertForbidden();
        $this->postJson('/games/'.$second['game'].'/gamefiles/edit/'.$second['file'].'/update', ['forbidden' => ''])->assertForbidden();
        $this->postJson('/games/'.$first['game'].'/gamefiles/edit/'.$second['file'].'/update', [])->assertNotFound();
        $record = DB::table('games_files')->where('id', $second['file'])->first();
        $base = '/games/'.$second['game'].'/gamefiles';
        $edit = $base.'/edit/'.$second['file'];
        $this->get($base)->assertOk()->assertSee('rm-gamefile-card', false)
            ->assertDontSee(route('gamefiles.restore', $second['file']));
        $this->get($edit)->assertOk()->assertSee('for="version"', false)
            ->assertDontSee('name="forbidden"', false)->assertSee('id="fine-uploader"', false);
        $this->from($edit)->post($edit.'/update', [
            'version'=>'','releasedate_day'=>1,'releasedate_month'=>1,'releasedate_year'=>2000,
            'filetype'=>$record->release_type,'language'=>$record->language_id,'notes'=>'Retained notes',
        ], ['Accept'=>'text/html'])->assertRedirect($edit)->assertSessionHasErrors('version');
        $this->get($edit)->assertOk()->assertSee('id="version-error"', false)->assertSee('Retained notes');
        $this->post('/games/'.$second['game'].'/gamefiles/edit/'.$second['file'].'/update', [
            'version' => '1.1', 'releasedate_day' => 1, 'releasedate_month' => 1, 'releasedate_year' => 2000,
            'filetype' => $record->release_type, 'language' => $record->language_id,
        ])->assertRedirect();
        $this->assertDatabaseHas('games_files', ['id' => $second['file'], 'forbidden' => 1, 'release_version' => '1.1']);
        $this->actingAs($admin)->postJson('/games/'.$first['game'].'/gamefiles/delete/'.$second['file'])->assertNotFound();
        $this->assertDatabaseHas('games_files', ['id' => $second['file'], 'forbidden' => 1, 'deleted_at' => null]);
        $this->get($edit)->assertOk()->assertSee('id="change_restriction"', false)
            ->assertSee('Synthetic restriction')->assertSee('disabled', false);
        $this->post('/games/restoregamefile/'.$second['file'])->assertRedirect();
        $this->assertDatabaseHas('games_files', ['id' => $second['file'], 'forbidden' => 0]);
    }

    public function test_game_delete_only_affects_related_records(): void
    {
        $owner = ArchiveFixtures::account('delete-owner');
        $admin = ArchiveFixtures::account('delete-admin', 'admin');
        $this->grant($admin, 'admin', 'delete-games');
        $first = ArchiveFixtures::game($owner);
        $second = ArchiveFixtures::game($owner);
        // Deliberately make a foreign file's PK equal to the deleted game's ID.
        DB::table('games_files')->where('id', $first['file'])->update(['id' => 100001]);
        DB::table('games_files')->where('id', $second['file'])->update(['id' => $first['game']]);
        $this->actingAs($owner)->deleteJson('/games/'.$first['game'], ['confirm' => 'CONFIRM+'.$first['game']])->assertForbidden();
        $this->actingAs($admin)->delete('/games/'.$first['game'], ['confirm' => 'CONFIRM+'.$first['game']])->assertRedirect();
        $this->assertDatabaseMissing('games', ['id' => $first['game']]);
        $this->assertDatabaseHas('games', ['id' => $second['game']]);
        $this->assertSoftDeleted('games_files', ['id' => 100001]);
        $this->assertDatabaseHas('games_files', ['id' => $first['game'], 'game_id' => $second['game'], 'deleted_at' => null]);
    }

}
