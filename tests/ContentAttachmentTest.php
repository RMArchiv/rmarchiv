<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ContentAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private function grant(string $role, string $permission): void
    {
        $roleId = DB::table('user_roles')->where('name', $role)->value('id');
        $id = DB::table('user_permissions')->where('name', $permission)->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name' => $permission]);
        DB::table('user_permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
    }

    private function upload(string $context): string
    {
        return $this->postJson('/attachment/content/'.$context, [
            'upload' => UploadedFile::fake()->image('fixture.png', 16, 16),
        ])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('url');
    }

    public function test_news_media_follows_current_publication_and_reference(): void
    {
        $author = ArchiveFixtures::account('content-news-author');
        $other = ArchiveFixtures::account('content-news-other');
        $moderator = ArchiveFixtures::account('content-news-editor', 'moderator');
        $this->grant('moderator', 'approve-news');
        $this->grant('moderator', 'edit-news');
        $this->postJson('/attachment/content/news')->assertUnauthorized();
        $this->actingAs($author)->get('/news/create')->assertOk()
            ->assertSee('data-upload-url="/attachment/content/news"', false);
        $url = $this->upload('news');
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($moderator)->get($url)->assertNotFound();
        $this->actingAs($other)->get($url)->assertNotFound();
        $data = ['title' => 'Private news image fixture', 'cat' => 'General', 'msg' => '![Fixture]('.$url.')'];
        $this->postJson('/news', $data)->assertNotFound();
        $this->assertDatabaseCount('news', 0);
        $this->actingAs($author)->post('/news', $data)->assertRedirect();
        $id = DB::table('news')->where('title', $data['title'])->value('id');
        $this->assertDatabaseHas('content_attachments', ['filename' => basename($url), 'news_id' => $id, 'report_id' => null]);
        $this->get('/news/'.$id)->assertOk()->assertSee($url, false);
        $this->get($url)->assertOk();
        Auth::logout();
        $this->get($url)->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->actingAs($moderator)->get($url)->assertOk();
        $this->get('/news/'.$id.'/edit')->assertOk()->assertSee('data-upload-url="/attachment/content/news"', false);
        $this->post('/news/'.$id.'/approve/1')->assertRedirect();
        Auth::logout();
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $this->head($url)->assertOk();
        $this->getJson('/api/v3/news/'.$id)->assertOk()->assertJsonPath('data.news_md', $data['msg']);
        $this->actingAs($moderator)->post('/news/'.$id.'/approve/0')->assertRedirect();
        Auth::logout();
        $this->get($url)->assertNotFound();
        $this->actingAs($moderator)->put('/news/'.$id, [...$data, 'msg' => 'Removed image'])->assertRedirect();
        $this->get($url)->assertNotFound();
        $this->put('/news/'.$id, $data)->assertRedirect();
        $this->get($url)->assertOk();
        $this->delete('/news/'.$id)->assertRedirect();
        $this->get($url)->assertNotFound();
        Storage::disk('content_attachments')->assertExists('images/'.basename($url));
        Storage::disk('local')->assertMissing('attachments/'.basename($url));
    }

    public function test_report_media_is_visible_only_to_owner_and_responsible_moderation(): void
    {
        $owner = ArchiveFixtures::account('content-report-owner');
        $other = ArchiveFixtures::account('content-report-other');
        $admin = ArchiveFixtures::account('content-report-unrelated-admin', 'admin');
        $moderator = ArchiveFixtures::account('content-report-moderator', 'game-reviewer');
        $banned = ArchiveFixtures::account('content-report-banned', 'member', true);
        $this->grant('game-reviewer', 'admin-games');
        $game = ArchiveFixtures::game($owner);
        $path = '/reports/add/game/'.$game['game'];
        $this->actingAs($banned)->postJson('/attachment/content/report', [
            'upload' => UploadedFile::fake()->image('fixture.png'),
        ])->assertForbidden();
        $this->actingAs($owner)->get($path)->assertOk()->assertSee('data-upload-url="/attachment/content/report"', false);
        $url = $this->upload('report');
        $this->get($url)->assertOk();
        $this->actingAs($moderator)->get($url)->assertNotFound();
        $this->actingAs($other)->postJson($path, ['msg' => '![Fixture]('.$url.')'])->assertNotFound();
        $this->assertDatabaseCount('user_reports', 0);
        $this->actingAs($owner)->postJson('/news', [
            'title' => 'Wrong context', 'cat' => 'General', 'msg' => '![Fixture]('.$url.')',
        ])->assertNotFound();
        $this->assertDatabaseCount('news', 0);
        $this->post($path, ['msg' => '![Fixture]('.$url.')'])->assertRedirect();
        $id = DB::table('user_reports')->where('user_id', $owner->id)->value('id');
        $this->assertDatabaseHas('content_attachments', ['filename' => basename($url), 'report_id' => $id, 'news_id' => null]);
        $this->get($url)->assertOk();
        $this->actingAs($moderator)->get($url)->assertOk();
        $this->actingAs($admin)->get($url)->assertNotFound();
        $this->actingAs($other)->get($url)->assertNotFound();
        Auth::logout();
        $this->get($url)->assertNotFound();
        $this->actingAs($owner)->postJson($path, ['msg' => 'Reuse '.$url])->assertNotFound();
        $this->assertDatabaseCount('user_reports', 1);
        $this->get('/storage/attachments/'.basename($url))->assertNotFound();
        $draft = $this->upload('report');
        DB::table('content_attachments')->where('filename', basename($draft))->update(['created_at' => now()->subHours(25)]);
        $this->get($draft)->assertNotFound();
        $this->postJson($path, ['msg' => 'Expired '.$draft])->assertNotFound();
        $this->assertDatabaseCount('user_reports', 1);
    }

    public function test_game_description_media_follows_catalog_and_explicit_editor_access(): void
    {
        $editor = ArchiveFixtures::account('content-game-editor', 'game-media-editor');
        $member = ArchiveFixtures::account('content-game-viewer');
        $other = ArchiveFixtures::account('content-game-other-editor', 'game-media-editor');
        $this->grant('game-media-editor', 'create-games');
        \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
        $fixture = ArchiveFixtures::game($editor);
        $game = \App\Models\Game::findOrFail($fixture['game']);
        $path = '/games/'.$game->id;
        $this->actingAs($member)->postJson('/attachment/content/game', [
            'upload' => UploadedFile::fake()->image('fixture.png'),
        ])->assertForbidden();
        $this->actingAs($editor)->get($path.'/edit')->assertOk()
            ->assertSee('data-upload-url="/attachment/content/game"', false);
        $this->get('/games/create')->assertOk()->assertSee('data-upload-url="/attachment/content/game"', false);
        $url = $this->upload('game');
        $this->get($url)->assertOk();
        $data = ['title' => 'Fixture game with image', 'subtitle' => '', 'maker' => $game->maker_id,
            'language' => 'en', 'license' => $game->license_id, 'websiteurl' => '', 'youtube' => '',
            'atelier_id' => 0, 'releasedate_year' => 2000, 'releasedate_month' => 1,
            'releasedate_day' => 1, 'msg' => '![Fixture]('.$url.')'];
        $this->actingAs($other)->putJson($path, $data)->assertNotFound();
        $this->assertDatabaseHas('games', ['id' => $game->id, 'title' => $game->title]);
        $this->actingAs($editor)->put($path, $data)->assertRedirect();
        $this->assertDatabaseHas('content_attachments', ['filename' => basename($url), 'game_id' => $game->id]);
        Auth::logout();
        $this->get($url)->assertOk();
        $this->getJson('/api/v3/games/'.$game->id)->assertOk()->assertJsonPath('data.description_md', $data['msg']);
        DB::table('games')->where('id', $game->id)->update(['nsfw' => 1]);
        $this->get($url)->assertNotFound();
        $this->actingAs($member)->get($url)->assertNotFound();
        $this->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get($url)->assertOk();
        DB::table('games')->where('id', $game->id)->update(['is_banned' => 1]);
        $this->get($url)->assertNotFound();
        $this->actingAs($other)->get($url)->assertOk();
        DB::table('games')->where('id', $game->id)->update(['deleted_at' => now()]);
        $this->get($url)->assertNotFound();
        $this->get($path.'/edit')->assertNotFound();
        DB::table('games')->where('id', $game->id)->delete();
        $this->actingAs($editor)->get($url)->assertNotFound();
        $this->assertDatabaseHas('content_attachments', ['filename' => basename($url), 'game_id' => null]);
        $this->assertNotNull(DB::table('content_attachments')->where('filename', basename($url))->value('bound_at'));
        Storage::disk('content_attachments')->assertExists('images/'.basename($url));
        $new = $this->upload('game');
        $this->post('/games', [...$data, 'title' => 'Created image game', 'developer' => 'Synthetic developer',
            'msg' => '![Fixture]('.$new.')'])->assertRedirect();
        $id = DB::table('games')->where('title', 'Created image game')->value('id');
        $this->assertDatabaseHas('content_attachments', ['filename' => basename($new), 'game_id' => $id]);
        $this->postJson('/games', [...$data, 'title' => 'Rebound deleted media', 'developer' => 'Synthetic developer'])
            ->assertNotFound();
        $this->assertDatabaseMissing('games', ['title' => 'Rebound deleted media']);
    }

    public function test_event_description_images_follow_event_permission_and_current_reference(): void
    {
        $editor = ArchiveFixtures::account('content-event-editor', 'event-media-editor');
        $otherEditor = ArchiveFixtures::account('content-event-other-editor', 'event-media-editor');
        $member = ArchiveFixtures::account('content-event-viewer');
        $this->grant('event-media-editor', 'admin-user');
        $this->actingAs($member)->postJson('/attachment/content/event', [
            'upload' => UploadedFile::fake()->image('fixture.png'),
        ])->assertForbidden();
        $this->actingAs($editor)->get('/events/create')->assertOk()
            ->assertSee('data-upload-url="/attachment/content/event"', false);
        $url = $this->upload('event');
        $this->get($url)->assertOk();
        $this->actingAs($otherEditor)->get($url)->assertNotFound();
        $data = ['title' => 'Event attachment fixture', 'desc' => '![Fixture]('.$url.')',
            'start' => now()->addDays(2)->toDateTimeString(), 'end' => now()->addDays(3)->toDateTimeString(),
            'slots' => 0, 'price' => 0, 'reg_start' => now()->subDay()->toDateString(),
            'reg_end' => now()->addDay()->toDateString()];
        $this->postJson('/events', $data)->assertNotFound();
        $this->assertDatabaseCount('events', 0);
        $this->actingAs($editor)->post('/events', $data)->assertRedirect();
        $id = DB::table('events')->where('title', $data['title'])->value('id');
        $this->assertDatabaseHas('content_attachments', ['filename' => basename($url), 'event_id' => $id]);
        $this->get('/events/'.$id)->assertOk()->assertSee($url, false);
        $this->get('/events/'.$id.'/edit')->assertOk()->assertSee('data-upload-url="/attachment/content/event"', false);
        $this->actingAs($otherEditor)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($member)->get($url)->assertNotFound();
        Auth::logout();
        $this->get($url)->assertNotFound();
        $this->actingAs($editor)->put('/events/'.$id, [...$data, 'desc' => 'Removed'])->assertRedirect();
        $this->get($url)->assertNotFound();
        $this->put('/events/'.$id, $data)->assertRedirect();
        $this->get($url)->assertOk();
        DB::table('events')->where('id', $id)->delete();
        $this->get($url)->assertNotFound();
        $this->postJson('/events', $data)->assertNotFound();
        Storage::disk('content_attachments')->assertExists('images/'.basename($url));
    }

    public function test_comment_media_follows_parent_and_moderation_in_web_and_api(): void
    {
        $author = ArchiveFixtures::account('content-comment-author', 'media-commenter');
        $other = ArchiveFixtures::account('content-comment-other', 'media-commenter');
        $moderator = ArchiveFixtures::account('content-comment-moderator', 'media-comment-moderator');
        $this->grant('media-commenter', 'create-game-comments');
        $this->grant('media-comment-moderator', 'admin-comments');
        \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
        $game = ArchiveFixtures::game($author);
        $this->actingAs($author)->get('/games/'.$game['game'])->assertOk()
            ->assertSee('data-upload-url="/attachment/content/comment"', false);
        $url = $this->upload('comment');
        $data = ['content_type' => 'game', 'content_id' => $game['game'], 'msg' => '![Fixture]('.$url.')'];
        $this->actingAs($other)->postJson('/comment', $data)->assertNotFound();
        $this->assertDatabaseCount('comments', 0);
        $this->actingAs($author)->post('/comment', $data)->assertRedirect();
        $id = DB::table('comments')->where('comment_md', $data['msg'])->value('id');
        $this->assertDatabaseHas('content_attachments', ['filename' => basename($url), 'comment_id' => $id]);
        Auth::logout();
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/v3/comments?type=game&id='.$game['game'])->assertOk()->assertJsonPath('data.0.comment_md', $data['msg']);
        $this->actingAs($moderator)->post('/comment/delete/'.$id, ['reason' => 'Fixture moderation'])->assertRedirect();
        $this->get($url)->assertNotFound();
        $this->post('/comment/restore/'.$id)->assertRedirect();
        Auth::logout();
        $this->get($url)->assertOk();
        DB::table('games')->where('id', $game['game'])->update(['nsfw' => 1]);
        $this->get($url)->assertNotFound();
        $this->actingAs($author)->get($url)->assertNotFound();
        $this->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get($url)->assertOk();
        DB::table('games')->where('id', $game['game'])->update(['is_banned' => 1]);
        $this->get($url)->assertNotFound();
        DB::table('games')->where('id', $game['game'])->update(['is_banned' => 0, 'nsfw' => 0]);
        $apiUrl = $this->upload('comment');
        $token = str_repeat('c', 64);
        DB::table('users')->where('id', $author->id)->update(['api_token' => hash('sha256', $token)]);
        Auth::logout();
        $this->postJson('/api/v3/comments', ['type' => 'game', 'id' => $game['game'],
            'comment' => '![Fixture]('.$apiUrl.')'], ['Authorization' => 'Bearer '.$token])->assertCreated();
        $this->get($apiUrl)->assertOk();
        DB::table('comments')->where('id', $id)->update(['deleted_at' => now()]);
        $this->get($url)->assertNotFound();
    }

    public function test_list_media_is_public_only_after_owner_saves_and_cannot_rebind(): void
    {
        $author = ArchiveFixtures::account('content-list-owner');
        $other = ArchiveFixtures::account('content-list-other');
        $this->actingAs($author)->get('/lists/create')->assertOk()
            ->assertSee('data-upload-url="/attachment/content/list"', false);
        $url = $this->upload('list');
        $data = ['title' => 'Image list fixture', 'desc' => '![Fixture]('.$url.')'];
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->postJson('/lists/create', $data)->assertNotFound();
        $this->assertDatabaseCount('user_lists', 0);
        $this->actingAs($author)->post('/lists/create', $data)->assertRedirect();
        $id = DB::table('user_lists')->where('title', $data['title'])->value('id');
        $this->assertDatabaseHas('content_attachments', ['filename' => basename($url), 'list_id' => $id]);
        Auth::logout();
        $this->get('/lists/'.$author->id.'/show/'.$id)->assertOk()->assertSee($url, false);
        $this->get($url)->assertOk();
        $this->getJson('/api/v3/lists/'.$id)->assertOk()->assertJsonPath('data.desc_md', $data['desc']);
        $this->actingAs($author)->post('/lists/'.$id.'/visibility',['visibility'=>'private'])->assertRedirect();
        $this->get($url)->assertOk();
        $this->actingAs($other)->get($url,['If-None-Match'=>'*','Range'=>'bytes=0-9'])->assertNotFound()
            ->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('ETag');
        $this->head($url)->assertNotFound()->assertHeader('Cache-Control','no-store, private');
        $this->actingAs($author)->post('/lists/'.$id.'/visibility',['visibility'=>'public','confirm'=>'1'])->assertRedirect();
        $this->actingAs($other)->get($url)->assertOk();
        $this->actingAs($author);
        $edit = '/lists/'.$id.'/edit';
        $revision = \App\Services\CollectionMetadata::revision(\App\Models\UserList::findOrFail($id));
        $this->get($edit)->assertOk()->assertSee('data-upload-url="/attachment/content/list"',false);
        $newImage = $this->upload('list');
        $this->post($edit,['title'=>$data['title'],'desc'=>$data['desc']."\n\n![Second](".$newImage.")",'revision'=>$revision])->assertRedirect();
        $this->assertDatabaseHas('content_attachments',['filename'=>basename($newImage),'list_id'=>$id]);
        $this->actingAs($other)->get($newImage)->assertOk();
        $this->actingAs($author);
        $revision = \App\Services\CollectionMetadata::revision(\App\Models\UserList::findOrFail($id));
        $this->post($edit,$data+['revision'=>$revision])->assertRedirect();
        $this->actingAs($other)->get($newImage)->assertNotFound();
        $this->actingAs($author)->postJson('/lists/create', $data)->assertNotFound();
        $token = str_repeat('l', 64);
        DB::table('users')->where('id', $author->id)->update(['api_token' => hash('sha256', $token)]);
        Auth::logout();
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->putJson('/api/v3/users/me/lists/'.$id, ['desc' => 'Removed'], $headers)->assertOk();
        $this->get($url)->assertNotFound();
        $this->putJson('/api/v3/users/me/lists/'.$id, ['desc' => $data['desc']], $headers)->assertOk();
        $this->get($url)->assertOk();
        $this->deleteJson('/api/v3/users/me/lists/'.$id, [], $headers)->assertOk();
        $this->actingAs($author)->get($url)->assertNotFound();
        $this->postJson('/lists/create', $data)->assertNotFound();
        Storage::disk('content_attachments')->assertExists('images/'.basename($url));
    }
}
