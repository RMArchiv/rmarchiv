<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceCollections;
use App\Services\ResourceFavorites;
use App\Services\ResourceIngressQaFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceIngressQaFixturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'resource_library.enabled'=>true,
            'resource_library.collections_enabled'=>true,
            'resource_library.qa_only'=>false,
            'resource_library.qa_user_ids'=>[],
        ]);
    }

    public function test_exact_fixture_supports_rename_membership_and_favorite_then_cleans_up(): void
    {
        $owner=ArchiveFixtures::account('resource-ingress-owner','owner');
        $fixtures=app(ResourceIngressQaFixtures::class);
        $collections=app(ResourceCollections::class);
        $favorites=app(ResourceFavorites::class);

        $created=$fixtures->create($owner,0);
        $this->assertSame(['status'=>'created','collections'=>2,'items'=>0,'favorites'=>0,'synthetic_resources'=>1],$created);
        try {
            $own=DB::table('user_resource_collections')->where('user_id',$owner->id)->first();
            $other=DB::table('user_resource_collections')->where('user_id','!=',$owner->id)->first();
            $resource=DB::table('resources')->where('user_id',$owner->id)->first();
            $this->assertNotNull($own);
            $this->assertNotNull($other);
            $this->assertNotNull($resource);
            $this->assertDatabaseHas('users',['id'=>$other->user_id]);
            $nonce=substr($own->title,strlen('RMArchiv QA Resource Ingress 845 '));
            $renamed='RMArchiv QA Resource Ingress 845 Renamed '.$nonce;
            $this->assertStringStartsWith('qa-ingress-',DB::table('users')->where('id',$other->user_id)->value('name'));

            $collections->rename($owner,(int)$own->id,$renamed,0,0);
            $collections->replaceItem($owner,(int)$own->id,(int)$resource->id,true,0);
            $collections->replaceItem($owner,(int)$own->id,(int)$resource->id,false,0);
            $favorites->add($owner,(int)$resource->id,0);

            $this->assertSame(['status'=>'verified','collections'=>2,'items'=>0,'favorites'=>1],$fixtures->verify());
            $this->assertDatabaseHas('user_resource_collections',['id'=>$own->id,'title'=>$renamed,'revision'=>3]);
            $this->assertDatabaseHas('user_resource_favorites',['user_id'=>$owner->id,'resource_id'=>$resource->id]);
        } finally {
            $cleaned=$fixtures->cleanup();
        }
        $this->assertSame(['status'=>'cleaned','collections'=>0,'items'=>0,'favorites'=>0,'receipt_present'=>false],$cleaned);
        $this->assertDatabaseCount('user_resource_collections',0);
        $this->assertDatabaseCount('user_resource_collection_items',0);
        $this->assertDatabaseCount('user_resource_favorites',0);
        $this->assertDatabaseMissing('resources',['id'=>$resource->id]);
        $this->assertDatabaseMissing('users',['id'=>$other->user_id]);
        $this->assertDatabaseHas('users',['id'=>$owner->id]);
        $this->assertFileDoesNotExist(storage_path('app/private/qa-resource-ingress/current.json'));
    }

    public function test_cleanup_preserves_unrelated_private_rows(): void
    {
        $owner=ArchiveFixtures::account('resource-ingress-cleanup-owner','owner');
        $unrelated=ArchiveFixtures::account('resource-ingress-cleanup-unrelated');
        $otherResource=DB::table('resources')->insertGetId([
            'type'=>'tools','cat'=>'utilities','user_id'=>$unrelated->id,'title'=>'Unrelated synthetic resource',
            'desc_md'=>'','desc_html'=>'','content_type'=>'archive','content_path'=>'resources/unrelated.zip',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $collections=app(ResourceCollections::class);
        $favorites=app(ResourceFavorites::class);
        $unrelatedCollection=$collections->create($unrelated,'Unrelated private collection',0);
        $favorites->add($unrelated,(int)$otherResource,0);

        $fixtures=app(ResourceIngressQaFixtures::class);
        $fixtures->create($owner,0);
        $fixtures->cleanup();

        $this->assertDatabaseHas('user_resource_collections',['id'=>$unrelatedCollection,'user_id'=>$unrelated->id]);
        $this->assertDatabaseHas('user_resource_favorites',['user_id'=>$unrelated->id,'resource_id'=>$otherResource]);
        $this->assertDatabaseCount('user_resource_collections',1);
        $this->assertDatabaseCount('user_resource_favorites',1);
        $this->assertDatabaseCount('user_resource_collection_items',0);
    }
}
