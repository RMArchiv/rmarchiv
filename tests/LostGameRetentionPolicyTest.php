<?php

declare(strict_types=1);

namespace Tests;

use App\Services\LostGameRetentionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class LostGameRetentionPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_exact_closed_cycles_and_calendar_boundaries_without_mutation(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-13 12:00:00','Europe/Berlin'));
        $a=ArchiveFixtures::account('retention-policy-admin','admin');
        $b=ArchiveFixtures::account('retention-policy-owner','owner');
        $c=ArchiveFixtures::account('retention-policy-member');
        $game=ArchiveFixtures::game($a)['game'];
        $recent=ArchiveFixtures::game($a)['game'];
        $boundary=ArchiveFixtures::game($a)['game'];
        $gap=ArchiveFixtures::game($a)['game'];
        $rejected=ArchiveFixtures::game($a)['game'];
        $event=fn($id,$rev,$state,$stamp,$actor)=>DB::table('lost_game_search_events')->insertGetId([
            'game_id'=>$id,'revision'=>$rev,'state'=>$state,'created_at'=>$stamp,'actor_id'=>$actor,
        ]);
        $pending=$event($game,1,'pending','2025-12-10 00:00:00',$a->id);
        $search=$event($game,2,'searching','2025-12-11 00:00:00',$b->id);
        $terminal=$event($game,3,'recovered','2025-12-12 23:59:59',$a->id);
        $event($game,4,'pending','2025-12-13 00:00:00',$a->id);
        $active=$event($game,5,'searching','2025-12-14 00:00:00',$b->id);
        $event($recent,1,'pending','2026-06-01 00:00:00',$a->id);
        $searchRecent=$event($recent,2,'searching','2026-06-02 00:00:00',$b->id);
        $terminalRecent=$event($recent,3,'recovered','2026-06-03 00:00:00',$a->id);
        $event($boundary,1,'pending','2026-09-10 00:00:00',$a->id);
        $searchBoundary=$event($boundary,2,'searching','2026-09-11 00:00:00',$b->id);
        $event($boundary,3,'withdrawn','2026-09-14 00:00:00',$a->id);
        $searchGap=$event($gap,1,'searching','2025-01-01 00:00:00',$b->id);
        $event($gap,3,'withdrawn','2025-01-02 00:00:00',$a->id);
        $rejectedPending=$event($rejected,1,'pending','2025-12-01 00:00:00',$a->id);
        $rejectedTerminal=$event($rejected,2,'rejected','2025-12-02 00:00:00',$b->id);
        $hint=fn($id,$actor,$body,$stamp)=>DB::table('lost_game_recovery_hints')->insertGetId([
            'search_event_id'=>$id,'submitted_by'=>$actor,'hint'=>$body,'created_at'=>$stamp,
        ]);
        $oldHint=$hint($search,$c->id,'private old cycle','2025-12-11 12:00:00');
        $hint($search,null,'','2025-12-11 13:00:00');
        $hint($search,$a->id,'invalid timestamp','2025-12-13 00:00:00');
        $hint($active,$c->id,'old active cycle','2025-12-14 12:00:00');
        $recentHint=$hint($searchRecent,$c->id,'private current recovery','2026-06-02 12:00:00');
        $hint($searchBoundary,$c->id,'exact boundary','2026-09-11 12:00:00');
        $hint($searchGap,$c->id,'missing revision','2025-01-01 12:00:00');
        foreach ([[$game,$search,$oldHint,$terminal,'2025-12-12 12:00:00'],[$recent,$searchRecent,$recentHint,$terminalRecent,'2026-06-02 12:00:00']] as [$id,$se,$h,$t,$stamp]) {
            $source=DB::table('archive_sources')->insertGetId([
                'game_id'=>$id,'kind'=>'other','source_label'=>'Synthetic policy source','created_at'=>$stamp,'updated_at'=>$stamp,
            ]);
            DB::table('lost_game_recovery_reviews')->insert([
                'search_event_id'=>$se,'hint_id'=>$h,'source_id'=>$source,'source_revision'=>1,
                'proposed_by'=>$a->id,'reviewed_by'=>$b->id,'state'=>'approved',
                'created_at'=>$stamp,'reviewed_at'=>$stamp,'recovered_event_id'=>$t,
            ]);
        }
        $snapshot=fn()=>collect(['lost_game_search_events','lost_game_recovery_hints','lost_game_recovery_reviews','archive_sources'])
            ->mapWithKeys(fn($table)=>[$table=>DB::table($table)->orderBy('id')->get()->toJson()])->all();
        $before=$snapshot();
        $policy=app(LostGameRetentionPolicy::class);
        $result=$policy->assess(DB::connection(),'2026-12-13');
        $this->assertSame('2026-09-14 00:00:00',$result['hint_terminal_before']);
        $this->assertSame('2025-12-13 00:00:00',$result['moderation_terminal_before']);
        $this->assertSame(2,$result['hint_candidates']);
        $this->assertSame(5,$result['search_actor_candidates']); // no orphan terminal event
        $this->assertSame(1,$result['proposal_actor_candidates']);
        $this->assertSame(1,$result['review_actor_candidates']);
        $this->assertSame(1,$result['current_recovery_hint_candidates']);
        $this->assertFalse($result['cleanup_authorized']);
        $this->assertSame([$oldHint,$recentHint],$policy->hints(DB::connection(),$result['hint_terminal_before'])->orderBy('hint.id')->pluck('hint.id')->all());
        $this->artisan('privacy:lost-register-retention-assess',['--policy-as-of'=>'2026-12-13'])
            ->expectsOutput(json_encode($result,JSON_THROW_ON_ERROR))->assertSuccessful();
        $this->artisan('privacy:lost-register-retention-assess',['--before'=>'2026-11-01','--policy-as-of'=>'2026-12-13'])->assertFailed();
        $this->assertSame($before,$snapshot());
        $this->travelTo(\Illuminate\Support\Carbon::parse('2028-02-29 12:00:00','Europe/Berlin'));
        $this->assertSame('2027-02-28 00:00:00',$policy->assess(DB::connection(),'2028-02-29')['moderation_terminal_before']);
    }
}
