<?php
declare(strict_types=1);
namespace Tests;

use App\Models\Game;
use App\Models\GamesFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\Support\ArchiveFixtures;

final class InternalQaArchiveBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_inherited_archive_and_media_boundaries(): void
    {
        $member=ArchiveFixtures::account('qa-boundary-member');
        $admin=ArchiveFixtures::account('qa-boundary-admin','admin');
        $owner=ArchiveFixtures::account('qa-boundary-owner','owner');
        foreach (['create-games','create-game-screenshots','admin-games'] as $permission) {
            $id=DB::table('user_permissions')->where('name',$permission)->value('id')
                ?: DB::table('user_permissions')->insertGetId(['name'=>$permission]);
            foreach (['member','admin','owner'] as $role) {
                DB::table('user_permission_role')->insertOrIgnore(['permission_id'=>$id,'role_id'=>DB::table('user_roles')->where('name',$role)->value('id')]);
            }
        }
        $qa=ArchiveFixtures::game($owner);
        $public=ArchiveFixtures::game($owner);
        $g=$qa['game']; $f=$qa['file'];
        $name='games/qa-boundary.zip';
        Storage::disk('local')->put($name,ArchiveFixtures::zipBytes('QA bytes'));
        DB::table('games_files')->where('id',$f)->update(['filename'=>$name]);
        $title='QAArchiveBoundaryUnique';
        $this->actingAs($owner);
        $url=$this->postJson('/attachment/content/game',['upload'=>UploadedFile::fake()->image('qa.png',16,16)])->assertOk()->json('url');
        DB::table('content_attachments')->where('filename',basename($url))->update(['game_id'=>$g,'bound_at'=>now()]);
        DB::table('games')->where('id',$g)->update(['title'=>$title,'desc_md'=>'![QA]('.$url.')']);
        // Warm formerly public paths before the classification is set.
        \Illuminate\Support\Facades\Auth::logout();
        $this->get($url)->assertOk();
        $this->get('/')->assertOk()->assertSee($title);
        DB::table('games')->where('id',$g)->update(['internal_qa'=>1]);
        $this->assertTrue(GamesFile::findOrFail($f)->isInternalQa());
        $this->assertFalse(GamesFile::findOrFail($public['file'])->isInternalQa());
        foreach ([null,$member,$admin,$owner] as $actor) {
            if ($actor) $this->actingAs($actor);
            else \Illuminate\Support\Facades\Auth::logout();
            $staff=$actor && $actor->hasRole(['admin','owner']);
            $this->get('/')->assertOk()->assertDontSee($title)->assertViewHas('stats_gamecount',1)->assertViewHas('stats_filecount',1);
            $this->get('/stats')->assertOk()->assertViewHas('releasesYear',fn($value)=>$value[1]==[[2000,1]]);
            $this->getJson('/api/v3/games/'.$g.'/gamefiles')->assertNotFound();
            foreach ([$url,'/games/'.$g.'/screenshot/show/1','/games/'.$g.'/screenshot/preview/1/240'] as $path) {
                $response=$this->get($path);
                if ($staff) $response->assertOk()->assertHeader('Cache-Control','no-store, private');
                else $response->assertNotFound();
            }
            $response=$this->get('/games/download/'.$f.'/'.time(),['Accept'=>'application/json']);
            if ($staff) $response->assertOk()->assertHeader('Cache-Control','no-store, private');
            else $response->assertNotFound();
            $response=$this->get('/player/'.$f.'/games/default/index.json');
            if ($staff) $response->assertOk()->assertHeader('Cache-Control','no-store, private');
            elseif ($actor) $response->assertNotFound();
            else $response->assertRedirect();
            foreach (['/games/'.$g.'/edit','/games/'.$g.'/gamefiles','/games/'.$g.'/gamefiles/edit/'.$f,'/games/'.$g.'/screenshot/create/1'] as $path) {
                $response=$this->get($path);
                if ($staff) $response->assertOk();
                else $this->assertContains($response->status(),[302,403,404]);
            }
            if ($actor && !$staff) {
                $this->putJson('/games/'.$g,['internal_qa'=>false])->assertForbidden();
                $this->postJson('/games/'.$g.'/gamefiles/edit/'.$f.'/update',['game_id'=>$public['game']])->assertForbidden();
                $this->postJson('/games/'.$g.'/screenshot/upload/1')->assertNotFound();
            }
        }
        $game=Game::findOrFail($g);
        $game->fill(['internal_qa'=>false]);
        $this->assertTrue($game->internal_qa);
        $game->internal_qa=false;
        try { $game->save(); $this->fail('classification changed'); } catch (\LogicException $e) { $this->assertTrue($game->fresh()->internal_qa); }
        $file=GamesFile::findOrFail($f);
        $file->fill(['game_id'=>$public['game']]);
        $this->assertSame($g,(int)$file->game_id);
        $file->game_id=$public['game'];
        try { $file->save(); $this->fail('parent changed'); } catch (\LogicException $e) { $this->assertSame($g,(int)$file->fresh()->game_id); }
        $this->app->instance('env','production');
        config(['app.url'=>'https://rmarchiv.de','app.debug'=>false]);
        \Illuminate\Support\Facades\Auth::logout();
        $this->get('https://rmarchiv.de/sitemap/games')->assertOk()
            ->assertSee('https://rmarchiv.de/games/'.$public['game'].'</loc>',false)
            ->assertDontSee('https://rmarchiv.de/games/'.$g.'</loc>',false);
    }
}
