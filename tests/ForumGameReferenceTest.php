<?php

declare(strict_types=1);

namespace Tests;

use App\Models\BoardPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ForumGameReferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_game_reference_navigation_matches_only_exact_stored_post_markers(): void
    {
        $owner = ArchiveFixtures::account('forum-reference-owner');
        $game = ArchiveFixtures::game($owner);
        $id = $game['game'];
        $f = ArchiveFixtures::forumThread($owner, 26, now()->toDateTimeString());
        $wrong = ArchiveFixtures::forumThread($owner, 1, now()->toDateTimeString());
        $post = $f['posts'][25];
        $marker = ':'.$id.':';
        DB::table('board_posts')->where('id', $post)->update(['content_md'=>'Reference '.$marker]);
        DB::table('board_posts')->where('id', $wrong['posts'][0])->update(['content_md'=>'Different :'.$id.'0:']);
        DB::table('board_threads')->where('id', $wrong['thread'])->update(['title'=>'Title only '.$marker]);
        DB::table('board_posts')->insert([
            'cat_id'=>$wrong['cat'],'thread_id'=>$f['thread'],'user_id'=>$owner->id,
            'content_md'=>$marker,'content_html'=>'<p>Wrong category</p>','created_at'=>now(),
        ]);
        $url = route('board.search', ['game_id'=>$id]);
        $href = BoardPost::permalink($f['thread'], $post);
        $this->get(route('games.show', $id))->assertOk()->assertSee('data-game-forum-references',false)
            ->assertSee($url,false);
        $r = $this->get($url)->assertOk()->assertSee('data-forum-game-reference',false)
            ->assertSee(route('games.show', $id),false)->assertSee($href,false)
            ->assertHeader('Cache-Control','no-store, private')->viewData('results');
        $this->assertSame(1,$r->total());
        $this->assertSame($post,(int)$r->first()->matched_post_id);
        $this->get($href)->assertRedirect(url('/board/thread/'.$f['thread'].'?page=2').'#c'.$post);
        $this->assertDatabaseCount('board_read_states',0);
        $this->assertDatabaseCount('board_read_posts',0);
        $this->get($url.'&term=other')->assertUnprocessable();
        $this->get($url.'&category_id='.$f['cat'])->assertUnprocessable();
        $this->get('/board/search?game_id[]=1')->assertUnprocessable();
        $this->get('/board/search?game_id=4294967296')->assertUnprocessable();
        DB::table('board_posts')->where('id',$post)->delete();
        $this->get($url)->assertViewHas('results',fn($r)=>$r->total()===0);
    }

    public function test_reference_mode_reuses_game_visibility_for_every_viewer(): void
    {
        $owner=ArchiveFixtures::account('forum-reference-admin','owner');
        $member=ArchiveFixtures::account('forum-reference-member');
        $nsfw=ArchiveFixtures::game($owner,true);
        $qa=ArchiveFixtures::game($owner);
        $banned=ArchiveFixtures::game($owner);
        $deleted=ArchiveFixtures::game($owner);
        DB::table('games')->where('id',$qa['game'])->update(['internal_qa'=>1]);
        DB::table('games')->where('id',$banned['game'])->update(['is_banned'=>1]);
        DB::table('games')->where('id',$deleted['game'])->update(['deleted_at'=>now()]);
        $url=fn($id)=>route('board.search',['game_id'=>$id]);
        foreach([$nsfw,$qa,$banned,$deleted] as $game)$this->get($url($game['game']))->assertNotFound();
        $this->actingAs($owner)->get($url($qa['game']))->assertOk();
        $this->get($url($nsfw['game']))->assertNotFound();
        $this->actingAs($member)->get($url($qa['game']))->assertNotFound();
        $this->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $member->unsetRelation('settings');
        $this->get($url($nsfw['game']))->assertOk();
        foreach([$qa,$banned,$deleted] as $game)$this->get($url($game['game']))->assertNotFound();
    }
}
