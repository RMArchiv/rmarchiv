<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PersonalLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class LibraryMarkersTest extends TestCase
{
    use RefreshDatabase;

    public function test_markers_are_owner_only_batched_and_keep_notes_and_return_context(): void
    {
        config(['library.enabled'=>true]);
        $owner=ArchiveFixtures::account('marker-owner');
        $other=ArchiveFixtures::account('marker-other','admin');
        $game=ArchiveFixtures::game($owner)['game'];
        $hidden=ArchiveFixtures::game($owner,true)['game'];
        $note='PRIVATE_MARKER_NOTE 🎮';
        $library=app(PersonalLibrary::class);
        $library->save($owner,$game,['status'=>'playing','favorite'=>true,'note'=>$note]);
        $base=(array)DB::table('games')->where('id',$game)->first();
        unset($base['id']);
        for($i=0;$i<12;$i++) DB::table('games')->insert(array_replace($base,['title'=>'Marker fixture '.$i]));
        $path='/library/games/'.$game.'/mark';
        $back='/games/index/title/desc?view=grid&letter=S&page=2';
        $this->get('/games')->assertOk()->assertDontSee('data-library-markers=',false);
        $this->actingAs($owner);
        foreach (['list','grid'] as $mode) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $response=$this->get('/games?view='.$mode)->assertOk()
                    ->assertSee('data-library-markers="'.$game.'"',false)->assertDontSee($note);
                $this->assertSame(['status'=>'playing','favorite'=>true],$response->viewData('libraryMarkers')[$game]);
                $queries=array_filter(DB::getQueryLog(),fn($q)=>str_contains($q['query'],'user_game_states'));
                $this->assertCount(1,$queries);
                $this->assertStringNotContainsString('note',array_values($queries)[0]['query']);
            } finally {DB::disableQueryLog(); DB::flushQueryLog();}
        }
        $this->get('/games/'.$game)->assertOk()->assertHeader('Cache-Control','no-store, private')->assertDontSee($note);
        $this->post($path,['field'=>'favorite','value'=>'0','return_to'=>$back])
            ->assertRedirect(route('games.index.sorted',['title','desc','letter'=>'S','view'=>'grid','page'=>2]).'#library-marker-'.$game);
        $state=$library->find($owner,$game);
        $this->assertSame('playing',$state->status);
        $this->assertFalse($state->favorite);
        $this->assertSame($note,$state->note);
        $this->travel(2)->seconds();
        $this->post($path,['field'=>'favorite','value'=>'0','return_to'=>'/games/'.$game])->assertRedirect();
        $this->assertTrue($state->updated_at->equalTo($library->find($owner,$game)->updated_at));
        $this->post($path,['field'=>'status','value'=>'completed','return_to'=>'/games/'.$game])->assertRedirect();
        $this->assertSame($note,$library->find($owner,$game)->note);
        $this->assertSame('completed',$library->find($owner,$game)->status);
        foreach(['https://evil.invalid','//evil.invalid','/games/../login','/games?view=evil','/games?page[]=1','/games/'.$hidden] as $target){
            $this->postJson($path,['field'=>'status','value'=>'playing','return_to'=>$target])->assertUnprocessable();
        }
        $this->postJson($path,['field'=>'status','value'=>'invented','return_to'=>'/games'])->assertUnprocessable();
        $this->postJson($path,['field'=>'favorite','value'=>'1','return_to'=>'/games','note'=>'bad'])->assertUnprocessable();
        $this->postJson('/library/games/'.$hidden.'/mark',['field'=>'favorite','value'=>'1','return_to'=>'/games'])->assertNotFound();
        $this->actingAs($other)->get('/games/'.$game)->assertOk()->assertSee('data-library-status="none"',false)->assertDontSee($note);
        $this->post($path,['field'=>'favorite','value'=>'1','return_to'=>'/games'])->assertRedirect();
        $this->assertDatabaseCount('user_game_states',2);
        $this->post($path,['field'=>'favorite','value'=>'0','return_to'=>'/games'])->assertRedirect();
        $this->assertDatabaseCount('user_game_states',1);
        $this->assertSame($note,$library->find($owner,$game)->note);
        $this->actingAs($owner)->post($path,['field'=>'status','value'=>'none','return_to'=>'/games'])->assertRedirect();
        $this->assertSame($note,$library->find($owner,$game)->note);
        $this->assertNull($library->find($owner,$game)->status);
    }

    public function test_marker_csrf_flag_and_ban(): void
    {
        $owner=ArchiveFixtures::account('marker-csrf');
        $banned=ArchiveFixtures::account('marker-banned','member',true);
        $game=ArchiveFixtures::game($owner)['game'];
        $path='/library/games/'.$game.'/mark';
        $input=['field'=>'favorite','value'=>'1','return_to'=>'/games'];
        config(['library.enabled'=>true]);
        $this->postJson($path,$input)->assertUnauthorized();
        $this->actingAs($banned)->postJson($path,$input)->assertForbidden();
        $this->actingAs($owner);
        config(['library.enabled'=>false]);
        $this->postJson($path,$input)->assertNotFound();
        config(['library.enabled'=>true]);
        $this->withSession(['_token'=>'fixture-csrf-token']);
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests(){return false;}
        });
        $this->postJson($path,$input)->assertStatus(419);
        $this->assertDatabaseCount('user_game_states',0);
        $this->post($path,$input+['_token'=>'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseCount('user_game_states',1);
    }
}
