<?php

declare(strict_types=1);

namespace Tests;

use App\Services\RarDerivativeCandidate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;
use ZipArchive;

final class RarDerivativeCandidateTest extends TestCase
{
    use RefreshDatabase;

    private const RUN = '1234567890abcdef1234567890abcdef';
    private const IMAGE = 'sha256:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private function fixture(array $members = [], bool $rar5 = false): array
    {
        $user = ArchiveFixtures::account('rar-review-fixture');
        $game = ArchiveFixtures::game($user);
        DB::table('makers')->insertOrIgnore([
            'id'=>2,'title'=>'Synthetic engine','short'=>'fixture','website_url'=>'',
            'user_id'=>$user->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('games')->where('id',$game['game'])->update(['maker_id'=>2]);
        $original = Storage::disk('local');
        // Inert signature fixture, not a decoder test. Worker conversion has
        // its own real RAR/CRC acceptance tests. No archived code is executed.
        $source = hex2bin($rar5 ? '526172211a070100' : '526172211a0700').'synthetic source bytes';
        $original->put('games/fixture.rar',$source);
        DB::table('games_files')->where('id',$game['file'])->update([
            'filename'=>'games/fixture.rar','extension'=>'rar','filesize'=>strlen($source),
        ]);
        $disk = Storage::disk('rar_candidates');
        $disk->makeDirectory(self::RUN);
        chmod($disk->path(''),0750);
        chmod($disk->path(self::RUN),0750);
        $zipPath = $disk->path(self::RUN.'/derived.zip');
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath,ZipArchive::CREATE|ZipArchive::OVERWRITE));
        $members = $members ?: [
            'Game/RPG_RT.ldb'=>'synthetic database',
            'Game/RPG_RT.lmt'=>'synthetic map tree',
            'Game/Picture/fixture.png'=>'synthetic asset',
            'Game/RPG_RT.exe'=>'inert fixture bytes',
        ];
        foreach ($members as $name=>$data) {
            $this->assertTrue($zip->addFromString($name,$data));
            $this->assertTrue($zip->setCompressionName($name,ZipArchive::CM_DEFLATE,1));
            $this->assertTrue($zip->setExternalAttributesName($name,ZipArchive::OPSYS_UNIX,0100640 << 16));
        }
        $this->assertTrue($zip->close());
        chmod($zipPath,0440);
        $receipt = [
            'schema'=>1,'source_format'=>$rar5?'rar5':'rar','source_sha256'=>hash('sha256',$source),
            'source_bytes'=>strlen($source),'derived_sha256'=>hash_file('sha256',$zipPath),
            'derived_bytes'=>filesize($zipPath),'files'=>count($members),
            'expanded_bytes'=>array_sum(array_map('strlen',$members)),
        ];
        $this->marker($receipt);
        return [$game,$source,$receipt,$user];
    }

    private function marker(array $receipt, string $image = self::IMAGE): void
    {
        ksort($receipt);
        $path = Storage::disk('rar_candidates')->path(self::RUN.'/accepted.json');
        if (is_file($path)) {
            chmod($path,0640);
        }
        file_put_contents($path,json_encode(['image'=>$image,'receipt'=>$receipt],JSON_THROW_ON_ERROR)."\n");
        chmod($path,0440);
    }

    private function check(int $id, int $exit = 1): void
    {
        $this->artisan('player:verify-rar-derivative',['file'=>(string)$id,'candidate'=>self::RUN,'image'=>self::IMAGE])
            ->assertExitCode($exit);
    }

