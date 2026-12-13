<?php

declare(strict_types=1);

namespace Tests;

use App\Services\BackupRestoreEpoch;
use App\Services\DatabaseErasureJournal;
use App\Services\LostGameRetentionBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\ArchiveFixtures;
use Tests\Support\LostRetentionJournalFixture;

final class LostGameRetentionBatchTest extends TestCase
{
    use RefreshDatabase;

    private function refused(callable $fn): void
    {
        try {$fn();} catch (RuntimeException $error) {
            $this->assertNotEmpty($error->getMessage());
            return;
        }
        $this->fail('Invalid retention batch accepted.');
    }

    public function test_bounded_batch_requires_current_head_and_epoch_and_rolls_back(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-13 12:00:00','Europe/Berlin'));
        $a=ArchiveFixtures::account('retention-batch-catalog');
        $b=ArchiveFixtures::account('retention-batch-preserved','admin');
        $ids=['catalog'=>(int)$a->id,'preserved'=>(int)$b->id];
        $f=LostRetentionJournalFixture::seed($ids);
        $journal=app(DatabaseErasureJournal::class);
        $batch=app(LostGameRetentionBatch::class);
        $head=$journal->head($journal->snapshot());
        $run=fn($limit=10)=>$batch->run('2026-12-13',$limit,$head['sequence'],$head['digest']);
        $this->assertFalse(config('preservation.lost_game_retention_enabled'));
        $this->refused($run);
        config(['preservation.lost_game_retention_enabled'=>true,'backup.profile_enabled'=>false,
            'backup.restore_epoch'=>hash('sha256','retention-batch-test')]);
        $this->refused($run);
        app(BackupRestoreEpoch::class)->acknowledge(DB::connection());
        $this->refused(fn()=>$run(0));
        $this->refused(fn()=>$run(11));
        $this->assertSame(0,$run()['redacted']);
        DB::table('lost_game_search_events')->insert([
            'game_id'=>$f['game'],'revision'=>3,'state'=>'withdrawn',
            'actor_id'=>$b->id,'created_at'=>'2024-01-02 12:00:00',
        ]);
        $hint=(array)DB::table('lost_game_recovery_hints')->find($f['hint']);
        $pending=(array)DB::table('lost_game_search_events')->find($f['pending']);
        // Invalid second target identity forces the first redaction AND its
        // tombstone to roll back, rather than acknowledge partial progress.
        DB::table('lost_game_search_events')->where('id',$f['pending'])->update(['retention_nonce'=>'invalid']);
        $this->refused(fn()=>$run(2));
        $this->assertSame($hint,(array)DB::table('lost_game_recovery_hints')->find($f['hint']));
        $this->assertSame($head,$journal->head($journal->snapshot()));
        DB::table('lost_game_search_events')->where('id',$f['pending'])->update(['retention_nonce'=>$pending['retention_nonce']]);
        $first=$run(2);
        $this->assertSame(2,$first['redacted']);
        $this->assertSame(['lost_hint'=>1,'lost_action'=>1,'lost_proposer'=>0,'lost_reviewer'=>0],$first['scopes']);
        $this->assertSame(2,$first['head']['sequence']);
        $this->refused($run);
        $second=$batch->run('2026-12-13',10,$first['head']['sequence'],$first['head']['digest']);
        $this->assertSame(4,$second['redacted']);
        $this->assertSame(['lost_hint'=>0,'lost_action'=>2,'lost_proposer'=>1,'lost_reviewer'=>1],$second['scopes']);
        $this->assertSame(6,$second['head']['sequence']);
        $this->assertSame(0,$batch->run('2026-12-13',10,$second['head']['sequence'],$second['head']['digest'])['redacted']);
        $this->assertDatabaseHas('lost_game_recovery_hints',['id'=>$f['hint'],'submitted_by'=>null,'hint'=>'']);
        $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$f['review'],'proposed_by'=>null,'reviewed_by'=>null,'state'=>'rejected']);
        $this->assertDatabaseCount('lost_game_search_events',3);
        $this->assertDatabaseCount('archive_sources',1);
        $this->assertDatabaseHas('users',['id'=>$b->id]);
        app(BackupRestoreEpoch::class)->quarantine(DB::connection());
        $this->refused(fn()=>$batch->run('2026-12-13',10,$second['head']['sequence'],$second['head']['digest']));
    }
}
