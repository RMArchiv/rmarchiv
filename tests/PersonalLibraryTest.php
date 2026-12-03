<?php

declare(strict_types=1);

namespace Tests;

use App\Models\UserGameState;
use App\Services\PersonalLibrary;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\ArchiveFixtures;

final class PersonalLibraryTest extends TestCase
{
    use RefreshDatabase;

    private function reject(string $class, callable $call): void
    {
        try {
            $call();
            $this->fail('Expected '.$class);
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class,$e);
        }
    }

    private function input(?string $status = 'planned', bool $favorite = false, ?string $note = null): array
    {
        return compact('status','favorite','note');
    }

    public function test_private_state_is_independent_of_existing_lists_and_idempotent(): void
    {
        config(['library.enabled'=>true]);
        $owner=ArchiveFixtures::account('library-owner');
        $other=ArchiveFixtures::account('library-other');
        $game=ArchiveFixtures::game($owner)['game'];
        $list=DB::table('user_lists')->insertGetId(['user_id'=>$owner->id,'title'=>'Synthetic legacy list','desc_md'=>'Fixture','desc_html'=>'<p>Fixture</p>','created_at'=>now(),'updated_at'=>now()]);
        DB::table('user_list_items')->insert(['list_id'=>$list,'user_id'=>$owner->id,'content_id'=>$game,'content_type'=>'game','created_at'=>now(),'updated_at'=>now()]);
        $before=DB::table('user_list_items')->get()->toJson();
        $library=app(PersonalLibrary::class);
        $this->assertNull($library->find($owner,$game));
        $state=$library->save($owner,$game,$this->input(null,true,'  Private fixture äé 日本語 🎮 🧑‍💻 𐐷  '));
        $this->assertNull($state->status);
        $this->assertTrue($state->favorite);
        $this->assertSame('Private fixture äé 日本語 🎮 🧑‍💻 𐐷',$state->note);
        $this->assertSame([],$state->toArray());
        $created=$state->created_at;
        $updated=$state->updated_at;
        $this->travel(2)->seconds();
        $same=$library->save($owner,$game,$this->input(null,true,'Private fixture äé 日本語 🎮 🧑‍💻 𐐷'));
        $this->assertSame($state->id,$same->id);
        $this->assertTrue($updated->equalTo($same->updated_at));
        foreach(UserGameState::STATUSES as $status){
            $state=$library->save($owner,$game,$this->input($status,true,'Private fixture äé 日本語 🎮 🧑‍💻 𐐷'));
            $this->assertSame($status,$state->status);
            $this->assertTrue($created->equalTo($state->created_at));
            $this->assertTrue($state->favorite);
        }
        $this->assertTrue($state->updated_at->greaterThan($updated));
        $this->assertNull($library->find($other,$game));
        $library->save($other,$game,$this->input('planned'));
        $export=iterator_to_array($library->export($owner),false);
        $this->assertCount(1,$export);
        $this->assertSame($game,$export[0]['game_id']);
        $this->assertSame('played',$export[0]['status']);
        $this->assertSame('Private fixture äé 日本語 🎮 🧑‍💻 𐐷',$export[0]['note']);
        $this->assertSame(['game_id','status','favorite','note','created_at','updated_at'],array_keys($export[0]));
        $this->assertNull(iterator_to_array($library->export($other),false)[0]['note']);
        $this->assertDatabaseCount('user_game_states',2);
        $library->remove($owner,$game);
        $library->remove($owner,$game);
        $this->assertDatabaseHas('user_game_states',['user_id'=>$other->id,'game_id'=>$game]);
        $this->assertDatabaseMissing('user_game_states',['user_id'=>$owner->id,'game_id'=>$game]);
        $this->assertSame($before,DB::table('user_list_items')->get()->toJson());
        $this->assertDatabaseHas('user_lists',['id'=>$list,'title'=>'Synthetic legacy list']);
        $this->assertDatabaseHas('games',['id'=>$game]);
    }

    public function test_gate_visibility_and_input_boundaries(): void
    {
        $owner=ArchiveFixtures::account('library-private');
        $admin=ArchiveFixtures::account('library-admin','admin');
        $mod=ArchiveFixtures::account('library-mod','moderator');
        $banned=ArchiveFixtures::account('library-banned','member',true);
        $game=ArchiveFixtures::game($owner)['game'];
        $restricted=ArchiveFixtures::game($owner,true)['game'];
        $library=app(PersonalLibrary::class);
        config(['library.enabled'=>false]);
        $this->reject(NotFoundHttpException::class,fn()=>$library->save($owner,$game,$this->input()));
        config(['library.enabled'=>true]);
        $state=$library->save($owner,$game,$this->input('playing',false,'PRIVATE_LIBRARY_FIXTURE'));
        foreach([$admin,$mod,$banned] as $user){
            foreach(['view','update','delete'] as $ability)$this->assertFalse(Gate::forUser($user)->allows($ability,$state));
        }
        $this->assertFalse(Gate::forUser(null)->allows('view',$state));
        $this->assertTrue(Gate::forUser($owner)->allows('update',$state));
        $this->reject(AuthorizationException::class,fn()=>$library->save($banned,$game,$this->input()));
        $this->reject(AuthorizationException::class,fn()=>iterator_to_array($library->export($banned)));
        $this->reject(ModelNotFoundException::class,fn()=>$library->save($owner,$restricted,$this->input()));
        DB::table('user_settings')->where('user_id',$owner->id)->update(['show_nsfw'=>1]);
        $library->save($owner,$restricted,$this->input('playing'));
        DB::table('user_settings')->where('user_id',$owner->id)->update(['show_nsfw'=>0]);
        $this->reject(ModelNotFoundException::class,fn()=>$library->find($owner,$restricted));
        $this->assertCount(2,iterator_to_array($library->export($owner),false));
        $library->remove($owner,$restricted);
        foreach([
            ['status'=>'invented','favorite'=>false,'note'=>null],
            ['status'=>null,'favorite'=>false,'note'=>'  '],
            ['status'=>'planned','favorite'=>'yes','note'=>null],
            ['status'=>'planned','favorite'=>true,'note'=>str_repeat('a',2001)],
            ['status'=>'planned','favorite'=>true,'note'=>['invalid']],
            ['status'=>'planned','favorite'=>true,'note'=>"Invalid \xFF"],
            ['status'=>'planned','favorite'=>true,'note'=>"Invalid\x00control"],
            ['status'=>'planned','favorite'=>true,'note'=>null,'user_id'=>$admin->id],
            ['status'=>'planned','favorite'=>true,'note'=>null,'game_id'=>$restricted],
        ] as $invalid)$this->reject(ValidationException::class,fn()=>$library->save($owner,$game,$invalid));
        $this->get('/games/'.$game)->assertOk()->assertDontSee('PRIVATE_LIBRARY_FIXTURE');
        $this->actingAs($admin)->get('/games/'.$game)->assertOk()->assertDontSee('PRIVATE_LIBRARY_FIXTURE');
        $this->assertCount(0,iterator_to_array($library->export($admin),false));
        DB::table('games')->where('id',$game)->update(['is_banned'=>1]);
        $this->reject(ModelNotFoundException::class,fn()=>$library->save($owner,$game,$this->input()));
        $library->remove($owner,$game);
        $this->assertDatabaseCount('user_game_states',0);
    }

    public function test_unicode_note_transport_preserves_exact_bytes_without_changing_connection(): void
    {
        config(['library.enabled'=>true]);
        $owner=ArchiveFixtures::account('library-unicode');
        $game=ArchiveFixtures::game($owner)['game'];
        $library=app(PersonalLibrary::class);
        $session=fn()=> (array)DB::selectOne('SELECT @@character_set_client AS client, @@character_set_connection AS connection_charset, @@character_set_results AS results_charset, @@sql_mode AS sql_mode');
        $before=$session();
        $note="ä 日本語 العربية 🎮 🧑‍💻 𐐷 e\u{0301}\nLiteral <script> & ' \" \t?";
        $state=$library->save($owner,$game,$this->input('planned',true,$note));
        $this->assertSame($note,$state->note);
        $this->assertSame($note,$library->find($owner,$game)->note);
        $this->assertSame(strtoupper(bin2hex($note)),DB::table('user_game_states')->where('id',$state->id)->selectRaw('HEX(note) AS bytes')->value('bytes'));
        $this->assertSame($note,iterator_to_array($library->export($owner),false)[0]['note']);
        $boundary=str_repeat('🎮',2000);
        $this->assertSame($boundary,$library->save($owner,$game,$this->input('playing',false,$boundary))->note);
        $this->reject(ValidationException::class,fn()=>$library->save($owner,$game,$this->input('playing',false,$boundary.'🎮')));
        $this->assertSame($boundary,$library->find($owner,$game)->note);
        $this->assertNull($library->save($owner,$game,$this->input('completed',false,null))->note);
        $this->assertNull(DB::table('user_game_states')->where('id',$state->id)->value('note'));
        $this->assertSame($before,$session());
    }

    public function test_database_constraints_and_account_cascade(): void
    {
        config(['library.enabled'=>true]);
        $owner=ArchiveFixtures::account('library-fk-owner');
        $player=ArchiveFixtures::account('library-fk-player');
        $game=ArchiveFixtures::game($owner)['game'];
        $library=app(PersonalLibrary::class);
        $state=$library->save($player,$game,$this->input('completed'));
        $row=['user_id'=>$player->id,'game_id'=>$game,'status'=>'planned','favorite'=>0];
        $this->reject(QueryException::class,fn()=>DB::table('user_game_states')->insert($row));
        $this->reject(QueryException::class,fn()=>DB::table('user_game_states')->where('id',$state->id)->update(['status'=>'invalid']));
        $this->reject(QueryException::class,fn()=>DB::table('user_game_states')->where('id',$state->id)->update(['favorite'=>2]));
        $this->reject(QueryException::class,fn()=>DB::table('user_game_states')->insert(array_replace($row,['user_id'=>999999999])));
        $this->reject(QueryException::class,fn()=>DB::table('user_game_states')->insert(array_replace($row,['game_id'=>999999999])));
        DB::table('users')->where('id',$player->id)->delete();
        $this->assertDatabaseMissing('user_game_states',['id'=>$state->id]);
        $this->assertDatabaseHas('games',['id'=>$game]);
    }
}
