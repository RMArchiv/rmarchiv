<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceCollections;
use App\Services\ResourceFavorites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ResourceLibraryDeliveryBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private function resource(int $owner,string $type,string $cat,string $kind,string $path): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>$type,'cat'=>$cat,'user_id'=>$owner,'title'=>'Synthetic delivery boundary',
            'desc_md'=>'','desc_html'=>'','content_type'=>$kind,'content_path'=>$path,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function headers($response)
    {
        return $response->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeader('X-Content-Type-Options','nosniff')
            ->assertHeaderMissing('ETag')->assertHeaderMissing('Last-Modified');
    }

    public function test_private_membership_never_changes_existing_public_delivery_or_safe_path_checks(): void
    {
        $a=ArchiveFixtures::account('resource-delivery-boundary-a');
        $b=ArchiveFixtures::account('resource-delivery-boundary-b','owner');
        $disk=Storage::disk('local');
        $file=UploadedFile::fake()->image('boundary.png',40,20);
        $png=file_get_contents($file->getRealPath());
        $pcm=str_repeat("\x80",800);
        $wav='RIFF'.pack('V',36+strlen($pcm)).'WAVEfmt '.pack('VvvVVvv',16,1,1,8000,8000,1,8)
            .'data'.pack('V',strlen($pcm)).$pcm;
        $script='const text = "<script>synthetic</script>";';
        $disk->put('resources/boundary.png',$png);
        $disk->put('resources/boundary.wav',$wav);
        $disk->put('resources/boundary.js',$script);
        $disk->put('games/private-boundary.png',$png);
        $disk->put('resources/unindexed-boundary.png',$png);
        symlink($disk->path('games/private-boundary.png'),$disk->path('resources/link-boundary.png'));
        $image=$this->resource($b->id,'gfx','tiles','image','resources/boundary.png');
        $audio=$this->resource($b->id,'sfx','music','audio','resources/boundary.wav');
        $source=$this->resource($b->id,'scripts','ruby','archive','resources/boundary.js');
        $unsafe=$this->resource($b->id,'gfx','tiles','image','resources/link-boundary.png');
        $missing=$this->resource($b->id,'gfx','tiles','image','resources/missing-boundary.png');
        $private=$this->resource($b->id,'gfx','tiles','image','games/private-boundary.png');

        config(['resource_library.enabled'=>true,'resource_library.collections_enabled'=>true]);
        $favorites=app(ResourceFavorites::class);
        $collections=app(ResourceCollections::class);
        $collection=$collections->create($a,'Private delivery boundary',0);
        foreach ([$image,$audio,$source,$unsafe,$missing,$private] as $id) {
            $favorites->add($a,$id,0);
            $collections->replaceItem($a,$collection,$id,true,0);
        }
        $this->assertDatabaseCount('user_resource_favorites',6);
        $this->assertDatabaseCount('user_resource_collection_items',6);
        $baseline=null;
        foreach ([[false,false],[true,false],[false,true],[true,true]] as [$fav,$col]) {
            config(['resource_library.enabled'=>$fav,'resource_library.collections_enabled'=>$col]);
            foreach ([null,$a,$b] as $actor) {
                if ($actor===null) {
                    auth()->guard('web')->forgetUser();
                    $this->assertGuest('web');
                } else {
                    $this->actingAs($actor);
                    $this->assertAuthenticatedAs($actor,'web');
                }
                $preview=route('storage.resource.preview',[$image,240],false);
                $r=$this->headers($this->get($preview))->assertOk()->assertHeader('Content-Type','image/png');
                $digest=hash('sha256',$r->getContent());
                $baseline??=$digest;
                $this->assertSame($baseline,$digest);
                $this->headers($this->head($preview))->assertOk();
                $this->headers($this->get(route('storage.resource',['boundary.png'],false)))
                    ->assertOk()->assertHeader('Content-Type','image/png');
                $audioUrl=route('storage.resource.audio',[$audio],false);
                $audioResponse=$this->headers($this->get($audioUrl))->assertOk()->assertHeader('Content-Type','audio/wav');
                $this->assertSame($wav,$audioResponse->getContent());
                $this->headers($this->get(route('storage.resource',['boundary.wav'],false)))->assertOk()->assertDownload('boundary.wav');
                $this->headers($this->get(route('storage.resource',['boundary.js'],false)))->assertOk()->assertDownload('boundary.js');
                $this->get(route('resources.show',['scripts','ruby',$source],false).'?source_preview=1')->assertOk()
                    ->assertSee('data-resource-source',false)->assertSee('&lt;script&gt;synthetic&lt;/script&gt;',false)
                    ->assertDontSee('<script>synthetic</script>',false);
                foreach ([$unsafe,$missing,$private] as $denied) {
                    $this->headers($this->get(route('storage.resource.preview',[$denied,240],false)))->assertNotFound();
                }
                foreach (['link-boundary.png','missing-boundary.png','unindexed-boundary.png','private-boundary.png'] as $name) {
                    $this->headers($this->get(route('storage.resource',[$name],false)))->assertNotFound();
                }
                $this->headers($this->get(route('storage.resource.audio',[$image],false)))->assertNotFound();
            }
        }
        $this->assertSame($png,$disk->get('resources/boundary.png'));
        $this->assertSame($wav,$disk->get('resources/boundary.wav'));
        $this->assertSame($script,$disk->get('resources/boundary.js'));
        $this->assertDatabaseCount('user_resource_favorites',6);
        $this->assertDatabaseCount('user_resource_collection_items',6);
        $this->assertDatabaseMissing('user_resource_favorites',['user_id'=>$b->id]);
        $this->assertDatabaseMissing('user_resource_collections',['user_id'=>$b->id]);
    }
}
