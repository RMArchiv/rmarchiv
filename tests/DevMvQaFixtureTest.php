<?php

declare(strict_types=1);

namespace Tests;

use App\Models\GamesFile;
use App\Support\DevMvQaProbe as Fixture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class DevMvQaFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_install_is_pinned_dry_run_idempotent_and_refuses_drift(): void
    {
        $owner=ArchiveFixtures::account(Fixture::OWNER,'owner');
        $entry=ArchiveFixtures::game($owner);
        // Dedicated test database only: recreate the exact historical QA
        // parent identity required by the DEV command.
        $parent=(array)DB::table('games')->where('id',$entry['game'])->first();
        $parent['id']=3794;
        $parent['title']='RMArchiv-QA-TEST-570 GAME';
        $parent['internal_qa']=1;
        // Invisible generated key must not appear in legacy row copies.
        $this->assertArrayNotHasKey('lost_register_public',$parent);
        DB::table('games')->insert($parent);
        $this->assertSame(0,(int)DB::table('games')->where('id',3794)->value('lost_register_public'));
        $disk=Storage::disk('local');
        $disk->makeDirectory('games');
        $dir=storage_path('app/private');
        if(!is_dir($dir))mkdir($dir,0700,true);
        $source=$dir.'/qa-mv-test-'.bin2hex(random_bytes(8)).'.zip';
        $files=[
            'index.html'=>'<p>Synthetic verification test</p>',
            'js/rpg_core.js'=>'/* synthetic verifier test only */',
            'data/Map001.json'=>'{}',
            'licenses/ORIGINAL-ASSETS.txt'=>'Synthetic test',
            'licenses/SOURCES.json'=>file_get_contents(base_path('scripts/mv-b1-sources.json')),
        ];
        $zip=new \ZipArchive();
        $this->assertTrue($zip->open($source,\ZipArchive::CREATE|\ZipArchive::EXCL));
        foreach($files as $name=>$data)$zip->addFromString('www/'.$name,$data);
        $zip->addFromString('www/licenses/FILE-SHA256.json',json_encode(array_map(fn($v)=>hash('sha256',$v),$files)));
        $this->assertTrue($zip->close());
        chmod($source,0600);
        $pin=hash_file('sha256',$source);
        config(['app.url'=>'https://dev.rmarchiv.de','player.mv_runtime_enabled'=>false,
            'player.mv_runtime_ingress_verified'=>false,'player.mv_dev_qa_probe_until'=>null]);
        $args=['source'=>$source,'sha256'=>$pin];
        try {
            $this->artisan('qa:mv-fixture',array_replace($args,['sha256'=>str_repeat('0',64)]))->assertFailed();
            $this->artisan('qa:mv-fixture',$args)->assertSuccessful();
            $this->assertDatabaseMissing('games',['title'=>Fixture::TITLE]);
            $this->assertFalse($disk->exists(Fixture::ARCHIVE));
            $this->artisan('qa:mv-fixture',$args+['--force'=>true])->assertSuccessful();
            $file=GamesFile::where('filename',Fixture::ARCHIVE)->sole();
            $this->assertTrue(Fixture::matches($owner,$file));
            $this->assertDatabaseHas('player_indexjson',['gamefile_id'=>$file->id,'key'=>'mv','value'=>'www/','filename'=>'www/']);
            $this->assertDatabaseHas('games',['id'=>$file->game_id,'youtube'=>'','atelier_id'=>0,
                'release_type'=>$parent['release_type'],'desc_md_translation'=>'']);
            $this->assertSame($parent,(array)DB::table('games')->where('id',3794)->first());
            $this->assertSame($pin,hash_file('sha256',$disk->path(Fixture::ARCHIVE)));
            $this->artisan('qa:mv-fixture',$args+['--force'=>true])->assertSuccessful();
            $this->assertSame(1,GamesFile::where('filename',Fixture::ARCHIVE)->count());
            $disk->put(Fixture::ARCHIVE,'unexpected replacement');
            $this->artisan('qa:mv-fixture',$args+['--force'=>true])->assertFailed();
            $this->assertSame('unexpected replacement',$disk->get(Fixture::ARCHIVE));
            config(['app.url'=>'https://rmarchiv.de']);
            $this->artisan('qa:mv-fixture',$args+['--force'=>true])->assertFailed();
        } finally {unlink($source);}
    }
}
