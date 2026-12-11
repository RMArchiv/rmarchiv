<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceCollectionSchema;
use App\Services\ResourceCollections;
use App\Services\ResourceFavorites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
        $this->assertSame(['qa_only'=>false,'allowlisted_accounts'=>0],$before['activation_scope']);
        $this->assertFalse($before['file_bytes_checked']);
        $this->assertSame(['schema'=>'available','flag_requested'=>false,'effective'=>false,'empty'=>true],$before['favorites']);
        $this->assertSame($before['favorites'],$before['collections']);
        $a=ArchiveFixtures::account('RMArchiv-QA');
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
        config(['resource_library.enabled'=>true,'resource_library.collections_enabled'=>true,
            'resource_library.qa_only'=>true,'resource_library.qa_user_ids'=>[(int)$a->id,(int)$b->id]]);
        $this->assertTrue(app(\App\Services\ResourceLibraryQaAccess::class)->allows($a));
        $this->assertFalse(app(\App\Services\ResourceLibraryQaAccess::class)->allows($b));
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
        $this->assertSame(['qa_only'=>true,'allowlisted_accounts'=>2],$report['activation_scope']);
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

    public function test_opt_in_file_metadata_check_counts_actual_files_without_opening_or_modifying_them(): void
    {
        $owner=ArchiveFixtures::account('readiness-files');
        $disk=Storage::disk('local');
        $prefix=self::MARKER;
        $disk->put('resources/'.$prefix.'.png','synthetic bytes, not a valid image');
        $disk->put('resources/empty.png','');
        $disk->put('games/outside.png','synthetic outside bytes');
        $disk->makeDirectory('resources/directory.png');
        symlink($disk->path('games/outside.png'),$disk->path('resources/link.png'));
        $baseline=$this->report();
        $this->assertArrayNotHasKey('local_file_metadata',$baseline);
        foreach ([
            ['image','resources/'.$prefix.'.png'],
            ['image','resources/empty.png'],
            ['image','resources/missing.png'],
            ['image','resources/link.png'],
            ['image','resources/directory.png'],
            ['image','games/outside.png'],
            ['url','https://example.invalid/'.$prefix],
        ] as [$kind,$path]) {
            DB::table('resources')->insert([
                'type'=>'gfx','cat'=>'tiles','user_id'=>$owner->id,'title'=>$prefix,
                'desc_md'=>'','desc_html'=>'','content_type'=>$kind,'content_path'=>$path,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        $rows=DB::table('resources')->orderBy('id')->get()->toJson();
        $default=$this->report();
        $this->assertArrayNotHasKey('local_file_metadata',$default);
        $this->assertSame(0,Artisan::call(self::COMMAND,['--check-local-files'=>true]));
        $output=Artisan::output();
        foreach ([$prefix,'example.invalid','missing.png','link.png','outside.png','synthetic bytes'] as $private) {
            $this->assertStringNotContainsString($private,$output);
        }
        $report=json_decode($output,true,8,JSON_THROW_ON_ERROR);
        $this->assertSame($default['catalog'],$report['catalog']);
        $this->assertSame(['readable_nonempty'=>1,'empty'=>1,'unresolved'=>3,'unreadable'=>0,'checked'=>5],
            $report['local_file_metadata']);
        $this->assertFalse($report['file_bytes_checked']);
        $this->assertFalse($report['release_authorized']);
        $this->assertTrue($report['rights_review_required']);
        $this->assertSame($rows,DB::table('resources')->orderBy('id')->get()->toJson());
        $this->assertSame('synthetic bytes, not a valid image',$disk->get('resources/'.$prefix.'.png'));
        $this->assertSame('',$disk->get('resources/empty.png'));
        $this->assertSame('synthetic outside bytes',$disk->get('games/outside.png'));
        $this->assertTrue(is_link($disk->path('resources/link.png')));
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
