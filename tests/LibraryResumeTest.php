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
        foreach (['ldb','lmt'] as $extension) {
            $key='.\\/rpg_rt.'.$extension;
            DB::table('player_indexjson')->insert(['gamefile_id'=>$file,'key'=>$key,'value'=>$key,'filename'=>'game/RPG_RT.'.strtoupper($extension)]);
        }
    }

    private function save($actor,int $file,int $slot,string $date,?string $payload=null): int
    {
        $id=ArchiveFixtures::savegame($actor,$file,$slot);
        DB::table('games_savegames')->where('id',$id)->update(['updated_at'=>$date,
            'save_data'=>$payload??base64_encode("\x0bLcfSaveData\x00")]);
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
        $this->get($path)->assertRedirect('/player/'.$game['file'].'/play?load-game-id=3')
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer');
        foreach ([$invalid,$duplicate,$withdrawn,$unindexed,$foreign] as $id) $this->get('/library/resume/'.$id)->assertNotFound();
        $this->get($path.'?slot=9')->assertNotFound();
        $this->assertSame($before,DB::table('games_savegames')->orderBy('id')->get()->toJson());
        $this->actingAs($other)->get($path)->assertNotFound();
        $this->get('/library')->assertOk()->assertSee('/library/resume/'.$foreign,false)->assertDontSee($path,false);
        $this->actingAs($owner);
        DB::table('games_files')->where('id',$game['file'])->update(['forbidden'=>1]);
        $this->get($path)->assertForbidden();
        $this->get('/library')->assertOk()->assertDontSee('data-library-resume href',false);
        DB::table('games_files')->where('id',$game['file'])->update(['forbidden'=>0]);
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
