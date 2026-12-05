<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ManualPlaytime;
use App\Services\PersonalLibrary;
use App\Services\PlaySessions;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class LibraryYearReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_year_review_counts_retained_records_and_only_unambiguous_confirmed_time(): void
    {
        config(['app.timezone'=>'Europe/Berlin','library.enabled'=>true,'playtime.enabled'=>true]);
        $owner=ArchiveFixtures::account('year-review-owner');
        $other=ArchiveFixtures::account('year-review-other','admin');
        $a=ArchiveFixtures::game($owner);
        $b=ArchiveFixtures::game($owner);
        $hidden=ArchiveFixtures::game($owner);
        $foreign=ArchiveFixtures::game($other);
        foreach ([$a['game']=>'Year fixture A',$b['game']=>'Year fixture B',$hidden['game']=>'Year hidden fixture',$foreign['game']=>'Year foreign fixture'] as $id=>$title) {
            DB::table('games')->where('id',$id)->update(['title'=>$title]);
        }
        $library=app(PersonalLibrary::class);
        $input=['status'=>'playing','favorite'=>false,'note'=>'PRIVATE YEAR NOTE'];
        foreach ([$a,$b,$hidden] as $entry) $library->save($owner,$entry['game'],$input);
        $library->save($other,$foreign['game'],$input);
        DB::table('user_game_states')->where('game_id',$a['game'])->update(['created_at'=>'2025-12-31 23:59:59']);
        DB::table('user_game_states')->where('game_id',$b['game'])->update(['created_at'=>'2026-01-01 00:00:00']);
        DB::table('user_game_states')->whereIn('game_id',[$hidden['game'],$foreign['game']])->update(['created_at'=>'2026-01-01 00:00:00']);
        $save=function($actor,$file,$slot,$date){
            $id=ArchiveFixtures::savegame($actor,$file,$slot);
            DB::table('games_savegames')->where('id',$id)->update(['updated_at'=>$date,'save_data'=>'PRIVATE YEAR SAVE']);
        };
        $save($owner,$a['file'],1,'2025-12-31 23:59:59');
        $save($owner,$a['file'],1,'2026-01-01 00:00:00'); // one slot, most recent update only
        $save($owner,$b['file'],2,'2025-12-31 23:59:59');
        $save($owner,$hidden['file'],1,'2026-01-01 00:00:00');
        $save($other,$foreign['file'],1,'2026-01-01 00:00:00');
        $sessions=app(PlaySessions::class);
        $run=function($actor,$entry,$id,$date,$seconds)use($sessions){
            $this->travelTo(Carbon::parse($date,'Europe/Berlin'));
            $key=sprintf('00000000-0000-4000-8000-%012d',$id);
            $sessions->start($actor,$entry['game'],$entry['file'],$key);
            $this->travel($seconds)->seconds();
            $sessions->event($actor,$key,1,'end');
        };
        $run($owner,$a,1,'2025-12-31 23:59:40',20); // ends exactly at local midnight
        $run($owner,$a,2,'2025-12-31 23:59:55',10); // five seconds in each Berlin year
        $run($owner,$b,3,'2026-01-01 00:00:30',30); // still previous UTC year
        $run($owner,$b,4,'2026-01-01 00:02:00',15);
        $run($owner,$hidden,5,'2026-01-01 00:03:00',25);
        $run($other,$foreign,6,'2026-01-01 00:04:00',40);
        app(ManualPlaytime::class)->replace($owner,$b['game'],['seconds'=>987654,'revision'=>0]);
        DB::table('games')->where('id',$hidden['game'])->update(['nsfw'=>1]);
        $this->travelTo(Carbon::parse('2026-12-04 10:00:00','Europe/Berlin'));
        config(['playtime.enabled'=>false]);
        $this->get('/library/year')->assertRedirect(route('login'));
        $this->actingAs($owner)->get('/library')->assertOk()->assertSee('data-library-year-link',false);
        $this->get('/library/year?year=2025')->assertOk()
            ->assertSee('data-year-added="1"',false)->assertSee('data-year-saves="1"',false)
            ->assertSee('data-year-seconds="25"',false)->assertSee('data-year-games="1"',false)
            ->assertDontSee('data-year-unallocated',false)->assertSee('Year fixture A')->assertDontSee('Year fixture B');
        $this->get('/library/year')->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertDontSee('rel="canonical"',false)->assertSee('data-library-year="2026"',false)
            ->assertSee('data-year-added="1"',false)->assertSee('data-year-saves="1"',false)
            ->assertSee('data-year-seconds="50"',false)->assertSee('data-year-games="2"',false)
            ->assertDontSee('data-year-unallocated',false)->assertSee('Year fixture B')->assertSee('Year fixture A')
            ->assertDontSee('Year hidden fixture')->assertDontSee('Year foreign fixture')
            ->assertDontSee('987654')->assertDontSee('PRIVATE YEAR NOTE')->assertDontSee('PRIVATE YEAR SAVE')
            ->assertSee('hidden data-year-share',false)
            ->assertSee('data-year-share-field="added"',false)
            ->assertSee('data-year-share-field="saves"',false)
            ->assertSee('data-year-share-field="games"',false)
            ->assertSee('data-year-share-field="time"',false)
            ->assertDontSee('data-year-share-field="title"',false)
            ->assertSee('data-year-share-copy disabled',false)
            ->assertSee('data-share-line="'.__('library.year_games').': 2"',false);
        $this->get('/library/year?year=2024')->assertOk()->assertSee('data-year-empty',false)
            ->assertSee('data-year-seconds="0"',false)->assertDontSee('data-year-unallocated',false);
        foreach (['year=2027','year=1999','year[]=2025','year=20','user_id='.$other->id] as $query) {
            $this->get('/library/year?'.$query)->assertUnprocessable();
        }
        $this->actingAs($other)->get('/library/year')->assertOk()->assertSee('data-year-seconds="40"',false)
            ->assertSee('Year foreign fixture')->assertDontSee('Year fixture B');
        config(['library.enabled'=>false]);
        $this->get('/library/year')->assertNotFound();
        $this->assertDatabaseCount('play_sessions',6);
        $this->assertDatabaseCount('games_savegames',5);
    }
}
