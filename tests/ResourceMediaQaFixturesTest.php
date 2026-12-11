<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceMediaQaFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ResourceMediaQaFixturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_three_synthetic_media_fixtures_support_real_preview_routes_and_exact_cleanup(): void
    {
        $owner=ArchiveFixtures::account('RMArchiv-QA');
        $fixtures=app(ResourceMediaQaFixtures::class);
        $created=$fixtures->create($owner,'backup-20261211T164217Z-0c7065d995a508f9');
        $this->assertSame(['resources'=>3,'files'=>3],$created);
        $rows=DB::table('resources')->where('title','like','RMArchiv QA SYNTHETIC ONLY%')->orderBy('id')->get();
        $this->assertCount(3,$rows);
        $this->assertSame(['gfx','sfx','scripts'],$rows->pluck('type')->all());
        $this->assertSame(['charset','music','fixture'],$rows->pluck('cat')->all());
        $this->assertSame(['image','audio','archive'],$rows->pluck('content_type')->all());
        $disk=Storage::disk('local');
        $this->assertCount(3,$disk->files('resources'));

        $charset=$rows[0];
        $charsetPage=$this->get('/resources/gfx/charset/'.$charset->id)->assertOk()
            ->assertSee('data-charset-preview',false)->assertSee('data-resource-preview',false)
            ->assertSee('/storage/resource-preview/'.$charset->id.'/480');
        $this->assertSame((int)$charset->id,(int)$charsetPage->viewData('resource')->id);
        $image=$this->get('/storage/resource-preview/'.$charset->id.'/480')->assertOk()
            ->assertHeader('Content-Type','image/png')->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('X-Content-Type-Options','nosniff')->assertHeader('Referrer-Policy','no-referrer')
            ->assertHeaderMissing('ETag')->assertHeaderMissing('Last-Modified');
        $dimensions=getimagesizefromstring($image->getContent());
        $this->assertSame([288,256,IMAGETYPE_PNG],[$dimensions[0],$dimensions[1],$dimensions[2]]);

        $audio=$rows[1];
        $this->get('/resources/sfx/music/'.$audio->id)->assertOk()
            ->assertSee('data-resource-audio-enable',false)->assertDontSee('<audio ',false);
        $this->get('/resources/sfx/music/'.$audio->id.'?audio_preview=1')->assertOk()
            ->assertSee('data-resource-audio controls preload="none"',false)->assertDontSee('autoplay=',false);
        $wav=$this->get('/storage/resource-audio/'.$audio->id)->assertOk()
            ->assertHeader('Content-Type','audio/wav')->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Accept-Ranges','none')->assertHeaderMissing('ETag');
        $this->assertSame(240044,strlen($wav->getContent()));
        $this->assertSame('RIFF',substr($wav->getContent(),0,4));
        $this->assertSame('WAVE',substr($wav->getContent(),8,4));

        $script=$rows[2];
        $source=$this->get('/resources/scripts/fixture/'.$script->id.'?source_preview=1')->assertOk()
            ->assertSee('data-resource-source',false)->assertDontSee('data-resource-source-unavailable',false);
        $this->assertStringContainsString('rmarchiv-qa-fixture-execution',implode('',array_column($source->viewData('sourcePreview')['tokens'],'text')));
        $dom=new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$source->getContent());
        $this->assertSame(0,(new \DOMXPath($dom))->query('//*[@id="rmarchiv-qa-fixture-execution"]')->length);

        $receipt=Storage::disk('qa_resource_fixtures');
        $this->assertTrue($receipt->exists('current.json'));
        $cleaned=$fixtures->cleanup();
        $this->assertSame(['resources'=>3,'files'=>3],$cleaned);
        $this->assertSame(0,DB::table('resources')->whereIn('id',$rows->pluck('id'))->count());
        $this->assertCount(0,$disk->files('resources'));
        $this->assertFalse($receipt->exists('current.json'));
        $this->get('/storage/resource-preview/'.$charset->id.'/480')->assertNotFound();
        $this->get('/storage/resource-audio/'.$audio->id)->assertNotFound();
    }

    public function test_cleanup_refuses_tampered_fixture_bytes_without_deleting_rows(): void
    {
        $owner=ArchiveFixtures::account('RMArchiv-QA');
        app(ResourceMediaQaFixtures::class)->create($owner,'backup-20261211T164217Z-0c7065d995a508f9');
        $row=DB::table('resources')->where('title','like','RMArchiv QA SYNTHETIC ONLY%')->orderBy('id')->first();
        Storage::disk('local')->put($row->content_path,'tampered synthetic bytes');
        try {
            app(ResourceMediaQaFixtures::class)->cleanup();
            $this->fail('Tampered fixture bytes must block cleanup.');
        } catch (\RuntimeException) {
            $this->assertSame(3,DB::table('resources')->where('title','like','RMArchiv QA SYNTHETIC ONLY%')->count());
        }
    }

    public function test_cleanup_refuses_foreign_relations_and_preserves_every_fixture(): void
    {
        $owner=ArchiveFixtures::account('RMArchiv-QA');
        $other=ArchiveFixtures::account('media-fixture-foreign');
        $fixtures=app(ResourceMediaQaFixtures::class);
        $fixtures->create($owner,'backup-20261211T164217Z-0c7065d995a508f9');
        $id=DB::table('resources')->where('title','like','RMArchiv QA SYNTHETIC ONLY%')->value('id');
        DB::table('user_resource_favorites')->insert(['user_id'=>$other->id,'resource_id'=>$id,'created_at'=>now()]);
        $snapshot=DB::table('resources')->orderBy('id')->get()->toJson();
        try {
            $fixtures->cleanup();
            $this->fail('A foreign relation must block fixture cleanup.');
        } catch (\RuntimeException) {
            $this->assertSame($snapshot,DB::table('resources')->orderBy('id')->get()->toJson());
            $this->assertCount(3,Storage::disk('local')->files('resources'));
            $this->assertTrue(Storage::disk('qa_resource_fixtures')->exists('current.json'));
            $this->assertDatabaseHas('user_resource_favorites',['user_id'=>$other->id,'resource_id'=>$id]);
        }
        DB::table('user_resource_favorites')->where('user_id',$other->id)->where('resource_id',$id)->delete();
        $this->assertSame(['resources'=>3,'files'=>3],$fixtures->cleanup());
    }

    public function test_live_fixture_command_refuses_the_test_environment_without_emitting_details(): void
    {
        $result=$this->artisan('qa:resource-media-fixtures',[
            '--create'=>true,'--backup-id'=>'backup-20261211T164217Z-0c7065d995a508f9',
            '--expected-address'=>'127.0.0.1','--expected-hostname'=>'rmarchiv-test-db',
        ]);
        $result->assertExitCode(1)->expectsOutput('QA resource media fixture refused or failed. No details or paths emitted.');
    }
}
