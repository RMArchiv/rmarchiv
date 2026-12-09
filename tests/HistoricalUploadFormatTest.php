<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class HistoricalUploadFormatTest extends TestCase
{
    use RefreshDatabase;

    /**
     * All fixtures contain exactly "synthetic historical fixture\n".
     * RAR4/5: stored member with correct header/data CRCs, using the same
     * standalone record layout as tools/rar-worker/test_convert.py.
     * 7z: libarchive archive_write_set_format_7zip, regular fixture.txt.
     * LZH: level-0 stored -lh0- header, checksum and CRC16.
     * Independently read to EOF with libarchive and checked byte-for-byte
     * during fixture creation. No real game, executable, or downloaded data.
     */
    private function archives(): array
    {
        return [
            ['rar4','rar',base64_decode('UmFyIRoHAM+QcwAADQAAAAAAAAApsXQAgCsAHQAAAB0AAAADUvH60gAAIVAUMAsApIEAAGZpeHR1cmUudHh0c3ludGhldGljIGhpc3RvcmljYWwgZml4dHVyZQoEsHsAAAcA',true)],
            ['rar5','rar',base64_decode('UmFyIRoHAQDFGjMyAwEAANSMI0AaAgIdBB2kgwJS8frSAAELZml4dHVyZS50eHRzeW50aGV0aWMgaGlzdG9yaWNhbCBmaXh0dXJlChmyOjUDBQAA',true)],
            ['7zip','7z',base64_decode('N3q8ryccAAMlvcTRJwAAAAAAAABKAAAAAAAAAOlN2+IAOZ5KAQH8ovzUHDZoDlcmMKFRFJ9U1NpHERO3Y0RcBRmv//ux4AABBAYAAQknAAcLAQABIwMBAQVdAACAAAwdAAgKAVLx+tIAAAUBERkAZgBpAHgAdAB1AHIAZQAuAHQAeAB0AAAAFQYBACCApIEAAA==',true)],
            ['lha','lzh',base64_decode('IdotbGgwLR0AAAAdAAAAAAAhUCAAC2ZpeHR1cmUudHh0eZhzeW50aGV0aWMgaGlzdG9yaWNhbCBmaXh0dXJlCgA=',true)],
            ['gzip','gz',gzencode("synthetic historical fixture\n")],
            ['zip','zip',ArchiveFixtures::zipBytes("synthetic historical fixture\n")],
        ];
    }

    private function uploader(): \App\Models\User
    {
        $user = ArchiveFixtures::account('historical-format-fixture', 'uploader');
        $role = DB::table('user_roles')->where('name', 'uploader')->value('id');
        $permission = DB::table('user_permissions')->insertGetId(['name'=>'create-games']);
        DB::table('user_permission_role')->insert(['role_id'=>$role, 'permission_id'=>$permission]);
        return $user;
    }

    public function test_representative_historical_formats_stage_publish_and_download_exact_bytes(): void
    {
        Event::fake([\App\Events\Obyx::class]);
        $user = $this->uploader();
        $game = ArchiveFixtures::game($user);
        $original = DB::table('games_files')->where('id',$game['file'])->first();
        $this->actingAs($user);
        $upload = '/games/'.$game['game'].'/gamefiles/upload';
        foreach ($this->archives() as [$name,$extension,$bytes]) {
            $this->assertIsString($bytes);
            $result = $this->post($upload, ['qqfile'=>UploadedFile::fake()->createWithContent('fixture.'.strtoupper($extension),$bytes)],
                ['Accept'=>'application/json'])->assertOk()->assertJsonPath('success',true)->assertJsonPath('ext',$extension);
            $uuid = $result->json('uuid');
            $staged = $user->id.'/games/'.$game['game'].'/'.$uuid.'/file.'.$extension;
            $this->assertSame($bytes,Storage::disk('staged_uploads')->get($staged));
            $this->post('/games/'.$game['game'].'/gamefiles',[
                'uuid'=>$uuid,'ext'=>$extension,'version'=>'fixture-'.$name,'filetype'=>$original->release_type,
                'language'=>$original->language_id,'releasedate_day'=>1,'releasedate_month'=>1,'releasedate_year'=>2000,
            ])->assertRedirect('/games/'.$game['game'].'/gamefiles');
            $published = DB::table('games_files')->where('game_id',$game['game'])->where('release_version','fixture-'.$name)->first();
            $this->assertNotNull($published);
            $this->assertSame($extension,$published->extension);
            $this->assertSame(strlen($bytes),(int)$published->filesize);
            $this->assertSame($bytes,Storage::disk('local')->get($published->filename));
            Storage::disk('staged_uploads')->assertMissing($staged);
            $download = $this->get('/games/download/'.$published->id.'/'.time())->assertOk();
            $this->assertSame($bytes,file_get_contents($download->baseResponse->getFile()->getPathname()));
        }
        $this->assertEquals($original,DB::table('games_files')->where('id',$game['file'])->first());
    }

    public function test_truncated_and_damaged_historical_headers_are_rejected(): void
    {
        $user = $this->uploader();
        $game = ArchiveFixtures::game($user);
        $this->actingAs($user);
        $archives = $this->archives();
        $seven = $archives[2][2];
        $lha = $archives[3][2];
        $gzip = $archives[4][2];
        $badCrc = substr_replace($seven, chr(ord($seven[8]) ^ 1), 8, 1);
        $extent = pack('V4', strlen($seven), 0, 1, 0).substr($seven, 28, 4);
        $badExtent = substr($seven, 0, 8).pack('V', crc32($extent)).$extent.substr($seven, 32);
        $extent = pack('V4', 0, 1, 1, 0).substr($seven, 28, 4);
        $badHighWord = substr($seven, 0, 8).pack('V', crc32($extent)).$extent.substr($seven, 32);
        foreach ([
            ['rar', substr($archives[0][2], 0, 19)],
            ['rar', substr($archives[1][2], 0, 14)],
            ['7z', substr($seven, 0, 31)],
            ['7z', $badCrc],
            ['7z', $badExtent],
            ['7z', $badHighWord],
            ['lzh', substr_replace($lha, chr(ord($lha[1]) ^ 1), 1, 1)],
            ['lzh', substr($lha, 0, 30)],
            ['gz', substr($gzip, 0, 18)],
            ['gz', substr_replace($gzip, chr(ord($gzip[3]) | 0x20), 3, 1)],
        ] as [$extension, $bytes]) {
            $this->post('/games/'.$game['game'].'/gamefiles/upload', [
                'qqfile'=>UploadedFile::fake()->createWithContent('fixture.'.$extension, $bytes),
            ], ['Accept'=>'application/json'])->assertUnprocessable()->assertJsonPath('success', false);
        }
        $this->assertSame([], Storage::disk('staged_uploads')->allFiles());
        $this->assertDatabaseCount('games_files', 1);
    }

    public function test_historical_format_is_revalidated_before_publication(): void
    {
        Event::fake([\App\Events\Obyx::class]);
        $user = $this->uploader();
        $game = ArchiveFixtures::game($user);
        $original = DB::table('games_files')->where('id', $game['file'])->first();
        $this->actingAs($user);
        $seven = $this->archives()[2][2];
        $uuid = $this->post('/games/'.$game['game'].'/gamefiles/upload', [
            'qqfile'=>UploadedFile::fake()->createWithContent('fixture.7z', $seven),
        ], ['Accept'=>'application/json'])->assertOk()->json('uuid');
        $staged = $user->id.'/games/'.$game['game'].'/'.$uuid.'/file.7z';
        $disk = Storage::disk('staged_uploads');
        $damaged = substr_replace($seven, chr(ord($seven[8]) ^ 1), 8, 1);
        $disk->put($staged, $damaged);
        $this->postJson('/games/'.$game['game'].'/gamefiles', [
            'uuid'=>$uuid, 'ext'=>'7z', 'version'=>'fixture-revalidation',
            'filetype'=>$original->release_type, 'language'=>$original->language_id,
            'releasedate_day'=>1, 'releasedate_month'=>1, 'releasedate_year'=>2000,
        ])->assertUnprocessable();
        $this->assertSame($damaged, $disk->get($staged));
        Storage::disk('local')->assertMissing('games/'.$uuid.'.7z');
        $this->assertDatabaseCount('games_files', 1);
        $this->assertEquals($original, DB::table('games_files')->where('id', $game['file'])->first());
    }

    public function test_historical_upload_rejects_actual_sparse_files_above_scope_limits(): void
    {
        $user = $this->uploader();
        $game = ArchiveFixtures::game($user);
        $this->actingAs($user);
        $disk = Storage::disk('local');
        $seven = $this->archives()[2][2];
        foreach ([
            ['/resources/upload', \App\Services\StagedUpload::MAX_RESOURCE_BYTES],
            ['/games/'.$game['game'].'/gamefiles/upload', \App\Services\StagedUpload::MAX_GAME_BYTES],
        ] as [$url, $limit]) {
            $disk->put('oversized-fixture.7z', $seven);
            $path = $disk->path('oversized-fixture.7z');
            $handle = fopen($path, 'r+');
            $this->assertTrue(ftruncate($handle, $limit + 1));
            fclose($handle);
            clearstatcache(true, $path);
            $this->assertSame($limit + 1, filesize($path));
            $this->post($url, ['qqfile'=>new UploadedFile($path, 'fixture.7z', null, null, true)],
                ['Accept'=>'application/json'])->assertUnprocessable()
                ->assertJsonPath('error', 'Upload exceeds the allowed size.');
            $disk->delete('oversized-fixture.7z');
        }
        $this->assertSame([], Storage::disk('staged_uploads')->allFiles());
        $this->assertDatabaseCount('games_files', 1);
    }

    public function test_renamed_and_invalid_historical_formats_do_not_stage(): void
    {
        $user = $this->uploader();
        $game = ArchiveFixtures::game($user);
        $this->actingAs($user);
        $archives = $this->archives();
        foreach ([
            ['rar','not an archive'], ['7z','not an archive'], ['lzh','not an archive'],
            ['gz','not an archive'], ['zip',$archives[0][2]], ['rar',$archives[2][2]],
            ['lzh',$archives[1][2]], ['7z',$archives[3][2]],
        ] as [$extension,$bytes]) {
            $this->post('/games/'.$game['game'].'/gamefiles/upload',[
                'qqfile'=>UploadedFile::fake()->createWithContent('fixture.'.$extension,$bytes),
            ],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonPath('success',false);
        }
        $this->assertSame([],Storage::disk('staged_uploads')->allFiles());
        $this->assertDatabaseCount('games_files',1);
    }
}