    public function test_private_candidate_verifies_without_publishing_or_modifying_original(): void
    {
        [$game,$source,$receipt,$user] = $this->fixture([],true);
        $id = $game['file'];
        $before = DB::table('games_files')->where('id',$id)->first();
        $save = ArchiveFixtures::savegame($user,$id);
        $saveBefore = DB::table('games_savegames')->where('id',$save)->first();
        $result = app(RarDerivativeCandidate::class)->verify($id,self::RUN,self::IMAGE);
        $this->assertSame('candidate-verified',$result['state']);
        $this->assertSame(4,$result['files']);
        $this->assertSame(3,$result['player_entries']);
        $this->assertSame($receipt['source_sha256'],$result['source_sha256']);
        $this->assertSame($receipt['derived_sha256'],$result['derived_sha256']);
        $this->check($id,0);
        $this->assertEquals($before,DB::table('games_files')->where('id',$id)->first());
        $this->assertEquals($saveBefore,DB::table('games_savegames')->where('id',$save)->first());
        $this->assertDatabaseCount('player_indexjson',0);
        $this->assertDatabaseCount('player_file_gamefile_rel',0);
        $this->assertSame($source,Storage::disk('local')->get('games/fixture.rar'));
        $this->assertSame($receipt['derived_sha256'],hash_file('sha256',Storage::disk('rar_candidates')->path(self::RUN.'/derived.zip')));
        $response = $this->get('/games/download/'.$id.'/'.time())->assertOk();
        $this->assertSame($source,file_get_contents($response->baseResponse->getFile()->getPathname()));
        $this->assertDatabaseHas('games_files',['id'=>$id,'filename'=>'games/fixture.rar','extension'=>'rar']);
    }

    public function test_wrong_image_schema_counts_digests_and_duplicate_keys_are_refused(): void
    {
        [$game,$source,$receipt] = $this->fixture();
        $id = $game['file'];
        $this->check($id,0);
        foreach ([
            ['schema'=>2], ['source_bytes'=>$receipt['source_bytes']+1], ['source_sha256'=>str_repeat('0',64)],
            ['derived_bytes'=>$receipt['derived_bytes']+1], ['derived_sha256'=>str_repeat('0',64)],
            ['source_format'=>'rar5'], ['files'=>5], ['expanded_bytes'=>$receipt['expanded_bytes']+1],
            ['files'=>'4'], ['files'=>20001], ['expanded_bytes'=>1073741825], ['unexpected'=>1],
        ] as $changes) {
            $this->marker(array_replace($receipt,$changes));
            $this->check($id);
        }
        $this->marker($receipt,'sha256:'.str_repeat('b',64));
        $this->check($id);
        $this->marker($receipt);
        $path = Storage::disk('rar_candidates')->path(self::RUN.'/accepted.json');
        $raw = file_get_contents($path);
        chmod($path,0640);
        file_put_contents($path,str_replace('"schema":1','"schema":1,"schema":1',$raw));
        chmod($path,0440);
        $this->check($id);
        $this->marker($receipt);
        $this->check($id,0);
        $this->assertDatabaseCount('player_indexjson',0);
        $this->assertSame($source,Storage::disk('local')->get('games/fixture.rar'));
    }

    public function test_replaced_original_and_ineligible_archive_are_refused(): void
    {
        [$game,$source,$receipt] = $this->fixture();
        $id = $game['file'];
        $disk = Storage::disk('local');
        $disk->put('games/fixture.rar',substr($source,0,-1).'X');
        $this->check($id);
        $disk->put('games/fixture.rar',$source);
        foreach ([
            ['forbidden'=>1], ['deleted_at'=>now()], ['extension'=>'zip'], ['filename'=>'games/missing.rar'],
        ] as $change) {
            DB::table('games_files')->where('id',$id)->update($change);
            $this->check($id);
            DB::table('games_files')->where('id',$id)->update([
                'forbidden'=>0,'deleted_at'=>null,'extension'=>'rar','filename'=>'games/fixture.rar',
            ]);
        }
        DB::table('games')->where('id',$game['game'])->update(['is_banned'=>1]);
        $this->check($id);
        DB::table('games')->where('id',$game['game'])->update(['is_banned'=>0,'maker_id'=>6]);
        $this->check($id);
        $this->assertDatabaseCount('player_indexjson',0);
    }

