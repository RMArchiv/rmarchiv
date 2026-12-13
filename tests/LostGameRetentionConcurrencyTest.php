<?php

declare(strict_types=1);

namespace Tests;

use App\Services\BackupRestoreEpoch;
use App\Services\DatabaseErasureJournal;
use App\Services\LostGameRetentionBatch;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\ArchiveFixtures;
use Tests\Support\LostRetentionJournalFixture;

final class LostGameRetentionConcurrencyTest extends TestCase
{
    /** No RefreshDatabase transaction: subprocesses must see committed fixtures. */
    public function test_batches_and_p04_erasure_serialize_on_the_authenticated_head(): void
    {
        $this->artisan('migrate:fresh')->assertExitCode(0);
        RefreshDatabaseState::$migrated=false;
        try {
            $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-13 12:00:00','Europe/Berlin'));
            $a=ArchiveFixtures::account('retention-concurrency-catalog');
            $b=ArchiveFixtures::account('retention-concurrency-preserved','admin');
            config(['preservation.lost_game_retention_enabled'=>true,'backup.profile_enabled'=>false,
                'backup.restore_epoch'=>hash('sha256','retention-concurrency-test')]);
            app(BackupRestoreEpoch::class)->acknowledge(DB::connection());
            $journal=app(DatabaseErasureJournal::class);
            $head=$journal->head($journal->snapshot());
            $ids=['catalog'=>(int)$a->id,'preserved'=>(int)$b->id];
            $f=LostRetentionJournalFixture::seed($ids);
            $terminal=fn($f)=>DB::table('lost_game_search_events')->insert([
                'game_id'=>$f['game'],'revision'=>3,'state'=>'withdrawn',
                'actor_id'=>$b->id,'created_at'=>'2024-01-02 12:00:00',
            ]);
            $terminal($f);
            $results=$this->overlap(['batch','batch'],'backup_restore_epoch','id',1,(int)$b->id,$head);
            $this->assertSame(['batch:1','stale'],$results);
            $chain=$journal->snapshot();
            $this->assertSame(['genesis','lost_hint'],array_column($chain,'scope'));
            $this->assertSame($f['hint'],$chain[1]['account_ref']);
            $this->assertDatabaseHas('lost_game_recovery_hints',['id'=>$f['hint'],'submitted_by'=>null,'hint'=>'']);
            $this->assertDatabaseHas('lost_game_search_events',['id'=>$f['pending'],'actor_id'=>$b->id]);

            // Another eligible hint owned by the account concurrently erasing
            // P04 data. Both operations wait at the held genesis before release.
            $second=LostRetentionJournalFixture::seed($ids);
            $terminal($second);
            $head=$journal->head($chain);
            $results=$this->overlap(['batch','p04'],DatabaseErasureJournal::TABLE,'sequence',0,(int)$b->id,$head);
            $this->assertContains($results,[['batch:1','p04:1'],['p04:1','stale']]);
            $chain=$journal->snapshot();
            $scopes=array_column($chain,'scope');
            $this->assertSame($results[0]==='batch:1'
                ?['genesis','lost_hint','lost_hint','p04']
                :['genesis','lost_hint','p04'],$scopes);
            $this->assertDatabaseHas('lost_game_recovery_hints',['id'=>$second['hint'],'submitted_by'=>null,'hint'=>'']);
            $this->assertDatabaseHas('playtime_generations',['user_id'=>$b->id,'generation'=>1]);
            $this->assertDatabaseCount('lost_game_recovery_hints',2);
            $this->assertDatabaseCount('lost_game_search_events',6);
            $this->assertDatabaseCount('archive_sources',2);
            $this->assertDatabaseCount('lost_game_recovery_reviews',2);
            $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$second['review'],'proposed_by'=>$b->id,'reviewed_by'=>$a->id]);
            // A fresh pin resumes against the remaining actor candidates.
            $head=$journal->head($chain);
            $receipt=app(LostGameRetentionBatch::class)->run('2026-12-13',1,$head['sequence'],$head['digest']);
            $this->assertSame(1,$receipt['scopes']['lost_action']);
            $this->assertSame($head['sequence']+1,$receipt['head']['sequence']);
        } finally {
            $this->artisan('migrate:fresh')->assertExitCode(0);
            RefreshDatabaseState::$migrated=false;
        }
    }

    private function overlap(array $operations,string $table,string $column,int $value,int $actor,array $head): array
    {
        $workers=[];
        DB::beginTransaction();
        try {
            DB::table($table)->where($column,$value)->lockForUpdate()->first();
            foreach ($operations as $operation) {
                $worker=new Process([PHP_BINARY,__DIR__.'/Support/lost-retention-concurrency-worker.php',
                    $operation,(string)$actor,(string)$head['sequence'],$head['digest']],dirname(__DIR__));
                $worker->setTimeout(35);
                $workers[]=$worker;
                $worker->start();
            }
            $deadline=microtime(true)+10;
            $waiting=0;
            do {
                $ids=[];
                foreach ($workers as $worker) {
                    if (preg_match('/connection:(\d+)/',$worker->getOutput(),$m)) $ids[]=(int)$m[1];
                }
                if (count(array_unique($ids))===2) {
                    $waiting=DB::table('information_schema.PROCESSLIST')->whereIn('ID',$ids)
                        ->whereRaw('LOWER(INFO) LIKE ?', ['%'.$table.'%for update%'])->count();
                }
                if ($waiting===2) break;
                usleep(20000);
            } while (microtime(true)<$deadline);
            $this->assertSame(2,$waiting,'Both independent sessions must reach the held lock.');
            DB::commit();
            $results=[];
            foreach ($workers as $worker) {
                $this->assertSame(0,$worker->wait(),$worker->getErrorOutput());
                $this->assertSame(1,preg_match('/result:(batch:1|p04:1|stale)/',$worker->getOutput(),$m));
                $results[]=$m[1];
            }
            sort($results);
            return $results;
        } finally {
            if (DB::transactionLevel()) DB::rollBack();
            foreach ($workers as $worker) if ($worker->isRunning()) $worker->stop(1);
        }
    }
}
