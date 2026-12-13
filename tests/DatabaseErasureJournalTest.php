<?php

declare(strict_types=1);

namespace Tests;

use App\Services\DatabaseErasureJournal;
use App\Services\ManualPlaytime;
use App\Services\PlaytimePrivacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\ArchiveFixtures;

final class DatabaseErasureJournalTest extends TestCase
{
    use RefreshDatabase;

    private function refused(callable $fn): void
    {
        try {$fn();} catch (RuntimeException $error) {
            $this->assertNotEmpty($error->getMessage());
            return;
        }
        $this->fail('Invalid journal evidence accepted.');
    }

    public function test_erasure_and_tombstone_commit_together_without_payload(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $actor=ArchiveFixtures::account('db-journal-atomic');
        $game=ArchiveFixtures::game($actor);
        app(ManualPlaytime::class)->replace($actor,$game['game'],['seconds'=>987,'revision'=>0],0);
        $journal=app(DatabaseErasureJournal::class);
        $before=$journal->snapshot();
        $this->assertSame(0,$journal->head($before)['sequence']);
        $this->assertSame(1,app(PlaytimePrivacy::class)->erase($actor,0));
        $after=$journal->snapshot();
        $event=$after[1];
        $this->assertSame('playtime',$event['scope']);
        $this->assertSame(1,$event['generation']);
        $this->assertSame((int)$actor->id,$event['account_ref']);
        $this->assertSame($before[0]['digest'],$event['previous_digest']);
        $this->assertStringNotContainsString($actor->email,json_encode($event,JSON_THROW_ON_ERROR));
        $this->assertArrayNotHasKey('seconds',$event);
        $this->assertDatabaseMissing('user_manual_playtimes',['user_id'=>$actor->id]);
        $head=$journal->head($after);
        $this->assertSame([$event],$journal->plan($before,$after,$head['sequence'],$head['digest']));
        $this->refused(fn()=>$journal->plan([$journal->newGenesis()],$after,$head['sequence'],$head['digest']));
        $this->refused(fn()=>$journal->plan($after,$after,$head['sequence'],$head['digest']));
        $this->refused(fn()=>$journal->plan($before,$after,1,str_repeat('f',64)));
    }

    public function test_account_erasure_at_journal_capacity_rolls_back(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $actor=ArchiveFixtures::account('db-journal-capacity');
        $game=ArchiveFixtures::game($actor);
        $journal=app(DatabaseErasureJournal::class);
        $genesis=$journal->snapshot()[0];
        $identity=$journal->identity(DB::table('users')->find($actor->id));
        $key=hash_hmac('sha256','rmarchiv-db-erasure-journal-v1',
            base64_decode(substr(config('app.key'),7),true),true);
        // Build a contiguous authenticated synthetic history in bounded chunks.
        // Leave exactly one slot for an actual application erasure.
        $previous=$genesis['digest'];
        $batch=[];
        for ($sequence=1;$sequence<DatabaseErasureJournal::MAX_ROWS-1;$sequence++) {
            $row=['sequence'=>$sequence,'account_ref'=>(int)$actor->id,'identity'=>$identity,
                'scope'=>'playtime','generation'=>$sequence,'recorded_epoch'=>1,
                'previous_digest'=>$previous];
            $row['digest']=hash_hmac('sha256',json_encode($row,JSON_THROW_ON_ERROR),$key);
            $previous=$row['digest'];
            $batch[]=$row;
            if (count($batch)===500) {
                DB::table(DatabaseErasureJournal::TABLE)->insert($batch);
                $batch=[];
            }
        }
        if ($batch!==[]) DB::table(DatabaseErasureJournal::TABLE)->insert($batch);
        unset($batch);
        $this->assertDatabaseCount(DatabaseErasureJournal::TABLE,DatabaseErasureJournal::MAX_ROWS-1);
        $generation=DatabaseErasureJournal::MAX_ROWS-2;
        DB::table('playtime_generations')->insert(['user_id'=>$actor->id,'generation'=>$generation]);
        app(ManualPlaytime::class)->replace($actor,$game['game'],['seconds'=>987,'revision'=>0],$generation);
        $this->assertSame($generation+1,app(PlaytimePrivacy::class)->erase($actor,$generation));
        $last=(array)DB::table(DatabaseErasureJournal::TABLE)->orderByDesc('sequence')->first();
        $this->assertSame(DatabaseErasureJournal::MAX_ROWS-1,(int)$last['sequence']);
        $this->assertSame($previous,$last['previous_digest']);
        $this->assertDatabaseCount(DatabaseErasureJournal::TABLE,DatabaseErasureJournal::MAX_ROWS);
        app(ManualPlaytime::class)->replace($actor,$game['game'],['seconds'=>654,'revision'=>0],$generation+1);
        $before=(array)DB::table('user_manual_playtimes')->where('user_id',$actor->id)->first();
        try {
            app(PlaytimePrivacy::class)->erase($actor,$generation+1);
            $this->fail('Erasure exceeded journal capacity.');
        } catch (RuntimeException $error) {
            $this->assertSame('Journal capacity exceeded.',$error->getMessage());
        }
        $this->assertSame($before,(array)DB::table('user_manual_playtimes')->where('user_id',$actor->id)->first());
        $this->assertDatabaseHas('playtime_generations',['user_id'=>$actor->id,'generation'=>$generation+1]);
        $this->assertSame($last,(array)DB::table(DatabaseErasureJournal::TABLE)->orderByDesc('sequence')->first());
        $this->assertDatabaseCount(DatabaseErasureJournal::TABLE,DatabaseErasureJournal::MAX_ROWS);
    }