    public function test_unsafe_candidate_layout_and_linked_files_are_refused(): void
    {
        [$game,$source,$receipt] = $this->fixture();
        $id = $game['file'];
        $disk = Storage::disk('rar_candidates');
        $marker = $disk->path(self::RUN.'/accepted.json');
        $zip = $disk->path(self::RUN.'/derived.zip');
        $disk->put(self::RUN.'/aborted.json','synthetic');
        $this->check($id);
        $disk->delete(self::RUN.'/aborted.json');
        chmod($marker,0644);
        $this->check($id);
        chmod($marker,0440);
        rename($zip,$disk->path('outside.zip'));
        symlink($disk->path('outside.zip'),$zip);
        $this->check($id);
        unlink($zip);
        link($disk->path('outside.zip'),$zip);
        $this->check($id);
        unlink($zip);
        rename($disk->path('outside.zip'),$zip);
        $this->check($id,0);
        $this->assertSame($source,Storage::disk('local')->get('games/fixture.rar'));
    }

    public function test_zip_manifest_and_all_member_bytes_are_independently_checked(): void
    {
        [$game,$source,$receipt] = $this->fixture();
        $id = $game['file'];
        $disk = Storage::disk('rar_candidates');
        $path = $disk->path(self::RUN.'/derived.zip');
        $good = file_get_contents($path);
        // Keep the receipt internally consistent with modified candidate bytes
        // to exercise validation beyond just the SHA256 check.
        foreach (['../outside.txt','game/other.txt','Game/RPG_RT.ldb/child','Other/RPG_RT.ldb','Game/link'] as $name) {
            chmod($path,0640);
            file_put_contents($path,$good);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($path));
            $zip->addFromString($name,'fixture');
            $zip->setCompressionName($name,ZipArchive::CM_DEFLATE,1);
            $zip->setExternalAttributesName($name,ZipArchive::OPSYS_UNIX,($name==='Game/link'?0120777:0100640)<<16);
            $extra = 1;
            if ($name==='Other/RPG_RT.ldb') {
                $zip->addFromString('Other/RPG_RT.lmt','fixture');
                $zip->setCompressionName('Other/RPG_RT.lmt',ZipArchive::CM_DEFLATE,1);
                $zip->setExternalAttributesName('Other/RPG_RT.lmt',ZipArchive::OPSYS_UNIX,0100640<<16);
                $extra++;
            }
            $this->assertTrue($zip->close());
            chmod($path,0440);
            clearstatcache(true,$path);
            $this->marker(array_replace($receipt,[
                'files'=>4+$extra,'expanded_bytes'=>$receipt['expanded_bytes']+7*$extra,
                'derived_bytes'=>filesize($path),'derived_sha256'=>hash_file('sha256',$path),
            ]));
            $this->check($id);
        }
        // Modify the CRC of the excluded executable member in both ZIP
        // headers while retaining valid compressed bytes and receipt digest.
        // Either consistency checking or the independent member CRC must fail.
        $central = strpos($good,"PK\x01\x02");
        $found = false;
        while ($central !== false && substr($good,$central,4) === "PK\x01\x02") {
            $lengths = unpack('vname/vextra/vcomment',substr($good,$central+28,6));
            $name = substr($good,$central+46,$lengths['name']);
            if ($name === 'Game/RPG_RT.exe') {
                $local = unpack('Voffset',substr($good,$central+42,4))['offset'];
                $this->assertSame("PK\x03\x04",substr($good,$local,4));
                $crc = unpack('Vcrc',substr($good,$central+16,4))['crc'];
                $wrong = pack('V',$crc ^ 1);
                $bad = substr_replace($good,$wrong,$central+16,4);
                $bad = substr_replace($bad,$wrong,$local+14,4);
                chmod($path,0640);
                file_put_contents($path,$bad);
                chmod($path,0440);
                $this->marker(array_replace($receipt,['derived_sha256'=>hash('sha256',$bad)]));
                $this->check($id);
                $found = true;
                break;
            }
            $central += 46+$lengths['name']+$lengths['extra']+$lengths['comment'];
        }
        $this->assertTrue($found);
        chmod($path,0640);
        file_put_contents($path,$good);
        chmod($path,0440);
        $this->marker($receipt);
        $this->check($id,0);
        $this->assertSame($source,Storage::disk('local')->get('games/fixture.rar'));
        $this->assertDatabaseCount('player_indexjson',0);
    }
}
