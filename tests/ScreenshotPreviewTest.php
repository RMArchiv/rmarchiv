<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ScreenshotPreviewTest extends TestCase
{
    use RefreshDatabase;

    private function image(int $game, int $user, string $name, int $width, int $height): string
    {
        $path = 'screenshots/'.$name.'.png';
        $file = UploadedFile::fake()->image($name.'.png', $width, $height);
        Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));
        DB::table('screenshots')->insert([
            'game_id' => $game, 'user_id' => $user, 'screenshot_id' => 1,
            'filename' => $path, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $path;
    }

    public function test_preview_preserves_source_and_never_upscales_or_accepts_unbounded_dimensions(): void
    {
        $owner = ArchiveFixtures::account('preview-owner');
        $game = ArchiveFixtures::game($owner);
        $path = $this->image($game['game'], $owner->id, 'large', 800, 600);
        $original = Storage::disk('local')->get($path);
        $prefix = '/games/'.$game['game'].'/screenshot/';
        foreach ([240 => [240, 180], 480 => [480, 360], 960 => [800, 600]] as $size => $expected) {
            $response = $this->get($prefix.'preview/1/'.$size)->assertOk()
                ->assertHeader('Content-Type', 'image/jpeg')
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $info = getimagesizefromstring($response->getContent());
            $this->assertSame($expected, [$info[0], $info[1]]);
            $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        }
        $this->assertSame($original, Storage::disk('local')->get($path));
        $this->assertCount(1, Storage::disk('local')->files('screenshots'));
        $full = $this->get($prefix.'show/1/1')->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('X-Content-Type-Options','nosniff');
        $info = getimagesizefromstring($full->getContent());
        $this->assertSame([800,600,IMAGETYPE_PNG], [$info[0],$info[1],$info[2]]);
        $strict = $this->get($prefix.'show/1/1?strict=1')->assertOk()->assertHeader('Content-Type','image/png')
            ->assertHeader('Cache-Control','no-store, private');
        $this->assertSame($full->getContent(),$strict->getContent());
        $this->get($prefix.'show/1?strict=1')->assertNotFound();
        $this->get($prefix.'show/2/2?strict=1')->assertNotFound();
        $this->get($prefix.'show/1')->assertOk()->assertHeader('Content-Type','image/jpeg');
        $this->get($prefix.'show/17/17')->assertNotFound();
        $this->get($prefix.'preview/2/240')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        foreach (['1/999999', '0/240', '17/240', '1/250'] as $suffix) {
            $this->get($prefix.'preview/'.$suffix)->assertNotFound();
        }
        $this->get('/games')->assertOk()->assertSee($prefix.'preview/1/240', false);
        $this->get('/games/'.$game['game'])->assertOk()
            ->assertSee($prefix.'preview/1/960', false)->assertSee($prefix.'show/1/1?strict=1', false)
            ->assertSee('data-gallery-dialog', false)->assertSee('data-gallery-open', false)
            ->assertDontSee('data-gallery-empty', false);
    }

    public function test_missing_file_uses_placeholder_but_invalid_paths_and_hidden_games_still_fail(): void
    {
        $owner = ArchiveFixtures::account('missing-preview-owner');
        $game = ArchiveFixtures::game($owner);
        $path = $this->image($game['game'], $owner->id, 'missing', 320, 240);
        Storage::disk('local')->delete($path);
        $url = '/games/'.$game['game'].'/screenshot/preview/1/240';
        $placeholder = $this->get('/games/'.$game['game'].'/screenshot/preview/2/240')->assertOk();
        $response = $this->get($url)->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($placeholder->getContent(), $response->getContent());
        $original = $this->get('/games/'.$game['game'].'/screenshot/show/1/1')->assertOk()->assertHeader('Content-Type','image/png');
        $this->assertSame($this->get('/games/'.$game['game'].'/screenshot/show/2/2')->assertOk()->getContent(),$original->getContent());
        $this->assertFalse(Storage::disk('local')->exists($path));
        $this->get('/games/'.$game['game'].'/screenshot/show/1/1?strict=1')->assertNotFound();
        $this->get('/games/'.$game['game'].'/screenshot/show/2/2?strict=1')->assertNotFound();
        $this->get('/games/'.$game['game'])->assertOk()->assertSee('data-gallery-error',false)
            ->assertSee('/screenshot/show/1/1?strict=1',false);

        $directory = Storage::disk('local')->path('screenshots');
        symlink($directory.'/does-not-exist.png', $directory.'/broken-link.png');
        foreach (['screenshots/broken-link.png', 'screenshots/../missing.png', 'attachments/missing.png'] as $invalid) {
            DB::table('screenshots')->where('game_id', $game['game'])->update(['filename' => $invalid]);
            $this->get($url)->assertNotFound();
            $this->get('/games/'.$game['game'].'/screenshot/show/1/1')->assertNotFound();
            $this->get('/games/'.$game['game'].'/screenshot/show/1/1?strict=1')->assertNotFound();
            $this->get('/games/'.$game['game'].'/screenshot/show/1')->assertNotFound();
        }
        unlink($directory.'/broken-link.png');
        DB::table('screenshots')->where('game_id', $game['game'])->update(['filename' => $path]);
        DB::table('games')->where('id', $game['game'])->update(['is_banned' => 1]);
        $this->get($url)->assertNotFound();
    }

    public function test_preview_visibility_is_rechecked_and_non_screenshot_paths_are_denied(): void
    {
        $owner = ArchiveFixtures::account('preview-restricted-owner');
        $game = ArchiveFixtures::game($owner, true);
        $path = $this->image($game['game'], $owner->id, 'restricted', 320, 240);
        $url = '/games/'.$game['game'].'/screenshot/preview/1/240';
        $this->get($url)->assertNotFound();
        $this->get('/games/'.$game['game'].'/screenshot/show/1/1')->assertNotFound();
        $this->get('/games/'.$game['game'].'/screenshot/show/1/1?strict=1')->assertNotFound();
        $this->actingAs($owner)->get($url)->assertNotFound();
        $this->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get($url)->assertOk();
        $this->get('/games/'.$game['game'].'/screenshot/show/1/1')->assertOk();
        $this->get('/games/'.$game['game'].'/screenshot/show/1/1?strict=1')->assertOk();
        Auth::logout();
        $this->get('/games/'.$game['game'].'/screenshot/show/1/1?strict=1')->assertNotFound();
        $this->get($url)->assertNotFound();
        $this->actingAs($owner);
        DB::table('games')->where('id', $game['game'])->update(['is_banned' => 1]);
        $this->get($url)->assertNotFound();
        DB::table('games')->where('id', $game['game'])->update(['is_banned' => 0, 'nsfw' => 0]);
        Storage::disk('local')->put('attachments/not-a-screenshot.png', Storage::disk('local')->get($path));
        DB::table('screenshots')->where('game_id', $game['game'])->update(['filename' => 'attachments/not-a-screenshot.png']);
        $this->get($url)->assertNotFound();
    }
}
