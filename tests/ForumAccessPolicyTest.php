<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ForumAccessPolicyTest extends TestCase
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

    private function thread($owner, string $title): array
    {
        $cat = DB::table('board_cats')->insertGetId([
            'order' => 1, 'title' => 'Fixture category', 'desc' => 'Fixture description',
            'last_user_id' => $owner->id, 'last_created_at' => now(), 'created_at' => now(),
        ]);
        $thread = DB::table('board_threads')->insertGetId([
            'cat_id' => $cat, 'user_id' => $owner->id, 'title' => $title,
            'closed' => 0, 'pinned' => 0, 'last_user_id' => $owner->id,
            'last_created_at' => now(), 'created_at' => now(),
        ]);
        $post = DB::table('board_posts')->insertGetId([
            'cat_id' => $cat, 'thread_id' => $thread, 'user_id' => $owner->id,
            'content_md' => 'Original', 'content_html' => '<p>Original</p>', 'created_at' => now(),
        ]);
        return compact('cat', 'thread', 'post');
    }

    public function test_forum_overview_only_lists_real_categories_once_in_stable_section_order(): void
    {
        $owner = ArchiveFixtures::account('forum-overview-owner', 'writer');
        $moderator = ArchiveFixtures::account('forum-overview-mod', 'moderator');
        $this->grant('moderator', 'admin-board');
        $stamp = '2020-01-01 10:00:00';
        foreach ([
            [2, 9, 'Legacy maker later'],
            [4, 1, 'Legacy maker first'],
            [8, 2, 'Legacy community'],
            [90, 4, 'Extra category later'],
            [91, 1, 'Extra category <first>'],
            [92, 1, 'Extra category tie'],
        ] as [$id, $order, $title]) {
            DB::table('board_cats')->insert([
                'id' => $id, 'order' => $order, 'title' => $title, 'desc' => 'Synthetic fixture',
                'last_user_id' => $owner->id, 'last_created_at' => $stamp, 'created_at' => $stamp,
            ]);
        }
        $thread = DB::table('board_threads')->insertGetId([
            'cat_id' => 90, 'user_id' => $owner->id, 'title' => 'Preserved topic',
            'closed' => 0, 'pinned' => 0, 'last_user_id' => $owner->id,
            'last_created_at' => $stamp, 'created_at' => $stamp,
        ]);
        DB::table('board_posts')->insert([
            'cat_id' => 90, 'thread_id' => $thread, 'user_id' => $owner->id,
            'content_md' => 'Preserved', 'content_html' => '<p>Preserved</p>', 'created_at' => $stamp,
        ]);
        $assertOverview = function ($response): void {
            $response->assertOk()
                ->assertDontSee('href="'.url('/board/cat/0').'"', false)
                ->assertDontSee('id="forum-section-organization"', false)
                ->assertSee('Extra category &lt;first&gt;', false)
                ->assertSeeInOrder([
                    'data-forum-overview-category="4"', 'data-forum-overview-category="2"',
                    'data-forum-overview-category="8"', 'data-forum-overview-category="91"',
                    'data-forum-overview-category="92"', 'data-forum-overview-category="90"',
                ], false)
                ->assertViewHas('sections', fn ($sections) =>
                    $sections->get('other')->pluck('id')->map(fn ($id) => (int) $id)->all() === [91, 92, 90]);
            foreach ([2, 4, 8, 90, 91, 92] as $id) {
                $this->assertSame(1, substr_count($response->getContent(), 'data-forum-overview-category="'.$id.'"'));
                $response->assertSee('href="'.url('/board/cat/'.$id).'"', false);
            }
            $response->assertViewHas('cats', fn ($cats) => (int) $cats->find(90)->posts_count === 1);
        };
        $assertOverview($this->get('/board'));
        $assertOverview($this->actingAs($owner)->get('/board'));
        $this->get('/board/cat/91')->assertOk();
        $this->actingAs($moderator)->post('/board/create', [
            'name' => 'New visible synthetic category', 'desc' => 'Fixture',
        ])->assertRedirect();
        $new = DB::table('board_cats')->where('title', 'New visible synthetic category')->value('id');
        $this->assertGreaterThan(92, $new);
        $this->get('/board')->assertOk()->assertSee('data-forum-overview-category="'.$new.'"', false);
        $this->delete('/board/cat/'.$new, ['confirm' => '1'])->assertRedirect();
        $this->get('/board')->assertOk()
            ->assertDontSee('data-forum-overview-category="'.$new.'"', false)
            ->assertSee('data-forum-overview-category="90"', false)
            ->assertDontSee('href="'.url('/board/cat/0').'"', false);
        $this->get('/board/cat/'.$new)->assertNotFound();
        $this->assertDatabaseHas('board_posts', ['thread_id' => $thread, 'content_md' => 'Preserved']);
    }

    public function test_empty_forum_overview_has_no_placeholder_category_links(): void
    {
        $this->assertDatabaseCount('board_cats', 0);
        $this->get('/board')->assertOk()
            ->assertSee(__('forum_overview.empty'))
            ->assertSee('data-state="empty"', false)
            ->assertDontSee('data-forum-overview-category=', false)
            ->assertDontSee('href="'.url('/board/cat/0').'"', false);
    }

    public function test_post_permalink_resolves_current_page_and_never_crosses_threads(): void
    {
        $owner = ArchiveFixtures::account('permalink-owner', 'writer');
        $reader = ArchiveFixtures::account('permalink-reader', 'writer');
        $a = $this->thread($owner, 'Permalink topic');
        $b = $this->thread($owner, 'Unrelated topic');
        $ids = [$a['post']];
        for ($i = 2; $i <= 51; $i++) {
            $ids[] = DB::table('board_posts')->insertGetId([
                'cat_id' => $a['cat'], 'thread_id' => $a['thread'], 'user_id' => $owner->id,
                'content_md' => 'Fixture post '.$i, 'content_html' => '<p>Fixture post '.$i.'</p>',
                'created_at' => now(),
            ]);
        }
        $url = '/board/thread/'.$a['thread'];
        $link = fn ($id) => $url.'?post='.$id;
        $destination = fn ($page, $id) => url($url.'?page='.$page).'#c'.$id;
        $this->get($url)->assertRedirect(url($url.'?page=3'));
        $this->get($link($ids[0]))->assertRedirect($destination(1, $ids[0]));
        $this->get($link($ids[24]))->assertRedirect($destination(1, $ids[24]));
        $this->get($link($ids[25]))->assertRedirect($destination(2, $ids[25]));
        $legacyDestination = url($url.'?page=2&resolved_post='.$ids[25]).'#c'.$ids[25];
        $this->get($link($ids[25]).'&legacy_fragment=1')->assertRedirect($legacyDestination)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->head($link($ids[25]).'&legacy_fragment=1')->assertRedirect($legacyDestination);
        $this->get($link($ids[25]).'&legacy_fragment[]=1')->assertRedirect($destination(2, $ids[25]));
        $this->get($link($b['post']).'&legacy_fragment=1')->assertNotFound();
        $this->get($url.'?page=2&resolved_post='.$ids[25])->assertOk()
            ->assertSee('data-forum-legacy-base="'.$url.'"', false)
            ->assertSee('data-forum-legacy-fallback', false)
            ->assertSee('id="c'.$ids[25].'"', false);
        $this->get($link($ids[50]))->assertRedirect($destination(3, $ids[50]));
        $this->get($link($b['post']))->assertNotFound();
        foreach (['0', '-1', '1.0', '4294967296', '999999999999999999999', 'missing', '99999999'] as $invalid) {
            $this->get($link($invalid))->assertNotFound();
        }
        $this->get($url.'?post[]=1')->assertNotFound();
        $this->get('/board/thread/999999999?post='.$ids[0])->assertNotFound();

        $this->actingAs($reader)->head($link($ids[25]))->assertRedirect($destination(2, $ids[25]));
        $this->get($link($ids[25]).'&page=99')->assertRedirect($destination(2, $ids[25]))
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseMissing('board_threads_tracker', ['thread_id' => $a['thread'], 'user_id' => $reader->id]);
        $this->get($url.'?page=2')->assertOk()
            ->assertSee('id="c'.$ids[25].'"', false)
            ->assertDontSee('id="c'.$ids[24].'"', false)
            ->assertSee('href="'.url($link($ids[25])).'"', false);
        $this->assertDatabaseHas('board_threads_tracker', ['thread_id' => $a['thread'], 'user_id' => $reader->id]);
        $this->assertDatabaseMissing('board_threads_tracker', ['thread_id' => $a['thread'], 'user_id' => $owner->id]);
        $this->assertSame(url($link($ids[25])), \App\Models\BoardPost::findOrFail($ids[25])->reportUrl());

        // Only synthetic fixture rows are removed. A saved permalink now
        // resolves the same post on its new page rather than a stale page number.
        DB::table('board_posts')->where('id', $ids[0])->delete();
        $this->get($link($ids[0]))->assertNotFound();
        $this->get($link($ids[25]))->assertRedirect($destination(1, $ids[25]));
        $this->get($url.'?page=1')->assertOk()->assertSee('id="c'.$ids[25].'"', false);
    }

    public function test_post_ownership_and_thread_scope(): void
    {
        $owner = ArchiveFixtures::account('forum-owner', 'writer');
        $other = ArchiveFixtures::account('forum-other', 'writer');
        $moderator = ArchiveFixtures::account('forum-mod', 'moderator');
        $this->grant('writer', 'create-posts');
        $this->grant('moderator', 'create-posts', 'mod-threads');
        $a = $this->thread($owner, 'First topic');
        $b = $this->thread($other, 'Second topic');
        $url = '/board/thread/'.$a['thread'].'/edit/'.$a['post'];
        $payload = ['thread_id' => $a['thread'], 'post_id' => $a['post'], 'msg' => 'Updated', 'title' => 'First topic'];
        $this->getJson($url)->assertForbidden();
        $this->actingAs($other)->postJson($url, $payload)->assertForbidden();
        $this->actingAs($owner)->postJson('/board/thread/'.$b['thread'].'/edit/'.$a['post'], $payload)->assertNotFound();
        $this->postJson($url, [...$payload, 'thread_id' => $b['thread']])->assertNotFound();
        $this->post($url, $payload)->assertRedirect(\App\Models\BoardPost::permalink($a['thread'], $a['post']));
        $this->assertDatabaseHas('board_posts', ['id' => $a['post'], 'content_md' => 'Updated']);
        $this->actingAs($moderator)->post($url, [...$payload, 'title' => 'Moderated topic'])->assertRedirect();
        $this->assertDatabaseHas('board_threads', ['id' => $a['thread'], 'title' => 'Moderated topic']);
    }

    public function test_reply_scope_and_thread_rename(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
        $owner = ArchiveFixtures::account('thread-owner', 'writer');
        $other = ArchiveFixtures::account('thread-replier', 'writer');
        $this->grant('writer', 'create-posts');
        $a = $this->thread($owner, 'Topic');
        $b = $this->thread($owner, 'Other category');
        $url = '/board/thread/'.$a['thread'];
        $this->get($url)->assertRedirect(url($url.'?page=1'));
        $this->get($url.'?page=1')->assertOk()->assertSee('rm-forum-post', false)
            ->assertDontSee('href="#thread-reply"', false)
            ->assertDontSee('quote-post-button', false)
            ->assertDontSee('data-rmarchiv-editor', false);
        $this->actingAs($other)->get($url.'?page=1')->assertOk()
            ->assertSee('href="#thread-reply"', false)->assertSee('for="msg"', false)
            ->assertSee('quote-post-button', false)->assertSee('aria-controls="thread-reply"',false)
            ->assertSee('data-forum-quote-status', false)->assertSee('aria-live="polite"',false)
            ->assertSee('data-rmarchiv-editor', false);
        $this->postJson($url, ['catid' => $b['cat'], 'msg' => 'Wrong category'])->assertNotFound();
        $quoted = "**Existing draft**\n\n> **Writer wrote:**\n>\n> Original\n>\n> > Historical quote\n\nReply";
        $replyResponse = $this->post($url, ['catid' => $a['cat'], 'msg' => $quoted]);
        $reply = DB::table('board_posts')->where('user_id', $other->id)->first();
        $replyResponse->assertRedirect(\App\Models\BoardPost::permalink($a['thread'], $reply->id));
        $this->assertSame($a['cat'], (int) $reply->cat_id);
        $this->assertSame($quoted,$reply->content_md);
        $rendered=$this->get($url.'?page=1')->assertOk()->assertSee('<strong>Existing draft</strong>',false)
            ->assertSee('Historical quote')->assertSee('Writer wrote:');
        $this->assertGreaterThanOrEqual(2,substr_count($rendered->getContent(),'<blockquote class="blockquote">'));
        $this->postJson($url.'/edit/'.$reply->id, ['thread_id' => $a['thread'], 'post_id' => $reply->id, 'msg' => 'Edited', 'title' => 'Hijacked'])->assertForbidden();
        $this->assertDatabaseHas('board_threads', ['id' => $a['thread'], 'title' => 'Topic']);
        DB::table('board_threads')->where('id', $a['thread'])->update(['closed' => 1]);
        $this->get($url.'?page=1')->assertOk()->assertDontSee('href="#thread-reply"', false)
            ->assertDontSee('quote-post-button', false)->assertDontSee('data-forum-quote-status',false)
            ->assertDontSee('data-rmarchiv-editor', false);
        $this->postJson($url, ['catid' => $a['cat'], 'msg' => 'Closed reply'])->assertForbidden();
        $this->assertDatabaseMissing('board_posts', ['content_md' => 'Closed reply']);
    }

    public function test_poll_owner_scope_and_vote_relationships(): void
    {
        $owner = ArchiveFixtures::account('poll-owner', 'writer');
        $other = ArchiveFixtures::account('poll-other', 'writer');
        $this->grant('writer', 'create-threads');
        $a = $this->thread($owner, 'Poll topic');
        $b = $this->thread($other, 'Other poll topic');
        $url = '/board/thread/'.$a['thread'].'/vote/store';
        $payload = ['thread_id' => $a['thread'], 'question' => 'Choose', 'answer0' => 'Yes', 'answer1' => 'No'];
        $this->actingAs($other)->postJson($url, $payload)->assertForbidden();
        $this->actingAs($owner)->get('/board/thread/'.$a['thread'].'/vote/create')->assertOk()
            ->assertSee('data-forum-poll-form', false)->assertSee('for="answer1"',false);
        $this->from('/board/thread/'.$a['thread'].'/vote/create')->post($url,[...$payload,'answer1'=>''])
            ->assertRedirect('/board/thread/'.$a['thread'].'/vote/create')->assertSessionHasErrors('answer1');
        $this->get('/board/thread/'.$a['thread'].'/vote/create')->assertOk()->assertSee('value="Choose"',false)
            ->assertSee('value="Yes"',false)->assertSee('id="answer1-error"',false);
        $this->postJson($url, [...$payload, 'thread_id' => $b['thread']])->assertNotFound();
        $this->post($url, $payload)->assertRedirect();
        $this->postJson($url, $payload)->assertConflict();
        $poll = DB::table('board_poll')->where('thread_id', $a['thread'])->first();
        $answers = DB::table('board_poll_answers')->where('poll_id', $poll->id)->orderBy('id')->get();
        $this->assertCount(2, $answers);
        $this->actingAs($other)->post('/board/thread/'.$b['thread'].'/vote/store', [...$payload, 'thread_id' => $b['thread']])->assertRedirect();
        $foreignPoll = DB::table('board_poll')->where('thread_id', $b['thread'])->first();
        $foreignAnswer = DB::table('board_poll_answers')->where('poll_id', $foreignPoll->id)->value('id');
        $vote = ['thread_id' => $a['thread'], 'poll_id' => $poll->id, 'answer_id' => $answers[0]->id];
        $this->postJson('/board/thread/vote/add', [...$vote, 'answer_id' => $foreignAnswer])->assertNotFound();
        $this->postJson('/board/thread/vote/add', [...$vote, 'thread_id' => $b['thread']])->assertNotFound();
        $this->post('/board/thread/vote/add', $vote)->assertRedirect();
        $this->post('/board/thread/vote/add', [...$vote, 'answer_id' => $answers[1]->id])->assertRedirect();
        $this->assertSame(1, DB::table('board_poll_votes')->where('poll_id', $poll->id)->count());
        $this->assertDatabaseHas('board_poll_votes', ['poll_id' => $poll->id, 'user_id' => $other->id, 'answer_id' => $answers[1]->id]);
        DB::table('board_threads')->where('id', $a['thread'])->update(['closed' => 1]);
        $this->postJson('/board/thread/vote/add', $vote)->assertForbidden();
    }

    public function test_category_management_requires_permission_and_role(): void
    {
        $owner = ArchiveFixtures::account('category-owner', 'writer');
        $moderator = ArchiveFixtures::account('category-mod', 'moderator');
        $this->grant('moderator', 'admin-board');
        $a = $this->thread($owner, 'Topic');
        $url = '/board/cat/'.$a['cat'].'/up';
        $this->postJson($url)->assertForbidden();
        $this->actingAs($owner)->postJson($url)->assertForbidden();
        $this->actingAs($moderator)->get('/board/create')->assertOk()
            ->assertSee('data-forum-category-form',false)->assertSee('data-forum-category="'.$a['cat'].'"',false);
        $this->from('/board/create')->post('/board/create',['name'=>'Preserved category','desc'=>''])
            ->assertRedirect('/board/create')->assertSessionHasErrors('desc');
        $this->get('/board/create')->assertOk()->assertSee('value="Preserved category"',false)->assertSee('id="desc-error"',false);
        $this->postJson('/board/cat/'.$a['cat'].'/invalid')->assertNotFound();
        $this->post($url)->assertRedirect();
        $this->assertDatabaseHas('board_cats', ['id' => $a['cat'], 'order' => 2]);
        $this->post('/board/create', ['name' => 'New category', 'desc' => 'Description'])->assertRedirect();
        $this->assertDatabaseHas('board_cats', ['title' => 'New category', 'last_user_id' => $moderator->id]);
    }

    public function test_only_confirmed_empty_categories_can_be_deleted(): void
    {
        $owner = ArchiveFixtures::account('category-delete-owner', 'writer');
        $moderator = ArchiveFixtures::account('category-delete-mod', 'moderator');
        $banned = ArchiveFixtures::account('category-delete-banned', 'moderator', true);
        $limited = ArchiveFixtures::account('category-delete-limited', 'admin');
        $this->grant('writer', 'admin-board', 'create-threads');
        $this->grant('moderator', 'admin-board', 'mod-threads');
        $occupied = $this->thread($owner, 'Preserved topic');
        $empty = DB::table('board_cats')->insertGetId([
            'order' => 1, 'title' => 'Fixture empty <category>', 'desc' => 'Synthetic',
            'last_user_id' => $owner->id, 'last_created_at' => now(), 'created_at' => now(),
        ]);
        $postOnly = DB::table('board_cats')->insertGetId([
            'order' => 2, 'title' => 'Fixture inconsistent category', 'desc' => 'Synthetic',
            'last_user_id' => $owner->id, 'last_created_at' => now(), 'created_at' => now(),
        ]);
        // A historical inconsistent category reference must also prevent deletion.
        DB::table('board_posts')->where('id', $occupied['post'])->update(['cat_id' => $postOnly]);
        $url = '/board/cat/'.$empty;
        $payload = ['confirm' => '1'];

        $this->deleteJson($url, $payload)->assertForbidden();
        $this->actingAs($owner)->deleteJson($url, $payload)->assertForbidden();
        $this->actingAs($banned)->deleteJson($url, $payload)->assertForbidden();
        // Admin role alone does not grant admin-board.
        $this->actingAs($limited)->deleteJson($url, $payload)->assertForbidden();
        $this->actingAs($moderator);
        $this->get('/board/create')->assertOk()
            ->assertSee('action="'.url($url).'"', false)
            ->assertSee('name="_method" value="DELETE"', false)
            ->assertSee('Fixture empty &lt;category&gt;', false)
            ->assertDontSee('action="'.url('/board/cat/'.$occupied['cat']).'"', false)
            ->assertDontSee('action="'.url('/board/cat/'.$postOnly).'"', false);
        $this->get($url)->assertOk();
        $this->head($url)->assertOk();
        $this->postJson($url, $payload)->assertStatus(405);
        $this->deleteJson($url)->assertUnprocessable();
        $this->deleteJson($url, ['confirm' => '0'])->assertUnprocessable();
        $this->deleteJson('/board/cat/'.$occupied['cat'], $payload)->assertUnprocessable();
        $this->deleteJson('/board/cat/'.$postOnly, $payload)->assertUnprocessable();
        $this->assertDatabaseHas('board_cats', ['id' => $empty]);
        $this->assertDatabaseHas('board_cats', ['id' => $occupied['cat']]);
        $this->assertDatabaseHas('board_cats', ['id' => $postOnly]);
        $this->assertDatabaseHas('board_threads', ['id' => $occupied['thread'], 'cat_id' => $occupied['cat']]);
        $this->assertDatabaseHas('board_posts', ['id' => $occupied['post'], 'cat_id' => $postOnly, 'content_md' => 'Original']);

        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class, new class($this->app, $this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->withSession(['_token' => 'fixture-csrf-token']);
        $this->deleteJson($url, $payload)->assertStatus(419);
        $this->deleteJson($url, $payload + ['_token' => 'wrong'])->assertStatus(419);
        $this->post($url, $payload + ['_token' => 'fixture-csrf-token', '_method' => 'DELETE'])
            ->assertRedirect(route('board.cat.create'));
        $this->assertDatabaseMissing('board_cats', ['id' => $empty]);
        $this->get($url)->assertNotFound();
        $this->deleteJson($url, $payload + ['_token' => 'fixture-csrf-token'])->assertNotFound();
        // Stale forms cannot introduce references to the deleted category.
        $this->actingAs($owner)->postJson('/board/thread/create', [
            'category' => $empty, 'topic' => 'Stale topic', 'msg' => 'Stale body', '_token' => 'fixture-csrf-token',
        ])->assertUnprocessable();
        $this->actingAs($moderator)->from('/board/thread/'.$occupied['thread'])
            ->post('/board/thread/'.$occupied['thread'].'/move', [
                'new_cat_id' => $empty, '_token' => 'fixture-csrf-token',
            ])->assertRedirect('/board/thread/'.$occupied['thread'])->assertSessionHasErrors('new_cat_id', null, 'moveThread');
        $this->assertDatabaseMissing('board_threads', ['cat_id' => $empty]);
        $this->assertDatabaseMissing('board_posts', ['cat_id' => $empty]);
        $this->assertDatabaseHas('board_threads', ['id' => $occupied['thread'], 'cat_id' => $occupied['cat']]);
        $this->assertDatabaseHas('board_posts', ['id' => $occupied['post']]);
    }

    public function test_tag_and_credit_targets_are_validated_and_scoped(): void
    {
        $editor = ArchiveFixtures::account('tag-editor', 'editor');
        $other = ArchiveFixtures::account('tag-other');
        $this->grant('editor', 'create-games');
        $a = ArchiveFixtures::game($editor);
        $b = ArchiveFixtures::game($editor);
        $tag = ['title' => 'Fixture tag', 'content_type' => 'game', 'content_id' => $a['game']];
        $this->actingAs($other)->postJson('/tags/create', $tag)->assertForbidden();
        $this->actingAs($editor)->postJson('/tags/create', [...$tag, 'content_id' => 999999999])->assertNotFound();
        $this->postJson('/tags/create', [...$tag, 'content_type' => 'user'])->assertUnprocessable();
        $this->post('/tags/create', $tag)->assertRedirect();
        $this->post('/tags/create', $tag)->assertRedirect();
        $tagId = DB::table('tags')->where('title', 'Fixture tag')->value('id');
        $this->assertSame(1, DB::table('tag_relations')->where('tag_id', $tagId)->count());
        $this->postJson('/tags/delete/game/'.$b['game'].'/'.$tagId)->assertNotFound();
        $this->post('/tags/delete/game/'.$a['game'].'/'.$tagId)->assertRedirect();
        $this->assertDatabaseMissing('tag_relations', ['tag_id' => $tagId, 'content_id' => $a['game']]);
        $creditType = DB::table('user_credit_types')->insertGetId(['title' => 'Fixture credit']);
        $credit = ['user' => $other->name, 'credit' => $creditType];
        $url = '/games/'.$a['game'].'/credit';
        $this->postJson($url, [...$credit, 'credit' => 999999999])->assertUnprocessable();
        $this->post($url, $credit)->assertRedirect();
        $this->post($url, $credit)->assertRedirect();
        $this->assertSame(1, DB::table('user_credits')->where('game_id', $a['game'])->count());
        $creditId = DB::table('user_credits')->where('game_id', $a['game'])->value('id');
        $this->postJson('/games/'.$b['game'].'/credit/'.$creditId.'/delete')->assertNotFound();
        $this->post('/games/'.$a['game'].'/credit/'.$creditId.'/delete')->assertRedirect();
        $this->assertDatabaseMissing('user_credits', ['id' => $creditId]);
    }

    public function test_create_thread_and_moderator_actions_remain_available(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
        $owner = ArchiveFixtures::account('forum-create', 'writer');
        $mod = ArchiveFixtures::account('forum-move', 'moderator');
        $this->grant('writer', 'create-threads', 'create-posts');
        $this->grant('moderator', 'mod-threads');
        $a = $this->thread($owner, 'Existing topic');
        $b = $this->thread($owner, 'Destination');
        $this->actingAs($owner)->postJson('/board/thread/create', ['category' => 999999999, 'topic' => 'New topic', 'msg' => 'First post'])->assertUnprocessable();
        $this->post('/board/thread/create', ['category' => $a['cat'], 'topic' => 'New topic', 'msg' => 'First post'])->assertRedirect();
        $id = DB::table('board_threads')->where('title', 'New topic')->value('id');
        $this->assertDatabaseHas('board_posts', ['thread_id' => $id, 'cat_id' => $a['cat'], 'content_md' => 'First post']);
        $this->get('/board/cat/'.$a['cat'].'/thread/create')->assertRedirect(route('board.cat.show', [$a['cat']]));
        $this->postJson('/board/thread/'.$id.'/move', ['new_cat_id' => $b['cat']])->assertForbidden();
        $this->actingAs($mod)->post('/board/thread/'.$id.'/move', ['new_cat_id' => $b['cat']])->assertRedirect();
        $this->assertDatabaseHas('board_threads', ['id' => $id, 'cat_id' => $b['cat']]);
        $this->assertDatabaseHas('board_posts', ['thread_id' => $id, 'cat_id' => $b['cat']]);
        $this->postJson('/board/thread/'.$id.'/switchclosestate/invalid')->assertNotFound();
        $this->post('/board/thread/'.$id.'/switchclosestate/1')->assertRedirect();
        $this->assertDatabaseHas('board_threads', ['id' => $id, 'closed' => 1]);
    }

}
