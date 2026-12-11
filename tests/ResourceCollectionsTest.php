<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceCollections;
use App\Services\ResourceCollectionSchema;
use App\Services\PlaytimeGeneration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ArchiveFixtures;

final class ResourceCollectionsTest extends TestCase
{
    use RefreshDatabase;

    private function resource($owner,string $cat='tiles'): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>$cat,'user_id'=>$owner->id,'title'=>'Synthetic collection resource',
            'desc_md'=>'','desc_html'=>'','content_type'=>'url',
            'content_path'=>'https://example.invalid/fixture','created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function snapshot(): array
    {
        return array_map(fn($table)=>DB::table($table)->orderBy('id')->get()->toJson(),
            [ResourceCollectionSchema::COLLECTIONS,ResourceCollectionSchema::ITEMS]);
    }

    private function denied(int $status,callable $fn): void
    {
        $before=$this->snapshot();
        try {
            $fn();
            $this->fail('Expected HTTP '.$status);
        } catch (HttpExceptionInterface $error) {
            $this->assertSame($status,$error->getStatusCode());
        }
        $this->assertSame($before,$this->snapshot());
    }

    public function test_private_named_collections_owner_scope_and_idempotent_membership(): void
    {
        $a=ArchiveFixtures::account('resource-collections-a');
        $b=ArchiveFixtures::account('resource-collections-b','owner');
        $f=app(ResourceCollections::class);
        $r=$this->resource($b);
        $this->assertFalse($f->enabled());
        $this->denied(404,fn()=>$f->create($a,'Disabled',0));
        config(['resource_library.collections_enabled'=>true]);
        $this->assertTrue($f->enabled());
        $this->assertFalse(config('resource_library.enabled'));
        $title='Ältere Tiles 🎮 <b>privat</b>';
        $id=$f->create($a,$title,0);
        $foreign=$f->create($b,'Foreign collection',0);
        $this->assertSame($title,$f->overview($a)->first()->title);
        $this->assertSame([$id],$f->overview($a)->pluck('id')->all());
        $this->assertSame([$foreign],$f->overview($b)->pluck('id')->all());
        foreach ([
            fn()=>$f->items($b,$id),fn()=>$f->rename($b,$id,'Foreign write',0,0),
            fn()=>$f->delete($b,$id,0,0),fn()=>$f->replaceItem($b,$id,$r,true,0),
            fn()=>$f->replaceItem($b,$id,$r,false,0),
        ] as $action) $this->denied(404,$action);
        $f->replaceItem($a,$id,$r,true,0);
        $before=$this->snapshot();
        $this->travel(2)->hours();
        $f->replaceItem($a,$id,$r,true,0);
        $this->assertSame($before,$this->snapshot());
        $this->assertSame([$r],$f->items($a,$id)->pluck('resource_id')->all());
        $this->assertSame(1,(int)$f->overview($a)->first()->revision);
        $this->denied(409,fn()=>$f->rename($a,$id,'Stale',0,0));
        $this->denied(409,fn()=>$f->delete($a,$id,0,0));
        $f->rename($a,$id,'Renamed',1,0);
        $this->assertSame('Renamed',$f->overview($a)->first()->title);
        $f->replaceItem($b,$foreign,$r,true,0);
        DB::table('resources')->where('id',$r)->update(['cat'=>'../invalid']);
        $this->denied(404,fn()=>$f->replaceItem($a,$id,$r,true,0));
        config(['resource_library.collections_enabled'=>false]);
        $this->denied(404,fn()=>$f->overview($a));
        $f->replaceItem($a,$id,$r,false,0);
        $before=$this->snapshot();
        $f->replaceItem($a,$id,$r,false,0);
        $this->assertSame($before,$this->snapshot());
        $f->delete($a,$id,3,0);
        $this->assertDatabaseCount(ResourceCollectionSchema::COLLECTIONS,1);
        $this->assertDatabaseHas(ResourceCollectionSchema::ITEMS,['collection_id'=>$foreign,'resource_id'=>$r]);
        $this->assertDatabaseHas('resources',['id'=>$r]);
        DB::table('resources')->where('id',$r)->delete();
        $this->assertDatabaseCount(ResourceCollectionSchema::ITEMS,0);
        DB::table('users')->where('id',$b->id)->delete();
        $this->assertDatabaseCount(ResourceCollectionSchema::COLLECTIONS,0);
    }

