<?php

declare(strict_types=1);

namespace Tests;

use App\Console\Commands\BackfillArchiveFixity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ArchiveFixityBackfillTest extends TestCase
{
    use RefreshDatabase;

    private const RUN = '11111111-1111-4111-8111-111111111111';

    public function test_bounded_cursor_retry_and_new_sweep(): void
    {
        $owner = ArchiveFixtures::account('fixity-backfill-fixture','owner');
        $ids = [];
        for ($i=0;$i<3;$i++) {
            $id = ArchiveFixtures::game($owner)['file'];
            $name = 'games/backfill-fixture-'.$i.'.zip';
            Storage::disk('local')->put($name,'synthetic bytes '.$i);
            DB::table('games_files')->where('id',$id)->update(['filename'=>$name]);
            $ids[] = $id;
        }
        $this->artisan('archive:backfill-fixity',['run'=>self::RUN])->assertFailed();
        config(['preservation.fixity_enabled'=>true]);
        $this->artisan('archive:backfill-fixity',['run'=>self::RUN,'--limit'=>'21'])->assertExitCode(2);
        $args = ['run'=>self::RUN,'--limit'=>'2'];
        $this->artisan('archive:backfill-fixity',$args)->expectsOutput('{"next_after":'.$ids[1].',"more":true}')->assertSuccessful();
        $this->assertDatabaseCount('archive_file_checks',2);
        $this->artisan('archive:backfill-fixity',$args)->assertSuccessful();
        $this->assertDatabaseCount('archive_file_checks',2);
        $this->artisan('archive:backfill-fixity',['run'=>self::RUN,'--after'=>(string)$ids[1],'--limit'=>'1'])->expectsOutput('{"next_after":'.$ids[2].',"more":false}')->assertSuccessful();
        $this->assertDatabaseCount('archive_file_checks',3);
        $this->assertDatabaseHas('archive_file_checks',['gamefile_id'=>$ids[2],'request_key'=>BackfillArchiveFixity::requestKey(self::RUN,$ids[2]),'status'=>'reference']);
        $this->artisan('archive:backfill-fixity',['run'=>'22222222-2222-4222-8222-222222222222','--limit'=>'3'])->assertSuccessful();
        $this->assertDatabaseCount('archive_file_checks',6);
        $this->assertSame(3,DB::table('archive_file_checks')->where('status','matched')->count());
        for ($i=0;$i<3;$i++) $this->assertSame('synthetic bytes '.$i,Storage::disk('local')->get('games/backfill-fixture-'.$i.'.zip'));
    }

    public function test_independent_connection_excludes_second_sweep(): void
    {
        config(['preservation.fixity_enabled'=>true]);
        config(['database.connections.fixity_test_peer'=>config('database.connections.mysql')]);
        $peer = DB::connection('fixity_test_peer');
        $lock = 'rmarchiv.fixity.'.substr(hash('sha256',DB::connection()->getDatabaseName()),0,40);
        try {
            $this->assertNotSame(DB::selectOne('SELECT CONNECTION_ID() AS id')->id,$peer->selectOne('SELECT CONNECTION_ID() AS id')->id);
            $this->assertSame(1,(int)$peer->selectOne('SELECT GET_LOCK(?,0) AS acquired',[$lock])->acquired);
            $this->artisan('archive:backfill-fixity',['run'=>self::RUN])->expectsOutput('Another fixity sweep is active.')->assertFailed();
            $this->assertDatabaseCount('archive_file_checks',0);
            $peer->selectOne('SELECT RELEASE_LOCK(?) AS released',[$lock]);
            $this->artisan('archive:backfill-fixity',['run'=>self::RUN])->assertSuccessful();
            $this->assertSame(1,(int)$peer->selectOne('SELECT GET_LOCK(?,0) AS acquired',[$lock])->acquired);
        } finally {
            $peer->selectOne('SELECT RELEASE_LOCK(?) AS released',[$lock]);
            DB::purge('fixity_test_peer');
        }
    }
}
