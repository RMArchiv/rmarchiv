<?php

declare(strict_types=1);

namespace Tests;

use App\Services\LibraryYearReview;
use App\Services\PlaySessions;
use App\Services\PlaytimePrivacy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class PlaytimePeriodTest extends TestCase
{
    use RefreshDatabase;

    private function at(string $instant): void
    {
        $absolute=Carbon::parse($instant,'Europe/Berlin')->timestamp;
        $this->travelTo(Carbon::createFromTimestampUTC($absolute));
        $this->assertSame($absolute,now('UTC')->timestamp,'Server test clock must preserve the absolute instant: '.$instant);
    }

    private function key(int $i): string
    {
        return sprintf('00000000-0000-4000-8000-%012d',$i);
    }

    public function test_confirmed_intervals_split_at_berlin_boundaries_and_dst_without_crediting_pause_gaps(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true,'app.timezone'=>'UTC']);
        $owner=ArchiveFixtures::account('period-owner');
        $other=ArchiveFixtures::account('period-other','admin');
        $catalog=ArchiveFixtures::account('period-catalog');
        $game=ArchiveFixtures::game($catalog);
        $service=app(PlaySessions::class);
        $start=function($actor,int $id,string $instant) use ($game,$service) {
            $this->at($instant);
            $service->start($actor,$game['game'],$game['file'],$this->key($id));
        };
        $event=function($actor,int $id,int $seq,string $event,string $instant) use ($service) {
            $this->at($instant);
            return $service->event($actor,$this->key($id),$seq,$event);
        };
        $start($owner,1,'2025-12-31T23:59:55+01:00');
        $event($owner,1,1,'heartbeat','2026-01-01T00:00:05+01:00');
        $event($owner,1,1,'heartbeat','2026-01-01T00:00:07+01:00'); // replay, no duplicate
        $event($owner,1,2,'pause','2026-01-01T00:00:10+01:00');
        $event($owner,1,3,'resume','2026-01-01T00:30:00+01:00');
        $event($owner,1,4,'end','2026-01-01T00:30:03+01:00');
        // Real elapsed seconds across the spring-forward and fall-back clock jumps.
        $start($owner,2,'2026-03-29T01:59:55+01:00');
        $event($owner,2,1,'end','2026-03-29T03:00:05+02:00');
        $start($owner,3,'2026-03-31T23:59:53+02:00');
        $event($owner,3,1,'end','2026-04-01T00:00:04+02:00');
        $start($owner,4,'2026-10-25T02:59:55+02:00');
        $event($owner,4,1,'end','2026-10-25T02:00:05+01:00');
        // A pause spanning the month boundary contributes only the two active tails.
        $start($owner,5,'2026-10-31T23:59:50+01:00');
        $event($owner,5,1,'pause','2026-10-31T23:59:55+01:00');
        $event($owner,5,2,'resume','2026-11-01T00:10:00+01:00');
        $event($owner,5,3,'end','2026-11-01T00:10:04+01:00');
        // Lease expiry and native close grant no additional time.
        $start($owner,6,'2026-11-01T01:00:00+01:00');
        $event($owner,6,1,'heartbeat','2026-11-01T01:00:46+01:00');
        $start($owner,7,'2026-11-01T02:00:00+01:00');
        $event($owner,7,1,'heartbeat','2026-11-01T02:00:10+01:00');
        $this->at('2026-11-01T02:00:30+01:00');
        $service->abandon($owner,$this->key(7),0,$game['file']);
        $start($other,8,'2026-11-01T02:00:00+01:00');
        $event($other,8,1,'end','2026-11-01T02:00:25+01:00');

        $this->at('2026-11-15T12:00:00+01:00');
        $review=app(LibraryYearReview::class);
        $old=$review->forYear($owner,2025);
        $year=$review->forYear($owner,2026);
        $this->assertSame('Europe/Berlin',$year['timezone']);
        $this->assertSame(5,$old['summary']->seconds);
        $this->assertSame(5,$old['months'][12]['seconds']);
        $expected=[1=>13,2=>0,3=>17,4=>4,5=>0,6=>0,7=>0,8=>0,9=>0,10=>15,11=>14,12=>0];
        $this->assertSame($expected,array_map(fn($m)=>$m['seconds'],$year['months']));
        $this->assertSame(array_sum($expected),$year['summary']->seconds);
        $this->assertSame(0,$year['unallocated']);
        $this->assertSame('ongoing',$year['months'][11]['status']);
        $this->assertSame('future',$year['months'][12]['status']);
        $this->assertSame('none',$year['months'][2]['status']);
        $this->assertSame(25,$review->forYear($other,2026)['summary']->seconds);

        // A2: export every retained credited interval and cascade it only with own data.
        $rows=iterator_to_array(app(PlaytimePrivacy::class)->records($owner),false);
        $this->assertCount(7,$rows);
        $intervals=$rows[0]['confirmed_intervals'];
        $this->assertSame([10,5,3],array_map(fn($i)=>$i['end_epoch']-$i['start_epoch'],$intervals));
        $this->assertArrayNotHasKey('confirmed_intervals',$rows[5]);
        $this->assertSame(5+array_sum($expected),array_sum(array_column($rows,'seconds')));
        $this->assertDatabaseCount('play_session_credits',10); // 9 owned intervals plus one foreign
        config(['playtime.enabled'=>false]);
        $export=json_decode($this->actingAs($owner)->get('/playtime/data/export')->assertOk()->streamedContent(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame($rows,$export);
        $this->postJson('/playtime/data/privacy/erase',['confirm'=>true,'generation'=>0])->assertOk();
        $this->assertDatabaseCount('play_session_credits',1);
        $this->assertSame(0,$review->forYear($owner,2026)['summary']->seconds);
        DB::table('users')->where('id',$other->id)->delete();
        $this->assertDatabaseCount('play_session_credits',0);
    }

    public function test_year_review_keyset_pages_keep_exact_totals_and_game_grouping(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $owner=ArchiveFixtures::account('period-paged-owner');
        $other=ArchiveFixtures::account('period-paged-other');
        $games=[ArchiveFixtures::game($owner),ArchiveFixtures::game($owner)];
        $this->at('2026-02-01T12:00:00+01:00');
        $t=Carbon::parse('2026-01-01T00:00:00+01:00')->timestamp;
        $credits=[];
        for ($i=0;$i<207;$i++) {
            $actor=$i<205?$owner:$other;
            $game=$games[$i%2];
            $start=$t+2*$i;
            $id=DB::table('play_sessions')->insertGetId([
                'user_id'=>$actor->id,'game_id'=>$game['game'],'gamefile_id'=>$game['file'],
                'session_key'=>$this->key($i+1),'state'=>'ended','seconds'=>1,'last_sequence'=>1,
                'last_event'=>'end','started_at_epoch'=>$start,'last_seen_epoch'=>$start+1,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            $credits[]=['session_id'=>$id,'sequence'=>1,'start_epoch'=>$start,'end_epoch'=>$start+1];
        }
        DB::table('play_session_credits')->insert($credits);
        $review=app(LibraryYearReview::class);
        $result=$review->forYear($owner,2026);
        $this->assertSame(205,$result['summary']->seconds);
        $this->assertSame(2,$result['summary']->games);
        $this->assertSame(205,$result['months'][1]['seconds']);
        $this->assertSame(0,$result['unallocated']);
        $this->assertSame([$games[0]['game'],$games[1]['game']],$result['top']->pluck('id')->all());
        $this->assertSame([103,102],$result['top']->pluck('seconds')->all());
        $this->assertSame(2,$review->forYear($other,2026)['summary']->seconds);
    }

    public function test_export_credit_keyset_preserves_all_intervals_and_account_boundaries(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $owner=ArchiveFixtures::account('period-export-owner');
        $other=ArchiveFixtures::account('period-export-other');
        $game=ArchiveFixtures::game($owner);
        $service=app(PlaySessions::class);
        $t=1767225600;
        $this->at('2026-01-01T00:00:00Z');
        $service->start($owner,$game['game'],$game['file'],$this->key(1));
        $id=DB::table('play_sessions')->where('user_id',$owner->id)->value('id');
        $rows=[];$expected=[];
        for ($i=1;$i<=205;$i++) {
            $rows[]=['session_id'=>$id,'sequence'=>$i,'start_epoch'=>$t+$i-1,'end_epoch'=>$t+$i];
            $expected[]=['start_epoch'=>$t+$i-1,'end_epoch'=>$t+$i];
        }
        DB::table('play_session_credits')->insert($rows);
        DB::table('play_sessions')->where('id',$id)->update([
            'state'=>'ended','seconds'=>205,'last_sequence'=>205,'last_seen_epoch'=>$t+205,'last_event'=>'end',
        ]);
        $this->at('2026-01-01T00:10:00Z');
        $service->start($other,$game['game'],$game['file'],$this->key(1));
        $this->at('2026-01-01T00:10:15Z');
        $service->event($other,$this->key(1),1,'end');
        $service->start($owner,$game['game'],$game['file'],$this->key(2));
        $this->at('2026-01-01T00:10:19Z');
        $service->event($owner,$this->key(2),1,'end');
        $rows=iterator_to_array(app(PlaytimePrivacy::class)->records($owner),false);
        $this->assertSame([205,4],array_column($rows,'seconds'));
        $this->assertSame($expected,$rows[0]['confirmed_intervals']);
        $this->assertSame([['start_epoch'=>$t+615,'end_epoch'=>$t+619]],$rows[1]['confirmed_intervals']);
        $this->assertSame(15,iterator_to_array(app(PlaytimePrivacy::class)->records($other),false)[0]['seconds']);
    }

    public function test_legacy_residual_is_never_guessed_at_period_boundaries_and_share_warns(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $owner=ArchiveFixtures::account('period-legacy');
        $game=ArchiveFixtures::game($owner);
        $service=app(PlaySessions::class);
        $legacy=function(int $id,string $start,string $end,int $seconds) use ($owner,$game) {
            DB::table('play_sessions')->insert([
                'user_id'=>$owner->id,'game_id'=>$game['game'],'gamefile_id'=>$game['file'],
                'session_key'=>$this->key($id),'state'=>'active','seconds'=>$seconds,'last_sequence'=>1,
                'last_event'=>'heartbeat','started_at_epoch'=>Carbon::parse($start,'Europe/Berlin')->timestamp,
                'last_seen_epoch'=>Carbon::parse($end,'Europe/Berlin')->timestamp,'created_at'=>now(),'updated_at'=>now(),
            ]);
        };
        // One old session crosses the year; a new precise credit after upgrade is still included.
        $legacy(1,'2025-12-31 23:59:50','2026-01-01 00:00:10',9);
        $this->at('2026-01-01 00:00:20');
        $service->event($owner,$this->key(1),2,'end');
        // Old cumulative time lies entirely in 2026 but cannot be split between Jan/Feb.
        $legacy(2,'2026-01-31 23:59:50','2026-02-01 00:00:10',7);
        // Old cumulative time wholly in one month is safe to count without backfill.
        $legacy(3,'2026-02-03 12:00:00','2026-02-03 12:00:20',11);
        $this->at('2026-04-01 12:00:00');
        $review=app(LibraryYearReview::class);
        $old=$review->forYear($owner,2025);
        $year=$review->forYear($owner,2026);
        $this->assertSame(0,$old['summary']->seconds);
        $this->assertSame(1,$old['unallocated']);
        $this->assertSame('partial',$old['months'][12]['status']);
        $this->assertSame(28,$year['summary']->seconds);
        $this->assertSame(1,$year['unallocated']);
        $this->assertSame(10,$year['months'][1]['seconds']);
        $this->assertSame(2,$year['months'][1]['unallocated']);
        $this->assertSame(11,$year['months'][2]['seconds']);
        $this->assertSame(1,$year['months'][2]['unallocated']);
        $this->assertSame('partial',$year['months'][1]['status']);
        $this->assertSame('partial',$year['months'][2]['status']);
        $response=$this->actingAs($owner)->get('/library/year?year=2026')->assertOk()
            ->assertSee('data-year-unallocated="1"',false)
            ->assertSee('data-year-month="1" data-month-seconds="10" data-month-status="partial" data-month-unallocated="2"',false)
            ->assertSee('data-year-month="2" data-month-seconds="11" data-month-status="partial" data-month-unallocated="1"',false)
            ->assertSee('data-year-seconds="28"',false);
        $response->assertSee('data-limits="'.__('library.year_limits').' '.__('library.year_unallocated',['count'=>1]).'"',false);
        $this->assertDatabaseCount('play_session_credits',1);
        $this->assertDatabaseCount('play_sessions',3);
        // No guessed historical intervals were written by read or export.
        $this->assertSame(9+10+7+11,(int)DB::table('play_sessions')->sum('seconds'));
    }
}
