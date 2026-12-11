<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PlaytimeGeneration;
use App\Services\ResourceCollections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceCollectionsHttpTest extends TestCase
{
    use RefreshDatabase;

    private const PATH='/library/resource-collections';

    private function resource($owner): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$owner->id,'title'=>'Synthetic collection HTTP resource',
            'desc_md'=>'','desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/fixture',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function privateResponse($response)
    {
        return $response->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeaderMissing('ETag')
            ->assertHeaderMissing('Last-Modified');
    }

    public function test_private_owner_contract_csrf_revision_and_generation(): void
    {
        $a=ArchiveFixtures::account('resource-collection-http-a');
        $b=ArchiveFixtures::account('resource-collection-http-b','owner');
        $resource=$this->resource($b);
        $path=self::PATH;
        $create=['title'=>'Private 🎮 <b>A</b>','generation'=>'0'];
        $this->privateResponse($this->getJson($path))->assertUnauthorized();
        $this->privateResponse($this->postJson($path,$create))->assertUnauthorized();
        $this->actingAs($a);
        $this->privateResponse($this->getJson($path))->assertNotFound();
        $this->privateResponse($this->postJson($path,$create))->assertNotFound();
        config(['resource_library.collections_enabled'=>true]);
        $this->privateResponse($this->getJson($path))->assertOk()->assertExactJson([
            'generation'=>'0','page'=>1,'total'=>0,'per_page'=>25,'collections'=>[],
        ]);
        $this->privateResponse($this->head($path))->assertOk();
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->withSession(['_token'=>'synthetic-collection-csrf']);
        $this->privateResponse($this->postJson($path,$create,['Sec-Fetch-Site'=>'same-origin']))->assertStatus(419);
        $this->assertDatabaseCount('user_resource_collections',0);
        $this->withHeader('X-CSRF-TOKEN','synthetic-collection-csrf');
        $id=$this->privateResponse($this->postJson($path,$create))->assertCreated()->json('id');
        $this->assertIsString($id);
        $detail=$path.'/'.$id;
        $item=$detail.'/items/'.$resource;
        $this->privateResponse($this->getJson($detail))->assertOk()
            ->assertJsonPath('collection.title',$create['title'])->assertJsonPath('collection.revision','0')
            ->assertJsonPath('items',[])->assertJsonMissingPath('collection.user_id');
        $this->privateResponse($this->postJson($item,['value'=>'1','generation'=>'0']))->assertOk()
            ->assertExactJson(['id'=>$id,'resource_id'=>$resource,'selected'=>true]);
        $stamp=DB::table('user_resource_collection_items')->value('created_at');
        $this->postJson($item,['value'=>'1','generation'=>'0'])->assertOk();
        $this->assertDatabaseCount('user_resource_collection_items',1);
        $this->assertSame($stamp,DB::table('user_resource_collection_items')->value('created_at'));
        $this->privateResponse($this->getJson($detail))->assertOk()
            ->assertJsonPath('collection.revision','1')->assertJsonPath('items.0.resource_id',$resource);
        $this->postJson($detail.'/rename',['title'=>'Stale','revision'=>'0','generation'=>'0'])->assertConflict();
        $this->postJson($detail.'/remove',['revision'=>'0','generation'=>'0'])->assertConflict();
        $this->postJson($detail.'/rename',['title'=>'Renamed 🎮','revision'=>'1','generation'=>'0'])->assertOk();
        $this->actingAs($b);
        $this->getJson($path)->assertJsonPath('collections',[]);
        $foreign=app(ResourceCollections::class)->create($b,'Foreign private',0);
        $this->privateResponse($this->getJson($detail))->assertNotFound()->assertExactJson(['message'=>'Resource collections request rejected.']);
        $this->postJson($detail.'/rename',['title'=>'Foreign write','revision'=>'2','generation'=>'0'])->assertNotFound();
        $this->postJson($detail.'/remove',['revision'=>'2','generation'=>'0'])->assertNotFound();
        foreach (['0','1'] as $value) $this->postJson($item,['value'=>$value,'generation'=>'0'])->assertNotFound();
        $this->assertDatabaseCount('user_resource_collection_items',1);
        $this->actingAs($a)->getJson($path)->assertJsonCount(1,'collections')
            ->assertJsonPath('collections.0.title','Renamed 🎮')->assertJsonPath('collections.0.revision','2');
        $this->getJson($path.'/'.$foreign)->assertNotFound();
        DB::transaction(function() use($a){
            DB::table('users')->where('id',$a->id)->lockForUpdate()->first();
            app(PlaytimeGeneration::class)->advance($a,0);
        });
        $this->postJson($path,$create)->assertConflict();
        $this->postJson($detail.'/rename',['title'=>'Stale','revision'=>'2','generation'=>'0'])->assertConflict();
        $this->postJson($detail.'/remove',['revision'=>'2','generation'=>'0'])->assertConflict();
        $this->postJson($item,['value'=>'0','generation'=>'0'])->assertConflict();
        $this->getJson($detail)->assertJsonPath('generation','1');
        $this->postJson($item,['value'=>'0','generation'=>'1'])->assertOk();
        $this->postJson($detail.'/remove',['revision'=>'3','generation'=>'1'])->assertOk()->assertExactJson(['id'=>$id,'deleted'=>true]);
        $this->assertDatabaseCount('user_resource_collection_items',0);
        $this->assertDatabaseHas('user_resource_collections',['id'=>$foreign,'user_id'=>$b->id]);
        $this->assertDatabaseHas('resources',['id'=>$resource]);
    }

    public function test_strict_input_and_disabled_environment_guards(): void
    {
        config(['resource_library.collections_enabled'=>true]);
        $a=ArchiveFixtures::account('resource-collection-http-guard');
        $b=ArchiveFixtures::account('resource-collection-http-other');
        $resource=$this->resource($b);
        $id=app(ResourceCollections::class)->create($a,'Guard',0);
        $path=self::PATH;
        $detail=$path.'/'.$id;
        $item=$detail.'/items/'.$resource;
        $this->actingAs($a);
        foreach (['?page=0','?page=01','?page[]=1','?page=100001','?user_id='.$b->id] as $query) {
            $this->privateResponse($this->getJson($path.$query))->assertUnprocessable();
            $this->getJson($detail.$query)->assertUnprocessable();
        }
        foreach (['0','01','9223372036854775808'] as $invalid) $this->getJson($path.'/'.$invalid)->assertUnprocessable();
        foreach ([['title'=>[],'generation'=>'0'],['title'=>'x','generation'=>0],['title'=>'x','generation'=>'00'],
            ['title'=>'x','generation'=>'9223372036854775808'],['title'=>'x','generation'=>'0','user_id'=>$b->id],
            ['title'=>'x','generation'=>'0','visibility'=>'public'],['title'=>'','generation'=>'0']] as $bad) {
            $this->privateResponse($this->postJson($path,$bad))->assertUnprocessable()
                ->assertExactJson(['message'=>'Resource collections request rejected.']);
        }
        $this->postJson($path.'?generation=0',['title'=>'x','generation'=>'0'])->assertUnprocessable();
        $this->postJson($detail.'/rename',['title'=>'x','revision'=>0,'generation'=>'0'])->assertUnprocessable();
        $this->postJson($detail.'/remove',['revision'=>'0','generation'=>'0','return_to'=>'https://example.invalid'])->assertUnprocessable();
        $this->postJson($item,['value'=>true,'generation'=>'0'])->assertUnprocessable();
        $this->postJson($detail.'/items/4294967296',['value'=>'1','generation'=>'0'])->assertUnprocessable();
        $this->assertDatabaseCount('user_resource_collections',1);
        $this->assertDatabaseCount('user_resource_collection_items',0);
        $this->withSession(['_token'=>'synthetic-guard-token']);
        $this->withHeader('X-CSRF-TOKEN','synthetic-guard-token');
        $env=app()->environment();
        try {
            app()->instance('env','production');
            $this->privateResponse($this->getJson($path))->assertNotFound();
            $this->privateResponse($this->postJson($detail.'/remove',['revision'=>'0','generation'=>'0']))->assertNotFound();
        } finally {app()->instance('env',$env);}
        config(['resource_library.collections_enabled'=>false]);
        $this->getJson($detail)->assertNotFound();
        $this->postJson($detail.'/remove',['revision'=>'0','generation'=>'0'])->assertNotFound();
        config(['resource_library.collections_enabled'=>true]);
        DB::table('users')->where('id',$a->id)->update(['banned_at'=>now()]);
        $this->privateResponse($this->getJson($path))->assertForbidden();
        $this->privateResponse($this->postJson($item,['value'=>'1','generation'=>'0']))->assertForbidden();
        $this->assertDatabaseCount('user_resource_collections',1);
        $this->assertDatabaseCount('user_resource_collection_items',0);
    }

    public function test_bounded_pages_and_shared_independent_write_throttle(): void
    {
        config(['resource_library.collections_enabled'=>true]);
        $a=ArchiveFixtures::account('resource-collection-http-page-a');
        $b=ArchiveFixtures::account('resource-collection-http-page-b');
        $service=app(ResourceCollections::class);
        $ids=[];
        for ($i=0;$i<26;$i++) $ids[]=(string)$service->create($a,'Synthetic '.$i,0);
        $this->actingAs($a);
        $this->assertSame(array_slice(array_reverse($ids),0,25),array_column($this->getJson(self::PATH)->assertOk()->assertJsonPath('total',26)->json('collections'),'id'));
        $this->assertSame([$ids[0]],array_column($this->getJson(self::PATH.'?page=2')->assertOk()->json('collections'),'id'));
        $detail=self::PATH.'/'.$ids[0];
        $resources=[];
        for ($i=0;$i<26;$i++) {
            $resources[]=$this->resource($b);
            $service->replaceItem($a,(int)$ids[0],end($resources),true,0);
        }
        $this->assertSame(array_slice(array_reverse($resources),0,25),array_column($this->getJson($detail)->assertOk()->assertJsonPath('total',26)->json('items'),'resource_id'));
        $this->assertSame([$resources[0]],array_column($this->getJson($detail.'?page=2')->assertOk()->json('items'),'resource_id'));
        $item=$detail.'/items/'.$resources[0];
        for ($i=0;$i<30;$i++) $this->postJson($item,['value'=>'1','generation'=>'0'])->assertOk();
        $this->privateResponse($this->postJson($detail.'/remove',['revision'=>'26','generation'=>'0']))->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertDatabaseCount('user_resource_collection_items',26);
        $this->actingAs($b)->postJson(self::PATH,['title'=>'Independent','generation'=>'0'])->assertCreated();
        $this->getJson(self::PATH)->assertJsonPath('total',1);
    }
}
