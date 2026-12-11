<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceFavorites;
use App\Support\ResourceFavoriteVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\ArchiveFixtures;

final class ResourceFavoriteVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function privateResponse($response)
    {
        return $response->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeaderMissing('ETag')
            ->assertHeaderMissing('Last-Modified');
    }

    public function test_visibility_change_does_not_expose_metadata_or_grant_delivery(): void
    {
        config(['resource_library.enabled'=>true]);
        $a=ArchiveFixtures::account('favorite-visibility-a');
        $b=ArchiveFixtures::account('favorite-visibility-b','owner');
        $resource=DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$b->id,'title'=>'Synthetic candidate private marker',
            'desc_md'=>'','desc_html'=>'','content_type'=>'archive',
            'content_path'=>'resources/nonexistent-favorite-visibility.zip','created_at'=>now(),'updated_at'=>now(),
        ]);
        $path='/resources/gfx/tiles/'.$resource;
        $list='/library/resource-favorites';
        $form=['value'=>'1','generation'=>'0'];
        $this->privateResponse($this->get($path))->assertOk()->assertDontSee('data-resource-favorite-form',false);
        $this->privateResponse($this->get('/resources'))->assertOk()->assertDontSee('data-resource-favorites-nav',false);
        $this->actingAs($a);
        $this->privateResponse($this->get($path))->assertOk()->assertSee('data-resource-favorite-state="unsaved"',false);
        $this->privateResponse($this->get('/resources'))->assertOk()->assertSee('data-resource-favorites-nav',false);
        $this->privateResponse($this->postJson($list.'/'.$resource,$form))->assertOk();
        $this->privateResponse($this->get($path))->assertOk()->assertSee('data-resource-favorite-state="saved"',false);
        $this->get('/storage/resources/nonexistent-favorite-visibility.zip')->assertNotFound();
        $this->get('/storage/resource-preview/'.$resource.'/480')->assertNotFound();
        $this->actingAs($b);
        $this->privateResponse($this->get($path))->assertOk()->assertSee('data-resource-favorite-state="unsaved"',false);
        $this->getJson($list)->assertJsonPath('favorites',[]);
        $this->postJson($list.'/'.$resource,$form)->assertOk();
        // Simulate catalog metadata change after both accounts saved it.
        DB::table('resources')->where('id',$resource)->update(['cat'=>'../unaddressable']);
        $this->privateResponse($this->getJson($path))->assertNotFound();
        $this->privateResponse($this->postJson($list.'/'.$resource,$form))->assertNotFound();
        $this->actingAs($a);
        $this->privateResponse($this->get($list))->assertOk()
            ->assertSee('Resource #'.$resource.' unavailable')->assertDontSee('Synthetic candidate private marker')
            ->assertDontSee('/unaddressable',false);
        $this->getJson($list)->assertJsonPath('favorites.0.resource_id',$resource);
        $export=iterator_to_array(app(ResourceFavorites::class)->export($a));
        $this->assertSame([$resource],array_column($export,'resource_id'));
        $this->postJson($list.'/'.$resource,['value'=>'0','generation'=>'0'])->assertOk();
        $this->assertDatabaseMissing('user_resource_favorites',['user_id'=>$a->id]);
        $this->assertDatabaseHas('user_resource_favorites',['user_id'=>$b->id,'resource_id'=>$resource]);
        foreach (['../bad','a/b','a%2fb','a?b','a#b',''] as $cat) {
            $this->assertFalse(ResourceFavoriteVisibility::linkable((object)['type'=>'gfx','cat'=>$cat]));
        }
        foreach (['gfx','sfx','scripts','tools'] as $type) {
            $this->assertTrue(ResourceFavoriteVisibility::linkable((object)['type'=>$type,'cat'=>'legacy-Category_1']));
        }
        $this->assertFalse(ResourceFavoriteVisibility::linkable((object)['type'=>'unknown','cat'=>'tiles']));
        $this->assertFalse(ResourceFavoriteVisibility::linkable(null));
    }

    public function test_private_error_reporting_and_headers_are_payload_free(): void
    {
        $handler=app(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        $original=app('request');
        $error=new \RuntimeException('synthetic-sensitive-favorite-state');
        Log::spy();
        try {
            foreach ([['/library/resource-favorites/1',false],['/resources/gfx/tiles/1',true],['/resources',true]] as [$url,$enabled]) {
                config(['resource_library.enabled'=>$enabled]);
                $request=Request::create($url.'?secret=synthetic-sensitive-query');
                app()->instance('request',$request);
                $handler->report($error);
                $response=$handler->render($request,$error);
                $this->assertSame(503,$response->getStatusCode());
                $this->assertSame('no-store, private',$response->headers->get('Cache-Control'));
                $this->assertSame('no-referrer',$response->headers->get('Referrer-Policy'));
                $this->assertStringNotContainsString('synthetic-sensitive',$response->getContent());
            }
            Log::shouldNotHaveReceived('error');
            config(['resource_library.enabled'=>false]);
            $this->assertFalse(ResourceFavoriteVisibility::privateResponse(Request::create('/resources')));
            $this->assertFalse(ResourceFavoriteVisibility::privateResponse(Request::create('/api/v3/resources')));
            $this->assertTrue(ResourceFavoriteVisibility::privateResponse(Request::create('/library/resource-favorites')));
        } finally {app()->instance('request',$original);}
    }
}
