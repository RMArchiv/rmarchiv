<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Game;
use App\Models\User;
use App\Helpers\CheckRateableHelper;
use App\Helpers\DatabaseHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\ArchiveFixtures;

final class GameReviewsTest extends TestCase
{
    use RefreshDatabase;

    private function grant(string $role,string $permission): void
    {
        $id=DB::table('user_permissions')->where('name',$permission)->value('id')
            ?:DB::table('user_permissions')->insertGetId(['name'=>$permission]);
        DB::table('user_permission_role')->insertOrIgnore([
            'role_id'=>DB::table('user_roles')->where('name',$role)->value('id'),'permission_id'=>$id
        ]);
    }

    private function row(int $game, User $user, string $body,int $up,int $down,array $extra=[]): int
    {
        return DB::table('comments')->insertGetId(array_replace([
            'user_id'=>$user->id,'content_type'=>'game','content_id'=>$game,
            'comment_md'=>$body,'comment_html'=>'','vote_up'=>$up,'vote_down'=>$down,
            'deleted'=>0,'delete_reason'=>'','created_at'=>'2020-01-01 10:00:00','updated_at'=>'2020-01-01 10:00:00'
        ],$extra));
    }

    public function test_existing_records_are_partitioned_without_copying_or_double_counting(): void
    {
        $owner=ArchiveFixtures::account('review-owner');
        $other=ArchiveFixtures::account('review-other');
        $game=ArchiveFixtures::game($owner)['game'];
        $old=$this->row($game,$owner,'Old positive fixture',1,0);
        $new=$this->row($game,$owner,'Latest negative fixture',0,1);
        $plain=$this->row($game,$owner,'Ordinary fixture discussion',0,0);
        $ambiguous=$this->row($game,$owner,'Ambiguous fixture vote',1,1);
        $pure=$this->row($game,$other,'',1,0);
        $htmlOnly=$this->row($game,$other,'',0,0,['comment_html'=>'<p>Legacy HTML-only fixture</p>']);
        $moderated=$this->row($game,$other,'Moderated fixture',0,1,['deleted'=>1]);
        $soft=$this->row($game,$other,'Soft deleted fixture',0,1,['deleted_at'=>now()]);
        $before=DB::table('comments')->where('content_id',$game)->orderBy('id')->get()->toJson();
        $response=$this->get('/games/'.$game)->assertOk()->assertViewHas('gameVotes',fn($v)=>$v===['up'=>1,'down'=>1,'avg'=>0.0] || ($v['up']===1&&$v['down']===1&&$v['avg']==0));
        $response->assertSee('Old positive fixture')->assertSee('Latest negative fixture')
            ->assertSee('Ordinary fixture discussion')->assertSee('Ambiguous fixture vote')
            ->assertSee(__('game_reviews.historical'))->assertSee(__('game_reviews.ambiguous'))
            ->assertSee('Legacy HTML-only fixture')->assertDontSee('Moderated fixture')->assertDontSee('Soft deleted fixture');
        $response->assertDontSee('@props(',false)->assertDontSee('@endphp',false);
        $dom=new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xp=new \DOMXPath($dom);
        foreach([$old,$new,$ambiguous] as $id){
            $this->assertSame(1,$xp->query('//*[@id="game-reviews"]//*[@id="v'.$id.'" and @data-game-review]')->length);
            $this->assertSame(1,$xp->query('//*[@id="game-comments"]//*[@id="c'.$id.'" and @data-game-comment]')->length);
            $this->assertSame(1,$xp->query('//*[@id="c'.$id.'"]')->length);
        }
        foreach([$plain,$htmlOnly] as $id){
            $this->assertSame(1,$xp->query('//*[@id="game-comments"]//*[@id="c'.$id.'" and @data-game-comment]')->length);
            $this->assertSame(0,$xp->query('//*[@id="game-reviews"]//*[@data-vote-id="'.$id.'"]')->length);
        }
        $this->assertSame(1,$xp->query('//*[@id="game-reviews"]//*[@id="c'.$pure.'" and @data-game-review]')->length);
        $this->assertSame(0,$xp->query('//*[@id="game-comments"]//*[@id="c'.$pure.'"]')->length);
        $this->assertSame(0,$xp->query('//*[@id="game-comments"]//*[@data-game-review]')->length);
        $reviewText=$xp->query('//*[@id="game-reviews"]')->item(0)->textContent;
        foreach(['Old positive fixture','Latest negative fixture','Ambiguous fixture vote','Ordinary fixture discussion','Legacy HTML-only fixture'] as $body){
            $this->assertStringNotContainsString($body,$reviewText);
            $this->assertSame(1,substr_count($xp->query('//*[@id="game-comments"]')->item(0)->textContent,$body));
        }
        $this->assertSame($before,DB::table('comments')->where('content_id',$game)->orderBy('id')->get()->toJson());
        DatabaseHelper::setVotesAndComments($game);
        $this->assertDatabaseHas('games',['id'=>$game,'voteup'=>1,'votedown'=>1,'comments'=>6]);
        $this->assertSame(1,Game::findOrFail($game)->votes['up']);
    }

