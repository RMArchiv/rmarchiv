<?php

declare(strict_types=1);

namespace Tests;

use App\Models\BoardPost;
use App\Support\BoardSubscriptions;
use App\Support\BoardUnread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ForumSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_idempotent_subscriptions_and_unread_navigation(): void
    {
        $a=ArchiveFixtures::account('forum-subscription-a');
        $b=ArchiveFixtures::account('forum-subscription-b');
        $banned=ArchiveFixtures::account('forum-subscription-banned','moderator',true);
        $f=ArchiveFixtures::forumThread($b,26,now()->toDateTimeString());
        $g=ArchiveFixtures::forumThread($b,1,now()->toDateTimeString());
        DB::table('board_threads')->where('id',$f['thread'])->update(['title'=>'First subscription fixture']);
        DB::table('board_threads')->where('id',$g['thread'])->update(['title'=>'Foreign subscription fixture']);
        $list=route('board.subscriptions');
        $url=route('board.thread.subscription',$f['thread']);
        $otherUrl=route('board.thread.subscription',$g['thread']);
        $this->get($list)->assertRedirect(route('login'));
        $this->get($url)->assertStatus(405);
        $this->head($url)->assertStatus(405);
        $this->postJson($url,['enabled'=>true])->assertUnauthorized();
        $this->get('/board')->assertOk()->assertDontSee('data-forum-subscriptions-link',false);
        $this->actingAs($banned)->get($list)->assertForbidden();
        $this->postJson($url,['enabled'=>true])->assertForbidden();
        $this->actingAs($a)->get($list)->assertOk()->assertViewHas('topics',fn($r)=>$r->total()===0);
        $this->postJson($url,['enabled'=>'toggle'])->assertUnprocessable();
        $this->postJson('/board/thread/4294967296/subscription',['enabled'=>true])->assertNotFound();
        $this->post($url,['enabled'=>1,'user_id'=>$b->id])->assertRedirect($list);
        $stamp=DB::table('board_thread_subscriptions')->where('user_id',$a->id)->value('created_at');
        $this->travel(2)->seconds();
        $this->post($url,['enabled'=>1])->assertRedirect($list);
        $this->assertDatabaseCount('board_thread_subscriptions',1);
        $this->assertSame($stamp,DB::table('board_thread_subscriptions')->where('user_id',$a->id)->value('created_at'));
        $this->assertDatabaseMissing('board_thread_subscriptions',['user_id'=>$b->id]);
        $this->assertDatabaseCount('board_read_posts',0);
        $this->get($list)->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('X-Robots-Tag','noindex, nofollow')->assertHeader('Referrer-Policy','no-referrer')
            ->assertSee('First subscription fixture')->assertDontSee('Foreign subscription fixture')
            ->assertSee(BoardPost::permalink($f['thread'],$f['posts'][0]),false);
        $this->head($list)->assertOk();
        $this->assertDatabaseCount('board_read_posts',0);
        $this->get('/board/thread/'.$f['thread'].'?page=1')->assertOk()->assertSee('data-forum-subscription="'.$f['thread'].'"',false)
            ->assertSee('aria-pressed="true"',false);
        $this->get($list)->assertOk()->assertSee(BoardPost::permalink($f['thread'],$f['posts'][25]),false);
        $this->actingAs($b)->post($otherUrl,['enabled'=>1])->assertRedirect($list);
        $this->get($list.'?user_id='.$a->id)->assertOk()->assertSee('Foreign subscription fixture')->assertDontSee('First subscription fixture');
        $this->assertSame([$g['thread']],array_column(iterator_to_array(BoardSubscriptions::records($b)),'thread_id'));
        $this->actingAs($a)->get($list)->assertOk()->assertDontSee('Foreign subscription fixture');
        $this->assertSame([$f['thread']],array_column(iterator_to_array(BoardSubscriptions::records($a)),'thread_id'));
        // Closed threads remain readable and may be followed without reply rights.
        DB::table('board_threads')->where('id',$f['thread'])->update(['closed'=>1]);
        $this->post($url,['enabled'=>0])->assertRedirect($list);
        $this->post($url,['enabled'=>0])->assertRedirect($list);
        $this->post($url,['enabled'=>1])->assertRedirect($list);
        $this->assertDatabaseHas('board_thread_subscriptions',['user_id'=>$b->id,'thread_id'=>$g['thread']]);
        // A topic with no valid post is unavailable, but the owner may remove it.
        DB::table('board_posts')->where('thread_id',$f['thread'])->delete();
        $this->get($list)->assertOk()->assertDontSee('First subscription fixture')
            ->assertSee(__('forum_subscription.unavailable',['thread'=>$f['thread']]));
        $this->postJson($url,['enabled'=>true])->assertNotFound();
        $this->post($url,['enabled'=>0])->assertRedirect($list);
        $this->assertDatabaseCount('board_thread_subscriptions',1);
        DB::table('board_posts')->where('thread_id',$g['thread'])->delete();
        DB::table('board_threads')->where('id',$g['thread'])->delete();
        $this->assertDatabaseCount('board_thread_subscriptions',0);
    }

    public function test_pagination_is_stable_and_only_owned_rows_are_returned(): void
    {
        $a=ArchiveFixtures::account('forum-subscription-page');
        $b=ArchiveFixtures::account('forum-subscription-page-other');
        $f=ArchiveFixtures::forumThread($b,1,now()->toDateTimeString());
        $ids=[$f['thread']];
        for($i=0;$i<26;$i++){
            $thread=DB::table('board_threads')->insertGetId([
                'cat_id'=>$f['cat'],'user_id'=>$b->id,'title'=>'Topic '.$i,'closed'=>0,'pinned'=>0,
                'last_user_id'=>$b->id,'last_created_at'=>now(),'created_at'=>now(),
            ]);
            DB::table('board_posts')->insert(['cat_id'=>$f['cat'],'thread_id'=>$thread,'user_id'=>$b->id,
                'content_md'=>'Synthetic','content_html'=>'<p>Synthetic</p>','created_at'=>now()]);
            $ids[]=$thread;
        }
        foreach($ids as $id) BoardSubscriptions::replace($a,$id,true);
        BoardSubscriptions::replace($b,$ids[0],true);
        $this->actingAs($a);
        $first=$this->get(route('board.subscriptions'))->assertOk()->viewData('topics');
        $second=$this->get($first->nextPageUrl())->assertOk()->viewData('topics');
        $this->assertSame(27,$first->total());
        $this->assertCount(25,$first);
        $this->assertCount(2,$second);
        $this->assertSame(array_reverse($ids),array_merge($first->pluck('id')->all(),$second->pluck('id')->all()));
        $this->actingAs($b)->get(route('board.subscriptions'))->assertViewHas('topics',fn($p)=>$p->total()===1);
        $this->assertDatabaseCount('board_read_states',0);
        $this->assertDatabaseCount('board_read_posts',0);
    }
}
