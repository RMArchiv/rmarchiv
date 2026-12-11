<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ResourceLegacyDownloadCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    private function resource(int $owner, string $type, string $category, string $kind, string $path): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>$type,'cat'=>$category,'user_id'=>$owner,'title'=>'Synthetic legacy download fixture',
            'desc_md'=>'','desc_html'=>'','content_type'=>$kind,'content_path'=>$path,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private static function wav(): string
    {
        $fmt='fmt '.pack('V',16).pack('vvVVvv',1,1,8000,8000,1,8);
        $data='data'.pack('V',8000).str_repeat("\x80",8000);
        $chunks=$fmt.$data;
        return 'RIFF'.pack('V',4+strlen($chunks)).'WAVE'.$chunks;
    }

    public function test_legacy_detail_and_storage_downloads_remain_available_across_local_resource_types(): void
    {
        $owner=ArchiveFixtures::account('legacy-download-owner');
        $disk=Storage::disk('local');
        $image=UploadedFile::fake()->image('legacy.png',24,16);
        $imageBytes=file_get_contents($image->getRealPath());
        $audioBytes=self::wav();
        $scriptBytes="const fixture = '<script>not executable</script>';\n";
        $archiveBytes=ArchiveFixtures::zipBytes('synthetic legacy archive');
        foreach ([
            ['gfx','tiles','image','resources/legacy.png',$imageBytes],
            ['sfx','music','audio','resources/legacy.wav',$audioBytes],
            ['scripts','fixture','archive','resources/legacy.js',$scriptBytes],
            ['tools','fixture','archive','resources/legacy.zip',$archiveBytes],
        ] as [$type,$category,$kind,$path,$bytes]) {
            $disk->put($path,$bytes);
            $id=$this->resource($owner->id,$type,$category,$kind,$path);
            $detail='/resources/'.$type.'/'.$category.'/'.$id;
            $download='/storage/resources/'.basename($path);
            $page=$this->get($detail)->assertOk()->assertSee($download);
            $this->assertSame(1,substr_count($page->getContent(),$download));
            $this->head($download)->assertOk();
            if ($kind==='image') {
                $this->get($detail)->assertSee('data-resource-preview',false);
                $this->get('/storage/resource-preview/'.$id.'/480')->assertOk()->assertHeader('Content-Type','image/png');
                $this->head($download)->assertHeader('Content-Type','image/png');
            } elseif ($kind==='audio') {
                $this->get($detail)->assertSee('data-resource-audio-enable',false)->assertDontSee('<audio ',false);
                $this->get($detail.'?audio_preview=1')->assertOk()->assertSee('data-resource-audio controls preload="none"',false)
                    ->assertDontSee('autoplay=',false);
                $this->assertSame($audioBytes,$this->get('/storage/resource-audio/'.$id)->assertOk()->getContent());
                $this->get($download)->assertOk()->assertDownload('legacy.wav');
            } elseif ($type==='scripts') {
                $this->get($detail)->assertSee('data-resource-source-enable',false);
                $this->get($detail.'?source_preview=1')->assertOk()->assertSee('data-resource-source',false)
                    ->assertDontSee('<script>not executable</script>',false);
                $this->get($download)->assertOk()->assertDownload('legacy.js');
            } else {
                $this->get($download)->assertOk()->assertDownload('legacy.zip');
            }
            $this->assertSame($bytes,$disk->get($path));
            $this->assertSame($bytes,Storage::disk('local')->get($path));
            $this->assertDatabaseHas('resources',['id'=>$id,'content_path'=>$path]);
        }
    }

    public function test_unavailable_preview_keeps_legacy_download_and_unpublished_or_unsafe_paths_stay_denied(): void
    {
        $owner=ArchiveFixtures::account('legacy-download-fallback');
        $disk=Storage::disk('local');
        $disk->put('resources/fallback.bin','plain binary fixture');
        $id=$this->resource($owner->id,'scripts','fixture','archive','resources/fallback.bin');
        $detail='/resources/scripts/fixture/'.$id;
        $this->get($detail.'?source_preview=1')->assertOk()
            ->assertSee('data-resource-source-unavailable',false)
            ->assertSee('/storage/resources/fallback.bin');
        $this->get('/storage/resources/fallback.bin')->assertOk()->assertDownload('fallback.bin');

        $disk->put('resources/unpublished.zip','not published');
        $this->get('/storage/resources/unpublished.zip')->assertNotFound();
        $disk->put('games/private.zip','private');
        symlink($disk->path('games/private.zip'),$disk->path('resources/private-link.zip'));
        foreach (['resources/private-link.zip','games/private.zip','resources/../games/private.zip',
            'https://example.invalid/private.zip','resources/missing.zip'] as $path) {
            $unsafe=$this->resource($owner->id,'tools','fixture','archive',$path);
            $this->get('/storage/resources/'.basename($path))->assertNotFound();
            $this->get('/resources/tools/fixture/'.$unsafe)->assertOk();
        }
        $this->assertSame('private',$disk->get('games/private.zip'));
    }
}
