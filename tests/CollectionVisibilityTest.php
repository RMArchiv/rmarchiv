<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Tests\Support\ArchiveFixtures;

final class CollectionVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_lists_are_not_discoverable_and_publication_is_explicit(): void
    {
        config(['app.url'=>'https://dev.rmarchiv.de']);
        $owner=ArchiveFixtures::account('collection-owner');
        $other=ArchiveFixtures::account('collection-other','admin');
        $game=ArchiveFixtures::game($owner);
        $legacy=DB::table('user_lists')->insertGetId(['user_id'=>$owner->id,'title'=>'Public legacy fixture','desc_md'=>'Legacy','desc_html'=>'Legacy','created_at'=>now(),'updated_at'=>now()]);
        $this->actingAs($owner)->get('/lists/create')->assertOk()->assertSee('value="private" selected',false);
        $this->post('/lists/create',['title'=>'PRIVATE_COLLECTION_FIXTURE','desc'=>'Private fixture body','visibility'=>'private'])->assertRedirect();
        $id=DB::table('user_lists')->where('title','PRIVATE_COLLECTION_FIXTURE')->value('id');
        $path='/lists/'.$owner->id.'/show/'.$id;
        $visibility='/lists/'.$id.'/visibility';
        $this->assertDatabaseHas('user_lists',['id'=>$legacy,'is_public'=>1]);
        $this->assertDatabaseHas('user_lists',['id'=>$id,'is_public'=>0]);
        $this->post('/lists/'.$id.'/add_game/'.$game['game'])->assertRedirect();
        $this->get($path)->assertOk()->assertSee('data-list-visibility="private"',false)
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertDontSee('rel="canonical"',false)->assertDontSee('data-collection-share',false);
        $this->get('/lists/'.$owner->id)->assertOk()->assertSee('PRIVATE_COLLECTION_FIXTURE');
        $this->get('/users/'.$owner->id)->assertOk()->assertDontSee('PRIVATE_COLLECTION_FIXTURE');
        $this->getJson('/api/v3/lists/'.$id)->assertNotFound();
        $this->getJson('/api/v3/users/'.$owner->id.'/lists')->assertOk()->assertDontSee('PRIVATE_COLLECTION_FIXTURE');
        $this->postJson($visibility,['visibility'=>'public'])->assertUnprocessable();
        $this->actingAs($other)->getJson($path)->assertNotFound();
        $this->postJson($visibility,['visibility'=>'public','confirm'=>'1'])->assertNotFound();
        $this->postJson('/lists/delete/'.$id)->assertNotFound();
        $this->get('/lists/'.$owner->id)->assertOk()->assertDontSee('PRIVATE_COLLECTION_FIXTURE')->assertSee('Public legacy fixture');
        Auth::logout();
        $this->get($path)->assertNotFound();
        $this->get('/lists/'.$owner->id)->assertOk()->assertDontSee('PRIVATE_COLLECTION_FIXTURE')->assertSee('Public legacy fixture');
        $this->actingAs($owner)->post($visibility,['visibility'=>'public','confirm'=>'1'])->assertRedirect($path);
        Auth::logout();
        $this->get($path.'?token=synthetic-secret')->assertOk()->assertSee('Private fixture body')
            ->assertSee('data-collection-share',false)->assertSee('value="https://dev.rmarchiv.de'.$path.'"',false)
            ->assertDontSee('synthetic-secret')->assertHeader('Cache-Control','no-store, private');
        $this->getJson('/api/v3/lists/'.$id)->assertOk()->assertJsonPath('data.id',$id);
        $this->get('/users/'.$owner->id)->assertOk()->assertSee('PRIVATE_COLLECTION_FIXTURE');
        $this->actingAs($owner)->post($visibility,['visibility'=>'private'])->assertRedirect($path);
        $this->get($path)->assertOk()->assertDontSee('data-collection-share',false);
        Auth::logout();
        $this->get($path)->assertNotFound();
        $this->getJson('/api/v3/lists/'.$id)->assertNotFound();
        $this->assertDatabaseHas('user_list_items',['list_id'=>$id,'content_id'=>$game['game']]);
    }
}
