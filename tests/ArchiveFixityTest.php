<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ArchiveFixity;
use App\Services\ArchiveStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ArchiveFixityTest extends TestCase
{
    use RefreshDatabase;

    private function key(int $i): string
    {
        return sprintf('00000000-0000-4000-8000-%012d',$i);
    }

    public function test_reference_recheck_and_mismatch_preserve_original_and_receipts(): void
    {
        $owner=ArchiveFixtures::account('fixity-owner','owner');
        $a=ArchiveFixtures::game($owner);
        $b=ArchiveFixtures::game($owner,false,true);
        $disk=Storage::disk('local');
        $bytes=ArchiveFixtures::zipBytes('identical synthetic archive');
        $first='games/fixity-first.zip';
        $second='games/fixity-second.zip';
        $disk->put($first,$bytes);
        $disk->put($second,$bytes);
        DB::table('games_files')->where('id',$a['file'])->update(['filename'=>$first]);
        DB::table('games_files')->where('id',$b['file'])->update(['filename'=>$second]);
        $service=app(ArchiveFixity::class);
        $status=app(ArchiveStatus::class);
        $metadata=DB::table('games_files')->whereIn('id',[$a['file'],$b['file']])->orderBy('id')->get()->toJson();
        $this->artisan('archive:check-fixity',['file'=>(string)$a['file'],'request-key'=>$this->key(1)])->assertFailed();
        $this->assertDatabaseCount('archive_file_checks',0);
        config(['preservation.fixity_enabled'=>true]);
        $ref=$service->check($a['file'],$this->key(1));
        $this->assertSame('reference',$ref['status']);
        $this->assertSame($ref,$service->check($a['file'],$this->key(1)));
        $this->assertDatabaseCount('archive_file_checks',1);
        $this->assertDatabaseHas('archive_file_checks',['id'=>$ref['id'],'sha256'=>hash('sha256',$bytes),'byte_size'=>strlen($bytes)]);
        $this->assertSame('unknown',$status->assess($owner,$a['game'])['criteria']['integrity']);
        $this->assertSame('matched',$service->check($a['file'],$this->key(2))['status']);
        $this->assertSame('fulfilled',$status->assess($owner,$a['game'])['criteria']['integrity']);
        $this->assertSame('reference',$service->check($b['file'],$this->key(3))['status']);
        $this->assertDatabaseHas('archive_file_checks',['gamefile_id'=>$b['file'],'sha256'=>hash('sha256',$bytes),'byte_size'=>strlen($bytes)]);
        $this->assertSame(0,$status->assess($owner,$b['game'])['available_files']);
        $this->assertSame($bytes,$disk->get($first));
        $this->assertSame($bytes,$disk->get($second));
        $this->actingAs($owner)->get('/preservation/games/'.$a['game'])->assertOk()
            ->assertSee('data-fixity-state="matched"',false)->assertDontSee(hash('sha256',$bytes));
        // Simulate corruption on the disposable fixture, not an actual archive.
        $disk->put($first,$bytes.'changed');
        $this->assertSame('stale',$status->assess($owner,$a['game'])['checks'][0]['state']);
        $this->assertSame('mismatch',$service->check($a['file'],$this->key(4))['status']);
        $this->assertSame('mismatch',$service->check($a['file'],$this->key(5))['status']);
        $this->assertSame($ref,$service->check($a['file'],$this->key(1)));
        $this->assertDatabaseHas('archive_file_checks',['id'=>$ref['id'],'status'=>'reference','sha256'=>hash('sha256',$bytes)]);
        $this->assertSame('unknown',$status->assess($owner,$a['game'])['criteria']['integrity']);
        $this->assertSame($bytes.'changed',$disk->get($first));
        $this->assertSame($metadata,DB::table('games_files')->whereIn('id',[$a['file'],$b['file']])->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('archive_file_checks',5);
    }

    public function test_single_check_and_backfill_share_global_fence(): void
    {
        config(['preservation.fixity_enabled'=>true]);
        $file=ArchiveFixtures::game(ArchiveFixtures::account('fixity-single-fence','owner'))['file'];
        Storage::disk('local')->put('games/single-fence.zip','synthetic fence');
        DB::table('games_files')->where('id',$file)->update(['filename'=>'games/single-fence.zip']);
        config(['database.connections.single_peer'=>config('database.connections.mysql')]);
        $peer=DB::connection('single_peer');
        $lock='rmarchiv.fixity.'.substr(hash('sha256',DB::connection()->getDatabaseName()),0,40);
        try {
            $this->assertSame(1,(int)$peer->selectOne('SELECT GET_LOCK(?,0) AS acquired',[$lock])->acquired);
            $args=['file'=>(string)$file,'request-key'=>$this->key(1)];
            $this->artisan('archive:check-fixity',$args)->expectsOutput('Another fixity sweep is active.')->assertFailed();
            $this->assertDatabaseCount('archive_file_checks',0);
            $peer->selectOne('SELECT RELEASE_LOCK(?) AS released',[$lock]);
            $this->artisan('archive:check-fixity',$args)->assertSuccessful();
            $this->artisan('archive:check-fixity',$args)->assertSuccessful();
            $this->assertDatabaseCount('archive_file_checks',1);
            $this->assertDatabaseHas('archive_file_checks',['gamefile_id'=>$file,'status'=>'reference','sha256'=>hash('sha256','synthetic fence')]);
            $this->assertSame('synthetic fence',Storage::disk('local')->get('games/single-fence.zip'));
            $this->assertSame(1,(int)$peer->selectOne('SELECT GET_LOCK(?,0) AS acquired',[$lock])->acquired);
        } finally {
            $peer->selectOne('SELECT RELEASE_LOCK(?) AS released',[$lock]);
            DB::purge('single_peer');
        }
    }

    public function test_missing_invalid_empty_and_oversize_never_create_reference(): void
    {
        config(['preservation.fixity_enabled'=>true]);
        $owner=ArchiveFixtures::account('fixity-failure','admin');
        $game=ArchiveFixtures::game($owner);
        $file=$game['file'];
        $disk=Storage::disk('local');
        $disk->makeDirectory('games');
        $service=app(ArchiveFixity::class);
        DB::table('games_files')->where('id',$file)->update(['filename'=>'games/missing-fixture.zip']);
        $this->assertSame('missing',$service->check($file,$this->key(1))['status']);
        $disk->put('outside-fixity-fixture.zip','outside');
        DB::table('games_files')->where('id',$file)->update(['filename'=>'games/../outside-fixity-fixture.zip']);
        $this->assertSame('missing',$service->check($file,$this->key(2))['status']);
        $disk->put('games/empty-fixity.zip','');
        DB::table('games_files')->where('id',$file)->update(['filename'=>'games/empty-fixity.zip']);
        $this->assertSame('unreadable',$service->check($file,$this->key(3))['status']);
        $path=$disk->path('games/large-fixity.zip');
        $handle=fopen($path,'wb');
        try {
            $this->assertTrue(ftruncate($handle,ArchiveFixity::MAX_BYTES+1));
        } finally {fclose($handle);}
        try {
            DB::table('games_files')->where('id',$file)->update(['filename'=>'games/large-fixity.zip']);
            $this->assertSame('limit',$service->check($file,$this->key(4))['status']);
            $this->assertSame(0,DB::table('archive_file_checks')->whereNotNull('sha256')->count());
        } finally {$disk->delete('games/large-fixity.zip');}
        $disk->put('games/recovered-fixity.zip','synthetic recovered bytes');
        DB::table('games_files')->where('id',$file)->update(['filename'=>'games/recovered-fixity.zip']);
        $this->artisan('archive:check-fixity',['file'=>(string)$file,'request-key'=>$this->key(5)])->assertSuccessful();
        $this->assertDatabaseHas('archive_file_checks',['gamefile_id'=>$file,'status'=>'reference','sha256'=>hash('sha256','synthetic recovered bytes')]);
        $this->assertDatabaseCount('archive_file_checks',5);
        $this->assertSame('outside',$disk->get('outside-fixity-fixture.zip'));
    }
}
