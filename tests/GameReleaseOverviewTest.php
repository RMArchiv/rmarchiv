<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class GameReleaseOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_recommendation_is_available_full_release_with_stable_language_date_id_order(): void
    {
        $owner=ArchiveFixtures::account('release-owner');
        $entry=ArchiveFixtures::game($owner);
        $game=$entry['game'];
        $base=(array) DB::table('games_files')->where('id',$entry['file'])->first();
        unset($base['id']);
        $demo=DB::table('games_files_types')->insertGetId(['title'=>'Demo','short'=>'demo']);
        $other=DB::table('languages')->insertGetId(['name'=>'German','short'=>'de']);
        $create=function($name,$extra=[],$stored=true) use($base) {
            $path='games/'.$name.'.zip';
            if($stored) Storage::disk('local')->put($path,ArchiveFixtures::zipBytes('synthetic '.$name));
            return DB::table('games_files')->insertGetId(array_replace($base,[
                'filename'=>$path,'release_version'=>$name,'release_year'=>2020,'release_month'=>1,'release_day'=>1
            ],$extra));
        };
        $old=$create('old-full',['release_year'=>2019]);
        $same=$create('same-date');
        $winner=$create('recommended-full');
        $foreign=$create('foreign-newer',['language_id'=>$other,'release_year'=>2025]);
        $demoId=$create('newer-demo',['release_type'=>$demo,'release_year'=>2026]);
        $missing=$create('missing-full',['release_year'=>2026],false);
        $forbidden=$create('forbidden-full',['release_year'=>2026,'forbidden'=>1,'reason'=>'Synthetic restriction']);
        $withdrawn=$create('withdrawn-full',['release_year'=>2026,'deleted_at'=>now()]);
        $invalid=$create('invalid-date',['release_month'=>13]);
        $zero=$create('zero-file',['release_year'=>2026],false);
        Storage::disk('local')->put('games/zero-file.zip','');
        $unsafe=$create('unsafe-path',['filename'=>'games/../secret.zip','release_year'=>2026],false);
        Storage::disk('local')->put('secret.zip','fixture only');
        $path='/games/'.$game;
        $response=$this->get($path)->assertOk();
        $overview=$response->viewData('releaseOverview');
        $this->assertSame($winner,$overview['recommended']['file']->id);
        $this->assertSame($winner,$overview['rows']->first()['file']->id);
        $states=$overview['rows']->mapWithKeys(fn($row)=>[$row['file']->id=>$row['state']])->all();
        foreach([$old,$same,$winner,$foreign,$demoId,$invalid] as $id){
            $this->assertSame('available',$states[$id]);
            $response->assertSee('/games/download/'.$id.'/');
        }
        foreach([$entry['file'],$missing,$zero,$unsafe] as $id){
            $this->assertSame('missing',$states[$id]);
            $response->assertDontSee('/games/download/'.$id.'/');
        }
        $this->assertSame('forbidden',$states[$forbidden]);
        $response->assertDontSee('/games/download/'.$forbidden.'/')->assertSee('Synthetic restriction')
            ->assertDontSee('withdrawn-full')->assertDontSee('/games/download/'.$withdrawn.'/');
        $this->assertArrayNotHasKey($withdrawn,$states);
        $this->assertNull($overview['rows']->firstWhere('file.id',$invalid)['date']);
        $response->assertDontSee('games/recommended-full.zip')->assertDontSee('games/../secret.zip');
        $this->head('/games/download/'.$winner.'/'.time())->assertOk();
        $this->get('/games/download/'.$winner.'/'.time())->assertOk()->assertDownload();
        $this->head('/games/download/'.$missing.'/'.time())->assertNotFound();
        $this->head('/games/download/'.$zero.'/'.time())->assertNotFound();
        $this->get('/games/download/'.$zero.'/'.time())->assertNotFound();
        $this->assertDatabaseHas('games_files',['id'=>$zero,'downloadcount'=>0]);
        $this->head('/games/download/'.$forbidden.'/'.time())->assertForbidden();
        $this->head('/games/download/'.$withdrawn.'/'.time())->assertNotFound();
        $this->assertDatabaseHas('games_files',['id'=>$winner,'downloadcount'=>1]);
        $banned=ArchiveFixtures::account('release-banned','member',true);
        $this->actingAs($banned)->get($path)->assertForbidden();
        $this->head('/games/download/'.$winner.'/'.time())->assertForbidden();
    }

    public function test_no_full_release_and_legacy_player_never_expand_to_other_files(): void
    {
        $owner=ArchiveFixtures::account('legacy-player-owner');
        $entry=ArchiveFixtures::game($owner);
        DB::table('games_files_types')->where('id',1)->update(['short'=>'demo']);
        DB::table('games_files')->where('id',$entry['file'])->update(['filename'=>'games/demo.zip']);
        Storage::disk('local')->put('games/demo.zip',ArchiveFixtures::zipBytes('demo'));
        $path='/games/'.$entry['game'];
        $this->get($path)->assertOk()->assertDontSee('data-release-recommended',false)
            ->assertSee('data-release-download',false);
        DB::table('makers')->insertOrIgnore(['id'=>2,'title'=>'Synthetic legacy maker','short'=>'fixture2k','website_url'=>'','user_id'=>$owner->id]);
        DB::table('games')->where('id',$entry['game'])->update(['maker_id'=>2]);
        $this->get($path)->assertOk()->assertSee('data-player-unavailable',false)
            ->assertDontSee('data-player-login',false)->assertDontSee('data-legacy-player',false)
            ->assertSee('data-release-download',false);
        $this->actingAs($owner)->get($path)->assertOk()->assertSee('data-player-unavailable',false)
            ->assertDontSee('data-legacy-player',false);

        $roots = ['.\\/rpg_rt.ldb'=>'fixture/RPG_RT.ldb','.\\/rpg_rt.lmt'=>'fixture/RPG_RT.lmt'];
        $insert = fn($key,$filename)=>DB::table('player_indexjson')->insertGetId([
            'gamefile_id'=>$entry['file'],'key'=>$key,'value'=>$filename,'filename'=>$filename,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $ldb = $insert(array_key_first($roots),reset($roots));
        $this->get($path)->assertOk()->assertSee('data-player-unavailable',false)->assertDontSee('data-legacy-player',false);
        $lmt = $insert(array_key_last($roots),end($roots));
        $this->get($path)->assertOk()->assertSee('data-legacy-player',false)
            ->assertDontSee('data-player-login',false)->assertDontSee('data-player-unavailable',false)
            ->assertSee(__('release_overview.player_unverified'));
        Auth::logout();
        $this->get($path)->assertOk()->assertSee('data-player-login',false)->assertDontSee('data-legacy-player',false);
        $this->actingAs($owner);
        $duplicate = $insert(array_key_first($roots),reset($roots));
        $this->get($path)->assertOk()->assertSee('data-player-unavailable',false)->assertDontSee('data-legacy-player',false);
        DB::table('player_indexjson')->where('id',$duplicate)->delete();
        foreach (['other/RPG_RT.lmt','fixture/wrong.lmt','../RPG_RT.lmt'] as $invalid) {
            DB::table('player_indexjson')->where('id',$lmt)->update(['filename'=>$invalid]);
            $this->get($path)->assertOk()->assertSee('data-player-unavailable',false)->assertDontSee('data-legacy-player',false);
        }
        DB::table('player_indexjson')->where('id',$lmt)->update(['filename'=>end($roots)]);
        DB::table('games_files')->where('id',$entry['file'])->update(['extension'=>'rar']);
        $this->get($path)->assertOk()->assertSee('data-player-unavailable',false)->assertDontSee('data-legacy-player',false)
            ->assertSee('data-release-download',false);
        DB::table('games_files')->where('id',$entry['file'])->update(['extension'=>'zip','forbidden'=>1]);
        $this->get($path)->assertOk()->assertDontSee('data-legacy-player',false)->assertDontSee('data-player-unavailable',false)
            ->assertDontSee('data-release-download',false);
        DB::table('games_files')->where('id',$entry['file'])->update(['forbidden'=>0]);
        Storage::disk('local')->delete('games/demo.zip');
        $this->get($path)->assertOk()->assertSee('data-release-empty',false)
            ->assertDontSee('data-legacy-player',false)->assertDontSee('data-release-download',false);
    }
}
