<?php

declare(strict_types=1);

namespace Tests;

use App\Services\CollectionItems;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class CollectionItemsTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_preserves_legacy_rows_and_hidden_games_and_api_order(): void
    {
        $owner=ArchiveFixtures::account('collection-order-owner');
        $other=ArchiveFixtures::account('collection-order-other','admin');
        $a=ArchiveFixtures::game($owner)['game'];
        $b=ArchiveFixtures::game($owner)['game'];
        $hidden=ArchiveFixtures::game($owner,true)['game'];
        $c=ArchiveFixtures::game($owner)['game'];
        $id=DB::table('user_lists')->insertGetId(['user_id'=>$owner->id,'title'=>'Order fixture','desc_md'=>'Fixture','desc_html'=>'Fixture','is_public'=>1,'created_at'=>now(),'updated_at'=>now()]);
        $add=fn($game,$type='game')=>DB::table('user_list_items')->insertGetId(['list_id'=>$id,'content_id'=>$game,'content_type'=>$type,'user_id'=>$owner->id,'created_at'=>now(),'updated_at'=>now()]);
        $first=$add($c);
        $hiddenRow=$add($hidden);
        $second=$add($a);
        $duplicate=$add($c);
        $nonGame=$add($b,'other');
        $third=$add($b);
        $path='/lists/'.$owner->id.'/show/'.$id;
        $before=DB::table('user_list_items')->whereIn('id',[$hiddenRow,$nonGame])->orderBy('id')->get()->toJson();
        $revision=CollectionItems::revision([$c,$a,$b]);
        $this->actingAs($owner)->get($path)->assertOk()->assertViewHas('games',fn($games)=>$games->pluck('id')->all()===[$c,$a,$b])->assertDontSee('data-catalog-game="'.$hidden.'"',false);
        $move='/lists/'.$id.'/move/'.$a;
        $this->post($move,['direction'=>'up','revision'=>$revision])->assertRedirect($path);
        $this->get($path)->assertOk()->assertViewHas('games',fn($games)=>$games->pluck('id')->all()===[$a,$c,$b]);
        $this->assertSame($before,DB::table('user_list_items')->whereIn('id',[$hiddenRow,$nonGame])->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('user_list_items',6);
        $this->assertDatabaseHas('user_list_items',['id'=>$first,'position'=>$second]);
        $this->assertDatabaseHas('user_list_items',['id'=>$duplicate,'position'=>$second]);
        $this->assertDatabaseHas('user_list_items',['id'=>$second,'position'=>$first]);
        $this->getJson('/api/v3/lists/'.$id)->assertOk()->assertJsonPath('data.items.0.content_id',$a)->assertJsonPath('data.items.1.content_id',$c)->assertJsonPath('data.items.2.content_id',$c)->assertJsonPath('data.items.3.content_id',$b);
        $this->postJson($move,['direction'=>'up','revision'=>$revision])->assertStatus(409);
        $fresh=CollectionItems::revision([$a,$c,$b]);
        $this->postJson($move,['direction'=>'up','revision'=>$fresh])->assertUnprocessable();
        $this->postJson('/lists/'.$id.'/move/'.$hidden,['direction'=>'down','revision'=>$fresh])->assertNotFound();
        $this->actingAs($other)->postJson($move,['direction'=>'down','revision'=>$fresh])->assertForbidden();
        $this->actingAs($owner)->post('/lists/'.$id.'/visibility',['visibility'=>'private'])->assertRedirect();
        $this->actingAs($other)->postJson($move,['direction'=>'down','revision'=>$fresh])->assertNotFound();
        $this->assertDatabaseCount('user_list_items',6);
    }

    public function test_move_requires_authentication_and_real_csrf(): void
    {
        $owner=ArchiveFixtures::account('collection-order-csrf');
        $banned=ArchiveFixtures::account('collection-order-banned','member',true);
        $a=ArchiveFixtures::game($owner)['game'];
        $b=ArchiveFixtures::game($owner)['game'];
        $id=DB::table('user_lists')->insertGetId(['user_id'=>$owner->id,'title'=>'CSRF fixture','desc_md'=>'Fixture','desc_html'=>'Fixture','is_public'=>0,'created_at'=>now(),'updated_at'=>now()]);
        $service=app(CollectionItems::class);
        $service->add($owner,$id,$a);
        $service->add($owner,$id,$b);
        $path='/lists/'.$id.'/move/'.$b;
        $input=['direction'=>'up','revision'=>CollectionItems::revision([$a,$b])];
        $this->postJson($path,$input)->assertUnauthorized();
        $this->actingAs($banned)->postJson($path,$input)->assertForbidden();
        $this->actingAs($owner)->withSession(['_token'=>'fixture-csrf-token']);
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests(){return false;}
        });
        $this->postJson($path,$input)->assertStatus(419);
        $this->postJson($path,$input+['_token'=>'wrong'])->assertStatus(419);
        $this->assertSame(0,DB::table('user_list_items')->where('list_id',$id)->whereNotNull('position')->count());
        $this->post($path,$input+['_token'=>'fixture-csrf-token'])->assertRedirect();
        $this->assertSame([$b,$a],CollectionItems::ordered(DB::table('user_list_items')->where('list_id',$id))->pluck('content_id')->map(fn($id)=>(int)$id)->all());
    }

    public function test_shared_web_api_add_and_remove_preserve_ids_and_block_foreign_items(): void
    {
        $owner=ArchiveFixtures::account('collection-add-owner');
        $a=ArchiveFixtures::game($owner)['game'];
        $b=ArchiveFixtures::game($owner)['game'];
        $hidden=ArchiveFixtures::game($owner,true)['game'];
        $make=fn()=>DB::table('user_lists')->insertGetId(['user_id'=>$owner->id,'title'=>'Fixture','desc_md'=>'Fixture','desc_html'=>'Fixture','is_public'=>0,'created_at'=>now(),'updated_at'=>now()]);
        $id=$make();$other=$make();
        $this->actingAs($owner)->post('/lists/'.$id.'/add_game/'.$a)->assertRedirect();
        $item=DB::table('user_list_items')->where('list_id',$id)->first();
        $this->post('/lists/'.$id.'/add_game/'.$a)->assertRedirect();
        DB::table('users')->where('id',$owner->id)->update(['api_token'=>hash('sha256','fixture-collection-order')]);
        $headers=['Authorization'=>'Bearer fixture-collection-order'];
        $api='/api/v3/users/me/lists/'.$id.'/items';
        $this->putJson('/api/v3/users/me/lists/'.$id,['title'=>'New fixture'],$headers)->assertOk();
        $this->postJson($api,['game_id'=>$a],$headers)->assertOk();
        $this->assertEquals($item,DB::table('user_list_items')->where('list_id',$id)->first());
        $this->postJson($api,['game_id'=>$b],$headers)->assertOk();
        $this->postJson($api,['game_id'=>$hidden],$headers)->assertNotFound();
        $this->post('/lists/'.$other.'/add_game/'.$a)->assertRedirect();
        $foreign=DB::table('user_list_items')->where('list_id',$other)->value('id');
        $this->deleteJson($api.'/'.$foreign,[],$headers)->assertNotFound();
        $this->assertDatabaseCount('user_list_items',3);
        $this->deleteJson($api.'/'.$item->id,[],$headers)->assertOk();
        $this->post('/lists/'.$id.'/delete/game/'.$b)->assertRedirect();
        $this->assertDatabaseCount('user_list_items',1);
        $this->assertDatabaseHas('games',['id'=>$a]);
        $this->assertDatabaseHas('games',['id'=>$b]);
    }
}
