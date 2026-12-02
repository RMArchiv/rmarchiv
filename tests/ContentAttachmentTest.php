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
        $this->getJson('/api/v3/news/'.$id)->assertOk()->assertSee($url);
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
}
