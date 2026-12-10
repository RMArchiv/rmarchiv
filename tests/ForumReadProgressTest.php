<?php

declare(strict_types=1);

namespace Tests;

use App\Models\BoardPost;
use App\Models\BoardThread;
use App\Support\BoardUnread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ForumReadProgressTest extends TestCase
{
    use RefreshDatabase;

    private function first(int $thread, int $user): ?int
    {
        return BoardUnread::firstPosts(collect([BoardThread::findOrFail($thread)]), $user)[$thread] ?? null;
    }

    public function test_out_of_order_pages_same_second_replies_deletion_and_two_account_isolation(): void
    {
        $this->freezeSecond();
        $a = ArchiveFixtures::account('forum-progress-reader');
        $b = ArchiveFixtures::account('forum-progress-other');
        $f = ArchiveFixtures::forumThread($b, 51, now()->toDateTimeString());
        $ids = $f['posts']; $thread = $f['thread'];
        $url = '/board/thread/'.$thread;
        $cat = '/board/cat/'.$f['cat'];
        $this->get($cat)->assertOk()->assertDontSee('data-forum-first-unread', false);
        $this->actingAs($a)->head($url.'?page=2')->assertOk();
        $this->get($url)->assertRedirect(url($url.'?page=3'));
        $this->get($url.'?post='.$ids[25])->assertRedirect();
        $this->get($url.'?page=999')->assertNotFound();
        $this->assertDatabaseCount('board_read_states', 0);
        $this->assertDatabaseCount('board_read_posts', 0);
        $this->get($cat)->assertOk()->assertViewHas('firstUnreadPosts', [$thread => $ids[0]])
            ->assertSee('href="'.BoardPost::permalink($thread, $ids[0]).'"', false)
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->get($url.'?page=3')->assertOk()->assertViewHas('firstUnread', $ids[0]);
        $this->assertDatabaseCount('board_read_posts', 1);
        $this->get($url.'?page=1')->assertOk()->assertViewHas('firstUnread', $ids[25]);
        $this->assertDatabaseCount('board_read_posts', 26);
        $this->get($url.'?page=1')->assertOk()->assertViewHas('firstUnread', $ids[25]);
        $this->assertDatabaseCount('board_read_posts', 26);
        $this->assertSame($ids[0], $this->first($thread, $b->id));

        // A deleted unread post cannot block progress. A deleted read receipt
        // is removed by FK and a page shift never marks a non-displayed post.
        DB::table('board_posts')->whereIn('id', [$ids[25], $ids[0]])->delete();
        $this->assertSame($ids[26], $this->first($thread, $a->id));
        $this->assertDatabaseMissing('board_read_posts', ['post_id' => $ids[0]]);
        $this->get($url.'?page=2')->assertOk()->assertViewHas('firstUnread', $ids[26]);
        $this->get($url.'?page=1')->assertOk()->assertViewHas('firstUnread', null)
            ->assertSee('data-forum-all-read', false);

        $reply = DB::table('board_posts')->insertGetId([
            'cat_id' => $f['cat'], 'thread_id' => $thread, 'user_id' => $b->id,
            'content_md' => 'Same second', 'content_html' => '<p>Same second</p>', 'created_at' => now(),
        ]);
        $this->assertSame($reply, $this->first($thread, $a->id));
        $this->get($cat)->assertViewHas('firstUnreadPosts', [$thread => $reply]);
        $this->get($url.'?page=2')->assertOk()->assertViewHas('firstUnread', null);
        $this->assertSame($ids[1], $this->first($thread, $b->id));
        $this->actingAs($b)->get($cat)->assertViewHas('firstUnreadPosts', [$thread => $ids[1]]);
        $this->assertDatabaseMissing('board_read_states', ['user_id' => $b->id]);
    }

    public function test_legacy_duplicate_cutoff_is_frozen_and_same_second_is_conservative(): void
    {
        $a = ArchiveFixtures::account('forum-legacy-reader');
        $b = ArchiveFixtures::account('forum-legacy-other');
        $stamp = '2020-01-02 10:00:00';
        $f = ArchiveFixtures::forumThread($b, 26, $stamp);
        $ids = $f['posts']; $thread = $f['thread'];
        DB::table('board_posts')->where('id', $ids[0])->update(['created_at' => '2020-01-01 10:00:00']);
        DB::table('board_threads_tracker')->insert([
            ['user_id' => $a->id, 'thread_id' => $thread, 'last_read' => $stamp],
            ['user_id' => $a->id, 'thread_id' => $thread, 'last_read' => '2019-01-01 10:00:00'],
        ]);
        $this->assertSame($ids[1], $this->first($thread, $a->id));
        $this->actingAs($a)->get('/board/thread/'.$thread.'?page=2')->assertOk()->assertViewHas('firstUnread', $ids[1]);
        $this->assertDatabaseHas('board_read_states', [
            'user_id' => $a->id, 'thread_id' => $thread, 'legacy_before' => $stamp, 'legacy_max_post_id' => $ids[25],
        ]);
        $this->assertDatabaseCount('board_read_posts', 1);
        $this->get('/board/thread/'.$thread.'?page=1')->assertOk()->assertViewHas('firstUnread', null);
        $new = DB::table('board_posts')->insertGetId([
            'cat_id' => $f['cat'], 'thread_id' => $thread, 'user_id' => $b->id,
            'content_md' => 'Imported later', 'content_html' => '<p>Imported later</p>', 'created_at' => '2019-01-01 10:00:00',
        ]);
        $this->assertSame($new, $this->first($thread, $a->id));
        $this->assertSame($ids[0], $this->first($thread, $b->id));
    }

    public function test_export_is_owner_scoped_and_deleted_post_and_thread_receipts_cascade(): void
    {
        $a = ArchiveFixtures::account('forum-export-reader');
        $b = ArchiveFixtures::account('forum-export-other');
        $f = ArchiveFixtures::forumThread($b, 2, now()->toDateTimeString());
        BoardUnread::markPage($a->id, $f['thread'], [$f['posts'][0]]);
        BoardUnread::markPage($b->id, $f['thread'], [$f['posts'][1]]);
        $records = array_values(array_filter(iterator_to_array(BoardUnread::records($a)),
            fn ($r) => $r['kind'] === 'forum_read_post'));
        $this->assertSame([['kind' => 'forum_read_post', 'thread_id' => $f['thread'], 'post_id' => $f['posts'][0]]], $records);
        $this->assertSame(['forum_read_legacy', 'forum_read_state', 'forum_read_post'],
            array_column(iterator_to_array(BoardUnread::records($a)), 'kind'));
        DB::table('board_posts')->where('id', $f['posts'][0])->delete();
        $this->assertDatabaseMissing('board_read_posts', ['user_id' => $a->id]);
        $this->assertDatabaseHas('board_read_posts', ['user_id' => $b->id, 'post_id' => $f['posts'][1]]);
        DB::table('board_threads')->where('id', $f['thread'])->delete();
        $this->assertDatabaseCount('board_read_states', 0);
        $this->assertDatabaseCount('board_read_posts', 0);
    }
}
