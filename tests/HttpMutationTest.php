<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class HttpMutationTest extends TestCase
{
    use RefreshDatabase;

    private function enforceCsrf(): void
    {
        $this->app->instance(VerifyCsrfToken::class, new class($this->app, $this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_account_mutations_require_post_and_real_csrf_token(): void
    {
        $user = ArchiveFixtures::account('csrf-account');
        $this->actingAs($user)->withSession(['_token' => 'fixture-csrf-token']);
        $this->enforceCsrf();

        $setting = '/user_settings/change/disable_widget_news/1';
        $this->get($setting)->assertStatus(405);
        $this->head($setting)->assertStatus(405);
        $this->postJson($setting)->assertStatus(419);
        $this->postJson($setting, ['_token' => 'wrong'])->assertStatus(419);
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id, 'disable_widget_news' => 0]);

        $this->get('/user_settings')->assertOk()->assertSee('action="'.url($setting).'"', false)
            ->assertSee('name="_token"', false)->assertSee('action="'.route('logout').'"', false);
        $this->post($setting, ['_token' => 'fixture-csrf-token'])->assertRedirect(route('user-settings'));
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id, 'disable_widget_news' => 1]);

        $this->get('/logout')->assertStatus(405);
        $this->head('/logout')->assertStatus(405);
        $this->assertAuthenticatedAs($user);
        $this->postJson('/logout')->assertStatus(419);
        $this->assertAuthenticatedAs($user);
        $this->post('/logout', ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertGuest();
    }

    public function test_list_actions_require_post_csrf_and_owner(): void
    {
        $owner = ArchiveFixtures::account('csrf-list-owner');
        $other = ArchiveFixtures::account('csrf-list-other');
        $game = ArchiveFixtures::game($owner);
        $list = DB::table('user_lists')->insertGetId([
            'user_id' => $owner->id, 'title' => 'Fixture <list>', 'desc_md' => '', 'desc_html' => '',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $add = '/lists/'.$list.'/add_game/'.$game['game'];
        $remove = '/lists/'.$list.'/delete/game/'.$game['game'];
        $delete = '/lists/delete/'.$list;

        $this->enforceCsrf();
        $this->actingAs($owner)->withSession(['_token' => 'fixture-csrf-token']);
        $this->get('/games/'.$game['game'])->assertOk()
            ->assertSee('action="'.url($add).'"', false)->assertSee('Fixture &lt;list&gt;', false);
        foreach ([$add, $remove, $delete] as $path) {
            $this->get($path)->assertStatus(405);
            $this->head($path)->assertStatus(405);
            $this->postJson($path)->assertStatus(419);
        }
        $this->assertDatabaseMissing('user_list_items', ['list_id' => $list]);
        $this->assertDatabaseHas('user_lists', ['id' => $list]);

        $this->post($add, ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseHas('user_list_items', ['list_id' => $list, 'content_id' => $game['game']]);
        $this->get('/lists/'.$owner->id.'/show/'.$list)->assertOk()->assertSee('action="'.url($remove).'"', false);
        $this->get($remove)->assertStatus(405);
        $this->assertDatabaseHas('user_list_items', ['list_id' => $list]);

        $this->actingAs($other)->withSession(['_token' => 'fixture-csrf-token']);
        foreach ([$add, $remove, $delete] as $path) {
            $this->postJson($path, ['_token' => 'fixture-csrf-token'])->assertForbidden();
        }
        $this->get('/lists/'.$owner->id.'/show/'.$list)->assertOk()->assertDontSee('action="'.url($remove).'"', false);
        $this->actingAs($owner)->post($remove, ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseMissing('user_list_items', ['list_id' => $list]);
        $this->post($delete, ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseMissing('user_lists', ['id' => $list]);
    }

    public function test_attachment_upload_is_not_csrf_exempt_but_service_auth_is_separate(): void
    {
        $this->enforceCsrf();
        $user = ArchiveFixtures::account('csrf-upload');
        $this->actingAs($user)->withSession(['_token' => 'fixture-csrf-token']);
        $this->postJson('/attachment/upload')->assertStatus(419);
        $this->postJson('/attachment/upload', ['_token' => 'wrong'])->assertStatus(419);
        $this->postJson('/attachment/upload', ['_token' => 'fixture-csrf-token'])->assertUnprocessable();
        $this->postJson('/tako/downlbla', ['id' => 1])->assertForbidden();
        $this->postJson('/tlg/webhook')->assertForbidden();
    }

    public function test_admin_and_moderation_actions_require_post_and_csrf(): void
    {
        $owner = ArchiveFixtures::account('csrf-admin-owner', 'owner');
        $member = ArchiveFixtures::account('csrf-admin-member', 'member');
        $admin = ArchiveFixtures::account('csrf-admin', 'admin');
        $role = DB::table('user_roles')->where('name', 'member')->value('id');
        $ownerRole = DB::table('user_roles')->where('name', 'owner')->value('id');
        $adminRole = DB::table('user_roles')->where('name', 'admin')->value('id');
        foreach (['admin-user', 'admin-games', 'approve-news', 'create-games'] as $name) {
            $permission = DB::table('user_permissions')->insertGetId(['name' => $name]);
            DB::table('user_permission_role')->insert(['role_id' => $ownerRole, 'permission_id' => $permission]);
            if ($name === 'admin-user') {
                DB::table('user_permission_role')->insert(['role_id' => $adminRole, 'permission_id' => $permission]);
            }
            if ($name === 'create-games') {
                DB::table('user_permission_role')->insert(['role_id' => $role, 'permission_id' => $permission]);
                $removable = $permission;
            }
        }
        $game = ArchiveFixtures::game($member);
        $report = ArchiveFixtures::report($member, $game['game']);
        $news = DB::table('news')->insertGetId([
            'title' => 'Fixture approval', 'news_md' => 'Fixture', 'news_html' => '<p>Fixture</p>',
            'news_category' => 'General', 'user_id' => $member->id, 'approved' => 0,
        ]);
        $remove = '/users/perm/role/'.$role.'/remove/'.$removable;
        $approve = '/news/'.$news.'/approve/1';
        $unapprove = '/news/'.$news.'/approve/0';
        $close = '/reports/close/'.$report;
        $open = '/reports/open/'.$report;
        $remark = '/reports/remark/'.$report;
        $this->actingAs($owner)->withSession(['_token' => 'fixture-csrf-token']);
        $this->enforceCsrf();
        foreach ([$remove, $approve, $unapprove, $close, $open, $remark] as $path) {
            $this->get($path)->assertStatus(405);
            $this->head($path)->assertStatus(405);
            $this->postJson($path)->assertStatus(419);
            $this->postJson($path, ['_token' => 'wrong'])->assertStatus(419);
        }
        $this->assertDatabaseHas('user_permission_role', ['role_id' => $role, 'permission_id' => $removable]);
        $this->assertDatabaseHas('news', ['id' => $news, 'approved' => 0]);
        $this->assertDatabaseHas('user_reports', ['id' => $report, 'closed' => 0]);
        $this->get('/users/perm/role/'.$role)->assertOk()->assertSee('action="'.url($remove).'"', false);
        $this->get('/news/'.$news)->assertOk()->assertSee('action="'.url($approve).'"', false);
        $this->get('/reports')->assertOk()->assertSee('action="'.url($close).'"', false);

        $this->actingAs($member);
        foreach ([$remove, $approve, $close, $open, $remark] as $path) {
            $this->postJson($path, ['_token' => 'fixture-csrf-token'])->assertForbidden();
        }
        $this->actingAs($admin)->postJson('/users/perm/role/'.$ownerRole.'/remove/'.$removable, ['_token' => 'fixture-csrf-token'])->assertForbidden();
        $this->actingAs($owner)->post($remove, ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseMissing('user_permission_role', ['role_id' => $role, 'permission_id' => $removable]);
        $this->post($approve, ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseHas('news', ['id' => $news, 'approved' => 1]);
        $this->post($unapprove, ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseHas('news', ['id' => $news, 'approved' => 0]);
        $this->post($close, ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseHas('user_reports', ['id' => $report, 'closed' => 1, 'closed_user_id' => $owner->id]);
        $this->post($open, ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseHas('user_reports', ['id' => $report, 'closed' => 0]);
        // Existing remark endpoint only redirects. Actual note editing is a separate workflow.
        $this->post($remark, ['_token' => 'fixture-csrf-token'])->assertRedirect();
    }

}
