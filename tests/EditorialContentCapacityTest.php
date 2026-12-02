<?php

declare(strict_types=1);

namespace Tests;

use App\Events\Obyx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ArchiveFixtures;

final class EditorialContentCapacityTest extends TestCase
{
    use RefreshDatabase;

    public function test_news_round_trip_and_validation_on_fresh_schema(): void
    {
        $author = ArchiveFixtures::account('long-news-author');
        $body = str_repeat('ä', 9991);
        $data = ['title' => 'Long fixture news', 'cat' => 'General', 'msg' => $body];

        $this->actingAs($author)->post('/news', $data)->assertRedirect();
        $row = DB::table('news')->where('title', $data['title'])->first();
        $this->assertNotNull($row);
        $this->assertSame($body, $row->news_md);
        $this->assertSame((string) \Markdown::convert($body), $row->news_html);

        $this->postJson('/news', [...$data, 'msg' => str_repeat('a', 10000)])->assertUnprocessable();
        $this->postJson('/news', [...$data, 'msg' => str_repeat('&', 3000)])->assertUnprocessable();
        $this->assertSame(1, DB::table('news')->where('user_id', $author->id)->count());
    }

    public function test_comment_capacity_and_web_api_limits(): void
    {
        Event::fake([Obyx::class]);
        $writer = ArchiveFixtures::account('long-comment-writer', 'writer');
        $roleId = DB::table('user_roles')->where('name', 'writer')->value('id');
        $permission = 'create-game-comments';
        $id = DB::table('user_permissions')->where('name', $permission)->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name' => $permission]);
        DB::table('user_permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
        $game = ArchiveFixtures::game($writer);
        $body = str_repeat('ä', 5000);
        $data = ['content_type' => 'game', 'content_id' => $game['game'], 'msg' => $body];
        $this->actingAs($writer)->post('/comment', $data)->assertRedirect();
        $row = DB::table('comments')->where('user_id', $writer->id)->first();
        $this->assertSame($body, $row->comment_md);
        $this->assertSame((string) \Markdown::convert($body), $row->comment_html);
        $this->postJson('/comment', [...$data, 'msg' => str_repeat('a', 5001)])->assertUnprocessable();
        $this->postJson('/comment', [...$data, 'msg' => str_repeat('&', 2000)])->assertUnprocessable();

        $token = 'long-comment-test-token';
        DB::table('users')->where('id', $writer->id)->update(['api_token' => hash('sha256', $token)]);
        $headers = ['Authorization' => 'Bearer '.$token];
        $api = ['type' => 'game', 'id' => $game['game'], 'comment' => $body];
        $this->postJson('/api/v3/comments', $api, $headers)->assertCreated();
        $this->postJson('/api/v3/comments', [...$api, 'comment' => str_repeat('a', 5001)], $headers)->assertUnprocessable();
        $this->postJson('/api/v3/comments', [...$api, 'comment' => str_repeat('&', 2000)], $headers)->assertUnprocessable();
        $this->assertSame(2, DB::table('comments')->where('user_id', $writer->id)->count());

        $legacy = str_repeat('ä', 12000);
        DB::table('comments')->where('id', $row->id)->update(['comment_md' => $legacy, 'comment_html' => $legacy]);
        $this->assertSame($legacy, DB::table('comments')->where('id', $row->id)->value('comment_md'));
        $this->assertSame('longtext', Schema::getColumnType('comments', 'comment_md'));
        $this->assertSame('longtext', Schema::getColumnType('comments', 'comment_html'));
    }
}
