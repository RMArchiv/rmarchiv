<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceFavorites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ArchiveFixtures;

final class ResourceFavoritesTest extends TestCase
{
    use RefreshDatabase;

    private function resource(int $owner): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$owner,'title'=>'Synthetic favorite',
            'desc_md'=>'','desc_html'=>'','content_type'=>'url',
            'content_path'=>'https://example.invalid/fixture','created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function denied(int $status,callable $action): void
    {
        $before=DB::table('user_resource_favorites')->orderBy('id')->get()->toJson();
        try {
            $action();
            $this->fail('Expected HTTP '.$status);
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status,$e->getStatusCode());
        }
        $this->assertSame($before,DB::table('user_resource_favorites')->orderBy('id')->get()->toJson());
    }

    public function test_private_owner_scope_idempotency_pagination_and_export(): void
    {
        config(['resource_library.enabled'=>true]);
        $a=ArchiveFixtures::account('resource-favorite-a');
        $b=ArchiveFixtures::account('resource-favorite-b','owner');
        $f=app(ResourceFavorites::class);
        $ids=[];
        for($i=0;$i<27;$i++) {
            $id=$this->resource($a->id);
            $ids[]=$id;
            $f->add($a,$id);
        }
        $shared=$ids[0];
        $onlyB=$this->resource($b->id);
        $f->add($b,$shared);
        $f->add($b,$onlyB);
        $before=DB::table('user_resource_favorites')->where('user_id',$a->id)->where('resource_id',$shared)->first();
        $this->travel(2)->hours();
        $f->add($a,$shared);
        $this->assertEquals($before,DB::table('user_resource_favorites')->where('user_id',$a->id)->where('resource_id',$shared)->first());
        $this->assertDatabaseCount('user_resource_favorites',29);
        $this->assertTrue($f->contains($a,$shared));
        $this->assertFalse($f->contains($a,$onlyB));
        $this->assertFalse($f->contains($b,$ids[1]));
        $page=$f->overview($a);
        $this->assertSame(27,$page->total());
        $this->assertSame(array_slice(array_reverse($ids),0,25),$page->pluck('resource_id')->map(fn($id)=>(int)$id)->all());
        $this->assertSame(array_slice(array_reverse($ids),25),$f->overview($a,2)->pluck('resource_id')->map(fn($id)=>(int)$id)->all());
        $this->assertSame([$onlyB,$shared],$f->overview($b)->pluck('resource_id')->map(fn($id)=>(int)$id)->all());
        $export=iterator_to_array($f->export($a));
        $this->assertSame($ids,array_column($export,'resource_id'));
        $this->assertSame(['resource_id','created_at'],array_keys($export[0]));
        $f->remove($b,$ids[1]);
        $f->remove($a,$onlyB);
        $this->assertDatabaseCount('user_resource_favorites',29);
        $f->remove($a,$shared);
        $f->remove($a,$shared);
        $this->assertFalse($f->contains($a,$shared));
        $this->assertTrue($f->contains($b,$shared));
        config(['resource_library.enabled'=>false]);
        $this->denied(404,fn()=>$f->add($a,$shared));
        $this->denied(404,fn()=>$f->overview($a));
        $this->assertCount(26,iterator_to_array($f->export($a)));
        $privacy=app(\App\Services\P04Privacy::class);
        $records=fn($actor)=>collect(iterator_to_array($privacy->records($actor)))
            ->where('kind','resource_favorite')->values()->all();
        $owned=$records($a);
        $this->assertSame(array_slice($ids,1),array_column($owned,'resource_id'));
        $this->assertSame(['kind','resource_id','created_at'],array_keys($owned[0]));
        $this->assertSame([$shared,$onlyB],array_column($records($b),'resource_id'));
        $f->clear($a);
        $f->clear($a);
        $this->assertSame([],iterator_to_array($f->export($a)));
        $this->assertSame([$shared,$onlyB],array_column(iterator_to_array($f->export($b)),'resource_id'));
        // Even a staff account does not acquire another account's favorites.
        $this->get('/resources')->assertOk()->assertDontSee('data-resource-favorite',false);
        $this->actingAs($b)->get('/resources/gfx/tiles/'.$shared)->assertOk()->assertDontSee('data-resource-favorite',false);
    }

    public function test_guards_fresh_account_state_invalid_ids_and_cascades(): void
    {
        $a=ArchiveFixtures::account('resource-favorite-guard');
        $b=ArchiveFixtures::account('resource-favorite-other');
        $id=$this->resource($b->id);
        $f=app(ResourceFavorites::class);
        $this->assertFalse(config('resource_library.enabled'));
        $this->denied(404,fn()=>$f->add($a,$id));
        config(['resource_library.enabled'=>true]);
        foreach([0,-1,4294967296] as $invalid)
            $this->denied(422,fn()=>$f->add($a,$invalid));
        $this->denied(404,fn()=>$f->add($a,4294967295));
        $this->denied(422,fn()=>$f->overview($a,0));
        $this->denied(422,fn()=>$f->overview($a,100001));
        $f->add($a,$id);
        $f->add($b,$id);
        $environment=app()->environment();
        try {
            foreach(['local','production'] as $env) {
                app()->instance('env',$env);
                $this->denied(404,fn()=>$f->add($a,$id));
                $this->denied(404,fn()=>$f->remove($a,$id));
                $this->denied(404,fn()=>iterator_to_array($f->export($a)));
                $this->denied(404,fn()=>$f->clear($a));
            }
        } finally {app()->instance('env',$environment);}
        DB::table('users')->where('id',$a->id)->update(['banned_at'=>now()]);
        $this->denied(403,fn()=>$f->add($a,$id));
        $this->denied(403,fn()=>$f->contains($a,$id));
        $this->denied(403,fn()=>$f->clear($a));
        $this->denied(403,fn()=>iterator_to_array($f->export($a)));
        DB::table('users')->where('id',$a->id)->delete();
        $this->assertDatabaseCount('user_resource_favorites',1);
        $this->assertTrue($f->contains($b,$id));
        DB::table('resources')->where('id',$id)->delete();
        $this->assertDatabaseCount('user_resource_favorites',0);
    }
}
