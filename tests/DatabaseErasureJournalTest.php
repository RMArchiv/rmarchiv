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
