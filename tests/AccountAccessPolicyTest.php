<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\ArchiveFixtures;

final class AccountAccessPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function grant(string $role, string ...$permissions): void
    {
        $roleId = DB::table('user_roles')->where('name', $role)->value('id');
        foreach ($permissions as $permission) {
            $id = DB::table('user_permissions')->where('name', $permission)->value('id')
                ?: DB::table('user_permissions')->insertGetId(['name' => $permission]);
            DB::table('user_permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
        }
    }

    public function test_settings_only_allow_personal_widget_values(): void
    {
        $user = ArchiveFixtures::account('settings-user');
        $other = ArchiveFixtures::account('settings-other');
        $this->actingAs($user)->postJson('/user_settings/change/is_admin/1')->assertForbidden();
        $this->postJson('/user_settings/change/user_id/'.$other->id)->assertForbidden();
        $this->postJson('/user_settings/change/disable_widget_news/3')->assertUnprocessable();
        $this->post('/user_settings/change/disable_widget_news/1')->assertRedirect(route('user-settings'));
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id, 'is_admin' => 0, 'disable_widget_news' => 1]);
        $this->assertDatabaseHas('user_settings', ['user_id' => $other->id, 'disable_widget_news' => 0]);
        $this->postJson('/user_settings/rowsperpage', ['row_dev' => -1, 'row_games' => 25])->assertUnprocessable();
        $this->post('/user_settings/rowsperpage', ['row_dev' => 25, 'row_games' => 50])->assertRedirect();
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id, 'rows_per_page_games' => 50]);
        $this->postJson('/user_settings/change_language', ['language' => 'invalid'])->assertUnprocessable();
        $this->post('/user_settings/change_language', ['language' => 'de'])->assertRedirect();
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id, 'language' => 'de']);
    }

    public function test_password_change_keeps_old_hash_on_failure_and_never_flashes_credentials(): void
    {
        $user = ArchiveFixtures::account('password-user');
        $hash = $user->password;
        $this->actingAs($user)->get('/user_settings')->assertOk()
            ->assertSee('id="settings-password"', false)->assertSee('for="passwordold"', false);
        $this->post('/user_settings/password', [
            'passwordold' => 'wrong-password', 'password1' => 'new-fixture-pass', 'password2' => 'new-fixture-pass',
        ])->assertRedirect()->assertSessionHasErrors('passwordold');
        $this->assertSame($hash, $user->fresh()->password);
        $this->post('/user_settings/password', [
            'passwordold' => 'fixture-password-not-for-deployment', 'password1' => 'short', 'password2' => 'different',
        ])->assertRedirect()->assertSessionHasErrors('password1');
        $this->assertNull(session()->getOldInput('passwordold'));
        $this->assertNull(session()->getOldInput('password1'));
        $this->get('/user_settings')->assertOk()->assertSee('id="password1-error"', false)
            ->assertDontSee('value="short"', false)->assertDontSee('value="fixture-password-not-for-deployment"', false);
        $this->assertSame($hash, $user->fresh()->password);
        $this->post('/user_settings/password', [
            'passwordold' => 'fixture-password-not-for-deployment', 'password1' => 'new-fixture-pass', 'password2' => 'new-fixture-pass',
        ])->assertRedirect(route('user-settings'));
        $this->assertTrue(Hash::check('new-fixture-pass', $user->fresh()->password));
        $this->assertDatabaseMissing('revisions', ['revisionable_type' => \App\Models\User::class, 'revisionable_id' => $user->id, 'key' => 'password']);
    }

    public function test_role_assignments_protect_privileged_users_and_delegation(): void
    {
        $admin = ArchiveFixtures::account('assign-admin', 'admin');
        $owner = ArchiveFixtures::account('assign-owner', 'owner');
        $member = ArchiveFixtures::account('assign-member');
        $mod = ArchiveFixtures::account('assign-mod', 'moderator');
        $this->grant('admin', 'admin-user');
        $this->grant('owner', 'admin-user');
        $this->grant('moderator', 'admin-user');
        $adminRole = DB::table('user_roles')->where('name', 'admin')->value('id');
        $memberRole = DB::table('user_roles')->where('name', 'member')->value('id');
        $adminPerm = DB::table('user_permissions')->where('name', 'admin-user')->value('id');
        $url = '/users/perm/user/';
        $this->actingAs($mod)->get('/users/perm/role')->assertForbidden();
        $this->actingAs($admin)->get('/users/perm/role/'.$adminRole)->assertOk()
            ->assertSee(__('permissions_ui.protected_role'))->assertDontSee('action="'.url('/users/perm/role/'.$adminRole).'"',false);
        $this->get($url.$member->id)->assertOk()->assertSee(__('permissions_ui.replace_help'))
            ->assertSee('id="roles_'.$adminRole.'"',false)->assertSee('id="permissions_'.$adminPerm.'"',false);
        $this->get('/users/admin/'.$member->id)->assertOk()->assertDontSee('value="'.$adminRole.'"', false);
        $this->get('/users/perm/user?q=assign-member')->assertOk()->assertSee('assign-member')->assertDontSee('assign-owner');
        $this->get('/users/perm/permissions')->assertOk();
        $this->from('/users/perm/role')->post('/users/perm/role',['name'=>'new-fixture-role','dname'=>'','desc'=>'Preserved fixture'])->assertRedirect('/users/perm/role')->assertSessionHasErrors('dname');
        $this->get('/users/perm/role')->assertOk()->assertSee('value="new-fixture-role"',false)->assertSee('value="Preserved fixture"',false);
        $this->actingAs($mod)->postJson($url.$member->id, ['roles' => [$adminRole]])->assertForbidden();
        $this->actingAs($admin)->postJson($url.$admin->id, ['roles' => [$memberRole]])->assertForbidden();
        $this->postJson($url.$owner->id, ['roles' => [$memberRole]])->assertForbidden();
        $this->postJson($url.$member->id, ['roles' => [$adminRole]])->assertForbidden();
        $this->postJson($url.$member->id, ['permissions' => [$adminPerm]])->assertForbidden();
        $this->postJson('/users/perm/role/'.$adminRole, ['perm' => $adminPerm])->assertForbidden();
        $this->postJson('/users/admin/'.$member->id, ['perm' => $adminRole])->assertForbidden();
        $this->postJson($url.$member->id, ['roles' => [999999999]])->assertUnprocessable();
        $this->post($url.$member->id, ['roles' => [$memberRole]])->assertRedirect();
        $this->assertTrue($member->fresh()->hasRole('member'));
        $this->actingAs($owner)->post($url.$member->id, ['roles' => [$adminRole]])->assertRedirect();
        $this->assertTrue($member->fresh()->hasRole('admin'));
    }

    public function test_ban_checks_target_and_duration(): void
    {
        $moderator = ArchiveFixtures::account('ban-mod', 'moderator');
        $member = ArchiveFixtures::account('ban-member');
        $admin = ArchiveFixtures::account('ban-admin', 'admin');
        $this->grant('moderator', 'admin-user');
        $url = '/banuser/';
        $data = ['banreason' => 'Synthetic moderation', 'aday' => '1'];
        $this->actingAs($moderator)->postJson($url.$admin->id.'/ban', $data)->assertForbidden();
        $this->postJson($url.$moderator->id.'/ban', $data)->assertForbidden();
        $this->postJson($url.$member->id.'/ban', ['banreason' => 'No duration'])->assertUnprocessable();
        $this->postJson($url.$member->id.'/ban', [...$data, 'aweek' => '1'])->assertUnprocessable();
        $this->postJson($url.$member->id.'/ban', [...$data, 'duration'=>'aday'])->assertUnprocessable();
        $this->postJson($url.$member->id.'/ban', ['banreason'=>'Fixture', 'duration'=>['aday']])->assertUnprocessable();
        $this->get($url.$member->id)->assertOk()->assertSee('data-ban-form',false);
        $this->from($url.$member->id)->post($url.$member->id.'/ban',['duration'=>'aweek','banreason'=>''])
            ->assertRedirect($url.$member->id)->assertSessionHasErrors('banreason');
        $this->get($url.$member->id)->assertOk()->assertSee('value="aweek" selected',false);
        $this->post($url.$member->id.'/ban', $data)->assertRedirect();
        $this->assertTrue($member->fresh()->isBanned());
        $this->assertNotNull(DB::table('bans')->where('bannable_id', $member->id)->value('expired_at'));
        $this->postJson($url.$member->id.'/ban', $data)->assertConflict();
        $this->post($url.$member->id.'/unban')->assertRedirect();
        $this->assertFalse($member->fresh()->isBanned());
        $this->post($url.$member->id.'/ban', ['banreason'=>'New form fixture','duration'=>'forever'])->assertRedirect();
        $this->get($url.$member->id)->assertOk()->assertSee('New form fixture')->assertSee(__('user_pages_ui.forever'));
        $this->assertNull(DB::table('bans')->where('bannable_id', $member->id)->whereNull('deleted_at')->value('expired_at'));
        $this->post($url.$member->id.'/unban')->assertRedirect();
        $legacy = ArchiveFixtures::account('legacy-ban-fixture', 'member', true);
        $this->get($url.$legacy->id)->assertOk()->assertSee(__('user_pages_ui.unknown'));
        $this->post($url.$legacy->id.'/unban')->assertRedirect();
        $this->assertFalse($legacy->fresh()->isBanned());
    }

    public function test_private_messages_require_active_participation_and_validate_recipients(): void
    {
        $sender = ArchiveFixtures::account('message-sender');
        $recipient = ArchiveFixtures::account('message-recipient');
        $outsider = ArchiveFixtures::account('message-outsider', 'admin');
        $banned = ArchiveFixtures::account('message-banned', 'member', true);
        $payload = ['subject' => 'Fixture conversation', 'msg' => 'Private fixture body', 'recipients' => [$recipient->id]];
        $this->actingAs($sender)->postJson('/messages', [...$payload, 'recipients' => [$sender->id]])->assertUnprocessable();
        $this->postJson('/messages', [...$payload, 'recipients' => [$banned->id]])->assertUnprocessable();
        $this->postJson('/messages', [...$payload, 'recipients' => [999999999]])->assertUnprocessable();
        $this->post('/messages', $payload)->assertRedirect();
        $id = DB::table('messenger_threads')->where('subject', $payload['subject'])->value('id');
        $url = '/messages/'.$id;
        $this->actingAs($outsider)->getJson($url)->assertNotFound();
        $this->putJson($url, ['msg' => 'Unauthorized reply'])->assertNotFound();
        $this->assertDatabaseMissing('messenger_participants', ['thread_id' => $id, 'user_id' => $outsider->id]);
        $this->assertDatabaseMissing('messenger_messages', ['thread_id' => $id, 'body' => 'Unauthorized reply']);
        $this->actingAs($recipient)->get($url.'?page=1')->assertOk()->assertSee('Private fixture body');
        $this->putJson($url, ['msg' => 'Invalid recipients', 'recipients' => [$banned->id]])->assertUnprocessable();
        $this->put($url, ['msg' => 'Authorized reply'])->assertRedirect();
        $this->assertDatabaseHas('messenger_messages', ['thread_id' => $id, 'user_id' => $recipient->id, 'body' => 'Authorized reply']);
        $this->put($url, ['msg' => 'Invite', 'recipients' => [$outsider->id]])->assertRedirect();
        $this->actingAs($outsider)->get($url.'?page=1')->assertOk()->assertSee('Private fixture body');
        DB::table('messenger_participants')->where('thread_id', $id)->where('user_id', $outsider->id)->update(['deleted_at' => now()]);
        $this->putJson($url, ['msg' => 'Inactive participant'])->assertNotFound();
    }

    public function test_community_directory_activity_and_online_views_preserve_public_boundaries(): void
    {
        $this->get('/users')->assertOk()->assertSee(__('community_users.no_members'));
        $this->get('/users/activity')->assertOk()->assertSee(__('community_users.no_activity'));
        $this->get('/users/online')->assertOk()->assertSee(__('community_users.no_online'));
        $member = ArchiveFixtures::account('directory-member');
        $other = ArchiveFixtures::account('directory-other');
        $banned = ArchiveFixtures::account('directory-banned','member',true);
        $reward = DB::table('obyx')->insertGetId(['value'=>3,'reason'=>'directory-fixture','reason_visible'=>'Synthetic public reward']);
        DB::table('user_obyx')->insert(['user_id'=>$member->id,'obyx_id'=>$reward,'created_at'=>now(),'updated_at'=>now()]);
        $this->get('/users')->assertOk()->assertSee('data-community-member="'.$member->id.'"', false)
            ->assertSee('data-community-post-count>0</dd>',false)->assertSee('aria-current="page"',false)
            ->assertDontSee($member->email)->assertDontSee('/messages/create');
        $response = $this->actingAs($other)->get('/users')->assertOk();
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1,$xpath->query('//*[@data-community-member="'.$member->id.'"]//a[contains(@href,"/messages/create")]')->length);
        foreach ([$other,$banned] as $account) {
            $this->assertSame(0,$xpath->query('//*[@data-community-member="'.$account->id.'"]//a[contains(@href,"/messages/create")]')->length);
        }
        $this->get('/users/activity')->assertOk()->assertSee('data-community-activity',false)->assertSee('Synthetic public reward')->assertDontSee($member->email);
        DB::table('user_online')->insert(['user_id'=>$member->id,'last_place'=>'https://example.invalid/messages/12345?token=PRIVATE_FIXTURE','created_at'=>now()]);
        $this->get('/users/online')->assertOk()->assertSee('data-community-online',false)
            ->assertDontSee('PRIVATE_FIXTURE')->assertDontSee('/messages/12345')->assertDontSee($member->email);
    }

    public function test_public_presence_never_discloses_private_urls(): void
    {
        $user = ArchiveFixtures::account('online-user');
        DB::table('user_online')->insert(['user_id' => $user->id, 'last_place' => 'https://example.invalid/messages/12345', 'created_at' => now()]);
        $this->get('/users/online')->assertOk()->assertDontSee('/messages/12345');
        $this->assertSame(url('/games/123'), \App\Models\UserOnline::publicPlace('https://example.invalid/games/123'));
        $this->assertSame(url('/'), \App\Models\UserOnline::publicPlace('https://example.invalid/users/admin/42'));
    }
}
