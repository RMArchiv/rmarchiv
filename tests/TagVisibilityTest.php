<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class TagVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function tag(string $name, array $relations = [], ?int $parent = null): int
    {
        $id = DB::table('tags')->insertGetId(['title'=>'SyntheticTag '.$name,'parent_id'=>$parent]);
        foreach ($relations as [$type,$content]) {
            DB::table('tag_relations')->insert(['tag_id'=>$id,'content_type'=>$type,'content_id'=>$content]);
        }
        return $id;
    }

    private function assertMetadata(array $visible, array $hidden, bool $publicApi = false): void
    {
        $response = $publicApi
            ? $this->getJson('/api/v3/meta/tags')
            : $this->getJson('/ac_tag/SyntheticTag');
        $response->assertOk()->assertHeader('Cache-Control','no-store, private');
        $rows = $publicApi ? $response->json('data') : $response->json();
        $actual = array_map(fn ($row) => (int)$row['id'], $rows);
        foreach ($visible as $id) $this->assertContains($id,$actual);
        foreach ($hidden as $id) $this->assertNotContains($id,$actual);
        $this->assertCount(count(array_unique($actual)), $actual);
    }

    public function test_metadata_and_direct_links_follow_current_visibility_and_preserve_public_taxonomy(): void
    {
        $author = ArchiveFixtures::account('tag-visibility-author','owner');
        $other = ArchiveFixtures::account('tag-visibility-other');
        $public = ArchiveFixtures::game($author);
        $adult = ArchiveFixtures::game($author,true);
        $banned = ArchiveFixtures::game($author);
        $deleted = ArchiveFixtures::game($author);
        $qa = ArchiveFixtures::game($author);
        DB::table('games')->where('id',$banned['game'])->update(['is_banned'=>1]);
        DB::table('games')->where('id',$deleted['game'])->update(['deleted_at'=>now()]);
        DB::table('games')->where('id',$qa['game'])->update(['internal_qa'=>1]);
        $news = DB::table('news')->insertGetId(['title'=>'Synthetic news','news_md'=>'Fixture','news_html'=>'<p>Fixture</p>',
            'news_category'=>'General','user_id'=>$author->id,'approved'=>1]);
        $draft = DB::table('news')->insertGetId(['title'=>'Synthetic draft','news_md'=>'Fixture','news_html'=>'<p>Fixture</p>',
            'news_category'=>'General','user_id'=>$author->id,'approved'=>0]);
        $removedNews = DB::table('news')->insertGetId(['title'=>'Synthetic removed','news_md'=>'Fixture','news_html'=>'<p>Fixture</p>',
            'news_category'=>'General','user_id'=>$author->id,'approved'=>1,'deleted_at'=>now()]);
        $resource = DB::table('resources')->insertGetId(['type'=>'gfx','cat'=>'charset','user_id'=>$author->id,
            'title'=>'Synthetic resource','desc_md'=>'Fixture','desc_html'=>'<p>Fixture</p>',
            'content_type'=>'url','content_path'=>'https://example.invalid/fixture','created_at'=>now(),'updated_at'=>now()]);
        $publicTag = $this->tag('public',[['game',$public['game']]]);
        $adultTag = $this->tag('adult',[['game',$adult['game']]]);
        $bannedTag = $this->tag('banned',[['game',$banned['game']]]);
        $deletedTag = $this->tag('deleted',[['game',$deleted['game']]]);
        $qaTag = $this->tag('qa',[['game',$qa['game']]]);
        $shared = $this->tag('shared',[['game',$public['game']],['game',$qa['game']]]);
        $unused = $this->tag('unused');
        $ancestor = $this->tag('ancestor',[['game',$qa['game']]]);
        $child = $this->tag('child',[['game',$public['game']]],$ancestor);
        $newsTag = $this->tag('published-news',[['news',$news]]);
        $draftTag = $this->tag('draft-news',[['news',$draft]]);
        $removedNewsTag = $this->tag('deleted-news',[['news',$removedNews]]);
        $resourceTag = $this->tag('resource',[['resource',$resource]]);
        $dangling = $this->tag('dangling',[['game',999999999]]);
        $unknown = $this->tag('unknown',[['unknown', $public['game']]]);
        $visible = [$publicTag,$shared,$unused,$ancestor,$child,$newsTag,$resourceTag];
        $hidden = [$adultTag,$bannedTag,$deletedTag,$qaTag,$draftTag,$removedNewsTag,$dangling,$unknown];

        $this->assertMetadata($visible,$hidden);
        $this->assertMetadata($visible,$hidden,true);
        $this->get('/tags')->assertOk()->assertHeader('Cache-Control','no-store, private');
        $this->getJson('/api/v3/meta/tags', ['If-None-Match'=>'*'])->assertOk()
            ->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('ETag');
        foreach ($hidden as $id) $this->get('/tags/game/'.$id)->assertNotFound()
            ->assertHeader('Cache-Control','no-store, private');
        foreach ($visible as $id) $this->get('/tags/game/'.$id)->assertOk()
            ->assertHeader('Cache-Control','no-store, private');
        $this->get('/tags/game/'.$shared)->assertOk()->assertSee('Synthetic Public Game');
        $this->actingAs($author)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->actingAs($author->fresh());
        $hiddenWithoutAdult = array_values(array_diff($hidden,[$adultTag]));
        $this->assertMetadata([...$visible,$adultTag],$hiddenWithoutAdult);
        $this->assertMetadata($visible,$hidden,true);
        $this->get('/tags/game/'.$adultTag)->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertSee('Synthetic Restricted Game');
        $this->get('/tags/game/'.$qaTag)->assertNotFound();
        $this->actingAs($other);
        $this->assertMetadata($visible,$hidden);
        $this->get('/tags/game/'.$adultTag)->assertNotFound();
        $this->actingAs($author->fresh())->post('/user_settings/nsfw',['show_nsfw'=>0])->assertRedirect();
        $this->actingAs($author->fresh());
        $this->assertMetadata($visible,$hidden);

        // A visibility change is effective immediately after the positive requests.
        DB::table('games')->where('id',$public['game'])->update(['is_banned'=>1]);
        DB::table('news')->where('id',$news)->update(['approved'=>0]);
        $revoked = [$publicTag,$shared,$ancestor,$child,$newsTag];
        $this->assertMetadata([$unused,$resourceTag],[...$hidden,...$revoked]);
        $this->assertMetadata([$unused,$resourceTag],[...$hidden,...$revoked],true);
        foreach ($revoked as $id) $this->get('/tags/game/'.$id)->assertNotFound()
            ->assertHeader('Cache-Control','no-store, private');
        $this->assertDatabaseCount('tags',15);
    }

    public function test_game_tag_creation_uses_same_internal_qa_boundary_as_editing(): void
    {
        $owner = ArchiveFixtures::account('tag-write-owner','owner');
        $editor = ArchiveFixtures::account('tag-write-editor','editor');
        $member = ArchiveFixtures::account('tag-write-member');
        $permission = DB::table('user_permissions')->insertGetId(['name'=>'create-games']);
        foreach ([$owner,$editor] as $actor) {
            DB::table('permission_user')->insert(['permission_id'=>$permission,'user_id'=>$actor->id,'user_type'=>\App\Models\User::class]);
        }
        $public = ArchiveFixtures::game($owner);
        $qa = ArchiveFixtures::game($owner);
        DB::table('games')->where('id',$qa['game'])->update(['internal_qa'=>1]);
        $payload = ['title'=>'SyntheticTag assigned QA','content_type'=>'game','content_id'=>$qa['game']];
        $this->actingAs($member)->postJson('/tags/create',$payload)->assertForbidden();
        $this->actingAs($editor)->postJson('/tags/create',$payload)->assertNotFound();
        $this->assertDatabaseMissing('tags',['title'=>$payload['title']]);
        $this->assertDatabaseCount('tag_relations',0);
        $this->post('/tags/create',[...$payload,'title'=>'SyntheticTag assigned public','content_id'=>$public['game']])->assertRedirect();
        $this->actingAs($owner)->post('/tags/create',$payload)->assertRedirect();
        $tag = DB::table('tags')->where('title',$payload['title'])->value('id');
        $this->assertDatabaseHas('tag_relations',['tag_id'=>$tag,'content_id'=>$qa['game'],'content_type'=>'game']);
        $this->assertMetadata([],[$tag],true);
        $this->actingAs($editor)->postJson('/tags/delete/game/'.$qa['game'].'/'.$tag)->assertForbidden();
        $this->assertDatabaseHas('tag_relations',['tag_id'=>$tag,'content_id'=>$qa['game']]);
    }
}
