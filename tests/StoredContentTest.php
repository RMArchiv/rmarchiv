<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class StoredContentTest extends TestCase
{
    use RefreshDatabase;

    private function resource(int $user, string $path, string $type): int
    {
        return DB::table('resources')->insertGetId([
            'type' => 'gfx', 'cat' => 'charset', 'user_id' => $user,
            'title' => 'Synthetic resource', 'desc_md' => 'Fixture description',
            'desc_html' => '<p>Fixture description</p>', 'content_type' => $type,
            'content_path' => $path, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_uploaded_attachments_are_retrievable_as_raster_images_only(): void
    {
        $user = ArchiveFixtures::account('attachment-fixture');
        $this->postJson('/attachment/upload')->assertUnauthorized();
        $response = $this->actingAs($user)->post('/attachment/upload', [
            'upload' => UploadedFile::fake()->image('fixture.png', 16, 16),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('success', 1);
        $url = parse_url($response->json('url'), PHP_URL_PATH);
        $this->assertStringStartsWith('/storage/attachments/', $url);
        $this->assertSame($response->json('url'), $response->json('filename'));
        \Auth::logout();
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $this->head($url)->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertHeaderMissing('Last-Modified')->assertHeaderMissing('ETag');
        $disk = Storage::disk('local');
        $disk->put('attachments/fake.png', '<html>Not an image</html>');
        $disk->put('attachments/vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        foreach (['fake.png', 'vector.svg', 'missing.png'] as $name) {
            $this->getJson('/storage/attachments/'.$name)->assertNotFound()
                ->assertHeader('Cache-Control','no-store, private')->assertHeader('X-Content-Type-Options','nosniff')
                ->assertHeaderMissing('Last-Modified');
        }
        $relative = substr($url, strlen('/storage/'));
        symlink($disk->path($relative), $disk->path('attachments/link.png'));
        $this->getJson('/storage/attachments/link.png')->assertNotFound();
        $this->getJson('/storage/attachments/%2e%2e%2fgames%2ffile.zip')->assertNotFound();
        $this->getJson('/storage/attachments/%5cfixture.png')->assertNotFound();
    }

    public function test_published_resources_download_and_preview_without_exposing_other_storage(): void
    {
        $user = ArchiveFixtures::account('resource-file-fixture');
        $disk = Storage::disk('local');
        $disk->put('resources/fixture.zip', 'Synthetic archive');
        $disk->put('resources/unpublished.zip', 'Unpublished');
        $disk->put('games/fixture.zip', 'Protected original');
        $disk->put('games_hashed/fixture', 'Protected hash');
        $archive = $this->resource($user->id, 'resources/fixture.zip', 'archive');
        $image = UploadedFile::fake()->image('fixture.png', 16, 16);
        $disk->put('resources/fixture.png', file_get_contents($image->getPathname()));
        $picture = $this->resource($user->id, 'resources/fixture.png', 'image');
        $this->get('/storage/resources/fixture.zip')->assertOk()->assertDownload('fixture.zip')
            ->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/storage/resources/fixture.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/resources/gfx/charset/'.$archive)->assertOk()->assertSee('/storage/resources/fixture.zip')
            ->assertDontSee('<img src="http://localhost/storage/resources/fixture.zip"', false);
        $this->get('/resources/gfx/charset/'.$picture)->assertOk()->assertSee('/storage/resources/fixture.png');
        foreach (['/storage/resources/unpublished.zip', '/storage/games/fixture.zip', '/storage/games_hashed/fixture',
                  '/storage/resources/%2e%2e%2fgames%2ffixture.zip'] as $url) {
            $this->getJson($url)->assertNotFound();
        }
        $disk->put('resources/active.html', '<script>/* fixture */</script>');
        $this->resource($user->id, 'resources/active.html', 'archive');
        $this->get('/storage/resources/active.html')->assertOk()->assertDownload('active.html')
            ->assertHeader('Content-Type', 'application/octet-stream');
        $disk->put('resources/invalid.png', 'not an image');
        $this->resource($user->id, 'resources/invalid.png', 'image');
        $this->getJson('/storage/resources/invalid.png')->assertNotFound();
        symlink($disk->path('games/fixture.zip'), $disk->path('resources/link.zip'));
        $this->resource($user->id, 'resources/link.zip', 'archive');
        $this->getJson('/storage/resources/link.zip')->assertNotFound();
        DB::table('resources')->where('id', $archive)->delete();
        $this->getJson('/storage/resources/fixture.zip',['If-None-Match'=>'*','Range'=>'bytes=0-1'])
            ->assertNotFound()->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('ETag');
        $this->assertSame('Protected original', $disk->get('games/fixture.zip'));
    }
}
