<?php

declare(strict_types=1);

namespace Tests;

use App\Models\BoardPost;
use App\Support\BoardReactions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ForumReactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_reaction_is_idempotent_scoped_and_withdrawable_without_other_account_changes(): void
    {
        $writer = ArchiveFixtures::account('forum-reaction-a','writer');
        $other = ArchiveFixtures::account('forum-reaction-b','writer');
        $member = ArchiveFixtures::account('forum-reaction-member');
        $banned = ArchiveFixtures::account('forum-reaction-banned','writer',true);
        $role = DB::table('user_roles')->where('name','writer')->value('id');
        $permission = DB::table('user_permissions')->where('name','create-posts')->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name'=>'create-posts']);
        DB::table('user_permission_role')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$permission]);
        $f = ArchiveFixtures::forumThread($writer,2,now()->toDateTimeString());
        $g = ArchiveFixtures::forumThread($writer,1,now()->toDateTimeString());
        $id = $f['posts'][0];
        $url = route('board.post.reaction',[$f['thread'],$id]);
        $page = '/board/thread/'.$f['thread'].'?page=1';
        $this->get($url)->assertStatus(405);
        $this->head($url)->assertStatus(405);
        $this->postJson($url,['enabled'=>true])->assertUnauthorized();
        $this->get($page)->assertOk()->assertDontSee('name="enabled"',false);
        $this->actingAs($member)->postJson($url,['enabled'=>true])->assertForbidden();
        $this->actingAs($banned)->postJson($url,['enabled'=>true])->assertForbidden();
        $this->actingAs($writer)->postJson($url,['enabled'=>'toggle'])->assertUnprocessable();
        $this->postJson(route('board.post.reaction',[$f['thread'],$g['posts'][0]]),['enabled'=>true])->assertNotFound();
        $this->assertDatabaseCount('board_post_reactions',0);
        $this->post($url,['enabled'=>1,'user_id'=>$other->id])->assertRedirect(BoardPost::permalink($f['thread'],$id));
        $stamp=DB::table('board_post_reactions')->where('user_id',$writer->id)->value('created_at');
        $this->travel(2)->seconds();
        $this->post($url,['enabled'=>1])->assertRedirect();
        $this->assertDatabaseCount('board_post_reactions',1);
        $this->assertSame($stamp,DB::table('board_post_reactions')->where('user_id',$writer->id)->value('created_at'));
        $this->assertDatabaseMissing('board_post_reactions',['user_id'=>$other->id]);
        $this->get($page)->assertOk()->assertSee('aria-pressed="true"',false);
        $this->actingAs($other)->get($page)->assertOk()->assertDontSee('aria-pressed="true"',false);
        $this->post($url,['enabled'=>1])->assertRedirect();
        $posts=BoardPost::whereThreadId($f['thread'])->get();
        $this->assertSame(['total'=>2,'own'=>false],BoardReactions::forPosts($posts,null)[$id]);
        $this->assertSame(['total'=>2,'own'=>true],BoardReactions::forPosts($posts,$writer->id)[$id]);
        $this->assertSame([$id],array_column(iterator_to_array(BoardReactions::records($writer)),'post_id'));
        DB::table('board_threads')->where('id',$f['thread'])->update(['closed'=>1]);
        $this->postJson(route('board.post.reaction',[$f['thread'],$f['posts'][1]]),['enabled'=>true])->assertForbidden();
        $this->get($page)->assertOk()->assertSee('aria-pressed="true"',false);
        $this->post($url,['enabled'=>0])->assertRedirect();
        $this->post($url,['enabled'=>0])->assertRedirect();
        $this->assertDatabaseHas('board_post_reactions',['user_id'=>$writer->id,'post_id'=>$id]);
        $this->assertDatabaseMissing('board_post_reactions',['user_id'=>$other->id,'post_id'=>$id]);
        $this->actingAs($writer)->post($url,['enabled'=>0])->assertRedirect();
        $this->assertDatabaseCount('board_post_reactions',0);
        DB::table('board_threads')->where('id',$f['thread'])->update(['closed'=>0]);
        $this->post($url,['enabled'=>1])->assertRedirect();
        DB::table('board_posts')->where('id',$id)->delete();
        $this->assertDatabaseCount('board_post_reactions',0);
        $this->postJson($url,['enabled'=>true])->assertNotFound();
    }
}
