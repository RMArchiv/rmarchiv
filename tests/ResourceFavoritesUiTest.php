<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceFavorites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceFavoritesUiTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE='/library/resource-favorites';

    private function resource($owner,string $title,string $category='tiles'): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>$category,'user_id'=>$owner->id,'title'=>$title,
            'desc_md'=>'','desc_html'=>'','content_type'=>'url',
            'content_path'=>'https://example.invalid/fixture','created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function privateResponse($response)
    {
        return $response->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeaderMissing('ETag')
            ->assertHeaderMissing('Last-Modified');
    }

    public function test_guest_catalog_page_remains_available_without_private_navigation(): void
    {
        $this->get('/resources')->assertOk()
            ->assertDontSee('data-resource-favorites-nav',false)
            ->assertDontSee('data-resource-collections-nav',false);
    }

    public function test_native_forms_and_private_list_are_owner_scoped_and_flag_guarded(): void
    {
        $a=ArchiveFixtures::account('resource-ui-a');
        $b=ArchiveFixtures::account('resource-ui-b','owner');
        $id=$this->resource($a,'Synthetic <b>A</b>');
        $other=$this->resource($b,'Unique foreign favorite');
        $invalid=$this->resource($a,'Unsafe category title','../bad');
        $detail='/resources/gfx/tiles/'.$id;
        $marker='data-resource-favorite-form';
        $this->get($detail)->assertOk()->assertDontSee($marker,false);
        $this->actingAs($a)->get($detail)->assertOk()->assertDontSee($marker,false);
        $this->get(self::PAGE)->assertNotFound();
        config(['resource_library.enabled'=>true]);
        $this->privateResponse($this->get($detail))->assertOk()->assertSee($marker,false)
            ->assertSee('data-resource-favorite-state="unsaved"',false)
            ->assertSee('name="generation" value="0"',false)
            ->assertSee('name="_token"',false)->assertSee('Add Synthetic &lt;b&gt;A&lt;/b&gt; to favorites',false);
        $this->privateResponse($this->get(self::PAGE))->assertOk()->assertSee('data-resource-favorites-empty',false);
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->withSession(['_token'=>'synthetic-native-token']);
        $this->post(self::PAGE.'/'.$id,['value'=>'1','generation'=>'0'])->assertStatus(419);
        $this->assertDatabaseCount('user_resource_favorites',0);
        $form=['_token'=>'synthetic-native-token','generation'=>'0','value'=>'1'];
        $this->privateResponse($this->post(self::PAGE.'/'.$id,$form))->assertStatus(303)->assertRedirect(self::PAGE);
        $this->get(self::PAGE)->assertOk()->assertSee('Favorites updated.')->assertSee('role="status"',false)
            ->assertSee('data-resource-favorite-row="'.$id.'"',false)->assertSee('Synthetic &lt;b&gt;A&lt;/b&gt;',false)
            ->assertDontSee('Unique foreign favorite')->assertSee('href="'.url($detail).'"',false);
        $this->get($detail)->assertOk()->assertSee('data-resource-favorite-state="saved"',false);
        app(ResourceFavorites::class)->add($b,$other,0);
        $this->postJson(self::PAGE.'/'.$invalid,$form)->assertNotFound();
        // Historical relationship from before the canonical identity gate.
        DB::table('user_resource_favorites')->insert(['user_id'=>$a->id,'resource_id'=>$invalid,'created_at'=>now()]);
        $this->get(self::PAGE)->assertOk()->assertSee('Resource #'.$invalid.' unavailable')->assertDontSee('Unsafe category title')
            ->assertSee('data-resource-favorite-form="'.$invalid.'"',false);
        $this->actingAs($b)->get(self::PAGE)->assertOk()->assertSee('Unique foreign favorite')
            ->assertDontSee('data-resource-favorite-row="'.$id.'"',false);
        $this->get($detail)->assertOk()->assertSee('data-resource-favorite-state="unsaved"',false);
        $this->actingAs($a);
        $this->post(self::PAGE.'/'.$id,array_replace($form,['value'=>'0']))->assertStatus(303);
        $this->post(self::PAGE.'/'.$invalid,array_replace($form,['value'=>'0']))->assertStatus(303);
        $this->get(self::PAGE)->assertOk()->assertSee('data-resource-favorites-empty',false);
        $this->assertDatabaseCount('user_resource_favorites',1);
        $this->assertDatabaseHas('user_resource_favorites',['user_id'=>$b->id,'resource_id'=>$other]);
        foreach (['de','en','es'] as $locale) {
            DB::table('user_settings')->where('user_id',$a->id)->update(['language'=>$locale]);
            $a->unsetRelation('settings');
            $this->actingAs($a)->get(self::PAGE)->assertOk()->assertSee(__('resource_favorites.title',[],$locale));
            $this->get($detail)->assertOk()->assertSee(__('resource_favorites.add',[],$locale));
        }
        config(['resource_library.enabled'=>false]);
        $this->get($detail)->assertOk()->assertDontSee($marker,false);
        $this->get('/resources')->assertOk()->assertDontSee('data-resource-favorites-nav',false);
        $this->get(self::PAGE)->assertNotFound();
    }

    public function test_qa_only_activation_is_visible_and_usable_only_by_allowlisted_account(): void
    {
        $qa=ArchiveFixtures::account('RMArchiv-QA');
        $other=ArchiveFixtures::account('resource-ui-not-qa');
        $resource=$this->resource($qa,'Synthetic QA-only favorite');
        config(['resource_library.enabled'=>true,'resource_library.qa_only'=>true,
            'resource_library.qa_user_ids'=>[(int)$qa->id,(int)$other->id]]);

        $this->actingAs($qa)->get('/resources')->assertOk()->assertSee('data-resource-favorites-nav',false);
        $this->get(self::PAGE)->assertOk();
        $this->get('/resources/gfx/tiles/'.$resource)->assertOk()->assertSee('data-resource-favorite-form',false);

        $this->actingAs($other)->get('/resources')->assertOk()->assertDontSee('data-resource-favorites-nav',false);
        $this->get(self::PAGE)->assertNotFound();
        $this->postJson(self::PAGE.'/'.$resource,['value'=>'1','generation'=>'0'])->assertNotFound();
        $this->assertDatabaseCount('user_resource_favorites',0);

        config(['resource_library.qa_user_ids'=>[]]);
        $this->actingAs($qa)->get('/resources')->assertOk()->assertDontSee('data-resource-favorites-nav',false);
        $this->get(self::PAGE)->assertNotFound();
    }
}