    public function test_lost_register_fixture_exact_erasure_and_orphan_actor_boundary(): void
    {
        $catalog=ArchiveFixtures::account('register-journal-catalog');
        $erased=ArchiveFixtures::account('register-journal-erased');
        $deleted=ArchiveFixtures::account('register-journal-deleted');
        $preserved=ArchiveFixtures::account('register-journal-preserved','admin');
        $ids=['catalog'=>(int)$catalog->id,'erased'=>(int)$erased->id,
            'deleted'=>(int)$deleted->id,'preserved'=>(int)$preserved->id];
        $game=ArchiveFixtures::game($catalog);
        $fixture=\Tests\Support\LostRegisterJournalFixture::class;
        $expected=$fixture::seed($ids,(int)$game['game']);
        $this->assertNotEmpty($expected);
        $privacy=app(\App\Services\LostGamePrivacy::class);
        $this->refused(fn()=>$privacy->requireNoRawActor(DB::connection(),$ids['deleted']));
        $this->refused(fn()=>$privacy->detachModeration(DB::connection(),$ids['deleted']));
        $this->refused(fn()=>$fixture::verify($expected,$ids));
        $journal=app(DatabaseErasureJournal::class);
        $genesis=$journal->snapshot()[0];
        DB::table(DatabaseErasureJournal::TABLE)->where('sequence',0)->update(['digest'=>str_repeat('f',64)]);
        $this->refused(fn()=>app(\App\Services\P04Privacy::class)->erase($erased,0));
        $this->assertDatabaseHas('lost_game_recovery_hints',['submitted_by'=>$erased->id,'hint'=>'Synthetic private hint erased']);
        DB::table(DatabaseErasureJournal::TABLE)->where('sequence',0)->update(['digest'=>$genesis['digest']]);
        $this->assertSame(1,app(\App\Services\P04Privacy::class)->erase($erased,0));
        $this->assertSame(1,app(\App\Services\P04Privacy::class)->erase($deleted,0));
        DB::transaction(fn()=>$privacy->detachModeration(DB::connection(),$ids['deleted']));
        $fixture::verify($expected,$ids);
        $this->assertSame(['p04','p04'],array_column(array_slice($journal->snapshot(),1),'scope'));
        $this->assertDatabaseHas('lost_game_recovery_hints',['submitted_by'=>$preserved->id,'hint'=>'Synthetic private hint preserved']);
        $this->assertDatabaseCount('lost_game_recovery_reviews',3);
        // Exact full-row digest catches unrelated data loss.
        DB::table('lost_game_recovery_hints')->where('submitted_by',$preserved->id)->update(['hint'=>'Unexpected mutation']);
        $this->refused(fn()=>$fixture::verify($expected,$ids));
    }

    public function test_preterminal_retention_fixture_and_exact_source_expectations(): void
    {
        $catalog=ArchiveFixtures::account('retention-restore-catalog');
        $preserved=ArchiveFixtures::account('retention-restore-preserved','admin');
        $ids=['catalog'=>(int)$catalog->id,'preserved'=>(int)$preserved->id];
        $fixture=\Tests\Support\LostRetentionJournalFixture::class;
        $f=$fixture::seed($ids);
        $journal=app(DatabaseErasureJournal::class);
        $this->assertFalse($journal->redactRetention('lost_hint',$f['hint'],now()->format('Y-m-d')));
        $this->assertDatabaseMissing('lost_game_search_events',['game_id'=>$f['game'],'revision'=>3]);
        $fixture::erase($f,$ids);
        $fixture::verify($f,true);
        $this->assertSame($fixture::SCOPES,array_column(array_slice($journal->snapshot(),1),'scope'));
        $this->assertDatabaseHas('lost_game_recovery_hints',['id'=>$f['hint'],'submitted_by'=>null,'hint'=>'']);
        $this->assertDatabaseHas('lost_game_search_events',['id'=>$f['search'],'actor_id'=>$preserved->id]);
        $this->refused(fn()=>$fixture::verify($f,false));
    }

    public function test_failed_journal_authentication_rolls_back_actual_erasure(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $actor=ArchiveFixtures::account('db-journal-rollback');
        $game=ArchiveFixtures::game($actor);
        app(ManualPlaytime::class)->replace($actor,$game['game'],['seconds'=>321,'revision'=>0],0);
        $journal=app(DatabaseErasureJournal::class);
        $genesis=$journal->snapshot()[0];
        DB::table(DatabaseErasureJournal::TABLE)->where('sequence',0)->update(['digest'=>str_repeat('f',64)]);
        $this->refused(fn()=>app(PlaytimePrivacy::class)->erase($actor,0));
        $this->assertDatabaseHas('user_manual_playtimes',['user_id'=>$actor->id,'seconds'=>321]);
        $this->assertDatabaseMissing('playtime_generations',['user_id'=>$actor->id,'generation'=>1]);
        DB::table(DatabaseErasureJournal::TABLE)->where('sequence',0)->update(['digest'=>$genesis['digest']]);
        $this->assertSame([$genesis],$journal->snapshot());
    }
}
