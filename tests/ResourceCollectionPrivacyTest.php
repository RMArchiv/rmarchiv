<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceCollections;
use App\Services\ResourceCollectionSchema;
use App\Services\PrivacyDatabaseInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceCollectionPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_export_and_inconsistent_schema_refusal_with_flags_off(): void
    {
        $a=ArchiveFixtures::account('resource-collection-privacy-a');
        $b=ArchiveFixtures::account('resource-collection-privacy-b','owner');
        $resource=DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$b->id,'title'=>'Synthetic collection privacy resource',
            'desc_md'=>'','desc_html'=>'','content_type'=>'url',
            'content_path'=>'https://example.invalid/fixture','created_at'=>now(),'updated_at'=>now(),
        ]);
        config(['resource_library.collections_enabled'=>true]);
        $service=app(ResourceCollections::class);
        $ids=[];
        foreach ([$a,$b] as $i=>$actor) {
            $ids[]=$service->create($actor,'Private 🎮 '.$i,0);
            $service->replaceItem($actor,$ids[$i],$resource,true,0);
        }
        config(['resource_library.collections_enabled'=>false]);
        $path='/library/privacy/all';
        foreach ([$a,$b] as $i=>$actor) {
            $this->actingAs($actor)->get($path)->assertOk()->assertSee('data-resource-collections-privacy',false);
            $response=$this->get($path.'/export')->assertOk()->assertHeader('Cache-Control','no-store, private');
            $rows=collect(array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),
                explode("\n",trim($response->streamedContent()))));
            $this->assertSame(['kind'=>'end'],$rows->last());
            $this->assertSame([$ids[$i]],$rows->where('kind','resource_collection')->pluck('id')->all());
            $this->assertSame(['Private 🎮 '.$i],$rows->where('kind','resource_collection')->pluck('title')->all());
            $this->assertSame([$ids[$i]],$rows->where('kind','resource_collection_item')->pluck('collection_id')->all());
            $this->assertSame([$resource],$rows->where('kind','resource_collection_item')->pluck('resource_id')->all());
        }
        $migration=DB::table('migrations')->where('migration',ResourceCollectionSchema::MIGRATION)->sole();
        $snapshot=fn()=>[
            DB::table(ResourceCollectionSchema::COLLECTIONS)->orderBy('id')->get()->toJson(),
            DB::table(ResourceCollectionSchema::ITEMS)->orderBy('id')->get()->toJson(),
        ];
        $before=$snapshot();
        $names=DB::table('information_schema.TABLES')->where('TABLE_SCHEMA',DB::connection()->getDatabaseName())->pluck('TABLE_NAME')->all();
        sort($names,SORT_STRING);
        $pin=hash('sha256',implode("\n",$names)."\n");
        DB::table('migrations')->where('id',$migration->id)->delete();
        try {
            $this->actingAs($a)->getJson($path.'/export')->assertConflict();
            $this->postJson($path.'/erase',['confirm'=>'1','generation'=>0])->assertConflict();
            $this->assertDatabaseMissing('playtime_generations',['user_id'=>$a->id]);
            $this->assertSame($before,$snapshot());
            try {
                app(PrivacyDatabaseInventory::class)->capture(DB::connection(),$pin);
                $this->fail('Inconsistent collection inventory accepted.');
            } catch (\RuntimeException $error) {
                $this->assertStringContainsString('migration and tables disagree',$error->getMessage());
            }
        } finally {
            DB::table('migrations')->insert((array)$migration);
        }
        $this->assertSame($before,$snapshot());
        $this->assertTrue(ResourceCollectionSchema::available(DB::connection()));
    }
}