    public function test_web_and_api_share_vote_eligibility_and_moderation_without_losing_comments(): void
    {
        Event::fake([\App\Events\Obyx::class]);
        $writer=ArchiveFixtures::account('review-writer','review-writer');
        $other=ArchiveFixtures::account('review-unprivileged');
        $mod=ArchiveFixtures::account('review-moderator','review-mod');
        $this->grant('review-writer','create-game-comments');
        $this->grant('review-mod','admin-comments');
        $game=ArchiveFixtures::game($writer)['game'];
        $path='/games/'.$game;
        $review=['content_type'=>'game','content_id'=>$game,'entry_kind'=>'review','rating'=>'up'];
        $this->get($path)->assertOk()->assertSee('data-reviews-empty',false)->assertDontSee('data-review-form',false);
        $this->actingAs($other)->postJson('/comment',$review)->assertForbidden();
        $this->actingAs($writer)->get($path)->assertOk()->assertSee('data-review-form',false);
        $this->postJson('/comment',array_replace($review,['rating'=>'neut']))->assertUnprocessable();
        $this->postJson('/comment',array_replace($review,['msg'=>'Text must be a comment']))->assertUnprocessable();
        $this->assertDatabaseMissing('comments',['content_id'=>$game]);
        $this->postJson('/comment',array_replace($review,['content_type'=>'news']))->assertStatus(404);
        $this->post('/comment',$review)->assertRedirect(route('games.show',$game).'#game-reviews');
        $id=DB::table('comments')->where('content_id',$game)->where('vote_up',1)->value('id');
        $this->assertDatabaseHas('comments',['id'=>$id,'comment_md'=>'','comment_html'=>'','vote_up'=>1,'vote_down'=>0]);
        $this->get($path)->assertOk()->assertSee('data-discussion-empty',false);
        $this->postJson('/comment',array_replace($review,['rating'=>'down']))->assertConflict();
        $token='review-fixture-token';
        DB::table('users')->where('id',$writer->id)->update(['api_token'=>hash('sha256',$token)]);
        $headers=['Authorization'=>'Bearer '.$token];
        $this->postJson('/api/v3/games/'.$game.'/ratings',['rating'=>'down'],$headers)->assertConflict();
        $comment=['content_type'=>'game','content_id'=>$game,'entry_kind'=>'comment','rating'=>'neut','msg'=>'Separate fixture comment'];
        $this->actingAs($writer)->postJson('/comment',array_replace($comment,['rating'=>'up']))->assertUnprocessable();
        $this->post('/comment',$comment)->assertRedirect(route('games.show',$game).'#game-comments');
        $this->get($path)->assertOk()->assertSee('data-review-already',false)->assertDontSee('data-review-form',false)
            ->assertSee('Separate fixture comment');
        $this->assertDatabaseHas('games',['id'=>$game,'voteup'=>1,'votedown'=>0,'comments'=>2]);
        $this->actingAs($mod)->post('/comment/delete/'.$id,['reason'=>'Synthetic moderation'])->assertRedirect();
        $this->assertDatabaseHas('games',['id'=>$game,'voteup'=>0,'votedown'=>0,'comments'=>1]);
        $this->actingAs($writer)->get($path)->assertOk()->assertSee('data-review-form',false);
        $this->postJson('/api/v3/games/'.$game.'/ratings',['rating'=>'down','comment'=>'API fixture review'],$headers)->assertCreated();
        $this->actingAs($mod)->post('/comment/restore/'.$id)->assertRedirect();
        $this->assertDatabaseHas('games',['id'=>$game,'voteup'=>0,'votedown'=>1,'comments'=>3]);
        $this->getJson('/api/v3/comments?type=game&id='.$game)->assertOk()->assertJsonCount(3,'data');
        $this->get($path)->assertOk()->assertSee('API fixture review')->assertSee(__('game_reviews.historical'));
        $this->assertFalse(CheckRateableHelper::checkRateable('game',$game,$writer->id));
        DB::table('comments')->where('content_id',$game)->where(fn($q)=>$q->where('vote_up',1)->orWhere('vote_down',1))->update(['deleted_at'=>now()]);
        $this->assertTrue(CheckRateableHelper::checkRateable('game',$game,$writer->id));
        $restricted=ArchiveFixtures::game($writer,true)['game'];
        $this->actingAs($writer)->postJson('/comment',array_replace($review,['content_id'=>$restricted]))->assertNotFound();
    }
}
