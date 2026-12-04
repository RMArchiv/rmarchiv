<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ManualPlaytime;
use App\Services\PlaySessions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class PlaytimeOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_overview_aggregates_visible_games_without_duplicate_manual_time(): void
    {
        $owner=ArchiveFixtures::account('overview-owner');
        $other=ArchiveFixtures::account('overview-other','admin');
        $a=ArchiveFixtures::game($owner);
        $b=ArchiveFixtures::game($owner);
        $hidden=ArchiveFixtures::game($owner);
        $zero=ArchiveFixtures::game($owner);
        $foreign=ArchiveFixtures::game($other);
        foreach ([$a['game']=>'Fixture 100% A',$b['game']=>'Fixture 100X B',$hidden['game']=>'Private hidden title',$zero['game']=>'Zero time title',$foreign['game']=>'Foreign only title'] as $id=>$title) {
            DB::table('games')->where('id',$id)->update(['title'=>$title]);
        }
        $this->get('/playtime')->assertRedirect(route('login'));
        $this->actingAs($owner)->get('/playtime')->assertStatus(501);
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $manual=app(ManualPlaytime::class);
        $sessions=app(PlaySessions::class);
        $manual->replace($owner,$a['game'],['seconds'=>100,'revision'=>0]);
        $manual->replace($owner,$b['game'],['seconds'=>300,'revision'=>0]);
        $manual->replace($owner,$hidden['game'],['seconds'=>999,'revision'=>0]);
        $manual->replace($other,$foreign['game'],['seconds'=>888,'revision'=>0]);
        $manual->replace($other,$a['game'],['seconds'=>777,'revision'=>0]);
        $this->freezeSecond();
        foreach ([$a,$a,$b,$zero] as $i=>$entry) {
            $key=sprintf('00000000-0000-4000-8000-%012d',$i+1);
            $sessions->start($owner,$entry['game'],$entry['file'],$key);
            if ($i<3) $this->travel($i===2?10:20)->seconds();
            $sessions->event($owner,$key,1,'end');
        }
        DB::table('games')->where('id',$hidden['game'])->update(['nsfw'=>1]);
        $page=$this->get('/playtime')->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertDontSee('rel="canonical"',false)
            ->assertSee('data-playtime-games="2"',false)->assertSee('data-manual-total="400"',false)
            ->assertSee('data-automatic-total="50"',false)
            ->assertSeeInOrder(['Fixture 100% A','Fixture 100X B'])
            ->assertDontSee('Private hidden title')->assertDontSee('Zero time title')->assertDontSee('Foreign only title');
        $page->assertSee('data-row-manual="100"',false)->assertSee('data-row-automatic="40"',false);
        $this->get('/playtime?sort=manual')->assertOk()->assertSeeInOrder(['Fixture 100X B','Fixture 100% A']);
        $this->get('/playtime?q=100%25&sort=title')->assertOk()->assertSee('Fixture 100% A')->assertDontSee('Fixture 100X B')
            ->assertSee('data-playtime-results="1"',false)->assertSee('data-manual-total="400"',false);
        $this->get('/playtime?q=unmatched')->assertOk()->assertSee('data-playtime-empty',false);
        foreach (['sort=bad','q[]=a','user_id='.$other->id,'page=0'] as $invalid) {
            $this->get('/playtime?'.$invalid)->assertUnprocessable();
        }
        $this->actingAs($other)->get('/playtime')->assertOk()->assertSee('data-manual-total="1665"',false)
            ->assertSee('Foreign only title')->assertDontSee('Fixture 100X B');
        $this->actingAs(ArchiveFixtures::account('overview-empty'))->get('/playtime')->assertOk()
            ->assertSee('data-manual-total="0"',false)->assertSee('data-playtime-empty',false);
    }

    public function test_pagination_keeps_total_and_filters(): void
    {
        $owner=ArchiveFixtures::account('overview-pagination');
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        for($i=1;$i<=25;$i++) {
            $game=ArchiveFixtures::game($owner);
            DB::table('games')->where('id',$game['game'])->update(['title'=>sprintf('Pagination fixture %02d',$i)]);
            app(ManualPlaytime::class)->replace($owner,$game['game'],['seconds'=>$i,'revision'=>0]);
        }
        $this->actingAs($owner)->get('/playtime?q=Pagination&sort=title')->assertOk()
            ->assertSee('data-playtime-results="25"',false)->assertSee('data-manual-total="325"',false)
            ->assertSee('Pagination fixture 24')->assertDontSee('Pagination fixture 25')
            ->assertSee('q=Pagination&amp;sort=title&amp;page=2',false);
        $this->get('/playtime?q=Pagination&sort=title&page=2')->assertOk()->assertSee('Pagination fixture 25')
            ->assertDontSee('Pagination fixture 01')->assertSee('data-manual-total="325"',false);
    }
}
