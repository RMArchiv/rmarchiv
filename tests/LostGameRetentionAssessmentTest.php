<?php

declare(strict_types=1);

namespace Tests;

use App\Services\LostGameRetentionAssessment;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class LostGameRetentionAssessmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_explicit_cutoff_counts_only_and_never_mutates_register(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-13 12:00:00','Europe/Berlin'));
        $a=ArchiveFixtures::account('retention-admin','admin');
        $b=ArchiveFixtures::account('retention-owner','owner');
        $c=ArchiveFixtures::account('retention-member');
        $game=ArchiveFixtures::game($a)['game'];
        $other=ArchiveFixtures::game($a)['game'];
        $old='2026-10-31 23:59:59';
        $boundary='2026-11-01 00:00:00';
        $search=DB::table('lost_game_search_events')->insertGetId([
            'game_id'=>$game,'revision'=>1,'state'=>'searching','actor_id'=>$a->id,'created_at'=>$old,
        ]);
        $second=DB::table('lost_game_search_events')->insertGetId([
            'game_id'=>$other,'revision'=>1,'state'=>'searching','actor_id'=>$a->id,'created_at'=>$old,
        ]);
        $recovered=DB::table('lost_game_search_events')->insertGetId([
            'game_id'=>$other,'revision'=>2,'state'=>'recovered','actor_id'=>$b->id,'created_at'=>$boundary,
        ]);
        $hint=DB::table('lost_game_recovery_hints')->insertGetId([
            'search_event_id'=>$second,'submitted_by'=>$c->id,'hint'=>'PRIVATE-RETENTION-RECOVERY','created_at'=>$old,
        ]);
        DB::table('lost_game_recovery_hints')->insert([
            ['search_event_id'=>$search,'submitted_by'=>$c->id,'hint'=>'PRIVATE-RETENTION-ACTIVE','created_at'=>$old],
            ['search_event_id'=>$search,'submitted_by'=>null,'hint'=>'','created_at'=>$old],
            ['search_event_id'=>$search,'submitted_by'=>null,'hint'=>'PRIVATE-RETENTION-INCONSISTENT','created_at'=>$old],
            ['search_event_id'=>$search,'submitted_by'=>$b->id,'hint'=>'PRIVATE-RETENTION-BOUNDARY','created_at'=>$boundary],
        ]);
        $source=DB::table('archive_sources')->insertGetId([
            'game_id'=>$other,'kind'=>'other','source_label'=>'PRIVATE-RETENTION-SOURCE','created_at'=>$old,'updated_at'=>$old,
        ]);
        DB::table('lost_game_recovery_reviews')->insert([
            'search_event_id'=>$second,'hint_id'=>$hint,'source_id'=>$source,'source_revision'=>1,
            'proposed_by'=>$a->id,'reviewed_by'=>$b->id,'state'=>'approved',
            'created_at'=>$old,'reviewed_at'=>$boundary,'recovered_event_id'=>$recovered,
        ]);
        $snapshot=fn()=>collect(['lost_game_search_events','lost_game_recovery_hints','lost_game_recovery_reviews',
            'lost_game_visibility_guards','lost_game_file_guards','archive_sources'])
            ->mapWithKeys(fn($table)=>[$table=>DB::table($table)->get()->toJson()])->all();
        $before=$snapshot();
        config(['preservation.lost_game_register_enabled'=>false]);
        $expected=['schema_installed'=>true,'cutoff_exclusive'=>'2026-11-01',
            'application_timezone'=>'Europe/Berlin','cleanup_authorized'=>false,
            'hints'=>['total'=>5,'older'=>4,'older_attributed'=>2,'older_redacted'=>1,
                'older_inconsistent'=>1,'older_linked_review'=>1,'older_current_search'=>3,'older_current_recovery'=>1],
            'older_actor_references'=>['search'=>2,'proposal'=>1,'review'=>0]];
        $this->assertSame($expected,app(LostGameRetentionAssessment::class)->assess(DB::connection(),'2026-11-01'));
        $this->artisan('privacy:lost-register-retention-assess',['--before'=>'2026-11-01'])
            ->expectsOutput(json_encode($expected,JSON_THROW_ON_ERROR))->assertSuccessful();
        foreach (['','2026-02-30','2026-11-01T00:00:00Z','2026-12-14','1999-01-01'] as $invalid) {
            $this->artisan('privacy:lost-register-retention-assess',['--before'=>$invalid])
                ->expectsOutput('Lost-register retention assessment refused or failed. No cleanup authorized.')->assertFailed();
        }
        $this->assertSame($before,$snapshot());
        $this->assertCount(0,array_filter(app(Schedule::class)->events(),
            fn($event)=>str_contains((string)$event->command,'lost-register-retention')));
        DB::table('migrations')->where('migration','2026_12_12_070000_create_lost_game_file_guards')->delete();
        $this->artisan('privacy:lost-register-retention-assess',['--before'=>'2026-11-01'])
            ->expectsOutput('Lost-register retention assessment refused or failed. No cleanup authorized.')->assertFailed();
        $this->assertSame($before,$snapshot());
    }
}
