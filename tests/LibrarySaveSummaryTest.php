<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PersonalLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class LibrarySaveSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_save_metadata_is_version_specific_batched_and_never_a_play_claim(): void
    {
        config(['library.enabled'=>true]);
        $owner=ArchiveFixtures::account('library-save-owner');
        $other=ArchiveFixtures::account('library-save-other','admin');
        $game=ArchiveFixtures::game($owner);
        $empty=ArchiveFixtures::game($owner);
        $hidden=ArchiveFixtures::game($owner,true);
        $library=app(PersonalLibrary::class);
        $input=['status'=>'playing','favorite'=>false,'note'=>null];
        foreach([$game,$empty] as $entry) $library->save($owner,$entry['game'],$input);
        $library->save($other,$game['game'],$input);
        DB::table('user_settings')->where('user_id',$owner->id)->update(['show_nsfw'=>1]);
        $library->save($owner,$hidden['game'],$input);
        DB::table('user_settings')->where('user_id',$owner->id)->update(['show_nsfw'=>0]);
        $base=(array)DB::table('games_files')->where('id',$game['file'])->first();
        unset($base['id']);
        $old=DB::table('games_files')->insertGetId(array_replace($base,['release_version'=>'OLD-FIXTURE-VERSION','deleted_at'=>now()]));
        $restricted=DB::table('games_files')->insertGetId(array_replace($base,['release_version'=>'RESTRICTED-FIXTURE-VERSION','forbidden'=>1]));
        $new=DB::table('games_files')->insertGetId(array_replace($base,['release_version'=>'NEW-FIXTURE-VERSION']));
        $save=function($user,$file,$slot,$date){
            $id=ArchiveFixtures::savegame($user,$file,$slot);
            DB::table('games_savegames')->where('id',$id)->update(['updated_at'=>$date,'save_data'=>'PRIVATE_OPAQUE_SAVE_FIXTURE']);
        };
        $save($owner,$game['file'],1,'2020-01-01 10:00:00');
        $save($owner,$game['file'],2,'2020-01-02 10:00:00');
        $save($owner,$game['file'],1,'2020-01-03 10:00:00'); // duplicate legacy slot
        $save($owner,$old,1,'2021-01-01 10:00:00');
        $save($owner,$restricted,1,'2022-01-01 10:00:00');
        $save($other,$new,1,'2025-01-01 10:00:00');
        $save($owner,$hidden['file'],1,'2026-01-01 10:00:00');
        $save($other,$empty['file'],1,'2026-01-01 10:00:00');
        $before=DB::table('games_savegames')->orderBy('id')->get()->toJson();
        $this->actingAs($owner);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $response=$this->get('/library')->assertOk()->assertHeader('Cache-Control','no-store, private')
                ->assertSee('data-save-file="'.$restricted.'"',false)
                ->assertSee('data-save-slots="4"',false)
                ->assertSee('data-library-no-save',false)
                ->assertSee(__('library.save_availability.restricted'))
                ->assertSee(__('library.resume_unverified'))
                ->assertDontSee('PRIVATE_OPAQUE_SAVE_FIXTURE')
                ->assertDontSee('RESTRICTED-FIXTURE-VERSION')
                ->assertDontSee('Synthetic Restricted Game')
                ->assertDontSee('/player/'.$restricted.'/play',false);
            $summary=$response->viewData('saveSummaries');
            $this->assertSame([$game['game']],array_keys($summary));
            $this->assertSame(3,$summary[$game['game']]['versions']);
            $this->assertSame('2022-01-01 10:00:00',$summary[$game['game']]['saved_at']->format('Y-m-d H:i:s'));
            $this->assertSame($restricted,$summary[$game['game']]['file_id']);
            $this->assertNull($summary[$game['game']]['version']);
            $queries=array_values(array_filter(DB::getQueryLog(),fn($q)=>str_contains($q['query'],'games_savegames')));
            $this->assertCount(1,$queries);
            $this->assertStringNotContainsString('save_data',$queries[0]['query']);
        } finally {DB::disableQueryLog();DB::flushQueryLog();}
        $this->assertSame($before,DB::table('games_savegames')->orderBy('id')->get()->toJson());

        // Preserve the exact most recently saved version, even if withdrawn.
        DB::table('games_savegames')->where('gamefile_id',$old)->where('user_id',$owner->id)->update(['updated_at'=>'2023-01-01 10:00:00']);
        $this->get('/library')->assertOk()->assertSee('data-save-file="'.$old.'"',false)
            ->assertSee(__('library.save_availability.withdrawn'))->assertDontSee('OLD-FIXTURE-VERSION')
            ->assertSee(action('SavegameManagerController@show',$old),false);
        $this->get('/savegames/manager/game/'.$old)->assertOk();
        DB::table('games_savegames')->where('gamefile_id',$game['file'])->where('user_id',$owner->id)->update(['updated_at'=>'2024-01-01 10:00:00']);
        $this->get('/library')->assertOk()->assertSee('data-save-file="'.$game['file'].'"',false)
            ->assertSee(__('library.save_availability.unverified'))->assertSee(action('SavegameManagerController@show',$game['file']),false);
        $this->actingAs($other)->get('/library')->assertOk()->assertSee('data-save-file="'.$new.'"',false)
            ->assertSee('data-save-slots="1"',false)->assertDontSee('data-save-file="'.$old.'"',false);
        $this->get('/library/export')->assertOk()->assertDontSee('PRIVATE_OPAQUE_SAVE_FIXTURE');
        $this->get('/games/'.$game['game'])->assertOk()->assertDontSee('data-library-save-summary',false);
    }
}
