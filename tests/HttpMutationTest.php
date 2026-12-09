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
        $html = $this->get('/lists/'.$owner->id)->assertOk()->getContent();
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//form[@action="'.url($delete).'" and @method="POST"]/input[@name="_token"]')->length);
        $this->assertSame(0, $xpath->query('//table//form[@action="'.url($delete).'"]')->length);
        $this->get($remove)->assertStatus(405);
        $this->assertDatabaseHas('user_list_items', ['list_id' => $list]);

        $this->actingAs($other)->withSession(['_token' => 'fixture-csrf-token']);
        foreach ([$add, $remove, $delete] as $path) {
            $this->postJson($path, ['_token' => 'fixture-csrf-token'])->assertForbidden();
        }
        $this->get('/lists/'.$owner->id.'/show/'.$list)->assertOk()->assertDontSee('action="'.url($remove).'"', false);
        $this->get('/lists/'.$owner->id)->assertOk()->assertDontSee('action="'.url($delete).'"', false);
        $admin = ArchiveFixtures::account('csrf-list-admin', 'admin');
        $this->actingAs($admin)->get('/lists/'.$owner->id)->assertOk()->assertSee('action="'.url($delete).'"', false);
        \Auth::logout();
        $this->get('/lists/'.$owner->id)->assertOk()->assertSee('Fixture &lt;list&gt;', false)->assertDontSee('action="'.url($delete).'"', false);
        $this->withSession(['_token' => 'fixture-csrf-token']);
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
        // The formerly empty POST now validates and persists an internal note.
        $this->postJson($remark, ['_token' => 'fixture-csrf-token'])->assertUnprocessable();
        $this->post($remark, ['_token' => 'fixture-csrf-token', 'closed_remarks' => 'Synthetic moderation note'])->assertRedirect();
        $this->assertDatabaseHas('user_reports', ['id'=>$report,'closed'=>0,'closed_remarks'=>'Synthetic moderation note']);
    }

    public function test_archive_and_catalog_actions_require_post_csrf_and_authorization(): void
    {
        $member = ArchiveFixtures::account('csrf-catalog-member');
        $editor = ArchiveFixtures::account('csrf-catalog-editor', 'editor');
        $admin = ArchiveFixtures::account('csrf-catalog-admin', 'admin');
        $adminRole = DB::table('user_roles')->where('name', 'admin')->value('id');
        $editorRole = DB::table('user_roles')->where('name', 'editor')->value('id');
        foreach (['admin-games', 'create-games'] as $name) {
            $permission = DB::table('user_permissions')->insertGetId(['name' => $name]);
            DB::table('user_permission_role')->insert(['role_id' => $adminRole, 'permission_id' => $permission]);
            if ($name === 'create-games') {
                DB::table('user_permission_role')->insert(['role_id' => $editorRole, 'permission_id' => $permission]);
            }
        }
        $game = ArchiveFixtures::game($member, false, true);
        $foreign = ArchiveFixtures::game($member);
        $filename = DB::table('games_files')->where('id', $game['file'])->value('filename');
        $foreignFilename = DB::table('games_files')->where('id', $foreign['file'])->value('filename');
        \Storage::disk('local')->put($filename, 'synthetic archive');
        \Storage::disk('local')->put($foreignFilename, 'foreign synthetic archive');
        $logo = DB::table('logos')->insertGetId(['title' => 'Fixture logo', 'extension' => 'image/png', 'filename' => 'logos/csrf-fixture.png', 'user_id' => $member->id]);
        \Storage::disk('local')->put('logos/csrf-fixture.png', 'synthetic logo');
        $tag = DB::table('tags')->insertGetId(['title' => 'Fixture csrf tag']);
        DB::table('tag_relations')->insert(['tag_id' => $tag, 'content_id' => $game['game'], 'content_type' => 'game']);
        $creditType = DB::table('user_credit_types')->insertGetId(['title' => 'Fixture csrf credit']);
        $credit = DB::table('user_credits')->insertGetId(['user_id' => $member->id, 'game_id' => $game['game'], 'credit_type_id' => $creditType]);

        $restore = '/games/restoregamefile/'.$game['file'];
        $delete = '/games/'.$game['game'].'/gamefiles/delete/'.$game['file'];
        $deleteLogo = '/logo/admin/delete/'.$logo;
        $deleteTag = '/tags/delete/game/'.$game['game'].'/'.$tag;
        $deleteCredit = '/games/'.$game['game'].'/credit/'.$credit.'/delete';
        $token = ['_token' => 'fixture-csrf-token'];
        $this->actingAs($admin)->withSession($token);
        $this->enforceCsrf();

        foreach ([$restore, $delete, $deleteLogo, $deleteTag, $deleteCredit] as $path) {
            $this->get($path)->assertStatus(405);
            $this->head($path)->assertStatus(405);
            $this->postJson($path)->assertStatus(419);
            $this->postJson($path, ['_token' => 'wrong'])->assertStatus(419);
        }
        $this->assertDatabaseHas('games_files', ['id' => $game['file'], 'forbidden' => 1, 'deleted_at' => null]);
        \Storage::disk('local')->assertExists($filename);
        $this->assertDatabaseHas('logos', ['id' => $logo, 'deleted_at' => null]);
        $this->assertDatabaseHas('tag_relations', ['tag_id' => $tag, 'content_id' => $game['game']]);
        $this->assertDatabaseHas('user_credits', ['id' => $credit]);

        $this->get('/games/'.$game['game'].'/gamefiles')->assertOk()->assertSee('action="'.url($restore).'"', false);
        $this->get('/logo/admin')->assertOk()->assertSee('action="'.url($deleteLogo).'"', false);
        $this->get('/games/'.$game['game'].'/edit')->assertOk()
            ->assertSee('action="'.url($deleteTag).'"', false)
            ->assertSee('action="'.url($deleteCredit).'"', false);

        $this->actingAs($member);
        foreach ([$restore, $delete, $deleteLogo, $deleteTag, $deleteCredit] as $path) {
            $this->postJson($path, $token)->assertForbidden();
        }
        $this->actingAs($editor);
        foreach ([$restore, $delete, $deleteLogo] as $path) {
            $this->postJson($path, $token)->assertForbidden();
        }
        $this->get('/games/'.$game['game'].'/gamefiles')->assertOk()->assertDontSee('action="'.url($restore).'"', false);
        $this->postJson('/tags/delete/game/'.$foreign['game'].'/'.$tag, $token)->assertNotFound();
        $this->postJson('/games/'.$foreign['game'].'/credit/'.$credit.'/delete', $token)->assertNotFound();
        $this->post($deleteTag, $token)->assertRedirect();
        $this->post($deleteCredit, $token)->assertRedirect();
        $this->assertDatabaseMissing('tag_relations', ['tag_id' => $tag, 'content_id' => $game['game']]);
        $this->assertDatabaseMissing('user_credits', ['id' => $credit]);

        $this->actingAs($admin);
        $this->postJson('/games/'.$foreign['game'].'/gamefiles/delete/'.$game['file'], $token)->assertNotFound();
        $this->withSession(['_previous' => ['url' => url('/logo/get/8')]])
            ->post($restore, $token)->assertRedirect(route('gamefiles.index', [$game['game']]));
        $this->assertDatabaseHas('games_files', ['id' => $game['file'], 'forbidden' => 0]);
        $this->post($deleteLogo, $token)->assertRedirect();
        $this->assertSoftDeleted('logos', ['id' => $logo]);
        \Storage::disk('local')->assertExists('logos/csrf-fixture.png');
        $this->post($delete, $token)->assertRedirect();
        $this->assertSoftDeleted('games_files', ['id' => $game['file']]);
        \Storage::disk('local')->assertExists($foreignFilename);
        $this->assertDatabaseHas('games_files', ['id' => $foreign['file'], 'deleted_at' => null]);
    }

    public function test_forum_and_savegame_mutations_require_post_csrf_and_authorization(): void
    {
        $owner = ArchiveFixtures::account('csrf-forum-owner');
        $other = ArchiveFixtures::account('csrf-forum-other');
        $moderator = ArchiveFixtures::account('csrf-forum-mod', 'moderator');
        $admin = ArchiveFixtures::account('csrf-forum-admin', 'admin');
        $banned = ArchiveFixtures::account('csrf-forum-banned', 'moderator', true);
        $role = DB::table('user_roles')->where('name', 'moderator')->value('id');
        foreach (['admin-board', 'mod-threads'] as $name) {
            $permission = DB::table('user_permissions')->insertGetId(['name' => $name]);
            DB::table('user_permission_role')->insert(['role_id' => $role, 'permission_id' => $permission]);
        }
        $cat = DB::table('board_cats')->insertGetId(['order' => 1, 'title' => 'Fixture category', 'desc' => 'Fixture', 'last_user_id' => $owner->id, 'last_created_at' => now(), 'created_at' => now()]);
        $thread = DB::table('board_threads')->insertGetId(['cat_id' => $cat, 'user_id' => $owner->id, 'title' => 'Fixture thread', 'closed' => 0, 'pinned' => 0, 'last_user_id' => $owner->id, 'last_created_at' => now(), 'created_at' => now()]);
        DB::table('board_posts')->insert(['cat_id' => $cat, 'thread_id' => $thread, 'user_id' => $owner->id, 'content_md' => 'Fixture post', 'content_html' => '<p>Fixture post</p>', 'created_at' => now()]);
        $game = ArchiveFixtures::game($owner);
        $save = ArchiveFixtures::savegame($owner, $game['file']);
        $foreignSave = ArchiveFixtures::savegame($other, $game['file']);
        $up = '/board/cat/'.$cat.'/up';
        $down = '/board/cat/'.$cat.'/down';
        $close = '/board/thread/'.$thread.'/switchclosestate/1';
        $reopen = '/board/thread/'.$thread.'/switchclosestate/0';
        $delete = '/savegames/manager/save/'.$save.'/delete';
        $token = ['_token' => 'fixture-csrf-token'];
        $this->actingAs($moderator)->withSession($token);
        $this->enforceCsrf();

        foreach ([$up, $down, $close, $reopen, $delete] as $path) {
            $this->get($path)->assertStatus(405);
            $this->head($path)->assertStatus(405);
            $this->postJson($path)->assertStatus(419);
            $this->postJson($path, ['_token' => 'wrong'])->assertStatus(419);
        }
        $this->assertDatabaseHas('board_cats', ['id' => $cat, 'order' => 1]);
        $this->assertDatabaseHas('board_threads', ['id' => $thread, 'closed' => 0]);
        $this->assertDatabaseHas('games_savegames', ['id' => $save, 'user_id' => $owner->id]);

        $this->get('/board/create')->assertOk()->assertSee('action="'.url($up).'"', false)->assertSee('action="'.url($down).'"', false);
        $this->get('/board/thread/'.$thread.'?page=1')->assertOk()->assertSee('action="'.url($close).'"', false);
        $this->actingAs($owner)->get('/board/thread/'.$thread.'?page=1')->assertOk()->assertDontSee('action="'.url($close).'"', false);
        foreach ([$up, $down, $close, $reopen] as $path) {
            $this->postJson($path, $token)->assertForbidden();
        }
        $this->actingAs($banned)->postJson($close, $token)->assertForbidden();
        $this->actingAs($moderator)->postJson('/board/cat/'.$cat.'/invalid', $token)->assertNotFound();
        $this->postJson('/board/thread/'.$thread.'/switchclosestate/invalid', $token)->assertNotFound();
        $this->post($up, $token)->assertRedirect(route('board.cat.create'));
        $this->assertDatabaseHas('board_cats', ['id' => $cat, 'order' => 2]);
        $this->post($down, $token)->assertRedirect(route('board.cat.create'));
        $this->assertDatabaseHas('board_cats', ['id' => $cat, 'order' => 1]);
        $this->post($close, $token)->assertRedirect(route('board.thread.show', [$thread]));
        $this->assertDatabaseHas('board_threads', ['id' => $thread, 'closed' => 1]);
        $this->get('/board/thread/'.$thread.'?page=1')->assertOk()->assertSee('action="'.url($reopen).'"', false);
        $this->post($reopen, $token)->assertRedirect(route('board.thread.show', [$thread]));
        $this->assertDatabaseHas('board_threads', ['id' => $thread, 'closed' => 0]);

        foreach ([$other, $admin, $moderator] as $account) {
            $this->actingAs($account)->postJson($delete, $token)->assertNotFound();
        }
        $this->actingAs($owner)->get('/savegames/manager/game/'.$game['file'])->assertOk()
            ->assertSee('action="'.url($delete).'"', false)
            ->assertDontSee('action="'.url('/savegames/manager/save/'.$foreignSave.'/delete').'"', false);
        $this->get('/savegames/manager/save/'.$save.'/download')->assertOk()->assertSee('synthetic-save-data');
        $this->withSession(['_previous' => ['url' => url('/logo/get/8')]])
            ->post($delete, $token)->assertRedirect('/savegames/manager/game/'.$game['file']);
        $this->assertDatabaseMissing('games_savegames', ['id' => $save]);
        $this->assertDatabaseHas('games_savegames', ['id' => $foreignSave, 'user_id' => $other->id]);
        $this->postJson($delete, $token)->assertNotFound();
    }

    public function test_debug_controls_only_mutate_isolated_fixtures_with_post_and_csrf(): void
    {
        $admin = ArchiveFixtures::account('csrf-debug-admin', 'admin');
        $member = ArchiveFixtures::account('csrf-debug-member');
        $banned = ArchiveFixtures::account('csrf-debug-banned', 'admin', true);
        $role = DB::table('user_roles')->where('name', 'admin')->value('id');
        $permission = DB::table('user_permissions')->insertGetId(['name' => 'admin-user']);
        DB::table('user_permission_role')->insert(['role_id' => $role, 'permission_id' => $permission]);
        $game = ArchiveFixtures::game($member);
        DB::table('player_feedback')->insert([
            'id' => 1, 'gamefile_id' => $game['file'], 'user_id' => $member->id,
            'issue_desc' => 'Synthetic fixture', 'known_patches' => '', 'steps_to' => '',
            'savegame_slot' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $token = ['_token' => 'fixture-csrf-token'];
        $this->actingAs($admin)->withSession($token);
        $this->enforceCsrf();

        foreach (['/data/on', '/data/off'] as $path) {
            $this->get($path)->assertStatus(405);
            $this->head($path)->assertStatus(405);
            $this->postJson($path)->assertStatus(419);
            $this->postJson($path, ['_token' => 'wrong'])->assertStatus(419);
        }
        $this->assertDatabaseHas('player_feedback', ['id' => 1, 'savegame_slot' => 0]);
        $this->actingAs($member)->postJson('/data/on', $token)->assertForbidden();
        $this->getJson('/data/onoff')->assertForbidden();
        $this->actingAs($banned)->postJson('/data/on', $token)->assertForbidden();
        $this->actingAs($admin);
        $this->app->instance('env', 'local');
        try {
            $this->postJson('/data/on', $token)->assertNotFound();
            $this->postJson('/data/off', $token)->assertNotFound();
            $this->getJson('/data/onoff')->assertNotFound();
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseHas('player_feedback', ['id' => 1, 'savegame_slot' => 0]);
        $this->post('/data/on', $token)->assertOk()
            ->assertSee('action="'.url('/data/off').'"', false)->assertSee('name="_token"', false);
        $this->assertDatabaseHas('player_feedback', ['id' => 1, 'savegame_slot' => 1]);
        $this->get('/data/onoff')->assertOk()->assertContent('1')->assertHeader('Cache-Control', 'no-store, private');
        $this->post('/data/off', $token)->assertOk();
        $this->assertDatabaseHas('player_feedback', ['id' => 1, 'savegame_slot' => 0]);
        $this->get('/data/onoff')->assertOk()->assertContent('0');
    }

    public function test_playtime_placeholder_is_explicit_and_never_accepts_get_writes(): void
    {
        $owner = ArchiveFixtures::account('csrf-playtime-owner');
        $game = ArchiveFixtures::game($owner);
        $base = '/playtime/game/'.$game['game'];
        $this->enforceCsrf();
        $this->withSession(['_token' => 'fixture-csrf-token']);
        $this->getJson('/playtime')->assertUnauthorized();
        $this->postJson($base.'/store', ['_token' => 'fixture-csrf-token'])->assertUnauthorized();
        $this->actingAs($owner);
        foreach (['/playtime', $base, $base.'/add'] as $path) {
            $this->getJson($path)->assertStatus(501);
        }
        $this->get($base.'/store')->assertStatus(405);
        $this->head($base.'/store')->assertStatus(405);
        $this->postJson($base.'/store')->assertStatus(419);
        $this->postJson($base.'/store', ['_token' => 'wrong'])->assertStatus(419);
        $this->postJson($base.'/store', ['_token' => 'fixture-csrf-token'])->assertStatus(501);
    }

}
