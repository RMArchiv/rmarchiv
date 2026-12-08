<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;
use ZipArchive;

final class PlayerArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_player_reads_only_bounded_regular_archive_members(): void
    {
        $user = ArchiveFixtures::account('player-archive-fixture');
        $game = ArchiveFixtures::game($user);
        $disk = Storage::disk('local');
        $disk->makeDirectory('games');
        $filename = 'games/player-fixture.zip';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($disk->path($filename), ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('data/fixture.bin', 'synthetic data');
        $this->assertTrue($zip->addFromString('data/dos-file.bin', 'ordinary DOS file'));
        $this->assertTrue($zip->setExternalAttributesName('data/dos-file.bin', ZipArchive::OPSYS_DOS, 0x20));
        $this->assertTrue($zip->addFromString('data/dos-directory.bin', 'not a regular file'));
        $this->assertTrue($zip->setExternalAttributesName('data/dos-directory.bin', ZipArchive::OPSYS_DOS, 0x10));
        $this->assertTrue($zip->addFromString('data/dos-volume.bin', 'not a regular file'));
        $this->assertTrue($zip->setExternalAttributesName('data/dos-volume.bin', ZipArchive::OPSYS_DOS, 0x08));
        $zip->addFromString('data/link', 'fixture.bin');
        $zip->setExternalAttributesName('data/link', ZipArchive::OPSYS_UNIX, 0120777 << 16);
        $zip->addFromString('../fixture', 'outside');
        $zip->addFromString('www/index.html', '<p>Synthetic MV index</p>');
        $zip->addFromString('www/js/fixture.js', '/* synthetic fixture */');
        $zip->addFromString('www/css/fixture.css', '/* fixture stylesheet */');
        // A sparse synthetic input avoids allocating an oversized PHP string.
        $disk->put('oversized-fixture', '');
        $large = fopen($disk->path('oversized-fixture'), 'r+');
        ftruncate($large, 64 * 1024 * 1024 + 1);
        fclose($large);
        $zip->addFile($disk->path('oversized-fixture'), 'data/large.bin');
        $this->assertTrue($zip->close());
        DB::table('games_files')->where('id', $game['file'])->update(['filename' => $filename]);
        $index = function (?string $member) use ($game) {
            return DB::table('player_indexjson')->insertGetId(['gamefile_id' => $game['file'], 'key' => 'fixture', 'value' => 'fixture', 'filename' => $member]);
        };
        $base = '/player/'.$game['file'].'/games/default/';
        $this->getJson($base.$index('data/fixture.bin'))->assertUnauthorized();
        $this->actingAs($user)->get($base.$index('data/fixture.bin'))->assertOk()
            ->assertContent('synthetic data')->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $this->get($base.$index('data/dos-file.bin'))->assertOk()->assertContent('ordinary DOS file');
        foreach (['../fixture', 'data/link', 'data/missing', '/data/fixture.bin', 'data\\fixture.bin', 'data/dos-directory.bin', 'data/dos-volume.bin', null] as $member) {
            $this->getJson($base.$index($member))->assertNotFound();
        }
        $this->getJson($base.$index('data/large.bin'))->assertStatus(413)
            ->assertHeader('X-RM-Player-Error','member-too-large')
            ->assertHeader('Cache-Control','no-store, private')
            ->assertJsonPath('message','Archive member exceeds the player size limit.')
            ->assertDontSee('data/large.bin');
        $missingEntry = $index('data/fixture.bin');
        DB::table('games_files')->where('id', $game['file'])->update(['filename'=>'games/missing.zip']);
        $this->getJson($base.$missingEntry)->assertNotFound()
            ->assertHeader('X-RM-Player-Error','archive-unavailable')
            ->assertHeader('Cache-Control','no-store, private')
            ->assertJsonPath('message','Archive unavailable for player delivery.');
        DB::table('games_files')->where('id', $game['file'])->update(['filename'=>$filename]);
        $this->get($base.$missingEntry)->assertOk()->assertContent('synthetic data');
        $disk->put('rtp/fixture.png', 'rtp fixture');
        $this->get($base.'rtp/fixture.png')->assertOk()->assertDownload('fixture.png');
        symlink($disk->path('rtp/fixture.png'), $disk->path('rtp/link.png'));
        $this->getJson($base.'rtp/link.png')->assertNotFound();

        // MV uses an archive-relative prefix rather than a numeric entry ID.
        DB::table('player_indexjson')->where('gamefile_id', $game['file'])->delete();
        $mv = '/playermv/'.$game['file'];
        $this->getJson($mv.'/js/fixture.js')->assertNotFound();
        DB::table('player_indexjson')->insert(['gamefile_id' => $game['file'], 'key' => 'mv', 'value' => 'www/', 'filename' => null]);
        $this->get($mv.'/js/fixture.js')->assertOk()->assertContent('/* synthetic fixture */')
            ->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('Content-Disposition', 'attachment')->assertHeader('Cache-Control', 'no-store, private');
        $this->get($mv.'/css/fixture.css')->assertOk()->assertContent('/* fixture stylesheet */');
        $this->get($mv.'/play')->assertStatus(503)->assertDontSee('Synthetic MV index')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($mv.'/missing.js')->assertNotFound();
        DB::table('player_indexjson')->where('gamefile_id', $game['file'])->update(['value' => 'data/']);
        $this->getJson($mv.'/large.bin')->assertStatus(413)
            ->assertHeader('X-RM-Player-Error','member-too-large')
            ->assertHeader('Cache-Control','no-store, private');
        DB::table('player_indexjson')->where('gamefile_id', $game['file'])->update(['value' => '../']);
        $this->getJson($mv.'/js/fixture.js')->assertNotFound();
        DB::table('player_indexjson')->where('gamefile_id', $game['file'])->update(['value' => 'www/']);
        symlink($disk->path($filename), $disk->path('games/archive-link.zip'));
        $disk->put('games/invalid.zip', 'not a ZIP');
        $disk->put('games/empty.zip', '');
        foreach (['games/archive-link.zip', 'games/../player-fixture.zip', 'games/missing.zip', 'games/invalid.zip', 'games/empty.zip'] as $path) {
            DB::table('games_files')->where('id', $game['file'])->update(['filename' => $path]);
            $this->getJson($mv.'/js/fixture.js')->assertNotFound()
                ->assertHeader('X-RM-Player-Error','archive-unavailable')
                ->assertHeader('Cache-Control','no-store, private')
                ->assertJsonPath('message','Archive unavailable for player delivery.')
                ->assertDontSee($path);
            $this->get($mv.'/js/fixture.js')->assertNotFound()
                ->assertHeader('X-RM-Player-Error','archive-unavailable')
                ->assertHeader('Cache-Control','no-store, private');
        }
        DB::table('games_files')->where('id', $game['file'])->update(['filename' => $filename, 'forbidden' => 1]);
        $this->getJson($mv.'/js/fixture.js')->assertForbidden();
        $this->assertSame('synthetic data', app(\App\Services\PlayerArchive::class)->member($filename, 'data/fixture.bin'));
    }

    public function test_backup_readiness_does_not_display_credentials(): void
    {
        config(['backup.profile_enabled'=>false]);
        $this->artisan('security:backup-readiness')->expectsOutput('Backup download: disabled.')->assertExitCode(1);
        config(['backup.profile_enabled'=>true]);
        $this->artisan('security:backup-readiness')->expectsOutput('Backup download: no active authorized credential.')->assertExitCode(1);
        $actor=ArchiveFixtures::account('backup-readiness-fixture');
        ArchiveFixtures::backupToken($actor);
        $this->artisan('security:backup-readiness')->expectsOutput('Backup download: active authorized credential exists. External client compatibility not verified.')->assertExitCode(0);
        DB::table('users')->where('id',$actor->id)->update(['banned_at'=>now()]);
        $this->artisan('security:backup-readiness')->expectsOutput('Backup download: no active authorized credential.')->assertExitCode(1);
    }
}
