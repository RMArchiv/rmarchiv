<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PersonalLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class LibraryResumeTest extends TestCase
{
    use RefreshDatabase;

    private function index(int $file): void
    {
        foreach (['rpg_rt.ldb','rpg_rt.lmt','map0001.lmu'] as $name) {
            $key='.\\/'.$name;
            DB::table('player_indexjson')->insert(['gamefile_id'=>$file,'key'=>$key,'value'=>$key,'filename'=>'game/'.strtoupper($name)]);
        }
    }

    private function save($actor,int $file,int $slot,string $date,?string $payload=null): int
    {
        $id=ArchiveFixtures::savegame($actor,$file,$slot);
        DB::table('games_savegames')->where('id',$id)->update(['updated_at'=>$date,
            'save_data'=>$payload??base64_encode("\x0bLcfSaveData\x68\x04\x0b\x01\x01\x00\x00")]);
        return $id;
    }

    public function test_resume_is_owner_only_version_specific_and_revalidated_without_writes(): void
    {
        config(['library.enabled'=>true]);
        $owner=ArchiveFixtures::account('resume-owner');
        $other=ArchiveFixtures::account('resume-other','admin');
        $game=ArchiveFixtures::game($owner);
        // Existing engine ID mapping, no maker inference from the title.
        DB::table('makers')->updateOrInsert(['id'=>2],['title'=>'Fixture RPG Maker 2000','short'=>'2k','website_url'=>'','user_id'=>$owner->id,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('games')->where('id',$game['game'])->update(['maker_id'=>2]);
        $disk=Storage::disk('local');
        $disk->makeDirectory('games');
        $archive='games/resume-fixture.zip';
        $zip=new \ZipArchive();
        $this->assertTrue($zip->open($disk->path($archive),\ZipArchive::CREATE|\ZipArchive::OVERWRITE));
        $zip->addFromString('game/RPG_RT.LDB',"\x0bLcfDataBase\x00");
        $zip->addFromString('game/RPG_RT.LMT',"\x0aLcfMapTree\x00");
        $zip->addFromString('game/MAP0001.LMU',"\x0aLcfMapUnit\x00");
        $this->assertTrue($zip->close());
        DB::table('games_files')->where('id',$game['file'])->update(['filename'=>$archive]);
        $this->index($game['file']);
        $base=(array)DB::table('games_files')->where('id',$game['file'])->first();
        unset($base['id']);
        $new=DB::table('games_files')->insertGetId(array_replace($base,['release_version'=>'Newer withdrawn fixture','deleted_at'=>now()]));
        $this->index($new);
        $noIndex=DB::table('games_files')->insertGetId(array_replace($base,['release_version'=>'No index fixture']));
        $this->save($owner,$game['file'],1,'2020-01-01 10:00:00');
        $chosen=$this->save($owner,$game['file'],3,'2020-01-02 10:00:00');
        $invalid=$this->save($owner,$game['file'],4,'2020-01-03 10:00:00','not-lsd');
        $duplicate=$this->save($owner,$game['file'],5,'2020-01-04 10:00:00');
        $this->save($owner,$game['file'],5,'2020-01-05 10:00:00');
        $withdrawn=$this->save($owner,$new,1,'2021-01-01 10:00:00');
        $unindexed=$this->save($owner,$noIndex,1,'2022-01-01 10:00:00');
        $foreign=$this->save($other,$game['file'],9,'2025-01-01 10:00:00');
        foreach ([$owner,$other] as $actor) app(PersonalLibrary::class)->save($actor,$game['game'],['status'=>'playing','favorite'=>false,'note'=>null]);
        $path='/library/resume/'.$chosen;
        $before=DB::table('games_savegames')->orderBy('id')->get()->toJson();
        $this->get($path)->assertRedirect(route('login'));
        $response=$this->actingAs($owner)->get('/library')->assertOk();
        $this->assertSame($chosen,$response->viewData('resumeCandidates')[$game['game']]['save_id']??null);
        $response->assertSee('data-library-resume',false)->assertSee($path,false)
            ->assertSee(__('library.resume_slot',['slot'=>3,'file'=>$game['file']]))
            ->assertDontSee('/library/resume/'.$foreign,false);
        $player='/player/'.$game['file'].'/play?load-game-id=3&resume-save-id='.$chosen;
        $this->get($path)->assertRedirect($player)
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer');
        $this->get($player)->assertOk()->assertSee('id="rm-easyrpg-resume"',false)
            ->assertSee(base64_encode("\x0bLcfSaveData\x68\x04\x0b\x01\x01\x00\x00"),false)
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer')
            ->assertDontSee('rel="canonical"',false)->assertDontSee('stats.rmarchiv.de');
        $this->get('/player/'.$game['file'].'/play?load-game-id=4&resume-save-id='.$chosen)->assertNotFound();
        $this->get('/player/'.$game['file'].'/play?load-game-id=3&resume-save-id='.$chosen.'&game=other')->assertNotFound();
        $this->get('/player/'.$noIndex.'/play?load-game-id=3&resume-save-id='.$chosen)->assertNotFound();
        $legacy=$this->get('/player/'.$game['file'].'/play')->assertOk()->assertDontSee('rm-easyrpg-resume',false)
            ->assertDontSee('stats.rmarchiv.de')->assertSee('data-local-save-export',false);
        $scope=$legacy->viewData('storageScope');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/',$scope);
        $this->assertSame($scope,$this->get('/player/'.$game['file'].'/play?load-game-id=3')->viewData('storageScope'));
        $this->assertNotSame($scope,$this->get('/player/'.$noIndex.'/play')->viewData('storageScope'));
        $manager=$this->get('/savegames/manager/game/'.$game['file'])->assertOk()
            ->assertSee('data-save-manager-resume',false)->assertSee($path,false)->assertDontSee('/library/resume/'.$foreign,false)
            ->assertDontSee('/library/resume/'.$duplicate,false)->assertDontSee('/library/resume/'.$invalid,false);
        $this->actingAs($other);
        $this->assertNotSame($scope,$this->get('/player/'.$game['file'].'/play')->viewData('storageScope'));
        $this->actingAs($owner);
        foreach ([$invalid,$duplicate,$withdrawn,$unindexed,$foreign] as $id) $this->get('/library/resume/'.$id)->assertNotFound();
        $this->get($path.'?slot=9')->assertNotFound();
        $this->assertSame($before,DB::table('games_savegames')->orderBy('id')->get()->toJson());
        $this->actingAs($other)->get($path)->assertNotFound();
        $this->get($player)->assertNotFound()->assertHeader('Cache-Control','no-store, private');
        $this->get('/library')->assertOk()->assertSee('/library/resume/'.$foreign,false)->assertDontSee($path,false);
        $this->actingAs($owner);
        DB::table('games_files')->where('id',$game['file'])->update(['forbidden'=>1]);
        $this->get($path)->assertForbidden();
        $this->get('/library')->assertOk()->assertDontSee('data-library-resume href',false);
        DB::table('games_files')->where('id',$game['file'])->update(['forbidden'=>0]);
        $this->travel(61)->seconds();
        foreach (["\x0bLcfSaveData\x00", "\x0bLcfSaveData\x68\x04\x0b\x01\x02\x00\x00", "\x0bLcfSaveData\x68\xff"] as $invalidBytes) {
            $invalidId=$this->save($owner,$game['file'],7,'2026-01-01 10:00:00',base64_encode($invalidBytes));
            $this->get('/library/resume/'.$invalidId)->assertNotFound();
            $this->get('/player/'.$game['file'].'/play?load-game-id=7&resume-save-id='.$invalidId)->assertNotFound();
            DB::table('games_savegames')->where('id',$invalidId)->delete();
        }
        $bad=$this->save($owner,$game['file'],6,'2026-01-01 10:00:00',base64_encode("\x0bLcfSaveData").'!!!!');
        $this->get('/library/resume/'.$bad)->assertNotFound();
        DB::table('games_savegames')->where('id',$bad)->delete();
        DB::table('games')->where('id',$game['game'])->update(['nsfw'=>1]);
        $this->get($path)->assertForbidden();
        DB::table('games')->where('id',$game['game'])->update(['nsfw'=>0]);
        $disk->delete($archive);
        $this->get($path)->assertNotFound();
        $this->get('/library')->assertOk()->assertDontSee('data-library-resume href',false);
    }
}