    public function test_item_quota_and_schema_mismatch_fail_closed(): void
    {
        config(['resource_library.collections_enabled'=>true]);
        $a=ArchiveFixtures::account('resource-collection-quota');
        $f=app(ResourceCollections::class);
        $id=$f->create($a,'Quota',0);
        $ids=[];
        $now=now();
        for($i=0;$i<ResourceCollections::MAX_ITEMS+1;$i++) $ids[]=$this->resource($a);
        foreach (array_chunk(array_slice($ids,0,ResourceCollections::MAX_ITEMS),100) as $chunk) {
            DB::table(ResourceCollectionSchema::ITEMS)->insert(array_map(fn($r)=>[
                'collection_id'=>$id,'resource_id'=>$r,'created_at'=>$now,
            ],$chunk));
        }
        $this->assertSame(1000,$f->items($a,$id)->total());
        $this->assertCount(25,$f->items($a,$id,40));
        $this->assertCount(0,$f->items($a,$id,41));
        $this->denied(409,fn()=>$f->replaceItem($a,$id,end($ids),true,0));
        $before=$this->snapshot();
        $f->replaceItem($a,$id,$ids[0],true,0);
        $this->assertSame($before,$this->snapshot());
        $f->replaceItem($a,$id,$ids[0],false,0);
        $f->replaceItem($a,$id,end($ids),true,0);
        $this->assertSame(1000,$f->items($a,$id)->total());
        $migration=DB::table('migrations')->where('migration',ResourceCollectionSchema::MIGRATION)->sole();
        DB::table('migrations')->where('id',$migration->id)->delete();
        $before=$this->snapshot();
        try {
            $f->create($a,'Invalid schema',0);
            $this->fail('Inconsistent schema accepted.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('migration and tables disagree',$error->getMessage());
        } finally {
            DB::table('migrations')->insert((array)$migration);
        }
        $this->assertSame($before,$this->snapshot());
        $this->assertTrue(ResourceCollectionSchema::available(DB::connection()));
    }

    public function test_generation_validation_bounds_and_environment(): void
    {
        config(['resource_library.collections_enabled'=>true]);
        $a=ArchiveFixtures::account('resource-collections-guard');
        $b=ArchiveFixtures::account('resource-collections-other');
        $f=app(ResourceCollections::class);
        $r=$this->resource($b);
        $invalid=$this->resource($b,'../bad');
        foreach (['','  ',"\nname","\xFF",str_repeat('a',121),"\u{200B}"] as $title)
            $this->denied(422,fn()=>$f->create($a,$title,0));
        $id=$f->create($a,'Guard',0);
        $this->denied(404,fn()=>$f->replaceItem($a,$id,$invalid,true,0));
        $this->denied(422,fn()=>$f->replaceItem($a,$id,4294967296,true,0));
        DB::transaction(function() use($a){
            DB::table('users')->where('id',$a->id)->lockForUpdate()->first();
            app(PlaytimeGeneration::class)->advance($a,0);
        });
        foreach ([
            fn()=>$f->create($a,'Old',0),fn()=>$f->rename($a,$id,'Old',0,0),
            fn()=>$f->delete($a,$id,0,0),fn()=>$f->replaceItem($a,$id,$r,true,0),
            fn()=>$f->replaceItem($a,$id,$r,false,0),
        ] as $action) $this->denied(409,$action);
        $f->replaceItem($a,$id,$r,true,1);
        for($i=1;$i<ResourceCollections::MAX_COLLECTIONS;$i++)
            $f->create($a,'Synthetic '.$i,1);
        $this->assertSame(100,$f->overview($a)->total());
        $this->assertCount(25,$f->overview($a,4));
        $this->assertCount(0,$f->overview($a,5));
        $this->denied(409,fn()=>$f->create($a,'Over quota',1));
        $this->denied(422,fn()=>$f->overview($a,0));
        $this->denied(422,fn()=>$f->items($a,$id,100001));
        $this->assertSame(0,$f->overview($b)->total());
        $env=app()->environment();
        try {
            app()->instance('env','production');
            $this->denied(404,fn()=>$f->create($a,'Production',1));
            $this->denied(404,fn()=>$f->replaceItem($a,$id,$r,false,1));
        } finally {app()->instance('env',$env);}
        DB::table('users')->where('id',$a->id)->update(['banned_at'=>now()]);
        $this->denied(403,fn()=>$f->overview($a));
        $this->denied(403,fn()=>$f->delete($a,$id,1,1));
    }
}
