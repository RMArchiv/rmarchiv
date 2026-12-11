<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceCollectionSchema;
use App\Services\ResourceCollections;
use App\Services\ResourceFavorites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceLibraryReadinessTest extends TestCase
{
    use RefreshDatabase;

    private const COMMAND='qa:resource-library-readiness';
    private const MARKER='private-synthetic-readiness-marker';

    private function report(): array
    {
        $this->assertSame(0,Artisan::call(self::COMMAND));
        $output=Artisan::output();
        $this->assertStringNotContainsString(self::MARKER,$output);
        $this->assertStringNotContainsString('example.invalid',$output);
        return json_decode($output,true,8,JSON_THROW_ON_ERROR);
    }

    public function test_bounded_inventory_counts_and_flags_without_mutating_personal_or_catalog_rows(): void
    {
        config(['resource_library.enabled'=>false,'resource_library.collections_enabled'=>false]);
        $before=$this->report();
        $this->assertFalse($before['release_authorized']);
        $this->assertTrue($before['rights_review_required']);
        $this->assertFalse($before['file_bytes_checked']);
        $this->assertSame(['schema'=>'available','flag_requested'=>false,'effective'=>false,'empty'=>true],$before['favorites']);
        $this->assertSame($before['favorites'],$before['collections']);
        $a=ArchiveFixtures::account('readiness-a');
        $b=ArchiveFixtures::account('readiness-b','owner');
        $ids=[];
        foreach ([
            ['gfx','tiles','image','resources/'.self::MARKER.'.png'],
            ['sfx','music','audio','resources/nested/'.self::MARKER.'.wav'],
            ['tools','utility','url','https://example.invalid/'.self::MARKER],
            ['scripts','../bad','url','javascript:'.self::MARKER],
            ['unknown','legacy','unknown',self::MARKER],
        ] as [$type,$cat,$kind,$path]) {
            $ids[]=DB::table('resources')->insertGetId([
                'type'=>$type,'cat'=>$cat,'user_id'=>$b->id,'title'=>self::MARKER,
                'desc_md'=>'','desc_html'=>'','content_type'=>$kind,'content_path'=>$path,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        config(['resource_library.enabled'=>true,'resource_library.collections_enabled'=>true]);
        app(ResourceFavorites::class)->add($a,$ids[0],0);
        $collection=app(ResourceCollections::class)->create($a,self::MARKER,0);
        app(ResourceCollections::class)->replaceItem($a,$collection,$ids[0],true,0);
        $tables=['resources','user_resource_favorites','user_resource_collections','user_resource_collection_items','migrations'];
        $snapshot=fn()=>array_map(fn($table)=>DB::table($table)->orderBy('id')->get()->toJson(),$tables);
        $stored=$snapshot();
        $report=$this->report();
        foreach (['favorites','collections'] as $kind) {
            $this->assertSame(['schema'=>'available','flag_requested'=>true,'effective'=>true,'empty'=>false],$report[$kind]);
        }
        $this->assertFalse($report['release_authorized']);
        $this->assertSame([
            'total'=>5,'linkable'=>3,'unaddressable'=>2,'external_http'=>1,'external_invalid'=>1,
            'local_canonical_path'=>1,'local_invalid_path'=>1,'unknown_content_type'=>1,
        ],array_combine(array_keys($report['catalog']),array_map(fn($count,$old)=>$count-$old,$report['catalog'],$before['catalog'])));
        $this->assertSame($stored,$snapshot());
        config(['resource_library.enabled'=>false,'resource_library.collections_enabled'=>false]);
        $off=$this->report();
        $this->assertFalse($off['favorites']['effective']);
        $this->assertFalse($off['collections']['effective']);
        $this->assertFalse($off['favorites']['empty']);
        $this->assertFalse($off['collections']['empty']);
        $this->assertSame($report['catalog'],$off['catalog']);
        $this->assertSame($stored,$snapshot());
    }

    public function test_schema_mismatch_and_unsupported_context_fail_without_partial_report(): void
    {
        $row=DB::table('migrations')->where('migration',ResourceCollectionSchema::MIGRATION)->sole();
        DB::table('migrations')->where('id',$row->id)->delete();
        try {
            $this->assertSame(1,Artisan::call(self::COMMAND));
            $this->assertSame("Resource library inventory refused or failed. No activation authorized.\n",Artisan::output());
        } finally {DB::table('migrations')->insert((array)$row);}
        $env=app()->environment();
        try {
            app()->instance('env','production');
            $this->assertSame(1,Artisan::call(self::COMMAND));
            $this->assertStringNotContainsString('catalog',Artisan::output());
        } finally {app()->instance('env',$env);}
        $host=config('database.connections.tracker.host');
        try {
            config(['database.connections.tracker.host'=>'invalid-host.example.invalid']);
            $this->assertSame(1,Artisan::call(self::COMMAND));
            $this->assertStringNotContainsString('example.invalid',Artisan::output());
        } finally {config(['database.connections.tracker.host'=>$host]);}
        $this->assertTrue(ResourceCollectionSchema::available(DB::connection()));
    }
}
