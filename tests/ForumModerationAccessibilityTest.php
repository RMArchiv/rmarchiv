<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ForumModerationAccessibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_native_moderation_controls_follow_policy_and_preserve_feedback(): void
    {
        $writer = ArchiveFixtures::account('moderation-writer', 'writer');
        $mod = ArchiveFixtures::account('moderation-accessible', 'moderator');
        $banned = ArchiveFixtures::account('moderation-banned', 'moderator', true);
        foreach (['writer' => ['create-posts'], 'moderator' => ['mod-threads']] as $role => $names) {
            $roleId = DB::table('user_roles')->where('name', $role)->value('id');
            foreach ($names as $name) {
                $id = DB::table('user_permissions')->where('name', $name)->value('id')
                    ?: DB::table('user_permissions')->insertGetId(['name' => $name]);
                DB::table('user_permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
            }
        }
        $f = ArchiveFixtures::forumThread($writer, 2, now()->toDateTimeString());
        $url = '/board/thread/'.$f['thread'];
        $page = $url.'?page=1';
        $this->get($page)->assertOk()->assertSee('data-forum-thread-state="open"', false)
            ->assertDontSee('data-forum-moderation', false);
        $this->actingAs($writer)->get($page)->assertOk()->assertDontSee('data-forum-moderation', false)
            ->assertViewHas('moveCategories', fn($c)=>$c->isEmpty());
        $this->postJson($url.'/move', ['new_cat_id'=>$f['cat']])->assertForbidden();
        $this->actingAs($banned)->postJson($url.'/switchclosestate/1')->assertForbidden();
        $this->actingAs($mod)->get($page)->assertOk()->assertSee('data-forum-moderation',false)
            ->assertSee(__('forum_moderation.no_destination'))->assertDontSee('data-forum-move-form',false);
        $dest = ArchiveFixtures::forumThread($writer, 1, now()->toDateTimeString());
        $r = $this->get($page)->assertOk()->assertSee('data-forum-move-form',false)
            ->assertSee('for="new_cat_id"',false)->assertSee('aria-describedby="forum-state-help"',false)
            ->assertSee('<option value="">',false)->assertDontSee('id="moveThreadModal"',false)
            ->assertViewHas('moveCategories',fn($c)=>$c->pluck('id')->all()===[$dest['cat']]);
        $this->assertStringNotContainsString('value="'.$dest['cat'].'" selected', $r->getContent());

        $errorPage = $this->followingRedirects()->post($url.'/move',['new_cat_id'=>$f['cat']])->assertOk()
            ->assertSee('id="forum-move-error"',false)->assertSee('aria-invalid="true"',false)
            ->assertSee('aria-describedby="forum-move-help forum-move-error"',false);
        $dom = new \DOMDocument();
        $dom->loadHTML($errorPage->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $this->assertSame(1, (new \DOMXPath($dom))->query('//details[@data-forum-moderation and @open]')->length);
        $this->assertDatabaseHas('board_threads',['id'=>$f['thread'],'cat_id'=>$f['cat']]);
        $this->followingRedirects()->post($url.'/switchclosestate/1')->assertOk()
            ->assertSee('data-forum-thread-state="closed"',false)
            ->assertSee('data-forum-moderation-status',false)->assertSee(__('forum_moderation.closed_success'));
        $this->actingAs($writer)->postJson($url,['catid'=>$f['cat'],'msg'=>'Closed reply'])->assertForbidden();
        $this->actingAs($mod)->followingRedirects()->post($url.'/switchclosestate/0')->assertOk()
            ->assertSee('data-forum-thread-state="open"',false)->assertSee(__('forum_moderation.opened_success'));
        $this->followingRedirects()->post($url.'/move',['new_cat_id'=>$dest['cat']])->assertOk()
            ->assertSee(__('forum_moderation.moved_success'))
            ->assertViewHas('moveCategories',fn($c)=>$c->pluck('id')->all()===[$f['cat']]);
        foreach($f['posts'] as $id) $this->assertDatabaseHas('board_posts',['id'=>$id,'cat_id'=>$dest['cat'],'thread_id'=>$f['thread']]);
        $this->assertDatabaseHas('board_threads',['id'=>$f['thread'],'cat_id'=>$dest['cat'],'closed'=>0]);
        $this->assertDatabaseHas('board_threads',['id'=>$dest['thread'],'cat_id'=>$dest['cat']]);
        $this->get($page)->assertOk()->assertDontSee('data-forum-moderation-status',false);
    }
}
