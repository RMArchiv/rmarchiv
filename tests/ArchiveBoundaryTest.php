<?php

declare(strict_types=1);

namespace Tests;

use App\Events\Obyx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ArchiveBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_staged_upload_is_owner_scope_extension_and_single_use_bound(): void
    {
        Event::fake([Obyx::class]);
        $owner = ArchiveFixtures::account('stage-owner', 'editor');
        $other = ArchiveFixtures::account('stage-other', 'editor');
        $permission = DB::table('user_permissions')->insertGetId(['name' => 'create-games']);
        DB::table('user_permission_role')->insert(['role_id' => DB::table('user_roles')->where('name', 'editor')->value('id'), 'permission_id' => $permission]);
        $game = ArchiveFixtures::game($owner);
        $second = ArchiveFixtures::game($owner);
        $record = DB::table('games_files')->where('id', $game['file'])->first();
        Storage::disk('local')->put($record->filename, 'original');
        $path = '/games/'.$game['game'].'/gamefiles';
        $update = $path.'/edit/'.$game['file'].'/update';
        $replacement = ArchiveFixtures::zipBytes('replacement');
        $uuid = $this->actingAs($owner)->post($path.'/upload', [
            'qqfile' => UploadedFile::fake()->createWithContent('fixture.zip', $replacement),
        ], ['Accept' => 'application/json'])->assertOk()->json('uuid');
        $data = ['uuid' => $uuid, 'ext' => 'zip', 'version' => '1.1', 'releasedate_day' => 1,
            'releasedate_month' => 2, 'releasedate_year' => 2000, 'filetype' => $record->release_type,
            'language' => $record->language_id];
        $resource = ['step' => 5, 'type' => 'tools', 'cat' => 'fixture', 'title' => 'Fixture',
            'desc' => 'Fixture', 'content_type' => 'archive', 'uuid' => $uuid, 'ext' => 'zip'];
        $this->actingAs($other)->postJson($path, $data)->assertNotFound();
        $this->postJson($update, $data)->assertNotFound();
        $this->actingAs($owner)->postJson('/games/'.$second['game'].'/gamefiles', $data)->assertNotFound();
        $this->postJson('/resources/create/store', $resource)->assertNotFound();
        $this->postJson($update, [...$data, 'ext' => 'exe'])->assertNotFound();
        $this->postJson($update, [...$data, 'uuid' => '../fixture'])->assertUnprocessable();
        $this->postJson($update, [...$data, 'releasedate_day' => 31])->assertUnprocessable();
        Storage::disk('local')->put('games/'.$uuid.'.zip', 'already exists');
        $this->postJson($update, $data)->assertConflict();
        $this->assertSame('already exists', Storage::disk('local')->get('games/'.$uuid.'.zip'));
        Storage::disk('local')->delete('games/'.$uuid.'.zip');
        $this->assertDatabaseHas('games_files', ['id' => $game['file'], 'filename' => $record->filename]);
        $this->assertSame('original', Storage::disk('local')->get($record->filename));
        $hash = DB::table('player_file_hashes')->insertGetId(['filehash'=>sha1('old fixture'),'supported'=>1,'description'=>'Fixture']);
        DB::table('player_file_gamefile_rel')->insert(['gamefile_id'=>$game['file'],'file_hash_id'=>$hash,'orig_filename'=>'fixture']);
        DB::table('player_indexjson')->insert(['gamefile_id'=>$game['file'],'key'=>'fixture','value'=>'fixture','filename'=>'fixture']);
        $save = ArchiveFixtures::savegame($owner,$game['file']);
        $this->post($update, $data)->assertRedirect();
        $this->assertDatabaseMissing('player_file_gamefile_rel',['gamefile_id'=>$game['file']]);
        $this->assertDatabaseMissing('player_indexjson',['gamefile_id'=>$game['file']]);
        $this->assertDatabaseHas('player_file_hashes',['id'=>$hash]);
        $this->assertDatabaseHas('games_savegames',['id'=>$save]);
        $this->assertDatabaseHas('games_files', ['id' => $game['file'], 'filename' => 'games/'.$uuid.'.zip', 'release_version' => '1.1']);
        $this->assertSame($replacement, Storage::disk('local')->get('games/'.$uuid.'.zip'));
        $this->assertSame('original', Storage::disk('local')->get($record->filename));
        $this->postJson($path, $data)->assertNotFound();

        $resourceUuid = $this->post('/resources/upload', [
            'qqfile' => UploadedFile::fake()->createWithContent('fixture.zip', ArchiveFixtures::zipBytes('resource')),
        ], ['Accept' => 'application/json'])->assertOk()->json('uuid');
        $resource['uuid'] = $resourceUuid;
        $this->actingAs($other)->postJson('/resources/create/store', $resource)->assertNotFound();
        $this->actingAs($owner)->postJson($path, [...$data, 'uuid' => $resourceUuid])->assertNotFound();
        $this->post('/resources/create/store', $resource)->assertRedirect();
        $this->assertDatabaseHas('resources', ['content_path' => 'resources/'.$resourceUuid.'.zip', 'user_id' => $owner->id]);
        $this->postJson('/resources/create/store', $resource)->assertNotFound();

        $fresh = $this->post($path.'/upload', [
            'qqfile' => UploadedFile::fake()->createWithContent('fixture.zip', ArchiveFixtures::zipBytes('new archive')),
        ], ['Accept' => 'application/json'])->assertOk()->json('uuid');
        $this->post($path, [...$data, 'uuid' => $fresh])->assertRedirect();
        $this->assertDatabaseHas('games_files', ['game_id' => $game['game'], 'filename' => 'games/'.$fresh.'.zip']);
    }

    public function test_backup_and_public_download_deny_restricted_or_missing_files(): void
    {
        $owner = ArchiveFixtures::account('download-owner');
        $game = ArchiveFixtures::game($owner);
        $file = $game['file'];
        DB::table('games_files')->where('id', $file)->update(['filename' => 'games/fixture.zip']);
        Storage::disk('local')->put('games/fixture.zip', 'fixture');
        $route = '/tako/downlbla';
        $this->postJson($route, ['id' => $file])->assertForbidden();
        $secret = ArchiveFixtures::backupToken($owner);
        $this->postJson($route, ['id' => $file], ['Authorization' => 'Bearer too-short'])->assertForbidden();
        $this->postJson($route, ['id' => $file], ['Authorization' => 'Bearer wrong'])->assertForbidden();
        $headers = ['Authorization' => 'Bearer '.$secret];
        $this->postJson($route, ['id' => $file, 'filename' => '../fixture'], $headers)->assertUnprocessable();
        $backup = $this->postJson($route, ['id' => $file], $headers)->assertOk()
            ->assertDownload((string) $file)->assertHeader('Cache-Control', 'no-store, private');
        $this->assertFalse($backup->baseResponse->headers->hasCacheControlDirective('public'));
        $this->assertDatabaseHas('games_files', ['id' => $file, 'downloadcount' => 0]);
        $url = '/games/download/'.$file.'/'.time();
        $this->get('/games/download/'.$file.'/'.(time() - 1801))->assertRedirect('/games/'.$game['game'])
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer');
        $this->get('/games/download/'.$file.'/'.(time() + 60))->assertRedirect('/games/'.$game['game']);
        $this->assertDatabaseHas('games_files', ['id' => $file, 'downloadcount' => 0]);
        $this->head($url)->assertOk()->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('Last-Modified');
        $this->assertDatabaseHas('games_files', ['id' => $file, 'downloadcount' => 0]);
        $this->get($url)->assertOk()->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('Last-Modified');
        $this->assertDatabaseHas('games_files', ['id' => $file, 'downloadcount' => 1]);
        DB::table('games_files')->where('id', $file)->update(['forbidden' => 1]);
        $this->getJson($url)->assertForbidden()->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('X-Content-Type-Options','nosniff')->assertHeaderMissing('ETag');
        $this->postJson($route, ['id' => $file], $headers)->assertForbidden();
        DB::table('games_files')->where('id', $file)->update(['forbidden' => 0]);
        DB::table('games')->where('id', $game['game'])->update(['is_banned' => 1]);
        $this->getJson($url)->assertForbidden();
        $this->postJson($route, ['id' => $file], $headers)->assertForbidden();
        DB::table('games')->where('id', $game['game'])->update(['is_banned' => 0]);
        DB::table('games_files')->where('id', $file)->update(['filename' => 'games/../fixture.zip']);
        Storage::disk('local')->put('fixture.zip', 'not an archive');
        $this->postJson($route, ['id' => $file], $headers)->assertNotFound();
        symlink(Storage::disk('local')->path('fixture.zip'), Storage::disk('local')->path('games/link.zip'));
        DB::table('games_files')->where('id', $file)->update(['filename' => 'games/link.zip']);
        $this->postJson($route, ['id' => $file], $headers)->assertNotFound();
        DB::table('games_files')->where('id', $file)->update(['filename' => 'games/missing.zip']);
        $this->getJson($url)->assertNotFound();
        DB::table('games_files')->where('id', $file)->update(['deleted_at' => now()]);
        $this->postJson($route, ['id' => $file], $headers)->assertNotFound();
        $this->assertDatabaseHas('games_files', ['id' => $file, 'downloadcount' => 1]);
    }

    public function test_hash_download_requires_an_active_archive_relation(): void
    {
        $owner = ArchiveFixtures::account('hash-owner');
        $game = ArchiveFixtures::game($owner);
        $hash = sha1('synthetic content');
        $path = 'games_hashed/'.substr($hash, 0, 2).'/'.$hash;
        Storage::disk('local')->put($path, 'synthetic content');
        $url = '/easyrpg/download/'.$hash;
        $this->getJson($url)->assertNotFound()->assertHeader('Cache-Control','no-store, private');
        $id = DB::table('player_file_hashes')->insertGetId(['filehash' => $hash, 'supported' => 1, 'description' => 'Fixture']);
        DB::table('player_file_gamefile_rel')->insert(['gamefile_id' => $game['file'], 'file_hash_id' => $id, 'orig_filename' => 'fixture']);
        $this->get($url)->assertOk()->assertDownload($hash)->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('Last-Modified')
            ->assertHeader('X-Content-Type-Options','nosniff')->assertHeader('Referrer-Policy','no-referrer');
        $this->get($url,['Range'=>'bytes=0-3'])->assertStatus(206)->assertHeader('Content-Range','bytes 0-3/17')
            ->assertHeader('Cache-Control','no-store, private');
        DB::table('games_files')->where('id', $game['file'])->update(['forbidden' => 1]);
        $this->getJson($url)->assertNotFound();
        DB::table('games_files')->where('id', $game['file'])->update(['forbidden' => 0, 'deleted_at' => now()]);
        $this->getJson($url)->assertNotFound();
        $this->getJson('/easyrpg/download/invalid')->assertNotFound();
    }
}
