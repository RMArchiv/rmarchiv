<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PersonalLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class LibraryHttpTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_form_filter_export_and_remove(): void
    {
        $owner=ArchiveFixtures::account('library-http-owner');
        $other=ArchiveFixtures::account('library-http-other','admin');
        $game=ArchiveFixtures::game($owner)['game'];
        $hidden=ArchiveFixtures::game($owner,true)['game'];
        DB::table('games')->where('id',$game)->update(['title'=>'Literal 100%_ QA']);
        DB::table('games')->where('id',$hidden)->update(['title'=>'Private restricted fixture']);
        $path='/library/games/'.$game;
        $note='Private fixture 🎮 <script>literal</script>';
        config(['library.enabled'=>false]);
        $this->actingAs($owner)->get('/library')->assertNotFound();
        $this->get('/games/'.$game)->assertOk()->assertDontSee('data-library-link',false);
        config(['library.enabled'=>true]);
        $this->get('/library')->assertOk()->assertSee('data-library-empty',false)
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeader('Referrer-Policy','no-referrer');
        $this->get('/games/'.$game)->assertOk()->assertSee('data-library-link',false);
        $this->get($path)->assertOk()->assertSee('data-library-form',false);
        $this->post($path,['status'=>'','favorite'=>'1','note'=>$note])->assertRedirect($path);
        $this->get($path)->assertOk()->assertSee($note)->assertDontSee('<script>literal</script>',false);
        $this->postJson($path,['status'=>'planned','favorite'=>true,'note'=>'PRIVATE_REJECTED','user_id'=>$other->id])->assertUnprocessable();
        $this->postJson($path,['status'=>'invalid','favorite'=>true,'note'=>'PRIVATE_REJECTED'])->assertUnprocessable()->assertDontSee('PRIVATE_REJECTED');
        $this->post($path,['status'=>'invalid','favorite'=>'1','note'=>'PRIVATE_REJECTED'])->assertStatus(422)->assertDontSee('PRIVATE_REJECTED')->assertSessionMissing('_old_input.note');
        $this->get('/library?favorite=1&status=none&q='.urlencode('100%_'))->assertOk()
            ->assertSee('data-library-game="'.$game.'"',false)->assertSee($note);
        $this->get('/library?q='.urlencode('other%'))->assertOk()->assertSee('data-library-empty',false);
        $this->post($path,['status'=>'playing','favorite'=>'1','note'=>$note])->assertRedirect($path);
        $this->get('/library?status=playing')->assertOk()->assertSee($note);
        $this->get('/games/'.$game)->assertOk()->assertDontSee($note);
        $this->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->post('/library/games/'.$hidden,['status'=>'planned','note'=>'Hidden private note'])->assertRedirect();
        $this->post('/user_settings/nsfw',['show_nsfw'=>0])->assertRedirect();
        $this->get('/library')->assertOk()->assertDontSee('Private restricted fixture')->assertSee('Hidden private note');
        $this->get('/library?q=Private%20restricted')->assertOk()->assertSee('data-library-empty',false);
        $this->get('/library/games/'.$hidden)->assertNotFound();
        $export=$this->get('/library/export')->assertOk()->assertHeader('Cache-Control','no-store, private');
        $rows=json_decode($export->streamedContent(),true,512,JSON_THROW_ON_ERROR);
        $this->assertCount(2,$rows);
        $this->assertSame($note,$rows[0]['note']);
        $this->assertArrayNotHasKey('title',$rows[1]);
        $this->actingAs($other)->get('/library')->assertOk()->assertDontSee($note)->assertSee('data-library-empty',false);
        $this->get($path)->assertOk()->assertDontSee($note);
        $this->assertSame([],json_decode($this->get('/library/export')->assertOk()->streamedContent(),true));
        $this->post($path.'/remove',['confirm'=>'1'])->assertRedirect('/library');
        $this->assertDatabaseHas('user_game_states',['user_id'=>$owner->id,'game_id'=>$game]);
        $this->actingAs($owner)->post($path.'/remove',[])->assertUnprocessable();
        $this->post('/library/games/'.$hidden.'/remove',['confirm'=>'1'])->assertRedirect('/library');
        $this->post($path.'/remove',['confirm'=>'1'])->assertRedirect('/library');
        $this->assertDatabaseCount('user_game_states',0);
        $this->assertDatabaseHas('games',['id'=>$game]);
    }

    public function test_mutations_require_real_csrf_and_explicit_confirmation(): void
    {
        config(['library.enabled'=>true]);
        $owner=ArchiveFixtures::account('library-csrf-owner');
        $game=ArchiveFixtures::game($owner)['game'];
        $this->actingAs($owner)->withSession(['_token'=>'fixture-csrf-token']);
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class, new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests() { return false; }
        });
        $path='/library/games/'.$game;
        $input=['status'=>'planned','favorite'=>'1','note'=>'Synthetic CSRF fixture'];
        $this->postJson($path,$input)->assertStatus(419);
        $this->postJson($path,$input+['_token'=>'wrong'])->assertStatus(419);
        $this->assertDatabaseCount('user_game_states',0);
        $this->post($path,$input+['_token'=>'fixture-csrf-token'])->assertRedirect($path);
        $this->get($path.'/remove')->assertStatus(405);
        $this->postJson($path.'/remove',['confirm'=>'1'])->assertStatus(419);
        $this->postJson($path.'/remove',['_token'=>'fixture-csrf-token'])->assertUnprocessable();
        $this->assertDatabaseCount('user_game_states',1);
        $this->post($path.'/remove',['confirm'=>'1','_token'=>'fixture-csrf-token'])->assertRedirect('/library');
        $this->assertDatabaseCount('user_game_states',0);
    }

    public function test_guests_banned_and_pagination(): void
    {
        config(['library.enabled'=>true]);
        $owner=ArchiveFixtures::account('library-page-owner');
        $banned=ArchiveFixtures::account('library-page-banned','member',true);
        $game=ArchiveFixtures::game($owner)['game'];
        foreach(['/library','/library/export','/library/games/'.$game] as $path){
            $this->getJson($path)->assertUnauthorized()->assertHeader('Cache-Control','no-store, private');
        }
        $this->actingAs($banned)->getJson('/library')->assertForbidden();
        $this->actingAs($owner);
        $library=app(PersonalLibrary::class);
        $library->save($owner,$game,['status'=>'played','favorite'=>false,'note'=>null]);
        $base=(array)DB::table('games')->where('id',$game)->first();
        unset($base['id']);
        for($i=0;$i<20;$i++){
            $id=DB::table('games')->insertGetId(array_replace($base,['title'=>'Library paging fixture '.$i]));
            $library->save($owner,$id,['status'=>'played','favorite'=>false,'note'=>null]);
        }
        $this->get('/library?status=played')->assertOk()->assertViewHas('entries',fn($p)=>$p->count()===20&&$p->total()===21);
        $this->get('/library?status=played&page=2')->assertOk()->assertViewHas('entries',fn($p)=>$p->count()===1&&$p->total()===21);
    }
}
