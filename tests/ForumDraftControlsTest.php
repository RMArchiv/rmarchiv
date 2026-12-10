<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ForumDraftControlsTest extends TestCase
{
    use RefreshDatabase;

    private function scope(string $html): string
    {
        $dom = new \DOMDocument();
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        return (new \DOMXPath($dom))->evaluate('string(//body/@data-forum-draft-scope)');
    }

    public function test_controls_are_permission_and_form_scoped_and_guest_has_no_identity(): void
    {
        $writer = ArchiveFixtures::account('forum-draft-writer','writer');
        $other = ArchiveFixtures::account('forum-draft-other','writer');
        $member = ArchiveFixtures::account('forum-draft-member');
        $role = DB::table('user_roles')->where('name','writer')->value('id');
        foreach (['create-threads','create-posts'] as $name) {
            $permission = DB::table('user_permissions')->where('name',$name)->value('id')
                ?: DB::table('user_permissions')->insertGetId(['name'=>$name]);
            DB::table('user_permission_role')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$permission]);
        }
        $f = ArchiveFixtures::forumThread($writer,2,now()->toDateTimeString());
        $path = '/board/thread/'.$f['thread'].'?page=1';
        $guest = $this->get($path)->assertOk()->assertDontSee('data-forum-draft="reply:',false);
        $this->assertSame('', $this->scope($guest->getContent()));
        $a = $this->actingAs($writer)->get($path)->assertOk()->assertSee('data-forum-draft="reply:'.$f['thread'].'"',false)
            ->assertHeader('Cache-Control','no-store, private');
        $scope = $this->scope($a->getContent());
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/',$scope);
        // HTTP test clients do not carry the session cookie automatically.
        // Reuse the actual synthetic session, just as a browser does.
        $this->withCookie(config('session.cookie'), $a->getCookie(config('session.cookie'))->getValue());
        $cat = $this->get('/board/cat/'.$f['cat'])->assertOk()->assertSee('data-forum-draft="topic:'.$f['cat'].'"',false);
        $this->assertSame($scope,$this->scope($cat->getContent()));
        $this->get('/board')->assertOk()->assertSee('data-forum-draft-manager',false);
        $b=$this->actingAs($other)->get($path)->assertOk();
        $this->assertNotSame($scope,$this->scope($b->getContent()));
        $this->actingAs($member)->get($path)->assertOk()->assertDontSee('data-forum-draft="reply:',false);
        $this->get('/board/cat/'.$f['cat'])->assertOk()->assertDontSee('data-forum-draft="topic:',false);
        DB::table('board_threads')->where('id',$f['thread'])->update(['closed'=>1]);
        $this->actingAs($writer)->get($path)->assertOk()->assertDontSee('data-forum-draft="reply:',false);
        $this->assertDatabaseCount('board_posts',2);
        $this->assertDatabaseCount('board_threads',1);
    }
}
