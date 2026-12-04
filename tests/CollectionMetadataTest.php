<?php

declare(strict_types=1);

namespace Tests;

use App\Models\UserList;
use App\Services\CollectionMetadata;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class CollectionMetadataTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_and_api_creation_share_lossless_metadata_validation(): void
    {
        $owner=ArchiveFixtures::account('collection-create-owner');
        $this->actingAs($owner);
        DB::table('users')->where('id',$owner->id)->update(['api_token'=>hash('sha256','fixture-collection-create')]);
        $headers=['Authorization'=>'Bearer fixture-collection-create'];
        $api='/api/v3/users/me/lists';
        foreach ([
            ['title'=>"Invalid\x01",'desc'=>'Valid'],
            ['title'=>'Valid','desc'=>str_repeat('&',2000)],
            ['title'=>str_repeat('a',256),'desc'=>'Valid'],
            ['title'=>'Valid','desc'=>str_repeat('a',5001)],
        ] as $invalid) {
            $this->postJson('/lists/create',$invalid+['visibility'=>'private'])->assertUnprocessable();
            $this->postJson($api,$invalid+['visibility'=>'private'],$headers)->assertUnprocessable();
        }
        $this->post('/lists/create',['title'=>'','desc'=>'Private invalid draft','visibility'=>'private'])
            ->assertStatus(422)->assertSee('Private invalid draft')->assertSessionMissing('_old_input.desc');
        $this->assertDatabaseCount('user_lists',0);
        $title='Sammlung 日本語 ä 🎮';
        $desc='**Beschreibung** 日本語 ä 👩‍💻 é';
        $this->post('/lists/create',['title'=>$title,'desc'=>$desc,'visibility'=>'private'])->assertRedirect();
        $id=DB::table('user_lists')->where('user_id',$owner->id)->value('id');
        $this->assertDatabaseHas('user_lists',['id'=>$id,'is_public'=>0]);
        $this->assertSame(strtoupper(bin2hex($title)),DB::table('user_lists')->where('id',$id)->selectRaw('HEX(title) AS bytes')->value('bytes'));
        $this->assertSame($desc,UserList::findOrFail($id)->desc_md);
        $this->assertSame($title,UserList::findOrFail($id)->title);
        $this->assertSame(0,DB::table('revisions')->where('revisionable_type',UserList::class)->where('revisionable_id',$id)->count());
        $this->get('/lists/'.$owner->id.'/show/'.$id)->assertOk()->assertSee('<strong>Beschreibung</strong>',false)->assertSee('👩‍💻');
        $this->get('/lists/'.$owner->id)->assertOk()->assertSee($title);
        $this->get('/lists/'.$id.'/edit')->assertOk()->assertSee($desc);
        $this->get('/users/'.$owner->id)->assertOk()->assertDontSee($title);
        $this->postJson($api,['title'=>'Legacy public empty description'],$headers)->assertCreated()
            ->assertJsonPath('data.desc_md','')->assertJsonPath('data.desc_html','');
        $this->assertDatabaseHas('user_lists',['title'=>'Legacy public empty description','is_public'=>1]);
        $this->postJson('/lists/create',['title'=>'Web still requires description'])->assertUnprocessable();
        $this->assertDatabaseCount('user_lists',2);
    }

    public function test_supplementary_unicode_public_revisions_and_all_read_projections(): void
    {
        $owner=ArchiveFixtures::account('collection-unicode-owner');
        $game=ArchiveFixtures::game($owner);
        DB::table('users')->where('id',$owner->id)->update(['api_token'=>hash('sha256','fixture-collection-unicode')]);
        $headers=['Authorization'=>'Bearer fixture-collection-unicode'];
        $this->actingAs($owner);
        $api='/api/v3/users/me/lists';
        $title='Unicode 🎮 𐐷 é';
        $desc='**👩‍💻** 𠮷';
        $created=$this->postJson($api,['title'=>$title,'desc'=>$desc,'visibility'=>'public'],$headers)->assertCreated()
            ->assertJsonPath('data.title',$title)->assertJsonPath('data.desc_md',$desc);
        $id=$created->json('data.id');
        $old=UserList::findOrFail($id);
        $this->get('/users/'.$owner->id)->assertOk()->assertSee($title);
        $this->get('/games/'.$game['game'])->assertOk()->assertSee($title);
        $this->getJson('/api/v3/users/'.$owner->id.'/lists')->assertOk()->assertJsonPath('data.0.title',$title);
        $this->getJson('/api/v3/lists/'.$id)->assertOk()->assertJsonPath('data.desc_md',$desc);
        $newTitle='New 🐉';
        $newDesc='New **🚀**';
        $this->putJson($api.'/'.$id,['title'=>$newTitle],$headers)->assertOk()
            ->assertJsonPath('data.title',$newTitle)->assertJsonPath('data.desc_md',$desc);
        $this->post('/lists/'.$id.'/edit',['title'=>$newTitle,'desc'=>$newDesc,'revision'=>CollectionMetadata::revision(UserList::findOrFail($id))])->assertRedirect();
        $stored=UserList::findOrFail($id);
        $this->assertSame($newDesc,$stored->desc_md);
        $this->assertSame($newTitle,$stored->title);
        $revisions=$stored->revisionHistory()->get()->keyBy('key');
        $this->assertSame($title,$revisions['title']->old_value);
        $this->assertSame($newTitle,$revisions['title']->new_value);
        $this->assertSame($desc,$revisions['desc_md']->old_value);
        $this->assertSame($newDesc,$revisions['desc_md']->new_value);
        $this->assertSame($old->desc_html,$revisions['desc_html']->old_value);
        $this->assertSame($stored->desc_html,$revisions['desc_html']->new_value);
        $this->assertCount(3,$revisions);
        $this->assertSame($newTitle,UserList::classRevisionHistory()->firstWhere('key','title')->new_value);
        $this->postJson('/lists/'.$id.'/edit',['title'=>$title,'desc'=>$desc,'revision'=>CollectionMetadata::revision($old)])->assertStatus(409);
        $this->putJson($api.'/'.$id,['title'=>str_repeat('🎮',255)],$headers)->assertOk()->assertJsonPath('data.title',str_repeat('🎮',255));
        $this->putJson($api.'/'.$id,['title'=>str_repeat('🎮',256)],$headers)->assertUnprocessable();
        $this->putJson($api.'/'.$id,['desc'=>str_repeat('𠮷',5000)],$headers)->assertOk()->assertJsonPath('data.desc_md',str_repeat('𠮷',5000));
        $this->putJson($api.'/'.$id,['desc'=>str_repeat('𠮷',5001)],$headers)->assertUnprocessable();
    }

    public function test_owner_editor_conflicts_and_private_metadata_boundaries(): void
    {
        $owner=ArchiveFixtures::account('collection-edit-owner');
        $other=ArchiveFixtures::account('collection-edit-other','admin');
        $game=ArchiveFixtures::game($owner);
        $id=DB::table('user_lists')->insertGetId(['user_id'=>$owner->id,'title'=>'Original collection','desc_md'=>'Original **description**','desc_html'=>'<p>Original <strong>description</strong></p>','is_public'=>0,'created_at'=>now(),'updated_at'=>now()]);
        $path='/lists/'.$id.'/edit';
        $detail='/lists/'.$owner->id.'/show/'.$id;
        $this->actingAs($owner)->post('/lists/'.$id.'/add_game/'.$game['game'])->assertRedirect();
        $items=DB::table('user_list_items')->where('list_id',$id)->get()->toJson();
        $revision=CollectionMetadata::revision(UserList::findOrFail($id));
        $this->get($detail)->assertOk()->assertSee('data-collection-edit-link',false);
        $this->get($path)->assertOk()->assertSee('value="Original collection"',false)
            ->assertSee('Original **description**')->assertSee($revision)
            ->assertHeader('Cache-Control','no-store, private')->assertDontSee('rel="canonical"',false);
        $this->post($path,['title'=>'','desc'=>'Private invalid draft','revision'=>$revision])
            ->assertStatus(422)->assertSee('Private invalid draft')->assertSessionMissing('_old_input.desc');
        foreach([
            ['title'=>"Invalid\x01",'desc'=>'Valid'],
            ['title'=>'Valid','desc'=>str_repeat('&',2000)],
            ['title'=>'Valid','desc'=>str_repeat('a',5001)],
        ] as $invalid) $this->postJson($path,$invalid+['revision'=>$revision])->assertUnprocessable();
        $this->postJson($path,['title'=>'Changed','desc'=>'New','revision'=>$revision,'visibility'=>'public'])->assertUnprocessable();
        $before=DB::table('revisions')->where('revisionable_type',UserList::class)->where('revisionable_id',$id)->count();
        $this->post($path,['title'=>'Updated ä collection','desc'=>'**Updated** <script>literal</script>','revision'=>$revision])->assertRedirect($detail);
        $this->get($detail)->assertOk()->assertSee('Updated ä collection')->assertSee('<strong>Updated</strong>',false)->assertDontSee('<script>literal</script>',false);
        $this->assertDatabaseHas('user_lists',['id'=>$id,'is_public'=>0,'user_id'=>$owner->id]);
        $this->assertSame($before,DB::table('revisions')->where('revisionable_type',UserList::class)->where('revisionable_id',$id)->count());
        $this->assertSame($items,DB::table('user_list_items')->where('list_id',$id)->get()->toJson());
        $this->postJson($path,['title'=>'Stale overwrite','desc'=>'Old','revision'=>$revision])->assertStatus(409);
        $this->assertDatabaseHas('user_lists',['id'=>$id,'title'=>'Updated ä collection']);
        $fresh=CollectionMetadata::revision(UserList::findOrFail($id));
        $this->post('/lists/'.$id.'/visibility',['visibility'=>'public','confirm'=>'1'])->assertRedirect();
        $this->postJson($path,['title'=>'Stale after visibility','desc'=>'Old','revision'=>$fresh])->assertStatus(409);
        $this->actingAs($other)->getJson($path)->assertForbidden();
        $this->actingAs($owner)->post('/lists/'.$id.'/visibility',['visibility'=>'private'])->assertRedirect();
        $this->actingAs($other)->getJson($path)->assertNotFound();
        $this->postJson($path,['title'=>'Foreign','desc'=>'Foreign','revision'=>$fresh])->assertNotFound();
        Auth::logout();
        $this->get($path)->assertRedirect(route('login'));
        $this->get($detail)->assertNotFound();
    }

    public function test_editor_requires_real_csrf_token(): void
    {
        $owner=ArchiveFixtures::account('collection-edit-csrf');
        $id=DB::table('user_lists')->insertGetId(['user_id'=>$owner->id,'title'=>'Original','desc_md'=>'Original','desc_html'=>'Original','is_public'=>0,'created_at'=>now(),'updated_at'=>now()]);
        $revision=CollectionMetadata::revision(UserList::findOrFail($id));
        $this->actingAs($owner)->withSession(['_token'=>'fixture-csrf-token']);
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests(){return false;}
        });
        $input=['title'=>'Changed','desc'=>'Fixture','revision'=>$revision];
        $path='/lists/'.$id.'/edit';
        $this->postJson($path,$input)->assertStatus(419);
        $this->postJson($path,$input+['_token'=>'wrong'])->assertStatus(419);
        $this->assertDatabaseHas('user_lists',['id'=>$id,'title'=>'Original']);
        $this->post($path,$input+['_token'=>'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseHas('user_lists',['id'=>$id,'title'=>'Changed']);
    }

    public function test_legacy_api_partial_updates_share_the_locked_metadata_service(): void
    {
        $owner=ArchiveFixtures::account('collection-api-editor');
        $id=DB::table('user_lists')->insertGetId(['user_id'=>$owner->id,'title'=>'Fixture title','desc_md'=>'Fixture description','desc_html'=>'<p>Fixture description</p>','is_public'=>0,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('users')->where('id',$owner->id)->update(['api_token'=>hash('sha256','fixture-collection-edit')]);
        $headers=['Authorization'=>'Bearer fixture-collection-edit'];
        $path='/api/v3/users/me/lists/'.$id;
        $this->putJson($path,['title'=>'API title'],$headers)->assertOk()->assertJsonPath('data.desc_md','Fixture description');
        $this->putJson($path,['desc'=>'**API description**'],$headers)->assertOk()->assertJsonPath('data.title','API title');
        $this->putJson($path,['desc'=>''],$headers)->assertOk()->assertJsonPath('data.desc_md','');
        $state=DB::table('user_lists')->where('id',$id)->first();
        $this->travel(2)->seconds();
        $this->putJson($path,['title'=>'API title'],$headers)->assertOk();
        $this->assertSame($state->updated_at,DB::table('user_lists')->where('id',$id)->value('updated_at'));
        $this->assertDatabaseHas('user_lists',['id'=>$id,'is_public'=>0,'title'=>'API title','desc_md'=>'']);
    }
}
