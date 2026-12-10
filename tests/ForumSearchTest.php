<?php

declare(strict_types=1);

namespace Tests;

use App\Models\BoardPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ForumSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_scoped_search_links_to_exact_reply_without_marking_read(): void
    {
        $a = ArchiveFixtures::account('forum-search-a');
        $b = ArchiveFixtures::account('forum-search-b');
        $f = ArchiveFixtures::forumThread($a, 27, now()->toDateTimeString());
        $other = ArchiveFixtures::forumThread($b, 1, now()->toDateTimeString());
        $id = $f['posts'][25];
        $term = 'Literal %_ / needle';
        $body = str_repeat('prefix ', 40).$term.' <script>unsafe</script>';
        DB::table('board_posts')->where('id', $id)->update(['content_md' => $body]);
        DB::table('board_posts')->where('id', $f['posts'][26])->update(['content_md' => $term]);
        DB::table('board_posts')->where('id', $other['posts'][0])->update(['content_md' => $term]);
        DB::table('board_posts')->insert([
            'cat_id' => $other['cat'], 'thread_id' => $f['thread'], 'user_id' => $a->id,
            'content_md' => 'WrongCategoryNeedle', 'content_html' => '<p>Fixture</p>', 'created_at' => now(),
        ]);
        $pm = \Cmgmyr\Messenger\Models\Thread::create(['subject' => 'PrivateOnlyNeedle']);
        $pm->addParticipant([$a->id, $b->id]);
        \Cmgmyr\Messenger\Models\Message::create(['thread_id'=>$pm->id,'user_id'=>$a->id,'body'=>'PrivateOnlyNeedle']);
        $scope = ['term' => $term, 'category_id' => $f['cat']];
        $url = route('board.search', $scope);
        $href = BoardPost::permalink($f['thread'], $id);
        $this->get('/board')->assertOk()->assertSee('data-forum-search', false);
        $this->get('/board/cat/'.$f['cat'])->assertOk()->assertSee('name="category_id" value="'.$f['cat'].'"', false);
        $this->get('/board/thread/'.$f['thread'].'?page=1')->assertOk()->assertSee('data-forum-search', false);
        $this->get(route('board.search', ['term'=>$term]))->assertOk()->assertViewHas('results', fn($r)=>$r->total()===2);
        foreach ([$a,$b] as $actor) {
            $r=$this->actingAs($actor)->get($url)->assertOk()
                ->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer')
                ->assertHeader('X-Robots-Tag','noindex, nofollow')
                ->assertSee($href,false)->assertSee('data-forum-search-hit',false)
                ->assertSee('&lt;script&gt;unsafe&lt;/script&gt;',false)
                ->assertDontSee('<script>unsafe</script>',false)
                ->viewData('results');
            $this->assertSame(1,$r->total());
            $this->assertSame($id,(int)$r->first()->matched_post_id);
            $this->assertLessThanOrEqual(180,mb_strlen($r->first()->matched_excerpt));
            $this->head($url)->assertOk();
            $this->get($href)->assertRedirect(url('/board/thread/'.$f['thread'].'?page=2').'#c'.$id);
        }
        $this->assertDatabaseCount('board_read_states',0);
        $this->assertDatabaseCount('board_read_posts',0);
        $this->get(route('board.search',['term'=>'PrivateOnlyNeedle']))->assertViewHas('results',fn($r)=>$r->total()===0);
        $this->get(route('board.search',['term'=>'WrongCategoryNeedle']))->assertViewHas('results',fn($r)=>$r->total()===0);
        DB::table('board_posts')->where('id',$id)->delete();
        $this->get($href)->assertNotFound();
        $this->get($url)->assertViewHas('results',fn($r)=>(int)$r->first()->matched_post_id===$f['posts'][26]);
    }

    public function test_validation_pagination_scope_and_global_exact_post_destination(): void
    {
        $owner=ArchiveFixtures::account('forum-search-page');
        $f=ArchiveFixtures::forumThread($owner,1,now()->toDateTimeString());
        DB::table('board_threads')->where('id',$f['thread'])->update(['title'=>'ScopedTopic 00']);
        for($i=1;$i<=26;$i++){
            $thread=DB::table('board_threads')->insertGetId([
                'cat_id'=>$f['cat'],'user_id'=>$owner->id,'title'=>sprintf('ScopedTopic %02d',$i),
                'closed'=>0,'pinned'=>0,'last_user_id'=>$owner->id,'last_created_at'=>now(),'created_at'=>now(),
            ]);
            DB::table('board_posts')->insert(['cat_id'=>$f['cat'],'thread_id'=>$thread,'user_id'=>$owner->id,
                'content_md'=>'BodyOnlyNeedle','content_html'=>'<p>Fixture</p>','created_at'=>now()]);
        }
        $r=$this->get(route('board.search',['term'=>'ScopedTopic','category_id'=>$f['cat']]))->assertOk()->viewData('results');
        $this->assertSame(27,$r->total());
        $this->assertCount(25,$r);
        $this->assertStringContainsString('category_id='.$f['cat'],$r->nextPageUrl());
        $this->assertStringContainsString('term=ScopedTopic',$r->nextPageUrl());
        $second=$this->get($r->nextPageUrl())->assertOk()->viewData('results');
        $this->assertCount(2,$second);
        $this->assertEmpty(array_intersect($r->pluck('id')->all(),$second->pluck('id')->all()));
        $g=$this->get('/search/relevance/asc/BodyOnlyNeedle?category=forum')->assertOk()->viewData('results');
        $first=$g->first();
        $this->getJson('/ac_search_new/BodyOnlyNeedle?category=forum')->assertOk()->assertJsonPath('0.url',
            route('board.thread.show',[$first->id,'post'=>$first->matched_post_id],false));
        $this->get('/board/search')->assertOk()->assertViewHas('results',null);
        foreach (['term[]=abc','term=x','term=abc&category_id[]=1','term=abc&category_id=0','term=abc&category_id=4294967296'] as $query)
            $this->get('/board/search?'.$query)->assertUnprocessable();
        $this->get('/board/search?term='.str_repeat('a',256))->assertUnprocessable();
        $this->get('/board/search?term=abc&category_id=99999999')->assertNotFound();
    }
}
