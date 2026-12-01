<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PlayerIndexBuilder;
use App\Services\PlayerIndexReconcile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;
use ZipArchive;

final class PlayerIndexBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(array $members, int $maker = 2, ?callable $extra = null): array
    {
        $user = ArchiveFixtures::account('index-fixture');
        $game = ArchiveFixtures::game($user);
        DB::table('makers')->insertOrIgnore([
            'id'=>$maker, 'title'=>'Synthetic engine', 'short'=>'fixture', 'website_url'=>'',
            'user_id'=>$user->id, 'created_at'=>now(), 'updated_at'=>now(),
        ]);
        DB::table('games')->where('id',$game['game'])->update(['maker_id'=>$maker]);
        $disk = Storage::disk('local');
        $disk->makeDirectory('games');
        $path = 'games/index-fixture.zip';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($disk->path($path), ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($members as $name => $contents) {
            $this->assertTrue($zip->addFromString($name,$contents));
        }
        if ($extra) {
            $extra($zip);
        }
        $this->assertTrue($zip->close());
        DB::table('games_files')->where('id',$game['file'])->update(['filename'=>$path,'filesize'=>$disk->size($path)]);
        return [$user,$game,$path,$disk->get($path)];
    }

    private function members(): array
    {
        return [
            'Game/RPG_RT.ldb'=>'synthetic database',
            'Game/RPG_RT.lmt'=>'synthetic map tree',
            'Game/Map4444.lmu'=>'synthetic map',
            'Game/Picture/Fixture.png'=>'synthetic picture bytes',
            'Game/RPG_RT.exe'=>'inert fixture',
            'Game/Save01.lsd'=>'inert fixture',
            'Other/Picture/Outside.png'=>'unrelated',
        ];
    }

    public function test_preview_apply_and_repeat_preserve_archive_and_index_ids(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members());
        $id = $game['file'];
        $builder = app(PlayerIndexBuilder::class);
        $this->artisan('player:createinfo')->assertExitCode(1);
        $this->artisan('player:createinfo',['file'=>(string)$id])->expectsOutput('{"state":"new","entries":4,"existing":0}')->assertExitCode(0);
        $this->assertDatabaseCount('player_indexjson',0);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--apply'=>true])->expectsOutput('{"state":"created","entries":4,"existing":0}')->assertExitCode(0);
        $rows = DB::table('player_indexjson')->where('gamefile_id',$id)->orderBy('id')->get();
        $this->assertCount(4,$rows);
        $this->assertDatabaseHas('player_indexjson',['gamefile_id'=>$id,'key'=>'.\/rpg_rt.ldb','filename'=>'Game/RPG_RT.ldb']);
        $this->assertDatabaseHas('player_indexjson',['gamefile_id'=>$id,'key'=>'.\/map4444.lmu','filename'=>'Game/Map4444.lmu']);
        $this->assertDatabaseHas('player_indexjson',['gamefile_id'=>$id,'key'=>'picture\/fixture','filename'=>'Game/Picture/Fixture.png']);
        $this->assertDatabaseMissing('player_indexjson',['filename'=>'Game/RPG_RT.exe']);
        $this->assertDatabaseMissing('player_indexjson',['filename'=>'Game/Save01.lsd']);
        $this->assertSame('unchanged',$builder->build($id,true)['state']);
        $this->assertEquals($rows,DB::table('player_indexjson')->where('gamefile_id',$id)->orderBy('id')->get());
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $member = DB::table('player_indexjson')->where('filename','Game/RPG_RT.ldb')->value('id');
        $this->actingAs($user)->get('/player/'.$id.'/games/default/'.$member)->assertOk()->assertContent('synthetic database');

        DB::table('player_indexjson')->where('id',$member)->update(['value'=>'historical index']);
        $this->assertSame('existing-index-review',$builder->build($id)['state']);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--apply'=>true])->assertExitCode(1);
        $this->assertDatabaseHas('player_indexjson',['id'=>$member,'value'=>'historical index']);
        $this->assertDatabaseCount('player_indexjson',4);
    }

    public function test_mv_detects_root_without_explicit_directory_entries(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture([
            'Folder/www/index.html'=>'<p>synthetic fixture</p>',
            'Folder/www/js/rpg_core.js'=>'/* fixture */',
            'Folder/www/js/rpg_managers.js'=>'/* fixture */',
        ],6);
        $this->assertSame('created',app(PlayerIndexBuilder::class)->build($game['file'],true)['state']);
        $this->assertDatabaseHas('player_indexjson',['gamefile_id'=>$game['file'],'key'=>'www','value'=>'Folder/www/','filename'=>'Folder/www/']);
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $this->actingAs($user)->get('/playermv/'.$game['file'].'/js/rpg_core.js')->assertOk()->assertContent('/* fixture */');
    }

    public function test_ambiguous_or_unsafe_archives_never_publish_partial_index(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members());
        $disk = Storage::disk('local');
        $id = $game['file'];
        foreach ([
            ['../outside'=>'fixture'],
            ['Game/Picture/FIXTURE.PNG'=>'duplicate key'],
            ['Game/Picture/Fixture.bmp'=>'duplicate normalized key'],
            ['Another/RPG_RT.ldb'=>'second database','Another/RPG_RT.lmt'=>'second map tree'],
            ['Game/BadLink'=>'fixture'],
            ['Game/Picture/Large.png'=>'placeholder'],
        ] as $case) {
            $disk->put($path,$bytes);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($disk->path($path)));
            foreach ($case as $name => $contents) {
                $zip->addFromString($name,$contents);
            }
            if (isset($case['Game/BadLink'])) {
                $zip->setExternalAttributesName('Game/BadLink',ZipArchive::OPSYS_UNIX,0120777 << 16);
            }
            if (isset($case['Game/Picture/Large.png'])) {
                $disk->put('oversized-index-fixture','');
                $handle = fopen($disk->path('oversized-index-fixture'),'r+');
                $this->assertTrue(ftruncate($handle,67108865));
                fclose($handle);
                $zip->addFile($disk->path('oversized-index-fixture'),'Game/Picture/Large.png');
            }
            $this->assertTrue($zip->close());
            $this->artisan('player:createinfo',['file'=>(string)$id,'--apply'=>true])->assertExitCode(1);
            $this->assertDatabaseCount('player_indexjson',0);
        }
        $disk->put($path,$bytes);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($disk->path($path)));
        $zip->addFromString('Game/RPG_RT.ldb','');
        $this->assertTrue($zip->close());
        $this->artisan('player:createinfo',['file'=>(string)$id,'--apply'=>true])->assertExitCode(1);
        $this->assertDatabaseCount('player_indexjson',0);
        $disk->put($path,'invalid ZIP');
        $this->artisan('player:createinfo',['file'=>(string)$id,'--apply'=>true])->assertExitCode(1);
        $this->assertDatabaseCount('player_indexjson',0);
        $disk->put($path,$bytes);
        DB::table('games_files')->where('id',$id)->update(['forbidden'=>1]);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--apply'=>true])->assertExitCode(1);
        DB::table('games_files')->where('id',$id)->update(['forbidden'=>0,'deleted_at'=>now()]);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--apply'=>true])->assertExitCode(1);
        DB::table('games_files')->where('id',$id)->update(['deleted_at'=>null]);
        DB::table('games')->where('id',$game['game'])->update(['is_banned'=>1]);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--apply'=>true])->assertExitCode(1);
        $this->assertDatabaseCount('player_indexjson',0);
        $this->artisan('player:test')->assertExitCode(1);
        $this->assertSame($bytes,$disk->get($path));
    }

    public function test_corrupt_member_crc_is_rejected_when_read(): void
    {
        [$user,$game,$path] = $this->fixture(['fixture.bin'=>'synthetic-marker-content'],2,function ($zip) {
            $zip->setCompressionName('fixture.bin',ZipArchive::CM_STORE);
        });
        $disk = Storage::disk('local');
        $raw = $disk->get($path);
        $disk->put($path,str_replace('synthetic-marker-content','synthetic-marker-corrupt',$raw));
        $index = DB::table('player_indexjson')->insertGetId(['gamefile_id'=>$game['file'],'key'=>'fixture','value'=>'fixture','filename'=>'fixture.bin']);
        $this->actingAs($user)->getJson('/player/'.$game['file'].'/games/default/'.$index)->assertNotFound();
    }

    public function test_entry_count_limit_rejects_archive_before_indexing(): void
    {
        [$user,$game,$path] = $this->fixture($this->members(),2,function ($zip) {
            for ($i=0; $i<20000; $i++) {
                if (!$zip->addFromString('synthetic/'.$i.'.txt','')) {
                    throw new \RuntimeException('Fixture creation failed.');
                }
            }
        });
        $this->artisan('player:createinfo',['file'=>(string)$game['file'],'--apply'=>true])->assertExitCode(1);
        $this->assertDatabaseCount('player_indexjson',0);
    }

    public function test_failed_index_insert_rolls_back_without_original_changes(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members());
        DB::listen(function ($query) {
            if (str_starts_with(strtolower($query->sql),'insert into `player_indexjson`')) {
                throw new \RuntimeException('Synthetic persistence failure.');
            }
        });
        $this->artisan('player:createinfo',['file'=>(string)$game['file'],'--apply'=>true])->assertExitCode(1);
        $this->assertDatabaseCount('player_indexjson',0);
        $this->assertSame($bytes,Storage::disk('local')->get($path));
    }

    public function test_confirmed_reconciliation_preserves_exact_ids_and_player_bytes(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members());
        $id = $game['file'];
        app(PlayerIndexBuilder::class)->build($id,true);
        $table = DB::table('player_indexjson')->where('gamefile_id',$id);
        $ldb = (clone $table)->where('filename','Game/RPG_RT.ldb')->first();
        $lmt = (clone $table)->where('filename','Game/RPG_RT.lmt')->first();
        (clone $table)->where('id',$ldb->id)->update(['value'=>'./RPG_RT.LDB']);
        (clone $table)->where('filename','Game/Picture/Fixture.png')->delete();
        $before = (clone $table)->orderBy('id')->get();
        $saveId = ArchiveFixtures::savegame($user,$id);
        $saveBefore = DB::table('games_savegames')->where('id',$saveId)->first();
        $repair = app(PlayerIndexReconcile::class);
        $preview = $repair->reconcile($id);
        $this->assertSame('reconcile-ready',$preview['state']);
        $this->assertSame(1,$preview['update_values']);
        $this->assertSame(1,$preview['insert_missing']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/',$preview['confirmation']);
        $this->assertEquals($before,(clone $table)->orderBy('id')->get());
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true])
            ->expectsOutput(json_encode($preview,JSON_THROW_ON_ERROR))->assertExitCode(0);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>str_repeat('0',64)])->assertExitCode(1);
        $this->artisan('player:createinfo',['file'=>(string)$id,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--apply'=>true])
            ->assertExitCode(1);
        $this->assertEquals($before,(clone $table)->orderBy('id')->get());

        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(0);
        $this->assertDatabaseHas('player_indexjson',['id'=>$ldb->id,'key'=>$ldb->key,
            'filename'=>$ldb->filename,'value'=>'.\\/rpg_rt.ldb']);
        $this->assertDatabaseHas('player_indexjson',['id'=>$lmt->id,'key'=>$lmt->key,
            'filename'=>$lmt->filename,'value'=>$lmt->value]);
        $picture = (clone $table)->where('filename','Game/Picture/Fixture.png')->first();
        $this->assertNotNull($picture);
        $this->assertSame(4,(clone $table)->count());
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $response = $this->actingAs($user)->get('/player/'.$id.'/games/default/index.json');
        $response->assertOk();
        $this->assertSame((int)$ldb->id,$response->json()['./rpg_rt.ldb']);
        $this->assertSame((int)$picture->id,$response->json()['picture/fixture']);
        $this->get('/player/'.$id.'/games/default/'.$ldb->id)->assertOk()->assertContent('synthetic database');
        $this->get('/player/'.$id.'/games/default/'.$picture->id)->assertOk()->assertContent('synthetic picture bytes');
        $after = (clone $table)->orderBy('id')->get();
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
        $unchanged = $repair->reconcile($id);
        $this->assertSame(0,$unchanged['update_values']);
        $this->assertSame(0,$unchanged['insert_missing']);
        $this->assertSame('unchanged',$repair->reconcile($id,$unchanged['confirmation'])['state']);
        $this->assertEquals($after,(clone $table)->orderBy('id')->get());
        $this->assertEquals($saveBefore,DB::table('games_savegames')->where('id',$saveId)->first());
    }

    public function test_reconciliation_blocks_ambiguous_mappings_and_stale_archive(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members());
        $id = $game['file'];
        app(PlayerIndexBuilder::class)->build($id,true);
        $repair = app(PlayerIndexReconcile::class);
        $table = DB::table('player_indexjson')->where('gamefile_id',$id);
        $row = (clone $table)->where('filename','Game/RPG_RT.ldb')->first();
        $preview = $repair->reconcile($id);
        foreach ([
            ['filename'=>null],
            ['filename'=>'Game/RPG_RT.lmt'],
            ['key'=>'./RPG_RT.LDB'],
            ['value'=>'not an equivalent spelling'],
        ] as $change) {
            (clone $table)->where('id',$row->id)->update($change);
            $before = (clone $table)->orderBy('id')->get();
            $blocked = $repair->reconcile($id);
            $this->assertSame('reconcile-blocked',$blocked['state']);
            $this->assertArrayNotHasKey('confirmation',$blocked);
            $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,
                '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
            $this->assertEquals($before,(clone $table)->orderBy('id')->get());
            (clone $table)->where('id',$row->id)->update(['key'=>$row->key,'value'=>$row->value,'filename'=>$row->filename]);
        }
        foreach ([$row->key,'legacy-extra'] as $key) {
            $extra = DB::table('player_indexjson')->insertGetId([
                'gamefile_id'=>$id,'key'=>$key,'value'=>$row->value,'filename'=>$row->filename,
            ]);
            $before = (clone $table)->orderBy('id')->get();
            $this->assertSame('reconcile-blocked',$repair->reconcile($id)['state']);
            $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,
                '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
            $this->assertEquals($before,(clone $table)->orderBy('id')->get());
            (clone $table)->where('id',$extra)->delete();
        }

        // A byte change outside the manifest (unindexed member) still invalidates approval.
        $zip = new ZipArchive();
        $this->assertTrue($zip->open(Storage::disk('local')->path($path)));
        $this->assertTrue($zip->addFromString('Game/RPG_RT.exe','changed inert fixture'));
        $this->assertTrue($zip->close());
        $before = (clone $table)->orderBy('id')->get();
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])
            ->expectsOutput('Reconciliation confirmation is stale; preview again.')->assertExitCode(1);
        $this->assertEquals($before,(clone $table)->orderBy('id')->get());
        $this->assertNotSame($bytes,Storage::disk('local')->get($path));
        DB::table('games_files')->where('id',$id)->update(['forbidden'=>1]);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true])->assertExitCode(1);
        $this->assertEquals($before,(clone $table)->orderBy('id')->get());
    }

    public function test_reconciliation_rolls_back_mixed_update_insert(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members());
        $id = $game['file'];
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true])->assertExitCode(1);
        app(PlayerIndexBuilder::class)->build($id,true);
        $table = DB::table('player_indexjson')->where('gamefile_id',$id);
        (clone $table)->where('filename','Game/RPG_RT.ldb')->update(['value'=>'./RPG_RT.LDB']);
        (clone $table)->where('filename','Game/Picture/Fixture.png')->delete();
        $preview = app(PlayerIndexReconcile::class)->reconcile($id);
        $before = (clone $table)->orderBy('id')->get();
        DB::listen(function ($query) {
            if (str_starts_with(strtolower($query->sql),'insert into `player_indexjson`')) {
                throw new \RuntimeException('Synthetic persistence failure.');
            }
        });
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
        $this->assertEquals($before,(clone $table)->orderBy('id')->get());
        $this->assertSame($bytes,Storage::disk('local')->get($path));
    }

    public function test_mv_reconciliation_requires_separate_review(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture([
            'Folder/www/index.html'=>'<p>synthetic fixture</p>',
            'Folder/www/js/rpg_core.js'=>'/* fixture */',
            'Folder/www/js/rpg_managers.js'=>'/* fixture */',
        ],6);
        app(PlayerIndexBuilder::class)->build($game['file'],true);
        $before = DB::table('player_indexjson')->get();
        $this->artisan('player:createinfo',['file'=>(string)$game['file'],'--reconcile'=>true])
            ->expectsOutput('MV indexes require separate root review.')->assertExitCode(1);
        $this->assertEquals($before,DB::table('player_indexjson')->get());
        $this->assertSame($bytes,Storage::disk('local')->get($path));
    }

    public function test_legacy_review_classifies_differences_without_rewriting_rows(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members());
        $id = $game['file'];
        $builder = app(PlayerIndexBuilder::class);
        $builder->build($id,true);
        $table = DB::table('player_indexjson');
        $exact = (clone $table)->where('filename','Game/RPG_RT.ldb')->first();
        (clone $table)->where('filename','Game/RPG_RT.lmt')->update(['value'=>'historical value']);
        (clone $table)->where('filename','Game/Map4444.lmu')->update(['filename'=>null]);
        (clone $table)->where('filename','Game/Picture/Fixture.png')->update(['key'=>'PICTURE/fixture']);
        foreach ([
            ['key'=>$exact->key,'value'=>$exact->value,'filename'=>$exact->filename],
            ['key'=>'legacy-alias','value'=>'legacy','filename'=>'Game/Picture/Fixture.png'],
            ['key'=>'legacy-extra','value'=>'legacy','filename'=>null],
        ] as $row) {
            DB::table('player_indexjson')->insert([...$row,'gamefile_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
        }
        $before = DB::table('player_indexjson')->orderBy('id')->get();
        $result = $builder->build($id,false,true);
        $this->assertSame('existing-index-review',$result['state']);
        $this->assertSame(4,$result['entries']);
        $this->assertSame(7,$result['existing']);
        $this->assertSame([
            'exact_rows'=>2,'changed_value_rows'=>1,'changed_member_rows'=>1,
            'changed_value_and_member_rows'=>0,'key_variant_rows'=>1,
            'other_key_same_member_rows'=>1,'extra_rows'=>1,
            'duplicate_key_rows'=>1,'missing_exact_keys'=>1,
            'value_case_or_separator_only_rows'=>0,
        ],$result['review']);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--review'=>true])
            ->expectsOutput(json_encode($result,JSON_THROW_ON_ERROR))->assertExitCode(1);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--review'=>true,'--apply'=>true])
            ->expectsOutput('Review and apply are mutually exclusive.')->assertExitCode(1);
        $this->assertEquals($before,DB::table('player_indexjson')->orderBy('id')->get());
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $this->assertStringNotContainsString('Game/',json_encode($result,JSON_THROW_ON_ERROR));

        DB::table('player_indexjson')->where('key','.\\/rpg_rt.lmt')->update(['value'=>'./RPG_RT.LMT']);
        $caseOnly = $builder->build($id,false,true);
        $this->assertSame(1,$caseOnly['review']['changed_value_rows']);
        $this->assertSame(1,$caseOnly['review']['value_case_or_separator_only_rows']);
        $this->assertSame('existing-index-review',$caseOnly['state']);
    }
}
