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
        $this->actingAs($user)->get('/')->assertForbidden()->assertSee(__('app.account_suspended'))
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('action="'.url('/logout').'"',false);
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
        $this->postJson('/reports/close/'.$id)->assertUnauthorized();
        $this->actingAs($other)->postJson('/reports/close/'.$id)->assertForbidden();
        $this->actingAs($reporter)->postJson('/reports/close/'.$id)->assertForbidden();
        $this->assertDatabaseHas('user_reports', ['id' => $id, 'closed' => 0]);
        $this->actingAs($mod)->post('/reports/close/'.$id)->assertRedirect();
        $this->assertDatabaseHas('user_reports', ['id' => $id, 'closed' => 1, 'closed_user_id' => $mod->id]);
        $this->post('/reports/open/'.$id)->assertRedirect();
        $this->assertDatabaseHas('user_reports', ['id' => $id, 'closed' => 0]);
        $this->actingAs($reporter)->postJson('/reports/add/game/999999999', ['msg' => 'Invalid target'])->assertNotFound();
        $path = '/reports/add/game/'.$game['game'];
        $this->get($path)->assertOk()->assertSee('rm-report-layout', false)->assertSee('for="msg"', false);
        $invalid = str_repeat('x', 5001);
        $this->from($path)->post($path, ['msg'=>$invalid])->assertRedirect($path)->assertSessionHasErrors('msg');
        $this->get($path)->assertOk()->assertSee('id="msg-error"', false)->assertSee($invalid);
        $this->post($path, ['msg' => 'Valid report'])->assertRedirect();
        $this->assertDatabaseHas('user_reports', ['user_id' => $reporter->id, 'reason' => 'Valid report']);
    }

    public function test_game_moderation_note_is_validated_private_and_independent_of_report_status(): void
    {
        $reporter = ArchiveFixtures::account('game-note-reporter');
        $other = ArchiveFixtures::account('game-note-other');
        $mod = ArchiveFixtures::account('game-note-mod','moderator');
        $limited = ArchiveFixtures::account('game-note-limited','limited');
        $banned = ArchiveFixtures::account('game-note-banned','moderator',true);
        $this->permission('moderator','admin-games');
        $this->permission('limited','admin-comments');
        $game = ArchiveFixtures::game($reporter);
        $id = ArchiveFixtures::report($reporter,$game['game']);
        $second = ArchiveFixtures::report($reporter,$game['game']);
        $nonGame = DB::table('user_reports')->insertGetId([
            'user_id'=>$reporter->id,'content_type'=>'comment','content_id'=>999999999,
            'reason'=>'Synthetic unrelated report','closed'=>0,'closed_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
        ]);
        $path='/reports/remark/'.$id;
        $note='Synthetic internal <script>privateNote()</script>';
        $before=(array)DB::table('user_reports')->where('id',$id)->sole();
        $this->postJson($path,['closed_remarks'=>$note])->assertUnauthorized();
        foreach ([$reporter,$other,$limited,$banned] as $actor) {
            $this->actingAs($actor)->postJson($path,['closed_remarks'=>$note])->assertForbidden()
                ->assertHeader('Cache-Control','no-store, private');
        }
        $this->assertEquals($before,(array)DB::table('user_reports')->where('id',$id)->sole());
        $this->actingAs($mod)->postJson('/reports/remark/'.$nonGame,['closed_remarks'=>$note])->assertNotFound();
        $this->postJson('/reports/remark/999999999',['closed_remarks'=>$note])->assertNotFound();
        foreach (['de','en','es'] as $locale) {
            DB::table('user_settings')->where('user_id',$mod->id)->update(['language'=>$locale]);
            $this->actingAs($mod->fresh())->get('/reports')->assertOk()
                ->assertHeader('Cache-Control','no-store, private')
                ->assertSee(__('reports.internal_note',[],$locale))
                ->assertSee('for="report-note-'.$id.'"',false)->assertSee('action="'.url($path).'"',false);
        }
        foreach ([[],['closed_remarks'=>['invalid']],['closed_remarks'=>str_repeat('x',5001)]] as $input) {
            $this->postJson($path,$input)->assertUnprocessable();
        }
        $this->from('/reports')->post($path,['closed_remarks'=>str_repeat('x',5001)])
            ->assertRedirect('/reports')->assertSessionHasErrorsIn('reportNote'.$id,'closed_remarks');
        $this->get('/reports')->assertOk()
            ->assertSee('id="report-note-'.$id.'-error"',false)
            ->assertDontSee('id="report-note-'.$second.'-error"',false);
        $this->assertEquals($before,(array)DB::table('user_reports')->where('id',$id)->sole());

        $maxNote=str_repeat('ä',5000);
        $this->post($path,['closed_remarks'=>$maxNote])->assertRedirect('/reports');
        $this->assertDatabaseHas('user_reports',['id'=>$id,'closed_remarks'=>$maxNote]);
        $this->post($path,['closed_remarks'=>$note,'closed'=>1,'user_id'=>$other->id])
            ->assertRedirect('/reports');
        $this->assertDatabaseHas('user_reports',['id'=>$id,'closed'=>0,'closed_remarks'=>$note,
            'closed_user_id'=>$mod->id,'user_id'=>$reporter->id,'reason'=>'Synthetic report']);
        $this->assertDatabaseHas('user_reports',['id'=>$second,'closed_remarks'=>null]);
        $this->get('/reports')->assertOk()->assertSee($note)->assertDontSee('<script>privateNote()',false);
        $this->post('/reports/close/'.$id)->assertRedirect();
        $this->post($path,['closed_remarks'=>'Updated synthetic internal note'])->assertRedirect();
        $this->assertDatabaseHas('user_reports',['id'=>$id,'closed'=>1,'closed_remarks'=>'Updated synthetic internal note']);
        $this->post('/reports/open/'.$id)->assertRedirect();
        $this->assertDatabaseHas('user_reports',['id'=>$id,'closed'=>0,'closed_remarks'=>'Updated synthetic internal note']);
        $this->actingAs($reporter)->get('/reports')->assertOk()
            ->assertSee('Synthetic report')->assertDontSee('Updated synthetic internal note')
            ->assertDontSee('action="'.url($path).'"',false);
        $headers=$this->token($reporter);
        $result=$this->getJson('/api/v3/reports',$headers)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')->assertDontSee('Updated synthetic internal note')->json('data');
        $own=collect($result)->firstWhere('id',$id);
        $this->assertArrayHasKey('closed_remarks',$own);
        $this->assertNull($own['closed_remarks']);
        $this->assertSame(0,(int)$own['closed']);
        $this->actingAs($other)->get('/reports')->assertOk()->assertDontSee('Updated synthetic internal note');
        $this->actingAs($mod)->get('/reports')->assertOk()->assertSee('Updated synthetic internal note');
        $this->post($path,['closed_remarks'=>''])->assertRedirect();
        $this->assertDatabaseHas('user_reports',['id'=>$id,'closed'=>0,'closed_remarks'=>null]);
    }

    public function test_report_overview_paginates_without_disclosing_other_members_reports(): void
    {
        $owner = ArchiveFixtures::account('reports-list-owner');
        $other = ArchiveFixtures::account('reports-list-other');
        $game = ArchiveFixtures::game($owner);
        $this->actingAs($owner)->get('/reports')->assertOk()->assertSee('data-state="empty"', false);
        for ($i=0; $i<26; $i++) {
            $id = ArchiveFixtures::report($owner, $game['game']);
            DB::table('user_reports')->where('id', $id)->update(['reason'=>'Owner report '.$i]);
        }
        $foreign = ArchiveFixtures::report($other, $game['game']);
        DB::table('user_reports')->where('id', $foreign)->update(['reason'=>'Foreign confidential fixture']);
        $response = $this->get('/reports')->assertOk()->assertSee('rm-report-card', false)
            ->assertDontSee('Foreign confidential fixture')->assertDontSee('/reports/close/', false);
        $this->assertSame(26, $response->viewData('reports')->total());
        $this->assertCount(25, $response->viewData('reports'));
        $this->get('/reports?page=2')->assertOk()->assertSee('Owner report 0')->assertDontSee('Foreign confidential fixture');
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

    public function test_report_targets_and_moderation_require_access_to_private_context(): void
    {
        $admin = ArchiveFixtures::account('report-context-admin', 'admin');
        $mod = ArchiveFixtures::account('report-context-mod', 'moderator');
        $limited = ArchiveFixtures::account('report-context-limited', 'limited');
        $other = ArchiveFixtures::account('report-context-other');
        $this->permission('admin', 'admin-user');
        $this->permission('limited', 'admin-comments');

        $this->actingAs($admin)->post('/events', [
            'title' => 'Private fixture event', 'desc' => 'Fixture description',
            'start' => now()->addDays(2)->toDateTimeString(), 'end' => now()->addDays(3)->toDateTimeString(),
            'slots' => 1, 'price' => 0, 'reg_allowed' => 'on',
            'reg_start' => now()->subDay()->toDateString(), 'reg_end' => now()->addDay()->toDateString(),
        ])->assertRedirect();
        $event = DB::table('events')->where('title', 'Private fixture event')->value('id');
        $draft = DB::table('news')->insertGetId([
            'title' => 'Private fixture news', 'news_md' => 'Draft', 'news_html' => '<p>Draft</p>',
            'news_category' => 'General', 'user_id' => $admin->id, 'approved' => 0,
        ]);
        $game = ArchiveFixtures::game($admin);
        $comments = [];
        foreach (['event' => $event, 'news' => $draft, 'game' => $game['game']] as $type => $id) {
            $comments[$type] = DB::table('comments')->insertGetId([
                'user_id' => $admin->id, 'content_id' => $id, 'content_type' => $type,
                'comment_md' => 'Fixture '.$type, 'comment_html' => '<p>Fixture '.$type.'</p>',
                'vote_up' => 0, 'vote_down' => 0, 'deleted' => 0, 'delete_reason' => '', 'created_at' => now(),
            ]);
        }

        $headers = $this->token($other);
        $this->actingAs($other);
        foreach (['event' => $event, 'news' => $draft] as $type => $id) {
            $this->postJson('/api/v3/reports', ['type' => $type, 'id' => $id, 'reason' => 'Private context'], $headers)->assertNotFound();
            $this->postJson('/api/v3/reports', ['type' => 'comment', 'id' => $comments[$type], 'reason' => 'Private context'], $headers)->assertNotFound();
            $this->postJson('/reports/content', ['content_type' => 'comment', 'content_id' => $comments[$type], 'reason' => 'Private context'])->assertNotFound();
        }
        $this->assertDatabaseCount('user_reports', 0);
        $this->actingAs($admin);
        $reports = [];
        foreach ($comments as $type => $commentId) {
            $this->post('/reports/content', ['content_type' => 'comment', 'content_id' => $commentId, 'reason' => 'Report '.$type.' fixture'])->assertRedirect();
            $reports[$type] = DB::table('user_reports')->where('content_type', 'comment')->where('content_id', $commentId)->value('id');
        }
        $this->actingAs($mod)->get('/reported/comments')->assertOk()->assertSee('Report news fixture')->assertSee('Report game fixture')->assertDontSee('Report event fixture');
        $this->postJson('/reported/comments/'.$reports['event'].'/status', ['closed' => '1'])->assertNotFound();
        $this->postJson('/reported/comments/'.$reports['event'].'/note', ['closed_remarks' => 'Unauthorized note'])->assertNotFound();
        $this->actingAs($limited)->get('/reported/comments')->assertOk()->assertSee('Report game fixture')->assertDontSee('Report news fixture')->assertDontSee('Report event fixture');
        $this->postJson('/reported/comments/'.$reports['news'].'/status', ['closed' => '1'])->assertNotFound();
        $this->assertDatabaseHas('user_reports', ['id' => $reports['event'], 'closed' => 0]);
        $this->actingAs($admin)->get('/reported/comments')->assertOk()->assertSee('Report event fixture')
            ->assertSee('for="report-note-'.$reports['event'].'"', false);
        $this->post('/reported/comments/'.$reports['event'].'/status', ['closed' => '1'])->assertRedirect();
        $this->assertDatabaseHas('user_reports', ['id' => $reports['event'], 'closed' => 1, 'closed_user_id' => $admin->id]);
    }

    public function test_moderation_note_web_validation_is_scoped_to_its_report(): void
    {
        $admin = ArchiveFixtures::account('note-web-admin', 'admin');
        $game = ArchiveFixtures::game($admin);
        $comment = DB::table('comments')->insertGetId([
            'user_id'=>$admin->id, 'content_id'=>$game['game'], 'content_type'=>'game',
            'comment_md'=>'Synthetic note context', 'comment_html'=>'<p>Synthetic note context</p>',
            'vote_up'=>0, 'vote_down'=>0, 'deleted'=>0, 'delete_reason'=>'', 'created_at'=>now(),
        ]);
        $ids = [];
        foreach (['First note fixture','Second note fixture'] as $reason) {
            $ids[] = DB::table('user_reports')->insertGetId([
                'user_id'=>$admin->id, 'content_type'=>'comment', 'content_id'=>$comment,
                'reason'=>$reason, 'closed'=>0, 'closed_at'=>now(), 'created_at'=>now(), 'updated_at'=>now(),
            ]);
        }
        [$id, $other] = $ids;
        $path = '/reported/comments';
        $note = $path.'/'.$id.'/note';
        $this->actingAs($admin)->get($path)->assertOk()->assertSee('for="report-note-'.$id.'"', false);
        $invalid = str_repeat('n', 5001);
        $this->from($path)->post($note, ['closed_remarks'=>$invalid], ['Accept'=>'text/html'])
            ->assertRedirect($path)->assertSessionHasErrorsIn('reportNote'.$id, 'closed_remarks');
        $this->get($path)->assertOk()
            ->assertSee('id="report-note-'.$id.'-error"', false)
            ->assertDontSee('id="report-note-'.$other.'-error"', false)->assertSee($invalid);
        $this->assertDatabaseHas('user_reports', ['id'=>$id, 'closed_remarks'=>null]);
        $this->post($note, ['closed_remarks'=>'Reviewed synthetic report'], ['Accept'=>'text/html'])->assertRedirect();
        $this->get($path)->assertOk()->assertSee('Reviewed synthetic report');
        $this->assertDatabaseHas('user_reports', ['id'=>$id, 'closed_remarks'=>'Reviewed synthetic report']);
        $this->assertDatabaseHas('user_reports', ['id'=>$other, 'closed_remarks'=>null]);
        $this->postJson($note, ['closed_remarks'=>$invalid])->assertUnprocessable();
    }

    public function test_savegame_manager_is_owner_only_and_handles_unparseable_data(): void
    {
        $owner = ArchiveFixtures::account('save-owner');
        $other = ArchiveFixtures::account('save-other');
        $game = ArchiveFixtures::game($owner);
        $save = ArchiveFixtures::savegame($owner, $game['file']);
        $this->actingAs($other)->getJson('/savegames/manager/save/'.$save.'/download')->assertNotFound();
        $this->postJson('/savegames/manager/save/'.$save.'/delete')->assertNotFound();
        $this->assertDatabaseHas('games_savegames', ['id' => $save, 'user_id' => $owner->id]);
        $this->get('/savegames/manager')->assertOk()->assertSee(__('savegames_ui.empty'))->assertDontSee('class="card rm-savegame-version"',false);
        $this->actingAs($owner)->get('/savegames/manager')->assertOk()->assertSee('class="card rm-savegame-version"',false)
            ->assertSee('Synthetic Public Game');
        $path = '/savegames/manager/game/'.$game['file'];
        $this->get($path)->assertOk()->assertSee('class="card rm-savegame-slot"',false)
            ->assertSee(__('savegames_ui.metadata_unavailable'))->assertSee('for="file"',false)
            ->assertSee('for="slot"',false);
        $this->get('/savegames/manager/save/'.$save.'/download')->assertOk();
        $this->post('/savegame/manager/save/upload',['gamefile_id'=>$game['file'],'slot'=>2],['Accept'=>'text/html'])
            ->assertRedirect($path)->assertSessionHasErrors('file');
        $this->get($path)->assertOk()->assertSee('id="savegame-file-error"',false)
            ->assertSee('value="2" selected',false);
        $this->assertDatabaseMissing('games_savegames',['gamefile_id'=>$game['file'],'user_id'=>$owner->id,'slot_id'=>2]);
        $this->get('/savegames/manager/save/'.$save.'/download')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('synthetic-save-data');
        $this->post('/savegames/manager/save/'.$save.'/delete')->assertRedirect();
        $this->assertDatabaseMissing('games_savegames', ['id' => $save]);
        $this->get($path)->assertOk()->assertSee(__('savegames_ui.empty_version'));
        $this->get('/savegames/manager')->assertOk()->assertSee(__('savegames_ui.empty'));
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
