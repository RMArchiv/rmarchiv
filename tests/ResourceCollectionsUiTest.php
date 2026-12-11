<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceCollections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceCollectionsUiTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE='/library/resource-collections';

    private function privateResponse($response)
    {
        return $response->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeaderMissing('ETag')->assertHeaderMissing('Last-Modified');
    }

    public function test_native_collection_forms_are_private_localized_and_owner_scoped(): void
    {
        $a=ArchiveFixtures::account('resource-collection-ui-a');
        $b=ArchiveFixtures::account('resource-collection-ui-b','owner');
        $r=DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$b->id,'title'=>'Synthetic <b>resource</b>',
            'desc_md'=>'','desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/fixture',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $path='/resources/gfx/tiles/'.$r;
        $marker='data-resource-collection-memberships';
        $this->get($path)->assertOk()->assertDontSee($marker,false);
        $this->actingAs($a)->get(self::PAGE)->assertNotFound();
        $this->get($path)->assertOk()->assertDontSee($marker,false);
        config(['resource_library.collections_enabled'=>true]);
        $this->privateResponse($this->get('/resources'))->assertOk()->assertSee('data-resource-collections-nav',false);
        $this->privateResponse($this->get($path))->assertOk()->assertSee($marker,false);
        $this->privateResponse($this->get(self::PAGE))->assertOk()
            ->assertSee('data-resource-collection-create',false)->assertSee('data-resource-collections-empty',false)
            ->assertSee('name="generation" value="0"',false)->assertSee('name="_token"',false);
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->withSession(['_token'=>'synthetic-collection-ui-token']);
        $form=['_token'=>'synthetic-collection-ui-token','generation'=>'0'];
        $this->post(self::PAGE,['title'=>'Missing token','generation'=>'0'])->assertStatus(419);
        $this->assertDatabaseCount('user_resource_collections',0);
        $foreign=app(ResourceCollections::class)->create($b,'Unique foreign collection',0);
        $created=$this->privateResponse($this->post(self::PAGE,$form+['title'=>'Private 🎮 <b>A</b>']))->assertStatus(303);
        $id=DB::table('user_resource_collections')->where('user_id',$a->id)->value('id');
        $detail=self::PAGE.'/'.$id;
        $created->assertRedirect($detail);
        $this->privateResponse($this->get($detail))->assertOk()->assertSee('Private 🎮 &lt;b&gt;A&lt;/b&gt;',false)
            ->assertSee('role="status"',false)->assertSee('data-resource-collection-items-empty',false)
            ->assertSee('name="revision" value="0"',false)->assertDontSee('Unique foreign collection');
        $this->get($path)->assertOk()->assertSee('data-resource-collection-choice="'.$id.'"',false)
            ->assertDontSee('Unique foreign collection')->assertDontSee('data-resource-collection-choice="'.$foreign.'"',false)
            ->assertSee('name="value" value="1"',false);
        $item=$detail.'/items/'.$r;
        $this->privateResponse($this->post($item,$form+['value'=>'1']))->assertStatus(303)->assertRedirect($detail);
        $this->get($detail)->assertOk()->assertSee('data-resource-collection-item="'.$r.'"',false)
            ->assertSee('Synthetic &lt;b&gt;resource&lt;/b&gt;',false)->assertSee('name="revision" value="1"',false);
        $this->get($path)->assertOk()->assertSee('name="value" value="0"',false);
        $this->post($detail.'/rename',$form+['title'=>'Renamed','revision'=>'0'])->assertConflict();
        $this->post($detail.'/rename',$form+['title'=>'Renamed 🎮','revision'=>'1'])->assertStatus(303)->assertRedirect($detail);
        $this->get(self::PAGE)->assertOk()->assertSee('Renamed 🎮')->assertDontSee('Unique foreign collection');
        $this->actingAs($b)->get($detail)->assertNotFound();
        $this->get($path)->assertOk()->assertSee('Unique foreign collection')->assertDontSee('Renamed 🎮');
        $this->get(self::PAGE)->assertOk()->assertDontSee('Renamed 🎮');
        $this->actingAs($a);
        DB::table('resources')->where('id',$r)->update(['cat'=>'../invalid']);
        $this->get($detail)->assertOk()->assertSee(__('resource_favorites.unavailable',['id'=>$r]))
            ->assertDontSee('Synthetic &lt;b&gt;resource&lt;/b&gt;',false);
        $this->post($item,$form+['value'=>'0'])->assertStatus(303)->assertRedirect($detail);
        foreach (['de','en','es'] as $locale) {
            DB::table('user_settings')->where('user_id',$a->id)->update(['language'=>$locale]);
            $a->unsetRelation('settings');
            $this->actingAs($a)->get(self::PAGE)->assertOk()->assertSee(__('resource_collections.create',[],$locale));
            $this->get($detail)->assertOk()->assertSee(__('resource_collections.rename',[],$locale))
                ->assertSee(__('resource_collections.delete_hint',[],$locale));
        }
        $this->get($detail)->assertOk()->assertSee('name="confirm" value="1" required',false)
            ->assertSee('for="collection-delete-confirm"',false);
        foreach ([[],['confirm'=>'0'],['confirm'=>1],['confirm'=>['1']]] as $confirmation) {
            $this->privateResponse($this->post($detail.'/remove',$form+['revision'=>'3']+$confirmation))
                ->assertUnprocessable()->assertSee('data-resource-collection-error="422"',false);
            $this->assertDatabaseHas('user_resource_collections',['id'=>$id,'user_id'=>$a->id]);
        }
        $this->post($detail.'/remove',$form+['revision'=>'3','confirm'=>'1'])->assertStatus(303)->assertRedirect(self::PAGE);
        $this->assertDatabaseMissing('user_resource_collections',['id'=>$id]);
        $this->assertDatabaseHas('user_resource_collections',['id'=>$foreign,'user_id'=>$b->id]);
        $this->assertDatabaseHas('resources',['id'=>$r]);
        config(['resource_library.collections_enabled'=>false]);
        $this->get('/resources')->assertOk()->assertDontSee('data-resource-collections-nav',false);
        $this->get(self::PAGE)->assertNotFound();
    }

    public function test_qa_only_activation_is_visible_and_usable_only_by_allowlisted_account(): void
    {
        $qa=ArchiveFixtures::account('RMArchiv-QA');
        $other=ArchiveFixtures::account('resource-collections-not-qa');
        $resource=DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$qa->id,'title'=>'Synthetic QA-only collection resource',
            'desc_md'=>'','desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/fixture',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        config(['resource_library.collections_enabled'=>true,'resource_library.qa_only'=>true,
            'resource_library.qa_user_ids'=>[(int)$qa->id,(int)$other->id]]);

        $this->actingAs($qa)->get('/resources')->assertOk()->assertSee('data-resource-collections-nav',false);
        $this->get(self::PAGE)->assertOk();
        $this->get('/resources/gfx/tiles/'.$resource)->assertOk()->assertSee('data-resource-collection-memberships',false);

        $this->actingAs($other)->get('/resources')->assertOk()->assertDontSee('data-resource-collections-nav',false);
        $this->get(self::PAGE)->assertNotFound();
        $this->postJson(self::PAGE,['title'=>'Must stay unavailable','generation'=>'0'])->assertNotFound();
        $this->assertDatabaseCount('user_resource_collections',0);
        $this->assertDatabaseCount('user_resource_collection_items',0);

        config(['resource_library.qa_user_ids'=>[]]);
        $this->actingAs($qa)->get('/resources')->assertOk()->assertDontSee('data-resource-collections-nav',false);
        $this->get(self::PAGE)->assertNotFound();
    }
}
