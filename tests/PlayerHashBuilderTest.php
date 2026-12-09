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

    public function test_conflicting_hash_rows_are_compared_to_real_bytes_without_selecting_or_mutating(): void
    {
        [$game,$path,$bytes] = $this->fixture('conflict-byte-review');
        $id = $game['file'];
        $builder = app(PlayerHashBuilder::class);
        $disk = Storage::disk('local');
        $builder->build($id,true);
        $relations = DB::table('player_file_gamefile_rel')->where('gamefile_id',$id);
        $key = 'picture\\/fixture';
        $valid = (clone $relations)->where('orig_filename',$key)->first();
        $wrong = DB::table('player_file_hashes')->insertGetId([
            'filehash'=>sha1('synthetic unrelated bytes'),'supported'=>0,'description'=>'Synthetic old hash',
        ]);
        DB::table('player_file_gamefile_rel')->where('id',$valid->id)->update(['file_hash_id'=>$wrong]);
        DB::table('player_file_gamefile_rel')->insert([
            'gamefile_id'=>$id,'orig_filename'=>$key,'file_hash_id'=>$valid->file_hash_id,
        ]);
        $before = (clone $relations)->orderBy('id')->get();
        $hashes = DB::table('player_file_hashes')->orderBy('id')->get();
        $preview = $builder->build($id,false,true);
        $this->assertSame('reconcile-blocked',$preview['state']);
        $this->assertArrayNotHasKey('confirmation',$preview);
        $c = $preview['conflict_review'];
        $this->assertSame(1,$c['duplicate_groups']);
        $this->assertSame(1,$c['conflicting_id_groups']);
        $this->assertSame(1,$c['conflicting_digest_groups']);
        $this->assertSame(1,$c['groups_one_matching_id']);
        $this->assertSame(1,$c['matching_rows']);
        $this->assertSame(1,$c['different_rows']);
        $this->assertSame(0,$c['different_rows_matching_other_member']);
        $this->assertSame(0,$c['first_relation_matches']);
        $this->assertSame(1,$c['last_relation_matches']);
        $this->assertSame(1,\Illuminate\Support\Facades\Artisan::call('player:review-hash-sample',['--limit'=>'1']));
        $output = \Illuminate\Support\Facades\Artisan::output();
        $report = json_decode($output,true,512,JSON_THROW_ON_ERROR);
        $this->assertSame($c,$report['conflict_review']);
        $this->assertStringNotContainsString($key,$output);
        $this->assertStringNotContainsString(sha1('synthetic unrelated bytes'),$output);
        $this->artisan('player:test',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>str_repeat('a',64)])
            ->expectsOutput('Historical hash relations are ambiguous; no reconciliation permitted.')->assertExitCode(1);
        $this->assertEquals($before,(clone $relations)->orderBy('id')->get());
        $this->assertEquals($hashes,DB::table('player_file_hashes')->orderBy('id')->get());
        $this->assertSame($bytes,$disk->get($path));
        $this->assertSame('same asset',$disk->get($this->blob('same asset')));
    }

    public function test_hash_sample_reports_only_aggregates_and_preserves_history(): void
    {
        [$first,$firstPath,$firstBytes] = $this->fixture('sample-complete');
        [$second,$secondPath,$secondBytes] = $this->fixture('sample-partial');
        [$third,$thirdPath,$thirdBytes] = $this->fixture('sample-blocked');
        [$excluded] = $this->fixture('sample-excluded', null, 3);
        $builder = app(PlayerHashBuilder::class);
        foreach ([$first,$second,$third,$excluded] as $game) {
            $builder->build($game['file'], true);
        }
        DB::table('player_file_gamefile_rel')->where('gamefile_id',$second['file'])
            ->where('orig_filename','picture\\/second')->delete();
        DB::table('player_file_gamefile_rel')->where('gamefile_id',$third['file'])
            ->where('orig_filename','picture\\/second')->update(['orig_filename'=>'historical-extra']);
        $before = DB::table('player_file_gamefile_rel')->orderBy('id')->get();
        $hashes = DB::table('player_file_hashes')->orderBy('id')->get();
        $status = \Illuminate\Support\Facades\Artisan::call('player:review-hash-sample',['--limit'=>'3']);
        $report = json_decode(\Illuminate\Support\Facades\Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(1,$status);
        $this->assertSame(3,$report['selected']);
        $this->assertSame(3,$report['reviewed']);
        $this->assertSame(1,$report['unchanged']);
        $this->assertSame(1,$report['ready']);
        $this->assertSame(1,$report['blocked']);
        $this->assertSame(12,$report['expected_rows']);
        $this->assertSame(11,$report['existing_rows']);
        $this->assertSame(2,$report['missing_relations']);
        $this->assertSame(1,$report['ready_missing_relations']);
        $this->assertSame(1,$report['blocked_missing_exact_keys']);
        $this->assertSame(1,$report['blocked_review']['extra_key']);
        $this->assertSame(0,$report['missing_blobs']);
        $this->assertSame($third['file'],$report['next_after']);
        $this->assertTrue($report['complete_sample']);
        $this->assertArrayNotHasKey('confirmation',$report);
        $this->assertStringNotContainsString('historical-extra',json_encode($report));
        $this->assertEquals($before,DB::table('player_file_gamefile_rel')->orderBy('id')->get());
        $this->assertEquals($hashes,DB::table('player_file_hashes')->orderBy('id')->get());
        $disk = Storage::disk('local');
        $this->assertSame($firstBytes,$disk->get($firstPath));
        $this->assertSame($secondBytes,$disk->get($secondPath));
        $this->assertSame($thirdBytes,$disk->get($thirdPath));

        $this->assertSame(0,\Illuminate\Support\Facades\Artisan::call('player:review-hash-sample'));
        $firstReport = json_decode(\Illuminate\Support\Facades\Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame($first['file'],$firstReport['next_after']);
        $this->assertSame(1,$firstReport['selected']);
        $this->assertSame(1,\Illuminate\Support\Facades\Artisan::call('player:review-hash-sample',['--after'=>(string)$third['file']]));
        $empty = json_decode(\Illuminate\Support\Facades\Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(0,$empty['selected']);
        $this->assertTrue($empty['complete_sample']);
    }

    public function test_hash_sample_excludes_ineligible_versions_and_rejects_bad_options(): void
    {
        $builder = app(PlayerHashBuilder::class);
        foreach (['forbidden','deleted','banned','nsfw','nonzip','missing','unindexed','qa'] as $state) {
            [$game,$path] = $this->fixture('sample-'.$state);
            if ($state !== 'unindexed') {
                $builder->build($game['file'],true);
            }
            match ($state) {
                'forbidden' => DB::table('games_files')->where('id',$game['file'])->update(['forbidden'=>1]),
                'deleted' => DB::table('games_files')->where('id',$game['file'])->update(['deleted_at'=>now()]),
                'banned' => DB::table('games')->where('id',$game['game'])->update(['is_banned'=>1]),
                'nsfw' => DB::table('games')->where('id',$game['game'])->update(['nsfw'=>1]),
                'nonzip' => DB::table('games_files')->where('id',$game['file'])->update(['extension'=>'rar']),
                'missing' => Storage::disk('local')->delete($path),
                'qa' => DB::table('games')->where('id',$game['game'])->update(['internal_qa'=>1]),
                default => null,
            };
        }
        foreach ([['--maker'=>'6'],['--limit'=>'4'],['--after'=>'-1'],['--after'=>'2147483648']] as $options) {
            $this->artisan('player:review-hash-sample',$options)->assertExitCode(1);
        }
        $this->assertSame(1,\Illuminate\Support\Facades\Artisan::call('player:review-hash-sample',['--limit'=>'3']));
        $report = json_decode(\Illuminate\Support\Facades\Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(1,$report['selected']);
        $this->assertSame(1,$report['rejected']);
        $this->assertSame(['path_or_member_access'=>1],$report['rejection_reasons']);
        $this->assertSame(0,$report['reviewed']);
        $this->assertSame(0,$report['unexpected_errors']);
        $this->assertTrue($report['complete_sample']);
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
        $this->getJson('/api/easyrpg',['If-None-Match'=>'*'])->assertOk()->assertJsonPath('count',1)
            ->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('ETag')
            ->assertJsonPath('data.0.filehash',$hash);
        $ownerId = DB::table('games')->where('id',$game['game'])->value('user_id');
        foreach (['Public hash developer'=>0,'Private hash developer'=>1] as $name=>$qa) {
            $developer = DB::table('developer')->insertGetId(['name'=>$name,'short'=>'','website_url'=>'','user_id'=>$ownerId,'internal_qa'=>$qa]);
            DB::table('games_developer')->insert(['game_id'=>$game['game'],'developer_id'=>$developer,'user_id'=>$ownerId]);
        }
        $this->getJson('/api/easyrpg/'.$hash,['If-None-Match'=>'*'])->assertOk()->assertJsonPath('data.identifier',$hash)
            ->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('ETag')
            ->assertJsonPath('data.developers',['Public hash developer'])
            ->assertJsonFragment(['picture\/fixture'=>sha1('same asset')]);
        // Revoke each visibility condition after a successful metadata request.
        foreach ([['games','id',$game['game'],'nsfw',1,0],
            ['games','id',$game['game'],'is_banned',1,0],
            ['games','id',$game['game'],'internal_qa',1,0],
            ['games','id',$game['game'],'deleted_at',now(),null],
            ['games_files','id',$id,'forbidden',1,0],
            ['games_files','id',$id,'deleted_at',now(),null]] as [$table,$key,$record,$column,$value,$restore]) {
            DB::table($table)->where($key,$record)->update([$column=>$value]);
            $this->getJson('/api/easyrpg',['If-None-Match'=>'*'])->assertOk()->assertJsonPath('count',0)
                ->assertHeader('Cache-Control','no-store, private');
            $this->getJson('/api/easyrpg/'.$hash,['If-None-Match'=>'*'])->assertNotFound()
                ->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('ETag');
            DB::table($table)->where($key,$record)->update([$column=>$restore]);
        }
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

    public function test_explicit_reconciliation_adds_only_missing_exact_relations_and_preserves_ids(): void
    {
        [$game,$path,$bytes] = $this->fixture();
        $id = $game['file'];
        $builder = app(PlayerHashBuilder::class);
        $disk = Storage::disk('local');
        $this->artisan('player:test',['file'=>(string)$id,'--reconcile'=>true])->assertExitCode(1);
        $builder->build($id,true);
        $relations = DB::table('player_file_gamefile_rel')->where('gamefile_id',$id);
        $removed = (clone $relations)->where('orig_filename','picture\\/second')->first();
        $this->assertNotNull($removed);
        (clone $relations)->where('id',$removed->id)->delete();
        $before = (clone $relations)->orderBy('id')->get();
        $hashes = DB::table('player_file_hashes')->orderBy('id')->get();
        $owner = \App\Models\User::findOrFail(DB::table('games')->where('id',$game['game'])->value('user_id'));
        $save = ArchiveFixtures::savegame($owner,$id);
        $saveBefore = DB::table('games_savegames')->where('id',$save)->first();

        $preview = $builder->build($id,false,true);
        $this->assertSame('reconcile-ready',$preview['state']);
        $this->assertSame(3,$preview['existing']);
        $this->assertSame(1,$preview['insert_missing']);
        $this->assertSame(0,$preview['missing']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/',$preview['confirmation']);
        $this->artisan('player:test',['file'=>(string)$id,'--reconcile'=>true])
            ->expectsOutput(json_encode($preview,JSON_THROW_ON_ERROR))->assertExitCode(0);
        $this->artisan('player:test',['file'=>(string)$id,'--apply'=>true])->assertExitCode(1);
        $this->artisan('player:test',['file'=>(string)$id,'--reconcile'=>true,'--apply'=>true])->assertExitCode(1);
        $this->artisan('player:test',['file'=>(string)$id,'--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
        $this->artisan('player:test',['file'=>(string)$id,'--reconcile'=>true,'--confirm-reconcile'=>str_repeat('0',64)])
            ->assertExitCode(1);
        $this->assertEquals($before,(clone $relations)->orderBy('id')->get());

        $this->artisan('player:test',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(0);
        $after = (clone $relations)->orderBy('id')->get();
        $this->assertCount(4,$after);
        foreach ($before as $row) {
            $this->assertEquals($row,$after->firstWhere('id',$row->id));
        }
        $new = $after->firstWhere('orig_filename',$removed->orig_filename);
        $this->assertNotSame($removed->id,$new->id);
        $this->assertSame($removed->file_hash_id,$new->file_hash_id);
        $this->assertEquals($hashes,DB::table('player_file_hashes')->orderBy('id')->get());
        $this->assertEquals($saveBefore,DB::table('games_savegames')->where('id',$save)->first());
        $this->assertSame($bytes,$disk->get($path));
        $this->getJson('/api/easyrpg/'.sha1('synthetic database'))->assertOk()
            ->assertJsonFragment(['picture\\/second'=>sha1('same asset')]);
        $download = $this->get('/easyrpg/download/'.sha1('same asset'))->assertOk();
        $this->assertSame('same asset',file_get_contents($download->baseResponse->getFile()->getPathname()));
        $this->artisan('player:test',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
        $fresh = $builder->build($id,false,true);
        $this->assertSame(0,$fresh['insert_missing']);
        $this->assertSame('unchanged',$builder->build($id,false,true,$fresh['confirmation'])['state']);
        $this->assertEquals($after,(clone $relations)->orderBy('id')->get());
    }

    public function test_reconciliation_blocks_ambiguous_rows_and_stale_original_or_blob_plan(): void
    {
        [$game,$path,$bytes] = $this->fixture();
        $id = $game['file'];
        $builder = app(PlayerHashBuilder::class);
        $disk = Storage::disk('local');
        $builder->build($id,true);
        $relations = DB::table('player_file_gamefile_rel')->where('gamefile_id',$id);
        $row = (clone $relations)->where('orig_filename','picture\\/fixture')->first();
        $other = (clone $relations)->where('orig_filename','picture\\/second')->first();
        $ldb = (clone $relations)->where('orig_filename','.\\/rpg_rt.ldb')->first();
        $this->assertNotNull($ldb);
        $preview = $builder->build($id,false,true);
        foreach ([
            ['orig_filename'=>'historical-extra'],
            ['orig_filename'=>$other->orig_filename],
            ['file_hash_id'=>$ldb->file_hash_id],
            ['file_hash_id'=>2147483647],
        ] as $change) {
            (clone $relations)->where('id',$row->id)->update($change);
            $before = (clone $relations)->orderBy('id')->get();
            $blocked = $builder->build($id,false,true);
            $this->assertSame('reconcile-blocked',$blocked['state']);
            $this->assertArrayNotHasKey('confirmation',$blocked);
            $this->artisan('player:test',['file'=>(string)$id,'--reconcile'=>true,
                '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
            $this->assertEquals($before,(clone $relations)->orderBy('id')->get());
            (clone $relations)->where('id',$row->id)->update([
                'orig_filename'=>$row->orig_filename,'file_hash_id'=>$row->file_hash_id,
            ]);
        }

        $before = (clone $relations)->orderBy('id')->get();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($disk->path($path)));
        $this->assertTrue($zip->addFromString('Game/RPG_RT.exe','changed inert fixture'));
        $this->assertTrue($zip->close());
        $this->artisan('player:test',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])
            ->expectsOutput('Hash reconciliation confirmation is stale; preview again.')->assertExitCode(1);
        $disk->put($path,$bytes);
        $preview = $builder->build($id,false,true);
        $disk->delete($this->blob('same asset'));
        $this->artisan('player:test',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])
            ->expectsOutput('Hash reconciliation confirmation is stale; preview again.')->assertExitCode(1);
        $this->assertEquals($before,(clone $relations)->orderBy('id')->get());
        $disk->assertMissing($this->blob('same asset'));
        $fresh = $builder->build($id,false,true);
        $this->assertSame(1,$fresh['missing']);
        $this->assertSame('repaired',$builder->build($id,false,true,$fresh['confirmation'])['state']);
        $this->assertSame('same asset',$disk->get($this->blob('same asset')));
        $this->assertEquals($before,(clone $relations)->orderBy('id')->get());
        $this->assertSame($bytes,$disk->get($path));
    }

    public function test_reconciliation_creates_new_verified_blobs_and_hash_ids_without_overwriting_old_metadata(): void
    {
        [$game,$path,$bytes] = $this->fixture();
        $id = $game['file'];
        $builder = app(PlayerHashBuilder::class);
        $disk = Storage::disk('local');
        $hashId = DB::table('player_file_hashes')->insertGetId([
            'filehash'=>sha1('synthetic database'),'supported'=>1,'description'=>'Historical fixture',
        ]);
        $relationId = DB::table('player_file_gamefile_rel')->insertGetId([
            'gamefile_id'=>$id,'file_hash_id'=>$hashId,'orig_filename'=>'.\\/rpg_rt.ldb',
        ]);
        $hashBefore = DB::table('player_file_hashes')->where('id',$hashId)->first();
        $relationBefore = DB::table('player_file_gamefile_rel')->where('id',$relationId)->first();
        $preview = $builder->build($id,false,true);
        $this->assertSame(3,$preview['insert_missing']);
        $this->assertSame(3,$preview['missing']);
        $this->assertFalse(is_dir($disk->path('games_hashed')));
        $this->assertDatabaseCount('player_file_hashes',1);
        $this->assertDatabaseCount('player_file_gamefile_rel',1);

        // A case-insensitive DB lookup may return an ambiguous legacy record.
        $duplicate = DB::table('player_file_hashes')->insertGetId([
            'filehash'=>sha1('synthetic database'),'supported'=>0,'description'=>'Duplicate fixture',
        ]);
        $this->artisan('player:test',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->expectsOutput('Ambiguous existing hash record.')->assertExitCode(1);
        DB::table('player_file_hashes')->where('id',$duplicate)->delete();
        $this->assertDatabaseCount('player_file_gamefile_rel',1);
        $disk->assertMissing($this->blob('synthetic database'));
        $this->assertSame('reconciled',$builder->build($id,false,true,$preview['confirmation'])['state']);
        $this->assertDatabaseCount('player_file_hashes',3);
        $this->assertDatabaseCount('player_file_gamefile_rel',4);
        $this->assertEquals($hashBefore,DB::table('player_file_hashes')->where('id',$hashId)->first());
        $this->assertEquals($relationBefore,DB::table('player_file_gamefile_rel')->where('id',$relationId)->first());
        $this->assertDatabaseHas('player_file_hashes',['filehash'=>sha1('same asset'),'supported'=>0]);
        $this->assertSame('synthetic database',$disk->get($this->blob('synthetic database')));
        $this->assertSame('synthetic tree',$disk->get($this->blob('synthetic tree')));
        $this->assertSame('same asset',$disk->get($this->blob('same asset')));
        $this->assertSame($bytes,$disk->get($path));
    }

    public function test_reconciliation_insert_failure_preserves_existing_relations_and_complete_blobs(): void
    {
        [$game,$path,$bytes] = $this->fixture();
        $id = $game['file'];
        $builder = app(PlayerHashBuilder::class);
        $disk = Storage::disk('local');
        $builder->build($id,true);
        $relations = DB::table('player_file_gamefile_rel')->where('gamefile_id',$id);
        (clone $relations)->where('orig_filename','picture\\/second')->delete();
        $before = (clone $relations)->orderBy('id')->get();
        $hashes = DB::table('player_file_hashes')->orderBy('id')->get();
        $disk->delete($this->blob('same asset'));
        $preview = $builder->build($id,false,true);
        $fail = true;
        DB::listen(function ($query) use (&$fail) {
            if ($fail && str_starts_with(strtolower(str_replace(chr(96),'',$query->sql)),'insert into player_file_gamefile_rel')) {
                throw new \RuntimeException('Synthetic persistence failure.');
            }
        });
        $this->artisan('player:test',['file'=>(string)$id,'--reconcile'=>true,
            '--confirm-reconcile'=>$preview['confirmation']])->assertExitCode(1);
        $this->assertEquals($before,(clone $relations)->orderBy('id')->get());
        $this->assertEquals($hashes,DB::table('player_file_hashes')->orderBy('id')->get());
        $this->assertSame($bytes,$disk->get($path));
        $this->assertSame('same asset',$disk->get($this->blob('same asset')));
        $fail = false;
        $fresh = $builder->build($id,false,true);
        $this->assertSame(1,$fresh['insert_missing']);
        $this->assertSame('reconciled',$builder->build($id,false,true,$fresh['confirmation'])['state']);
        $this->assertCount(4,(clone $relations)->get());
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
