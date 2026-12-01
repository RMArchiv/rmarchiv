<?php

declare(strict_types=1);

namespace Tests;

use Cmgmyr\Messenger\Models\Thread;
use Cmgmyr\Messenger\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class HttpReadSemanticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_head_does_not_count_views_or_online_presence(): void
    {
        $user = ArchiveFixtures::account('head-reader');
        $game = ArchiveFixtures::game($user);
        $this->actingAs($user)->head('/games/'.$game['game'])->assertOk();
        $this->assertDatabaseHas('games', ['id' => $game['game'], 'views' => 0]);
        $this->assertDatabaseMissing('user_online', ['user_id' => $user->id]);
        $this->get('/games/'.$game['game'])->assertOk();
        $this->assertDatabaseHas('games', ['id' => $game['game'], 'views' => 1]);
        $this->assertDatabaseHas('user_online', ['user_id' => $user->id]);
        $this->get('/games/999999999')->assertNotFound();
    }

    public function test_only_displayed_get_pages_update_own_read_markers(): void
    {
        $reader = ArchiveFixtures::account('read-marker');
        $other = ArchiveFixtures::account('read-other');
        $cat = DB::table('board_cats')->insertGetId(['order' => 1, 'title' => 'Fixture category', 'desc' => 'Fixture', 'last_user_id' => $other->id, 'last_created_at' => now(), 'created_at' => now()]);
        $thread = DB::table('board_threads')->insertGetId(['cat_id' => $cat, 'user_id' => $other->id, 'title' => 'Fixture thread', 'closed' => 0, 'pinned' => 0, 'last_user_id' => $other->id, 'last_created_at' => now(), 'created_at' => now()]);
        DB::table('board_posts')->insert(['cat_id' => $cat, 'thread_id' => $thread, 'user_id' => $other->id, 'content_md' => 'Fixture post', 'content_html' => '<p>Fixture post</p>', 'created_at' => now()]);
        $pm = Thread::create(['subject' => 'Fixture PM']);
        $pm->addParticipant([$reader->id, $other->id]);
        Message::create(['thread_id' => $pm->id, 'user_id' => $other->id, 'body' => 'Fixture message']);
        $old = '2000-01-01 00:00:00';
        DB::table('messenger_participants')->where('thread_id', $pm->id)->update(['last_read' => $old]);
        $board = '/board/thread/'.$thread;
        $messages = '/messages/'.$pm->id;
        $this->actingAs($reader);
        $this->head($board.'?page=1')->assertOk();
        $this->head($messages.'?page=1')->assertOk();
        $this->get($board)->assertRedirect();
        $this->get($messages)->assertRedirect();
        $this->get($board.'?page=9999')->assertNotFound();
        $this->assertDatabaseMissing('board_threads_tracker', ['thread_id' => $thread, 'user_id' => $reader->id]);
        $this->assertDatabaseHas('messenger_participants', ['thread_id' => $pm->id, 'user_id' => $reader->id, 'last_read' => $old]);
        $this->get($board.'?page=1')->assertOk();
        $this->get($messages.'?page=1')->assertOk();
        $this->assertDatabaseHas('board_threads_tracker', ['thread_id' => $thread, 'user_id' => $reader->id]);
        $this->assertDatabaseMissing('board_threads_tracker', ['thread_id' => $thread, 'user_id' => $other->id]);
        $this->assertDatabaseMissing('messenger_participants', ['thread_id' => $pm->id, 'user_id' => $reader->id, 'last_read' => $old]);
        $this->assertDatabaseHas('messenger_participants', ['thread_id' => $pm->id, 'user_id' => $other->id, 'last_read' => $old]);
    }

    public function test_head_oidc_does_not_start_or_consume_authentication(): void
    {
        config(['oidc.enabled' => true]);
        $this->withSession(['oidc_state' => 'fixture-state', 'oidc_nonce' => 'fixture-nonce']);
        $this->head('/auth/oidc')->assertStatus(405)->assertSessionHas('oidc_state', 'fixture-state');
        $this->head('/auth/oidc/callback?state=fixture-state&code=fixture-code')->assertStatus(405)
            ->assertSessionHas('oidc_nonce', 'fixture-nonce');
        $this->assertGuest();
    }
}
