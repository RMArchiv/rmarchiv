<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PlayerIndexBuilder;
use App\Services\PlayerIndexReconcile;
use App\Services\PlayerZipBudget;
use App\Services\PlayerZipLimits;
use Illuminate\Support\Facades\Artisan;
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

    public function test_entry_type_review_reports_rejected_metadata_without_enabling_player_access(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members()+[
            'Game/EmptyFolder'=>'',
            'Game/Folder'=>'',
            'Game/Folder/child.txt'=>'synthetic child',
            'Game/Picture/Directory.png'=>'',
            'Game/Link'=>'not an actual link',
            'Game/Volume'=>'',
        ],2,function (ZipArchive $zip) {
            foreach (['Game/EmptyFolder','Game/Folder','Game/Picture/Directory.png'] as $name) {
                $this->assertTrue($zip->setExternalAttributesName($name,ZipArchive::OPSYS_DOS,0x10));
            }
            $this->assertTrue($zip->setExternalAttributesName('Game/Link',ZipArchive::OPSYS_UNIX,0120777 << 16));
            $this->assertTrue($zip->setExternalAttributesName('Game/Volume',ZipArchive::OPSYS_DOS,0x08));
            $this->assertTrue($zip->addEmptyDir('Game/RegularFolder'));
            $this->assertTrue($zip->setExternalAttributesName('Game/RegularFolder/',ZipArchive::OPSYS_DOS,0x10));
        });
        $id = $game['file'];
        DB::table('player_indexjson')->insert([
            ['gamefile_id'=>$id,'key'=>'folder','value'=>'folder','filename'=>'Game/Folder'],
            ['gamefile_id'=>$id,'key'=>'picture\\/directory','value'=>'picture\\/directory.png','filename'=>'Game/Picture/Directory.png'],
        ]);
        $hash = DB::table('player_file_hashes')->insertGetId([
            'filehash'=>sha1('synthetic metadata'),'supported'=>0,'description'=>'Synthetic metadata',
        ]);
        DB::table('player_file_gamefile_rel')->insert([
            'gamefile_id'=>$id,'orig_filename'=>'folder','file_hash_id'=>$hash,
        ]);
        $before = DB::table('player_indexjson')->orderBy('id')->get();
        $relations = DB::table('player_file_gamefile_rel')->orderBy('id')->get();
        $hashes = DB::table('player_file_hashes')->orderBy('id')->get();
        $this->assertSame(1,Artisan::call('player:assess-hash-metadata',['--entry-types'=>true,'--limit'=>'1']));
        $output = Artisan::output();
        $receipt = json_decode($output,true,512,JSON_THROW_ON_ERROR);
        $r = $receipt['entry_types'];
        $this->assertSame(1,$receipt['checked']);
        $this->assertFalse($receipt['has_more']);
        $this->assertSame(1,$r['complete']);
        $this->assertSame(5,$r['rejected_entries']);
        $this->assertSame(3,$r['dos_directory_without_slash']);
        $this->assertSame(1,$r['dos_volume_label']);
        $this->assertSame(1,$r['unix_symlink']);
        $this->assertSame(4,$r['rejected_zero_size']);
        $this->assertSame(1,$r['rejected_nonempty']);
        $this->assertSame(2,$r['exact_index_member']);
        $this->assertSame(1,$r['canonical_index_member']);
        $this->assertSame(1,$r['hash_mapping_candidate']);
        $this->assertSame(3,$r['no_known_reference']);
        $this->assertSame(0,$r['unresolved_references']);
        $this->assertSame(1,$r['rejected_names_with_descendants']);
        $this->assertSame(0,$r['rejected_names_with_slash_alias']);
        $this->assertStringNotContainsString('Game/EmptyFolder',$output);
        $this->assertStringNotContainsString(sha1('synthetic metadata'),$output);
        $this->artisan('player:createinfo',['file'=>(string)$id])->expectsOutput('Nonregular ZIP entry.')->assertExitCode(1);
        $this->assertEquals($before,DB::table('player_indexjson')->orderBy('id')->get());
        $this->assertEquals($relations,DB::table('player_file_gamefile_rel')->orderBy('id')->get());
        $this->assertEquals($hashes,DB::table('player_file_hashes')->orderBy('id')->get());
        $this->assertSame($bytes,Storage::disk('local')->get($path));
    }

    public function test_zip_budget_assessment_reads_metadata_without_mutating_archives_or_index(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture(['fixture.bin'=>'synthetic data']);
        $disk = Storage::disk('local');
        $index = DB::table('player_indexjson')->insertGetId([
            'gamefile_id'=>$game['file'],'key'=>'fixture','value'=>'fixture','filename'=>'fixture.bin',
        ]);
        $options = ['--after'=>(string) ($game['file']-1),'--limit'=>'1'];
        $this->assertSame(0, Artisan::call('player:assess-zip-budget', $options));
        $receipt = json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(1,$receipt['within_budget']);
        $this->assertSame(strlen('synthetic data'),$receipt['max_member_bytes']);
        $this->assertSame(strlen($bytes),$receipt['max_archive_bytes']);
        $this->assertStringNotContainsString('fixture.bin', Artisan::output());
        $this->assertSame($bytes,$disk->get($path));

        $disk->put('oversized-budget-fixture','');
        $handle = fopen($disk->path('oversized-budget-fixture'),'r+');
        $this->assertTrue(ftruncate($handle,PlayerZipLimits::MAX_MEMBER_BYTES+1));
        fclose($handle);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($disk->path($path)));
        $this->assertTrue($zip->addFile($disk->path('oversized-budget-fixture'),'large.bin'));
        $this->assertTrue($zip->setCompressionName('large.bin',ZipArchive::CM_DEFLATE));
        $this->assertTrue($zip->close());
        $before = $disk->get($path);
        $this->assertSame(1, Artisan::call('player:assess-zip-budget',$options));
        $receipt = json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(1,$receipt['oversized_members']);
        $this->assertSame(PlayerZipLimits::MAX_MEMBER_BYTES+1,$receipt['max_member_bytes']);
        $this->assertSame(1,$receipt['complete_metadata']);
        $this->assertSame(1, Artisan::call('player:assess-zip-budget',$options+['--references'=>true]));
        $refs = json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR)['references'];
        $this->assertSame(1,$refs['no_known_reference']);
        $this->assertSame(0,$refs['exact_index_member']);
        $largeIndex = DB::table('player_indexjson')->insertGetId([
            'gamefile_id'=>$game['file'],'key'=>'legacy-large','value'=>'legacy-large','filename'=>'large.bin',
        ]);
        $this->assertSame(1, Artisan::call('player:assess-zip-budget',$options+['--references'=>true]));
        $refs = json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR)['references'];
        $this->assertSame(1,$refs['oversized_classified']);
        $this->assertSame(1,$refs['exact_index_member']);
        $this->assertSame(0,$refs['canonical_index_member']);
        $this->assertSame(0,$refs['no_known_reference']);
        $this->assertStringNotContainsString('large.bin', Artisan::output());
        $this->assertDatabaseHas('player_indexjson',['id'=>$largeIndex,'filename'=>'large.bin']);
        $this->assertSame($before,$disk->get($path));
        $this->assertDatabaseHas('player_indexjson',['id'=>$index,'filename'=>'fixture.bin']);

        $disk->put($path,'not a ZIP');
        $this->assertSame(1, Artisan::call('player:assess-zip-budget',$options));
        $this->assertSame(1,json_decode(Artisan::output(),true)['invalid_metadata']);
        $this->artisan('player:assess-zip-budget',['--limit'=>'101'])->assertExitCode(1);
        $this->assertSame(0, Artisan::call('player:assess-zip-budget',['--count'=>true,'--after'=>(string) $game['file'],'--limit'=>'100']));
        $count = json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(1,$count['total']);
        $this->assertSame(0,$count['remaining']);
        $handle = fopen($disk->path($path),'r+');
        $this->assertTrue(ftruncate($handle,PlayerZipLimits::MAX_ARCHIVE_BYTES+1));
        fclose($handle);
        $this->assertSame(1, Artisan::call('player:assess-zip-budget',$options));
        $receipt = json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(1,$receipt['archive_limit']);
        $this->assertSame(0,$receipt['complete_metadata']);
        $this->assertSame(0,$receipt['invalid_metadata']);
    }

    public function test_oversized_reference_classifier_distinguishes_exact_canonical_and_mv_candidates(): void
    {
        [$user,$game] = $this->fixture($this->members());
        $file = \App\Models\GamesFile::findOrFail($game['file']);
        DB::table('player_indexjson')->insert([
            'gamefile_id'=>$file->id,'key'=>'music\\/large','value'=>'music\\/large.ogg','filename'=>'Game/Music/Large.ogg',
        ]);
        $hash = DB::table('player_file_hashes')->insertGetId([
            'filehash'=>sha1('synthetic hash fixture'),'supported'=>0,'description'=>'Synthetic metadata only',
        ]);
        DB::table('player_file_gamefile_rel')->insert([
            'gamefile_id'=>$file->id,'file_hash_id'=>$hash,'orig_filename'=>'music\\/large',
        ]);
        $classifier = app(\App\Services\PlayerOversizedReferences::class);
        $refs = $classifier->inspect($file,['Game/Music/Large.ogg','Game/Music/LARGE.ogg','../outside']);
        $this->assertSame(3,$refs['oversized_classified']);
        $this->assertSame(1,$refs['exact_index_member']);
        $this->assertSame(1,$refs['canonical_index_member']);
        $this->assertSame(1,$refs['hash_mapping_candidate']);
        $this->assertSame(1,$refs['no_known_reference']);
        $this->assertSame(1,$refs['invalid_member_path']);
        DB::table('makers')->insertOrIgnore([
            'id'=>6,'title'=>'Synthetic MV','short'=>'fixture','website_url'=>'',
            'user_id'=>$user->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('games')->where('id',$game['game'])->update(['maker_id'=>6]);
        DB::table('player_indexjson')->where('gamefile_id',$file->id)->update([
            'key'=>'www','value'=>'Game/www/','filename'=>'Game/www/',
        ]);
        $refs = $classifier->inspect($file,['Game/www/audio/large.ogg','Game/www/other.exe',
            'Game/www/js/plugins/OrangeMouseData.js','Game/outside.ogg']);
        $this->assertSame(1,$refs['mv_resource_candidate']);
        $this->assertSame(1,$refs['mv_legacy_only_candidate']);
        $this->assertSame(2,$refs['no_known_reference']);
    }

    public function test_archive_availability_reports_historical_clues_without_fallback_or_mutation(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members());
        $disk = Storage::disk('local');
        $file = $game['file'];
        $missing = 'games/missing-current-fixture.zip';
        $index = DB::table('player_indexjson')->insertGetId([
            'gamefile_id'=>$file,'key'=>'fixture','value'=>'fixture','filename'=>'Game/RPG_RT.ldb',
        ]);
        DB::table('games_files')->where('id',$file)->update(['filename'=>$missing,'filesize'=>strlen($bytes)+1]);
        DB::table('revisions')->insert([
            'revisionable_type'=>\App\Models\GamesFile::class,'revisionable_id'=>$file,
            'key'=>'filename','old_value'=>$path,'new_value'=>$missing,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('archive_sources')->insert([
            'game_id'=>$game['game'],'gamefile_id'=>$file,'kind'=>'original_file',
            'source_label'=>'Synthetic evidence','evidence'=>'Synthetic evidence only','status'=>'approved',
            'visibility'=>'private','created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('archive_file_checks')->insert([
            'gamefile_id'=>$file,'request_key'=>(string) \Illuminate\Support\Str::uuid(),
            'status'=>'reference','sha256'=>hash('sha256','synthetic reference'),
            'byte_size'=>strlen($bytes)+1,'snapshot'=>str_repeat('a',64),'checked_at'=>now(),
        ]);
        DB::table('archive_file_checks')->insert([
            'gamefile_id'=>$file,'request_key'=>(string) \Illuminate\Support\Str::uuid(),
            'status'=>'missing','checked_at'=>now(),
        ]);
        $options = ['--availability'=>true,'--after'=>(string) ($file-1),'--limit'=>'1'];
        $this->assertSame(1, Artisan::call('player:assess-zip-budget',$options));
        $receipt = json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $a = $receipt['availability'];
        $this->assertSame(1,$a['missing_leaf']);
        $this->assertSame(1,$a['with_filename_history']);
        $this->assertSame(1,$a['with_available_historical_path']);
        $this->assertSame(0,$a['with_size_matching_historical_path']);
        $this->assertSame(1,$a['with_approved_file_source']);
        $this->assertSame(1,$a['with_fixity_reference']);
        $this->assertSame(1,$a['with_latest_missing_check']);
        $this->assertSame(0,$a['with_current_matching_receipt_candidate']);
        $this->assertStringNotContainsString($missing, Artisan::output());
        $this->assertStringNotContainsString($path, Artisan::output());
        $this->assertDatabaseHas('games_files',['id'=>$file,'filename'=>$missing]);
        $this->assertDatabaseHas('player_indexjson',['id'=>$index,'filename'=>'Game/RPG_RT.ldb']);
        $this->assertSame($bytes,$disk->get($path));
        $this->assertFalse($disk->exists($missing));
        $this->artisan('player:createinfo',['file'=>(string)$file])->assertExitCode(1);
        $this->assertDatabaseHas('player_indexjson',['id'=>$index]);

        DB::table('games_files')->where('id',$file)->update(['filesize'=>strlen($bytes)]);
        $this->assertSame(1, Artisan::call('player:assess-zip-budget',$options));
        $this->assertSame(1,json_decode(Artisan::output(),true)['availability']['with_size_matching_historical_path']);
        $disk->put($missing,'');
        $this->assertSame(1, Artisan::call('player:assess-zip-budget',$options));
        $this->assertSame(1,json_decode(Artisan::output(),true)['availability']['unreadable_or_empty']);
        DB::table('games_files')->where('id',$file)->update(['filename'=>'games/../invalid.zip']);
        $this->assertSame(1, Artisan::call('player:assess-zip-budget',$options));
        $this->assertSame(1,json_decode(Artisan::output(),true)['availability']['path_rejected']);
        DB::table('games_files')->where('id',$file)->update(['filename'=>$path]);
        $this->assertSame(0, Artisan::call('player:assess-zip-budget',$options));
        $this->assertSame(1,json_decode(Artisan::output(),true)['availability']['available']);
        $this->artisan('player:assess-zip-budget',['--availability'=>true,'--references'=>true])->assertExitCode(1);
    }

    public function test_zip_budget_expanded_sum_saturates_and_rejects_invalid_sizes(): void
    {
        $sizes = array_fill(0,64,PlayerZipLimits::MAX_MEMBER_BYTES);
        $atLimit = PlayerZipBudget::summarizeSizes($sizes);
        $this->assertTrue($atLimit['complete']);
        $this->assertFalse($atLimit['expanded_limit']);
        $this->assertSame(0,$atLimit['oversized_members']);
        $this->assertSame(PlayerZipLimits::MAX_INDEX_EXPANDED_BYTES,$atLimit['expanded_bytes_capped']);
        $over = PlayerZipBudget::summarizeSizes([...$sizes,PHP_INT_MAX,PHP_INT_MAX]);
        $this->assertTrue($over['expanded_limit']);
        $this->assertSame(2,$over['oversized_members']);
        $this->assertSame(PlayerZipLimits::MAX_INDEX_EXPANDED_BYTES+1,$over['expanded_bytes_capped']);
        $invalid = PlayerZipBudget::summarizeSizes([1,-1]);
        $this->assertTrue($invalid['invalid_metadata']);
        $this->assertFalse($invalid['complete']);
    }

    public function test_preview_apply_and_repeat_preserve_archive_and_index_ids(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members(), 2, function (ZipArchive $zip) {
            $this->assertTrue($zip->addEmptyDir('Game/Empty'));
            $this->assertTrue($zip->setExternalAttributesName('Game/Empty/', ZipArchive::OPSYS_DOS, 0x10));
            $this->assertTrue($zip->setExternalAttributesName('Game/RPG_RT.ldb', ZipArchive::OPSYS_DOS, 0x20));
        });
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
            ['Game/BadDosDirectory'=>'fixture'],
            ['Game/BadDosVolume'=>'fixture'],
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
            if (isset($case['Game/BadDosDirectory'])) {
                $this->assertTrue($zip->setExternalAttributesName('Game/BadDosDirectory', ZipArchive::OPSYS_DOS, 0x10));
            }
            if (isset($case['Game/BadDosVolume'])) {
                $this->assertTrue($zip->setExternalAttributesName('Game/BadDosVolume', ZipArchive::OPSYS_DOS, 0x08));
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

    public function test_inconsistent_local_zip_filename_is_rejected_by_player(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture(['fixture.bin'=>'synthetic directory consistency']);
        $disk = Storage::disk('local');
        $index = DB::table('player_indexjson')->insertGetId(['gamefile_id'=>$game['file'],
            'key'=>'fixture','value'=>'fixture','filename'=>'fixture.bin']);
        $url = '/player/'.$game['file'].'/games/default/'.$index;
        $this->actingAs($user)->get($url)->assertOk()->assertContent('synthetic directory consistency');

        // Modify only the local header name; the central directory still names fixture.bin.
        $this->assertSame("PK\x03\x04", substr($bytes, 0, 4));
        $this->assertSame('fixture.bin', substr($bytes, 30, 11));
        $inconsistent = substr_replace($bytes, 'altered.bin', 30, 11);
        $this->assertTrue($disk->put($path, $inconsistent));
        $zip = new ZipArchive();
        $this->assertNotSame(true, @$zip->open($disk->path($path), ZipArchive::RDONLY | ZipArchive::CHECKCONS));
        $this->getJson($url)->assertNotFound();
        $this->assertSame($inconsistent, $disk->get($path));
        $this->assertDatabaseHas('player_indexjson', ['id'=>$index,'filename'=>'fixture.bin']);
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
        $budget = app(PlayerZipBudget::class)->inspect(Storage::disk('local')->path($path));
        $this->assertTrue($budget['index_entry_limit']);
        $this->assertFalse($budget['runtime_entry_limit']);
        $this->assertTrue($budget['complete']);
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
        $this->get('/player/'.$id.'/games/default/'.$ldb->id)->assertOk()->assertHeader('X-RM-Player-Path','rpg_rt.ldb')->assertContent('synthetic database');
        $this->get('/player/'.$id.'/games/default/'.$picture->id)->assertOk()->assertHeader('X-RM-Player-Path','picture%2Ffixture.png')->assertContent('synthetic picture bytes');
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

    public function test_confirmed_native_retention_preserves_exact_legacy_ids(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members()+['Game/Harmony.dll'=>'inert fixture']);
        $id = $game['file'];
        app(PlayerIndexBuilder::class)->build($id,true);
        $repair = app(PlayerIndexReconcile::class);
        $table = DB::table('player_indexjson')->where('gamefile_id',$id);
        $ldb = (clone $table)->where('filename','Game/RPG_RT.ldb')->first();
        (clone $table)->where('id',$ldb->id)->update(['value'=>'.\\/RPG_RT.LDB']);
        (clone $table)->where('filename','Game/Map4444.lmu')->delete();
        $native = DB::table('player_indexjson')->insertGetId([
            'gamefile_id'=>$id,'key'=>'.\\/rpg_rt.exe','value'=>'.\\/RPG_RT.exe','filename'=>'Game/RPG_RT.exe',
        ]);
        $dll = DB::table('player_indexjson')->insertGetId([
            'gamefile_id'=>$id,'key'=>'harmony.dll','value'=>'Harmony.dll','filename'=>'Game/Harmony.dll',
        ]);
        $old = (clone $table)->whereIn('id',[$native,$dll])->orderBy('id')->get();
        $save = ArchiveFixtures::savegame($user,$id);
        $saved = DB::table('games_savegames')->where('id',$save)->first();
        $this->assertSame('reconcile-blocked',$repair->reconcile($id)['state']);
        $preview = $repair->reconcile($id,null,true);
        $this->assertSame('reconcile-ready',$preview['state']);
        $this->assertSame(2,$preview['retained_native']);
        $this->assertSame(1,$preview['insert_missing']);
        $this->assertSame(1,$preview['update_values']);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--retain-native'=>true])->assertExitCode(1);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-native'=>true])
            ->expectsOutput(json_encode($preview,JSON_THROW_ON_ERROR))->assertExitCode(0);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-native'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(0);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-native'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
        $fresh = $repair->reconcile($id,null,true);
        $this->assertSame('unchanged',$repair->reconcile($id,$fresh['confirmation'],true)['state']);
        $this->assertEquals($old,(clone $table)->whereIn('id',[$native,$dll])->orderBy('id')->get());
        $this->assertEquals($saved,DB::table('games_savegames')->where('id',$save)->first());
        $this->actingAs($user)->get('/player/'.$id.'/games/default/'.$ldb->id)->assertOk()->assertContent('synthetic database');
        $this->assertDatabaseHas('player_indexjson',['id'=>$ldb->id,'value'=>'.\\/rpg_rt.ldb']);
        $this->assertSame($bytes,Storage::disk('local')->get($path));
    }

    public function test_native_retention_refuses_unrelated_or_ambiguous_rows(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members()+['Other/RPG_RT.exe'=>'inert fixture']);
        $id = $game['file'];
        app(PlayerIndexBuilder::class)->build($id,true);
        $repair = app(PlayerIndexReconcile::class);
        $native = DB::table('player_indexjson')->insertGetId([
            'gamefile_id'=>$id,'key'=>'.\\/rpg_rt.exe','value'=>'.\\/RPG_RT.exe','filename'=>'Game/RPG_RT.exe',
        ]);
        $token = $repair->reconcile($id,null,true)['confirmation'];
        foreach (['Other/RPG_RT.exe','Game/rpg_rt.exe','Game/Save01.lsd'] as $member) {
            DB::table('player_indexjson')->where('id',$native)->update(['filename'=>$member]);
            $before = DB::table('player_indexjson')->orderBy('id')->get();
            $this->assertSame('reconcile-blocked',$repair->reconcile($id,null,true)['state']);
            $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-native'=>true,
                '--confirm-reconcile'=>$token])->assertExitCode(1);
            $this->assertEquals($before,DB::table('player_indexjson')->orderBy('id')->get());
        }
        DB::table('player_indexjson')->where('id',$native)->update(['filename'=>'Game/RPG_RT.exe']);
        DB::table('player_indexjson')->insert([
            'gamefile_id'=>$id,'key'=>'./RPG_RT.EXE','value'=>'./RPG_RT.EXE','filename'=>'Game/RPG_RT.exe',
        ]);
        $this->assertSame('reconcile-blocked',$repair->reconcile($id,null,true)['state']);
        $this->assertSame($bytes,Storage::disk('local')->get($path));
    }

    public function test_extra_inventory_classifies_exact_excluded_members_without_changes(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members(),2,fn (ZipArchive $zip) => $zip->addEmptyDir('Other/Empty'));
        $id = $game['file'];
        $builder = app(PlayerIndexBuilder::class);
        $builder->build($id,true);
        $extras = ['Game/RPG_RT.exe','Game/Save01.lsd','Other/Picture/Outside.png',
            'Other/Empty/','Game/rpg_rt.exe',null,''];
        foreach ($extras as $i=>$member) {
            DB::table('player_indexjson')->insert([
                'gamefile_id'=>$id,'key'=>'extra-'.$i,'value'=>'legacy','filename'=>$member,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        $before = DB::table('player_indexjson')->orderBy('id')->get();
        $review = $builder->build($id,false,true);
        $this->assertSame(7,$review['review']['extra_rows']);
        $this->assertSame(1,$review['review']['other_detail']['outside_root']);
        $this->assertSame([
            'missing_reference'=>2,'missing_member'=>1,'directory'=>1,
            'native_binary'=>1,'savegame'=>1,'oversized'=>0,'other_excluded_member'=>1,
        ],$review['review']['extra_detail']);
        $this->assertSame('reconcile-blocked',app(PlayerIndexReconcile::class)->reconcile($id)['state']);
        $this->assertEquals($before,DB::table('player_indexjson')->orderBy('id')->get());
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $this->assertStringNotContainsString('Game/',json_encode($review,JSON_THROW_ON_ERROR));
    }

    public function test_bounded_sample_selects_only_eligible_existing_indexes_and_advances_cursor(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members());
        $builder = app(PlayerIndexBuilder::class);
        $builder->build($game['file'],true);
        $second = ArchiveFixtures::game($user);
        DB::table('games')->where('id',$second['game'])->update(['maker_id'=>2]);
        DB::table('games_files')->where('id',$second['file'])->update(['filename'=>$path,'filesize'=>strlen($bytes)]);
        $builder->build($second['file'],true);
        DB::table('player_indexjson')->insert([
            'gamefile_id'=>$second['file'],'key'=>'legacy-executable','value'=>'legacy','filename'=>'Game/RPG_RT.exe',
        ]);
        $restricted = ArchiveFixtures::game($user,true);
        DB::table('games')->where('id',$restricted['game'])->update(['maker_id'=>2]);
        DB::table('games_files')->where('id',$restricted['file'])->update(['filename'=>$path,'filesize'=>strlen($bytes)]);
        $builder->build($restricted['file'],true);
        $noIndex = ArchiveFixtures::game($user);
        DB::table('games')->where('id',$noIndex['game'])->update(['maker_id'=>2]);

        $before = DB::table('player_indexjson')->orderBy('id')->get();
        $this->artisan('player:review-index-sample',['--limit'=>'6'])->assertExitCode(1);
        $this->artisan('player:review-index-sample',['--maker'=>'6'])->assertExitCode(1);
        $this->artisan('player:review-index-sample',['--after'=>'-1'])->assertExitCode(1);
        $result = $builder->build($game['file'],false,true);
        $this->artisan('player:review-index-sample',['--maker'=>'2','--limit'=>'1'])
            ->expectsOutput(json_encode([
                'maker'=>2,'requested'=>1,'selected'=>1,'reviewed'=>1,'unchanged'=>1,'different'=>0,
                'rejected'=>0,'unexpected_errors'=>0,'expected_rows'=>4,'existing_rows'=>4,
                'review'=>$result['review'],'rejection_reasons'=>[],'next_after'=>$game['file'],'complete_sample'=>true,
            ],JSON_THROW_ON_ERROR))->assertExitCode(0);
        $result = $builder->build($second['file'],false,true);
        $this->artisan('player:review-index-sample',['--maker'=>'2','--limit'=>'5','--after'=>(string)$game['file']])
            ->expectsOutput(json_encode([
                'maker'=>2,'requested'=>5,'selected'=>1,'reviewed'=>1,'unchanged'=>0,'different'=>1,
                'rejected'=>0,'unexpected_errors'=>0,'expected_rows'=>4,'existing_rows'=>5,
                'review'=>$result['review'],'rejection_reasons'=>[],'next_after'=>$second['file'],'complete_sample'=>true,
            ],JSON_THROW_ON_ERROR))->assertExitCode(1);
        $this->assertEquals($before,DB::table('player_indexjson')->orderBy('id')->get());
        $this->assertSame($bytes,Storage::disk('local')->get($path));

        // A selected but unreadable original is reported, not silently
        // skipped or repaired. The operator may resume after its ID.
        DB::table('games_files')->where('id',$second['file'])->update(['filename'=>'games/missing.zip']);
        $this->artisan('player:review-index-sample',['--maker'=>'2','--limit'=>'5','--after'=>(string)$game['file']])
            ->expectsOutput(json_encode([
                'maker'=>2,'requested'=>5,'selected'=>1,'reviewed'=>0,'unchanged'=>0,'different'=>0,
                'rejected'=>1,'unexpected_errors'=>0,'expected_rows'=>0,'existing_rows'=>0,
                'review'=>[],'rejection_reasons'=>['path_or_access'=>1],'next_after'=>$second['file'],'complete_sample'=>true,
            ],JSON_THROW_ON_ERROR))->assertExitCode(1);
        $this->assertEquals($before,DB::table('player_indexjson')->orderBy('id')->get());
    }

    public function test_confirmed_collision_retention_never_switches_existing_member(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members()+['Game/Picture/Fixture.bmp'=>'alternate inert fixture']);
        $id = $game['file'];
        $this->artisan('player:createinfo',['file'=>(string)$id,'--apply'=>true])->assertExitCode(1);
        $this->assertDatabaseCount('player_indexjson',0);
        $rowId = DB::table('player_indexjson')->insertGetId([
            'gamefile_id'=>$id,'key'=>'picture\\/fixture','value'=>'Picture\\/Fixture.bmp',
            'filename'=>'Game/Picture/Fixture.bmp',
        ]);
        $repair = app(PlayerIndexReconcile::class);
        $preview = $repair->reconcile($id,null,false,true);
        $this->assertSame('reconcile-ready',$preview['state']);
        $this->assertSame(1,$preview['collision_keys']);
        $this->assertSame(3,$preview['insert_missing']);
        $this->assertSame(1,$preview['update_values']);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--retain-collision-choice'=>true])->assertExitCode(1);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-collision-choice'=>true])
            ->expectsOutput(json_encode($preview,JSON_THROW_ON_ERROR))->assertExitCode(0);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-collision-choice'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(0);
        $this->assertDatabaseCount('player_indexjson',4);
        $this->assertDatabaseHas('player_indexjson',['id'=>$rowId,'filename'=>'Game/Picture/Fixture.bmp']);
        $this->assertDatabaseMissing('player_indexjson',['filename'=>'Game/Picture/Fixture.png']);
        $this->actingAs($user)->get('/player/'.$id.'/games/default/'.$rowId)->assertOk()->assertContent('alternate inert fixture');
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $fresh = $repair->reconcile($id,null,false,true);
        $this->assertSame('unchanged',$repair->reconcile($id,$fresh['confirmation'],false,true)['state']);
    }

    public function test_collision_retention_refuses_missing_or_ambiguous_historical_choice(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members()+['Game/Picture/Fixture.bmp'=>'alternate inert fixture']);
        $id = $game['file'];
        $repair = app(PlayerIndexReconcile::class);
        $table = DB::table('player_indexjson');
        $row = ['gamefile_id'=>$id,'key'=>'picture\\/fixture','value'=>'picture\\/fixture.png','filename'=>'Game/Picture/Fixture.png'];
        $other = $table->insertGetId(['gamefile_id'=>$id,'key'=>'.\\/rpg_rt.ldb','value'=>'.\\/rpg_rt.ldb','filename'=>'Game/RPG_RT.ldb']);
        $blocked = $repair->reconcile($id,null,false,true);
        $this->assertSame(1,$blocked['unresolved_collisions']);
        $this->assertArrayNotHasKey('confirmation',$blocked);
        $rowId = $table->insertGetId($row);
        $preview = $repair->reconcile($id,null,false,true);
        foreach ([
            ['filename'=>'Game/Picture/fixture.png'],
            ['value'=>'picture\\/fixture.bmp'],
            ['key'=>'Picture/Fixture'],
        ] as $change) {
            DB::table('player_indexjson')->where('id',$rowId)->update($change);
            $before = DB::table('player_indexjson')->orderBy('id')->get();
            $blocked = $repair->reconcile($id,null,false,true);
            $this->assertSame('reconcile-blocked',$blocked['state']);
            $this->assertSame(1,$blocked['unresolved_collisions']);
            $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-collision-choice'=>true,
                '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
            $this->assertEquals($before,DB::table('player_indexjson')->orderBy('id')->get());
            DB::table('player_indexjson')->where('id',$rowId)->update($row);
        }
        $table->insert(array_replace($row,['key'=>'picture/fixture','value'=>'picture/fixture.bmp','filename'=>'Game/Picture/Fixture.bmp']));
        $this->assertSame(1,$repair->reconcile($id,null,false,true)['unresolved_collisions']);
        $this->assertSame($bytes,Storage::disk('local')->get($path));
    }

    public function test_complete_collision_set_retains_all_ids_and_effective_json_mapping(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members()+['Game/Picture/Fixture.bmp'=>'alternate inert fixture']);
        $id = $game['file'];
        $table = DB::table('player_indexjson');
        $first = $table->insertGetId([
            'gamefile_id'=>$id,'key'=>'picture\\/fixture','value'=>'Picture\\/Fixture.png','filename'=>'Game/Picture/Fixture.png',
        ]);
        $last = $table->insertGetId([
            'gamefile_id'=>$id,'key'=>'picture\\/fixture','value'=>'Picture\\/Fixture.bmp','filename'=>'Game/Picture/Fixture.bmp',
        ]);
        $before = $table->orderBy('id')->get();
        $save = ArchiveFixtures::savegame($user,$id);
        $saved = DB::table('games_savegames')->where('id',$save)->first();
        $this->actingAs($user);
        $base = '/player/'.$id.'/games/default/';
        $this->assertSame($last,$this->get($base.'index.json')->assertOk()->json()['picture/fixture']);
        $repair = app(PlayerIndexReconcile::class);
        $this->assertSame('reconcile-blocked',$repair->reconcile($id,null,false,true)['state']);
        $preview = $repair->reconcile($id,null,false,false,true);
        $this->assertSame('reconcile-ready',$preview['state']);
        $this->assertSame(1,$preview['collision_keys']);
        $this->assertSame(2,$preview['retained_collision_rows']);
        $this->assertSame(3,$preview['insert_missing']);
        $this->assertSame(0,$preview['update_values']);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--retain-collision-set'=>true])->assertExitCode(1);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,
            '--retain-collision-choice'=>true,'--retain-collision-set'=>true])->assertExitCode(1);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-collision-set'=>true])
            ->expectsOutput(json_encode($preview,JSON_THROW_ON_ERROR))->assertExitCode(0);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-collision-set'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(0);
        $this->assertDatabaseCount('player_indexjson',5);
        $this->assertEquals($before,$table->whereIn('id',[$first,$last])->orderBy('id')->get());
        $this->assertEquals($saved,DB::table('games_savegames')->where('id',$save)->first());
        $this->assertSame($last,$this->get($base.'index.json')->assertOk()->json()['picture/fixture']);
        $this->get($base.$first)->assertOk()->assertContent('synthetic picture bytes');
        $this->get($base.$last)->assertOk()->assertContent('alternate inert fixture');
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-collision-set'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
        $fresh = $repair->reconcile($id,null,false,false,true);
        $this->assertSame('unchanged',$repair->reconcile($id,$fresh['confirmation'],false,false,true)['state']);
    }

    public function test_collision_set_refuses_incomplete_duplicate_and_mismatched_members(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members()+['Game/Picture/Fixture.bmp'=>'alternate inert fixture']);
        $id = $game['file'];
        $repair = app(PlayerIndexReconcile::class);
        $table = DB::table('player_indexjson');
        $png = ['gamefile_id'=>$id,'key'=>'picture\\/fixture','value'=>'picture\\/fixture.png','filename'=>'Game/Picture/Fixture.png'];
        $bmp = array_replace($png,['value'=>'picture\\/fixture.bmp','filename'=>'Game/Picture/Fixture.bmp']);
        $table->insert($png);
        $blocked = $repair->reconcile($id,null,false,false,true);
        $this->assertSame(1,$blocked['collision_reasons']['incomplete_set']);
        $this->assertArrayNotHasKey('confirmation',$blocked);
        $second = $table->insertGetId($bmp);
        $preview = $repair->reconcile($id,null,false,false,true);
        foreach ([
            ['duplicate_member',$png],
            ['key_variant',array_replace($bmp,['key'=>'Picture/Fixture'])],
            ['member_or_value_mismatch',array_replace($bmp,['value'=>'picture\\/fixture.png'])],
            ['member_or_value_mismatch',array_replace($bmp,['filename'=>'Game/Picture/fixture.bmp'])],
        ] as [$reason,$row]) {
            DB::table('player_indexjson')->where('id',$second)->update($row);
            $before = DB::table('player_indexjson')->orderBy('id')->get();
            $blocked = $repair->reconcile($id,null,false,false,true);
            $this->assertSame('reconcile-blocked',$blocked['state']);
            $this->assertSame(1,$blocked['collision_reasons'][$reason]);
            $this->assertArrayNotHasKey('confirmation',$blocked);
            $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-collision-set'=>true,
                '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
            $this->assertEquals($before,DB::table('player_indexjson')->orderBy('id')->get());
        }
        DB::table('player_indexjson')->where('id',$second)->update($bmp);
        $table->insert($bmp);
        $this->assertSame(1,$repair->reconcile($id,null,false,false,true)['collision_reasons']['incomplete_set']);
        $this->assertSame($bytes,Storage::disk('local')->get($path));
    }

    public function test_legacy_graphic_sources_remain_unchanged_in_explicit_reconciliation(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members()+['Game/Picture/Source.psd'=>'inert source fixture']);
        $id = $game['file'];
        app(PlayerIndexBuilder::class)->build($id,true);
        $table = DB::table('player_indexjson');
        $this->assertDatabaseMissing('player_indexjson',['filename'=>'Game/Picture/Source.psd']);
        $sourceId = $table->insertGetId([
            'gamefile_id'=>$id,'key'=>'picture\\/source','value'=>'Picture\\/Source.psd','filename'=>'Game/Picture/Source.psd',
        ]);
        $source = (clone $table)->where('id',$sourceId)->first();
        $save = ArchiveFixtures::savegame($user,$id);
        $saved = DB::table('games_savegames')->where('id',$save)->first();
        (clone $table)->where('filename','Game/Map4444.lmu')->delete();
        $repair = app(PlayerIndexReconcile::class);
        $this->assertSame('reconcile-blocked',$repair->reconcile($id)['state']);
        $preview = $repair->reconcile($id,null,false,false,false,true);
        $this->assertSame('reconcile-ready',$preview['state']);
        $this->assertSame(1,$preview['retained_graphic_sources']);
        $this->assertSame(1,$preview['insert_missing']);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--retain-graphic-sources'=>true])->assertExitCode(1);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-graphic-sources'=>true])
            ->expectsOutput(json_encode($preview,JSON_THROW_ON_ERROR))->assertExitCode(0);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
        $this->artisan('player:createinfo',['file'=>(string)$id,'--reconcile'=>true,'--retain-graphic-sources'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(0);
        $this->assertEquals($source,(clone $table)->where('id',$sourceId)->first());
        $this->assertEquals($saved,DB::table('games_savegames')->where('id',$save)->first());
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $this->actingAs($user)->get('/player/'.$id.'/games/default/index.json')->assertOk()->assertJsonPath('picture/source',$sourceId);
        $this->get('/player/'.$id.'/games/default/'.$sourceId)->assertOk()->assertContent('inert source fixture');
        $fresh = $repair->reconcile($id,null,false,false,false,true);
        $this->assertSame('unchanged',$repair->reconcile($id,$fresh['confirmation'],false,false,false,true)['state']);
    }

    public function test_graphic_source_retention_refuses_unrelated_or_colliding_rows(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members()+[
            'Game/Picture/Source.psd'=>'inert fixture','Game/Picture/Fixture.psd'=>'inert fixture',
            'Other/Picture/Source.psd'=>'inert fixture','Game/Picture/Nested/Source.psd'=>'inert fixture',
            'Game/Picture/Source.exe'=>'inert fixture',
        ]);
        $id = $game['file'];
        app(PlayerIndexBuilder::class)->build($id,true);
        $table = DB::table('player_indexjson');
        $row = ['gamefile_id'=>$id,'key'=>'picture\\/source','value'=>'Picture\\/Source.psd','filename'=>'Game/Picture/Source.psd'];
        $sourceId = $table->insertGetId($row);
        $repair = app(PlayerIndexReconcile::class);
        $preview = $repair->reconcile($id,null,false,false,false,true);
        $this->assertSame('reconcile-ready',$preview['state']);
        foreach ([
            ['filename'=>'Other/Picture/Source.psd'],
            ['filename'=>'Game/Picture/Nested/Source.psd'],
            ['filename'=>'Game/Picture/source.psd'],
            ['filename'=>'Game/Picture/Source.exe','value'=>'Picture\\/Source.exe'],
            ['key'=>'unrelated'],
            ['value'=>'Picture\\/Source.png'],
        ] as $change) {
            (clone $table)->where('id',$sourceId)->update(array_replace($row,$change));
            $before = (clone $table)->orderBy('id')->get();
            $blocked = $repair->reconcile($id,null,false,false,false,true);
            $this->assertSame('reconcile-blocked',$blocked['state']);
            $this->assertSame($blocked['blocked'],array_sum($blocked['blocked_reasons']));
            $this->assertArrayNotHasKey('confirmation',$blocked);
            $this->assertEquals($before,(clone $table)->orderBy('id')->get());
        }
        (clone $table)->where('id',$sourceId)->update($row);
        $duplicate = $table->insertGetId(array_replace($row,['key'=>'Picture/Source']));
        $this->assertSame('reconcile-blocked',$repair->reconcile($id,null,false,false,false,true)['state']);
        (clone $table)->where('id',$duplicate)->delete();
        (clone $table)->where('filename','Game/Picture/Fixture.png')->delete();
        (clone $table)->where('id',$sourceId)->update([
            'key'=>'picture\\/fixture','value'=>'Picture\\/Fixture.psd','filename'=>'Game/Picture/Fixture.psd',
        ]);
        $blocked = $repair->reconcile($id,null,false,false,false,true);
        $this->assertSame('reconcile-blocked',$blocked['state']);
        $this->assertSame(1,$blocked['blocked_reasons']['member_mismatch']);
        $this->assertSame($bytes,Storage::disk('local')->get($path));
    }

    public function test_sample_reports_key_collision_without_exposing_member_names(): void
    {
        [$user,$game,$path,$bytes] = $this->fixture($this->members()+['Game/Picture/Fixture.bmp'=>'inert fixture']);
        $id = $game['file'];
        DB::table('player_indexjson')->insert([
            'gamefile_id'=>$id,'key'=>'legacy','value'=>'legacy','filename'=>'Game/Picture/Fixture.png',
        ]);
        $this->artisan('player:review-index-sample',['--maker'=>'2','--limit'=>'1'])
            ->expectsOutput(json_encode([
                'maker'=>2,'requested'=>1,'selected'=>1,'reviewed'=>0,'unchanged'=>0,'different'=>0,
                'rejected'=>1,'unexpected_errors'=>0,'expected_rows'=>0,'existing_rows'=>0,
                'review'=>[],'rejection_reasons'=>['player_key_collision'=>1],
                'next_after'=>$id,'complete_sample'=>true,
            ],JSON_THROW_ON_ERROR))->assertExitCode(1);
        $this->assertDatabaseCount('player_indexjson',1);
        $this->assertSame($bytes,Storage::disk('local')->get($path));
    }

    public function test_extra_inventory_classifies_oversized_excluded_metadata(): void
    {
        $result = app(\App\Services\PlayerIndexReview::class)->compare([],[
            ['key'=>'extra','value'=>'legacy','filename'=>'Game/unrelated.dat'],
        ],['Game/unrelated.dat'=>['directory'=>false,'size'=>67108865]]);
        $this->assertSame(1,$result['extra_rows']);
        $this->assertSame(1,$result['extra_detail']['oversized']);
        $this->assertSame(1,array_sum($result['extra_detail']));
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
            'extra_detail'=>['missing_reference'=>1,'missing_member'=>0,'directory'=>0,
                'native_binary'=>0,'savegame'=>0,'oversized'=>0,'other_excluded_member'=>0],
            'other_detail'=>['outside_root'=>0,'root_file'=>0,'one_directory'=>0,'nested'=>0,'unknown_root'=>0],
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
