<?php

declare(strict_types=1);

namespace Tests;

use App\Services\DatabaseErasureJournal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\ArchiveFixtures;

final class LostGameRetentionEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private function refused(callable $fn): void
    {
        try {$fn();} catch (RuntimeException $error) {
            $this->assertNotEmpty($error->getMessage());
            return;
        }
        $this->fail('Invalid retention operation accepted.');
    }

    public function test_narrow_authenticated_tombstones_are_atomic_and_incarnation_bound(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-13 12:00:00','Europe/Berlin'));
        $a=ArchiveFixtures::account('retention-evidence-admin','admin');
        $b=ArchiveFixtures::account('retention-evidence-owner','owner');
        $c=ArchiveFixtures::account('retention-evidence-member');
        $game=ArchiveFixtures::game($a)['game'];
        $stamp='2025-11-01 00:00:00';
        $event=fn($rev,$state,$actor)=>DB::table('lost_game_search_events')->insertGetId([
            'game_id'=>$game,'revision'=>$rev,'state'=>$state,'actor_id'=>$actor,'created_at'=>$stamp,
        ]);
        $pending=$event(1,'pending',$a->id);
        $search=$event(2,'searching',$b->id);
        $event(3,'withdrawn',$a->id);
        $event(4,'pending',$a->id);
        $active=$event(5,'searching',$b->id);
        $hint=DB::table('lost_game_recovery_hints')->insertGetId([
            'search_event_id'=>$search,'submitted_by'=>$c->id,'hint'=>'PRIVATE-RETENTION-BODY','created_at'=>$stamp,
        ]);
        $foreign=DB::table('lost_game_recovery_hints')->insertGetId([
            'search_event_id'=>$active,'submitted_by'=>$c->id,'hint'=>'PRIVATE-ACTIVE-BODY','created_at'=>$stamp,
        ]);
        $source=DB::table('archive_sources')->insertGetId([
            'game_id'=>$game,'kind'=>'other','source_label'=>'Private synthetic source','created_at'=>$stamp,'updated_at'=>$stamp,
        ]);
        $review=DB::table('lost_game_recovery_reviews')->insertGetId([
            'search_event_id'=>$search,'hint_id'=>$hint,'source_id'=>$source,'source_revision'=>1,
            'proposed_by'=>$a->id,'reviewed_by'=>$b->id,'state'=>'rejected','created_at'=>$stamp,'reviewed_at'=>$stamp,
        ]);
        $before=(array)DB::table('lost_game_recovery_hints')->find($hint);
        $foreignBefore=(array)DB::table('lost_game_recovery_hints')->find($foreign);
        $reviewBefore=(array)DB::table('lost_game_recovery_reviews')->find($review);
        $this->assertNotSame($before['retention_nonce'],$foreignBefore['retention_nonce']);
        $journal=app(DatabaseErasureJournal::class);
        $older=$journal->snapshot();
        $this->assertFalse($journal->redactRetention('lost_hint',$foreign,'2026-12-13'));
        $this->assertFalse($journal->redactRetention('lost_action',$active,'2026-12-13'));
        $this->refused(fn()=>$journal->redactRetention('p04',$hint,'2026-12-13'));
        $this->assertSame($older,$journal->snapshot());
        DB::table(DatabaseErasureJournal::TABLE)->where('sequence',0)->update(['digest'=>str_repeat('f',64)]);
        $this->refused(fn()=>$journal->redactRetention('lost_hint',$hint,'2026-12-13'));
        $this->assertSame($before,(array)DB::table('lost_game_recovery_hints')->find($hint));
        DB::table(DatabaseErasureJournal::TABLE)->where('sequence',0)->update(['digest'=>$older[0]['digest']]);
        DB::beginTransaction();
        try {
            $this->assertTrue($journal->redactRetention('lost_hint',$hint,'2026-12-13'));
            $this->assertDatabaseHas('lost_game_recovery_hints',['id'=>$hint,'submitted_by'=>null,'hint'=>'']);
            $this->assertCount(2,$journal->snapshot());
        } finally {DB::rollBack();}
        $this->assertSame($before,(array)DB::table('lost_game_recovery_hints')->find($hint));
        $this->assertSame($older,$journal->snapshot());
        foreach (['lost_hint'=>$hint,'lost_action'=>$pending,'lost_proposer'=>$review,'lost_reviewer'=>$review] as $scope=>$id) {
            $this->assertTrue($journal->redactRetention($scope,$id,'2026-12-13'));
            $this->assertFalse($journal->redactRetention($scope,$id,'2026-12-13'));
        }
        $latest=$journal->snapshot();
        // Corruption of an intermediate event must prevent another redaction.
        DB::table(DatabaseErasureJournal::TABLE)->where('sequence',1)->update(['digest'=>str_repeat('f',64)]);
        $this->refused(fn()=>$journal->redactRetention('lost_action',$search,'2026-12-13'));
        $this->assertDatabaseHas('lost_game_search_events',['id'=>$search,'actor_id'=>$b->id]);
        DB::table(DatabaseErasureJournal::TABLE)->where('sequence',1)->update(['digest'=>$latest[1]['digest']]);
        $this->assertSame($latest,$journal->snapshot());
        $head=$journal->head($latest);
        $suffix=$journal->plan($older,$latest,$head['sequence'],$head['digest']);
        $this->assertSame(['lost_hint','lost_action','lost_proposer','lost_reviewer'],array_column($suffix,'scope'));
        $this->assertStringNotContainsString('PRIVATE-RETENTION-BODY',json_encode($suffix,JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($before['retention_nonce'],json_encode($suffix,JSON_THROW_ON_ERROR));
        $this->assertSame(array_replace($before,['submitted_by'=>null,'hint'=>'']),(array)DB::table('lost_game_recovery_hints')->find($hint));
        $this->assertSame($foreignBefore,(array)DB::table('lost_game_recovery_hints')->find($foreign));
        $this->assertSame(array_replace($reviewBefore,['proposed_by'=>null,'reviewed_by'=>null]),(array)DB::table('lost_game_recovery_reviews')->find($review));
        $this->assertDatabaseHas('lost_game_search_events',['id'=>$pending,'actor_id'=>null]);
        $this->assertDatabaseHas('lost_game_search_events',['id'=>$active,'actor_id'=>$b->id]);
        $this->assertDatabaseHas('archive_sources',['id'=>$source,'source_label'=>'Private synthetic source']);
        $this->assertDatabaseHas('users',['id'=>$c->id]);
        $this->assertDatabaseMissing('playtime_generations',['user_id'=>$c->id]);
        $tampered=$latest;
        $tampered[1]['scope']='p04';
        $this->refused(fn()=>$journal->validate($tampered));
        // Exercise the same private exact-target check used by fenced replay,
        // without bypassing the actual JournalRestoreContext safety boundary.
        $target=new \ReflectionMethod($journal,'retentionTarget');
        $this->assertSame($before['retention_nonce'],$target->invoke($journal,DB::connection(),$suffix[0])->retention_nonce);
        DB::table('lost_game_recovery_hints')->where('id',$hint)->update(['retention_nonce'=>(string)\Illuminate\Support\Str::uuid()]);
        $this->refused(fn()=>$target->invoke($journal,DB::connection(),$suffix[0]));
        $this->assertSame($foreignBefore,(array)DB::table('lost_game_recovery_hints')->find($foreign));
    }
}
