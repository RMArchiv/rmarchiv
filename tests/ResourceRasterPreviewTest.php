<?php
declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ResourceRasterPreviewTest extends TestCase
{
    use RefreshDatabase;

    private function resource(int $owner, string $path, string $kind='image'): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$owner,'title'=>'Synthetic resource',
            'desc_md'=>'','desc_html'=>'','content_type'=>$kind,'content_path'=>$path,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    public function test_bounded_png_preview_reencodes_preserves_original_and_current_record(): void
    {
        $owner=ArchiveFixtures::account('asset-preview-owner');
        $disk=Storage::disk('local');
        $file=UploadedFile::fake()->image('fixture.png',800,600);
        $bytes=file_get_contents($file->getRealPath()).'SYNTHETIC_TRAILING_METADATA';
        $disk->put('resources/fixture.png',$bytes);
        $id=$this->resource($owner->id,'resources/fixture.png');
        foreach([240=>[240,180],480=>[480,360],960=>[800,600]] as $size=>$expected){
            $url='/storage/resource-preview/'.$id.'/'.$size;
            $r=$this->get($url)->assertOk()->assertHeader('Content-Type','image/png')
                ->assertHeader('Cache-Control','no-store, private')->assertHeader('X-Content-Type-Options','nosniff')
                ->assertHeader('Referrer-Policy','no-referrer')->assertHeaderMissing('ETag')->assertHeaderMissing('Last-Modified');
            $info=getimagesizefromstring($r->getContent());
            $this->assertSame([...$expected,IMAGETYPE_PNG],[$info[0],$info[1],$info[2]]);
            $this->assertStringNotContainsString('SYNTHETIC_TRAILING_METADATA',$r->getContent());
            $this->head($url)->assertOk()->assertHeader('Content-Type','image/png')->assertHeader('Cache-Control','no-store, private');
        }
        $this->get('/resources/gfx/tiles/'.$id)->assertOk()->assertSee('data-resource-preview',false)
            ->assertSee('/storage/resource-preview/'.$id.'/480')->assertSee('/storage/resources/fixture.png')
            ->assertDontSee('src="http://localhost/storage/resources/fixture.png"',false);
        $this->get('/storage/resources/fixture.png')->assertOk()->assertHeader('Content-Type','image/png');
        $this->assertSame($bytes,$disk->get('resources/fixture.png'));
        $this->assertCount(1,$disk->files('resources'));
        DB::table('resources')->where('id',$id)->update(['content_type'=>'imagefile']);
        $this->get('/storage/resource-preview/'.$id.'/480')->assertOk();
        DB::table('resources')->where('id',$id)->update(['content_type'=>'archive']);
        $this->get('/storage/resource-preview/'.$id.'/480')->assertNotFound();
        $this->get('/resources/gfx/tiles/'.$id)->assertOk()->assertDontSee('data-resource-preview',false)
            ->assertSee('/storage/resources/fixture.png');
        DB::table('resources')->where('id',$id)->delete();
        $this->get('/storage/resource-preview/'.$id.'/480',['If-None-Match'=>'*'])->assertNotFound()
            ->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('ETag');
    }

    public function test_tileset_display_controls_are_bounded_and_do_not_change_the_preview_or_download(): void
    {
        $owner = ArchiveFixtures::account('asset-tileset-controls');
        $disk = Storage::disk('local');
        $file = UploadedFile::fake()->image('tiles.png', 480, 320);
        $bytes = file_get_contents($file->getRealPath());
        $disk->put('resources/tiles.png', $bytes);
        $id = $this->resource($owner->id, 'resources/tiles.png');
        foreach (['tiles','chipset','autotiles'] as $category) {
            DB::table('resources')->where('id', $id)->update(['cat'=>$category]);
            $url = '/resources/gfx/'.$category.'/'.$id;
            $this->get($url)->assertOk()
                ->assertSee('data-tileset-zoom="1"', false)
                ->assertSee('data-tileset-background="checker"', false)
                ->assertSee('image-rendering:pixelated', false)
                ->assertSee('name="preview_zoom"', false)
                ->assertSee('name="preview_background"', false);
            foreach (['1','2','4'] as $zoom) {
                foreach (['light','dark','checker'] as $background) {
                    $this->get($url.'?preview_zoom='.$zoom.'&preview_background='.$background)->assertOk()
                        ->assertSee('data-tileset-zoom="'.$zoom.'"', false)
                        ->assertSee('data-tileset-background="'.$background.'"', false)
                        ->assertSee('/storage/resource-preview/'.$id.'/480')
                        ->assertSee('/storage/resource-preview/'.$id.'/960')
                        ->assertSee('/storage/resources/tiles.png');
                }
            }
            foreach (['preview_zoom=99&preview_background=invalid','preview_zoom[]=4&preview_background[]=dark','preview_zoom=2.5&preview_background=%3Cscript%3E'] as $invalid) {
                $this->get($url.'?'.$invalid)->assertOk()
                    ->assertSee('data-tileset-zoom="1"', false)
                    ->assertSee('data-tileset-background="checker"', false)
                    ->assertDontSee('zoom:99', false)
                    ->assertDontSee('background:<script>', false);
            }
        }
        DB::table('resources')->where('id', $id)->update(['cat'=>'charset']);
        $this->get('/resources/gfx/charset/'.$id.'?preview_zoom=4&preview_background=dark')->assertOk()
            ->assertDontSee('data-tileset-controls', false)->assertSee('data-resource-preview', false);
        DB::table('resources')->where('id', $id)->update(['cat'=>'chipset','content_type'=>'archive']);
        $this->get('/resources/gfx/chipset/'.$id)->assertOk()
            ->assertDontSee('data-tileset-controls', false)->assertSee('/storage/resources/tiles.png');
        $this->assertSame($bytes, $disk->get('resources/tiles.png'));
    }

    public function test_charset_animation_controls_require_public_raster_category_and_explicit_client_start(): void
    {
        $owner = ArchiveFixtures::account('asset-charset-preview');
        $disk = Storage::disk('local');
        $file = UploadedFile::fake()->image('charset.png', 288, 256);
        $bytes = file_get_contents($file->getRealPath());
        $disk->put('resources/charset.png', $bytes);
        $id = $this->resource($owner->id, 'resources/charset.png');
        DB::table('resources')->where('id', $id)->update(['cat'=>'charset']);
        $url = '/resources/gfx/charset/'.$id;
        $r = $this->get($url)->assertOk()
            ->assertSee('data-charset-preview', false)->assertSee('data-charset-controls hidden', false)
            ->assertSee('data-charset-frame hidden', false)->assertSee('data-charset-play disabled', false)
            ->assertSee('data-charset-next disabled', false)->assertSee('data-charset-pause disabled', false)
            ->assertSee('value="single3"', false)->assertSee('value="sheet8"', false)->assertSee('value="single4"', false)
            ->assertSee('/storage/resource-preview/'.$id.'/480')->assertSee('/storage/resources/charset.png')
            ->assertDontSee('src="http://localhost/storage/resources/charset.png"', false);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$r->getContent());
        $xp = new \DOMXPath($dom);
        $this->assertSame(1,$xp->query('//*[@data-charset-preview]//img')->length);
        $this->assertSame(0,$xp->query('//*[@data-charset-preview]//script')->length);
        $this->assertSame(0,$xp->query('//*[@data-charset-preview]//*[@autoplay]')->length);
        $this->get('/storage/resource-preview/'.$id.'/480')->assertOk()->assertHeader('Content-Type','image/png');
        DB::table('resources')->where('id', $id)->update(['cat'=>'chipset']);
        $this->get('/resources/gfx/chipset/'.$id)->assertOk()->assertDontSee('data-charset-preview',false);
        DB::table('resources')->where('id', $id)->update(['cat'=>'charset','content_type'=>'archive']);
        $this->get($url)->assertOk()->assertDontSee('data-charset-preview',false);
        $this->assertSame($bytes,$disk->get('resources/charset.png'));
    }

    public function test_supported_raster_formats_preserve_transparency_and_throttle_is_scoped(): void
    {
        $owner=ArchiveFixtures::account('asset-preview-formats');
        $disk=Storage::disk('local');
        $image=imagecreatetruecolor(16,16);
        imagealphablending($image,false);
        imagesavealpha($image,true);
        imagefill($image,0,0,imagecolorallocatealpha($image,0,0,0,127));
        foreach(['png'=>'imagepng','gif'=>'imagegif','jpg'=>'imagejpeg'] as $ext=>$encode){
            $disk->put('resources/format.'.$ext,'');
            $encode($image,$disk->path('resources/format.'.$ext));
            $id=$this->resource($owner->id,'resources/format.'.$ext);
            $result=$this->get('/storage/resource-preview/'.$id.'/240')->assertOk()->assertHeader('Content-Type','image/png');
            $info=getimagesizefromstring($result->getContent());
            $this->assertSame([16,16,IMAGETYPE_PNG],[$info[0],$info[1],$info[2]]);
            if($ext==='png'){
                $decoded=imagecreatefromstring($result->getContent());
                $this->assertSame(127,(imagecolorat($decoded,0,0)>>24)&127);
            }
        }
        $disk->put('resources/format.webp',base64_decode('UklGRjwAAABXRUJQVlA4IDAAAADwAQCdASoQABAAAUAmJaACdLoB+AAETAAA/uxw3/0mzxNnibPkkf/OwbEu14AAAAA='));
        $id=$this->resource($owner->id,'resources/format.webp');
        $response=$this->get('/storage/resource-preview/'.$id.'/240');
        if(function_exists('imagecreatefromwebp')){
            $response->assertOk()->assertHeader('Content-Type','image/png');
        }else{
            $response->assertNotFound()->assertHeader('Cache-Control','no-store, private');
        }
        $this->assertSame(function_exists('imagecreatefromwebp'),\App\Services\UploadContent::image($disk->path('resources/format.webp'),'webp'));
        $this->assertContains('throttle:120,1,resource-preview',app('router')->getRoutes()->getByName('storage.resource.preview')->gatherMiddleware());
    }

    public function test_invalid_resource_types_paths_and_rasters_fail_closed(): void
    {
        $owner=ArchiveFixtures::account('asset-invalid-preview');
        $disk=Storage::disk('local');
        $file=UploadedFile::fake()->image('small.png',16,16);
        $bytes=file_get_contents($file->getRealPath());
        $disk->put('resources/valid.png',$bytes);
        $disk->put('games/private.png',$bytes);
        $disk->put('resources/active.svg','<svg xmlns="http://www.w3.org/2000/svg"><script>/* fixture */</script></svg>');
        $disk->put('resources/corrupt.png','not a raster');
        $disk->put('resources/truncated.png',substr($bytes,0,40));
        $big=UploadedFile::fake()->image('big.png',4097,1);
        $disk->put('resources/big.png',file_get_contents($big->getRealPath()));
        $many=UploadedFile::fake()->image('many.png',2100,2100);
        $disk->put('resources/many.png',file_get_contents($many->getRealPath()));
        $disk->put('resources/oversize.png',$bytes.str_repeat('x',20*1024*1024));
        symlink($disk->path('games/private.png'),$disk->path('resources/link.png'));
        foreach(['resources/active.svg','resources/corrupt.png','resources/truncated.png','resources/big.png','resources/many.png',
            'resources/oversize.png','resources/link.png','resources/missing.png','games/private.png','resources/../games/private.png',
            'resources/%2e%2e','resources/..','resources/sub/valid.png','resources/valid.png?x=1','https://example.invalid/a.png'] as $path){
            $id=$this->resource($owner->id,$path);
            $this->get('/storage/resource-preview/'.$id.'/480')->assertNotFound()->assertHeader('Cache-Control','no-store, private');
        }
        foreach(['url','audio','video','archive'] as $kind){
            $id=$this->resource($owner->id,'resources/valid.png',$kind);
            $this->get('/storage/resource-preview/'.$id.'/480')->assertNotFound();
        }
        $id=$this->resource($owner->id,'resources/valid.png');
        $r=$this->get('/storage/resource-preview/'.$id.'/960')->assertOk();
        $info=getimagesizefromstring($r->getContent());
        $this->assertSame([16,16],[$info[0],$info[1]]);
        foreach(['0/480','9999999999/480',$id.'/9999',$id.'/0'] as $suffix)
            $this->get('/storage/resource-preview/'.$suffix)->assertNotFound()->assertHeader('Cache-Control','no-store, private');
        $bad=$this->resource($owner->id,'games/private.png');
        $this->get('/resources/gfx/tiles/'.$bad)->assertOk()->assertDontSee('/storage/games/private.png')
            ->assertDontSee('data-resource-preview',false);
        $this->assertSame($bytes,$disk->get('games/private.png'));
    }
}
