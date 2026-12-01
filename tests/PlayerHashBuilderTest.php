<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PlayerHashBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;
use ZipArchive;

final class PlayerHashBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $name = 'hash-builder', ?array $members = null, int $maker = 2): array
    {
        $user = ArchiveFixtures::account($name);
        $game = ArchiveFixtures::game($user);
        DB::table('games')->where('id',$game['game'])->update(['maker_id'=>$maker]);
        $disk = Storage::disk('local');
        $disk->makeDirectory('games');
        $path = 'games/'.$name.'.zip';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($disk->path($path), ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $members ??= [
            'Game/RPG_RT.ldb'=>'synthetic database',
            'Game/RPG_RT.lmt'=>'synthetic tree',
            'Game/Picture/Fixture.png'=>'same asset',
            'Game/Picture/Second.png'=>'same asset',
            'Game/RPG_RT.exe'=>'inert executable fixture',
        ];
        foreach ($members as $entry=>$bytes) {
            $this->assertTrue($zip->addFromString($entry,$bytes));
            $zip->setCompressionName($entry,ZipArchive::CM_STORE);
        }
        $this->assertTrue($zip->close());
        DB::table('games_files')->where('id',$game['file'])->update(['filename'=>$path,'filesize'=>$disk->size($path)]);
        return [$game,$path,$disk->get($path)];
    }

    private function blob(string $data): string
    {
        $hash = sha1($data);
        return 'games_hashed/'.substr($hash,0,2).'/'.$hash;
    }

    public function test_preview_apply_deduplication_repair_and_api_contract(): void
    {
        [$game,$path,$bytes] = $this->fixture();
        $id = $game['file'];
        $builder = app(PlayerHashBuilder::class);
        $disk = Storage::disk('local');
        $this->artisan('player:test')->assertExitCode(1);
        $preview = $builder->build($id);
        $this->assertSame('new',$preview['state']);
        $this->assertSame(4,$preview['entries']);
        $this->assertSame(3,$preview['unique_blobs']);
        $this->assertSame(3,$preview['missing']);
        $this->assertDatabaseCount('player_file_hashes',0);
        $this->assertDatabaseCount('player_file_gamefile_rel',0);
        $this->assertFalse(is_dir($disk->path('games_hashed')));

        $this->artisan('player:test',['file'=>(string)$id,'--apply'=>true])->assertExitCode(0);
        $this->assertDatabaseCount('player_file_hashes',3);
        $this->assertDatabaseCount('player_file_gamefile_rel',4);
        $this->assertDatabaseCount('player_indexjson',0);
        $asset = $this->blob('same asset');
        $this->assertSame('same asset',$disk->get($asset));
        $this->assertSame('synthetic database',$disk->get($this->blob('synthetic database')));
        $disk->assertMissing($this->blob('inert executable fixture'));
        $hash = sha1('synthetic database');
        $this->getJson('/api/easyrpg')->assertOk()->assertJsonPath('count',1)
            ->assertJsonPath('data.0.filehash',$hash);
        $this->getJson('/api/easyrpg/'.$hash)->assertOk()->assertJsonPath('data.identifier',$hash)
            ->assertJsonFragment(['picture\/fixture'=>sha1('same asset')]);
        $response = $this->get('/easyrpg/download/'.$hash)->assertOk()->assertDownload($hash);
        $this->assertSame('synthetic database',file_get_contents($response->baseResponse->getFile()->getPathname()));
        $old = DB::table('player_file_gamefile_rel')->orderBy('id')->get();
        $hashRows = DB::table('player_file_hashes')->orderBy('id')->get();
        $this->assertSame('unchanged',$builder->build($id,true)['state']);
        $this->assertEquals($old,DB::table('player_file_gamefile_rel')->orderBy('id')->get());
        $this->assertEquals($hashRows,DB::table('player_file_hashes')->orderBy('id')->get());
        $disk->delete($asset);
        $this->assertSame('repair',$builder->build($id)['state']);
        $this->assertSame('repaired',$builder->build($id,true)['state']);
        $this->assertSame('same asset',$disk->get($asset));
        $this->assertEquals($old,DB::table('player_file_gamefile_rel')->orderBy('id')->get());
        [$second,$secondPath,$secondBytes] = $this->fixture('hash-builder-second');
        $result = $builder->build($second['file'],true);
        $this->assertSame(3,$result['reused']);
        $this->assertSame(0,$result['new_bytes']);
        $this->assertDatabaseCount('player_file_hashes',3);
        $this->assertDatabaseCount('player_file_gamefile_rel',8);
        $this->assertSame($bytes,$disk->get($path));
        $this->assertSame($secondBytes,$disk->get($secondPath));

        DB::table('games_files')->whereIn('id',[$id,$second['file']])->update(['forbidden'=>1]);
        $this->getJson('/easyrpg/download/'.$hash)->assertNotFound();
    }

    public function test_collision_symlink_and_ambiguous_relations_never_overwrite_existing_data(): void
    {
        [$game,$path,$bytes] = $this->fixture();
        $id = (string) $game['file'];
        $disk = Storage::disk('local');
        $asset = $this->blob('same asset');
        $disk->put($asset,'different!');
        $this->artisan('player:test',['file'=>$id,'--apply'=>true])->assertExitCode(1);
        $this->assertSame('different!',$disk->get($asset));
        $this->assertDatabaseCount('player_file_hashes',0);
        $this->assertDatabaseCount('player_file_gamefile_rel',0);
        $disk->delete($asset);
        $disk->put('outside-fixture','same asset');
        $this->assertTrue(symlink($disk->path('outside-fixture'),$disk->path($asset)));
        $this->artisan('player:test',['file'=>$id,'--apply'=>true])->assertExitCode(1);
        $this->assertTrue(is_link($disk->path($asset)));
        $this->assertSame('same asset',$disk->get('outside-fixture'));
        unlink($disk->path($asset));
        foreach ([1,2] as $i) {
            DB::table('player_file_hashes')->insert(['filehash'=>sha1('same asset'),'supported'=>0,'description'=>'Historical fixture']);
        }
        $this->artisan('player:test',['file'=>$id,'--apply'=>true])->assertExitCode(1);
        $this->assertDatabaseCount('player_file_hashes',2);
        $this->assertDatabaseCount('player_file_gamefile_rel',0);
        DB::table('player_file_hashes')->delete();
        $this->artisan('player:test',['file'=>$id,'--apply'=>true])->assertExitCode(0);
        $relation = DB::table('player_file_gamefile_rel')->first();
        DB::table('player_file_gamefile_rel')->where('id',$relation->id)->update(['orig_filename'=>'historical-mismatch']);
        $this->artisan('player:test',['file'=>$id,'--apply'=>true])->assertExitCode(1);
        $this->assertDatabaseHas('player_file_gamefile_rel',['id'=>$relation->id,'orig_filename'=>'historical-mismatch']);
        $this->assertSame($bytes,$disk->get($path));
    }

    public function test_failed_relation_commit_leaves_only_complete_reusable_unpublished_blobs(): void
    {
        [$game,$path,$bytes] = $this->fixture();
        $id = (string) $game['file'];
        $disk = Storage::disk('local');
        $fail = true;
        DB::listen(function ($query) use (&$fail) {
            if ($fail && str_starts_with(strtolower(str_replace(chr(96),'',$query->sql)),'insert into player_file_gamefile_rel')) {
                throw new \RuntimeException('Synthetic persistence failure.');
            }
        });
        $this->artisan('player:test',['file'=>$id,'--apply'=>true])->assertExitCode(1);
        $this->assertDatabaseCount('player_file_hashes',0);
        $this->assertDatabaseCount('player_file_gamefile_rel',0);
        $this->getJson('/easyrpg/download/'.sha1('same asset'))->assertNotFound();
        $this->assertSame('same asset',$disk->get($this->blob('same asset')));
        $this->assertSame($bytes,$disk->get($path));
        $this->assertEmpty(array_filter($disk->allFiles('games_hashed'),fn ($name)=>str_contains($name,'/.tmp-')));
        $fail = false;
        $result = app(PlayerHashBuilder::class)->build((int) $id,true);
        $this->assertSame('created',$result['state']);
        $this->assertSame(3,$result['reused']);
        $this->assertDatabaseCount('player_file_gamefile_rel',4);
    }

    public function test_invalid_content_and_restricted_archives_do_not_publish_hashes(): void
    {
        [$game,$path,$bytes] = $this->fixture();
        $id = (string) $game['file'];
        $disk = Storage::disk('local');
        $disk->put($path,str_replace('same asset','bad! asset',$bytes));
        $this->artisan('player:test',['file'=>$id,'--apply'=>true])->assertExitCode(1);
        $disk->put($path,$bytes);
        DB::table('games_files')->where('id',$id)->update(['forbidden'=>1]);
        $this->artisan('player:test',['file'=>$id,'--apply'=>true])->assertExitCode(1);
        DB::table('games_files')->where('id',$id)->update(['forbidden'=>0]);
        DB::table('games')->where('id',$game['game'])->update(['nsfw'=>1]);
        $this->artisan('player:test',['file'=>$id,'--apply'=>true])->assertExitCode(1);
        DB::table('games')->where('id',$game['game'])->update(['nsfw'=>0,'is_banned'=>1]);
        $this->artisan('player:test',['file'=>$id,'--apply'=>true])->assertExitCode(1);
        DB::table('games')->where('id',$game['game'])->update(['is_banned'=>0]);
        DB::table('games_files')->where('id',$id)->update(['deleted_at'=>now()]);
        $this->artisan('player:test',['file'=>$id,'--apply'=>true])->assertExitCode(1);
        [$mv] = $this->fixture('hash-mv',[
            'www/index.html'=>'fixture',
            'www/js/rpg_core.js'=>'fixture',
            'www/js/rpg_managers.js'=>'fixture',
        ],6);
        $this->artisan('player:test',['file'=>(string) $mv['file'],'--apply'=>true])->assertExitCode(1);
        $this->assertDatabaseCount('player_file_hashes',0);
        $this->assertDatabaseCount('player_file_gamefile_rel',0);
        $this->assertSame($bytes,$disk->get($path));
    }

    public function test_second_apply_fails_when_global_lock_is_held(): void
    {
        [$game,$path,$bytes] = $this->fixture();
        $disk = Storage::disk('local');
        $disk->makeDirectory('games_hashed');
        $lock = fopen($disk->path('games_hashed/.index.lock'),'c');
        $this->assertTrue(flock($lock,LOCK_EX));
        try {
            $this->artisan('player:test',['file'=>(string) $game['file'],'--apply'=>true])
                ->expectsOutput('Hash indexing is busy.')->assertExitCode(1);
            $this->assertDatabaseCount('player_file_gamefile_rel',0);
            $this->assertSame($bytes,$disk->get($path));
        } finally {
            fclose($lock);
        }
    }

    public function test_selected_byte_budget_is_checked_before_publication(): void
    {
        [$game,$path] = $this->fixture();
        $disk = Storage::disk('local');
        $disk->put('sparse-hash-fixture','');
        $handle = fopen($disk->path('sparse-hash-fixture'),'r+');
        $this->assertTrue(ftruncate($handle,67108864));
        fclose($handle);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($disk->path($path)));
        for ($i=0; $i<17; $i++) {
            $entry = 'Game/Picture/large-'.$i.'.png';
            $this->assertTrue($zip->addFile($disk->path('sparse-hash-fixture'),$entry));
            $this->assertTrue($zip->setCompressionName($entry,ZipArchive::CM_DEFLATE,1));
        }
        $this->assertTrue($zip->close());
        $original = hash_file('sha256',$disk->path($path));
        $this->artisan('player:test',['file'=>(string) $game['file'],'--apply'=>true])
            ->expectsOutput('Selected player data exceeds processing limit.')->assertExitCode(1);
        $this->assertDatabaseCount('player_file_hashes',0);
        $this->assertDatabaseCount('player_file_gamefile_rel',0);
        $this->assertSame($original,hash_file('sha256',$disk->path($path)));
    }
}
