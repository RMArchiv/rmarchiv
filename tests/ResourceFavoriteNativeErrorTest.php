<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PlaytimeGeneration;
use App\Services\ResourceFavorites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\ArchiveFixtures;

final class ResourceFavoriteNativeErrorTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE='/library/resource-favorites';
    private const MARKER='private-synthetic-favorite-payload';

    private function error($response,int $status,string $locale)
    {
        return $response->assertStatus($status)->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeaderMissing('ETag')->assertHeaderMissing('Last-Modified')
            ->assertSee('data-resource-favorite-error="'.$status.'"',false)
            ->assertSee('lang="'.$locale.'"',false)
            ->assertSee(__('resource_favorites.error_'.($status===503?'other':$status),[],$locale))
            ->assertDontSee(self::MARKER)->assertDontSee('https://example.invalid');
    }

    private function resource($owner): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$owner->id,'title'=>self::MARKER,
            'desc_md'=>'','desc_html'=>'','content_type'=>'url',
            'content_path'=>'https://example.invalid/fixture','created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    public function test_native_errors_preserve_privacy_and_json_contract(): void
    {
        config(['resource_library.enabled'=>true]);
        $a=ArchiveFixtures::account('favorite-native-error-a');
        $b=ArchiveFixtures::account('favorite-native-error-b','owner');
        $id=$this->resource($a);
        $service=app(ResourceFavorites::class);
        $service->add($a,$id,0);
        $service->add($b,$id,0);
        $path=self::PAGE.'/'.$id;
        $this->error($this->get(self::PAGE.'?q='.self::MARKER,['Accept-Language'=>'en']),401,'en')->assertSee('/login',false);
        $this->actingAs($a);
        DB::transaction(function () use ($a) {
            DB::table('users')->where('id',$a->id)->lockForUpdate()->first();
            app(PlaytimeGeneration::class)->advance($a,0);
        });
        foreach (['de','en','es'] as $locale) {
            DB::table('user_settings')->where('user_id',$a->id)->update(['language'=>$locale]);
            $a->unsetRelation('settings');
            $this->actingAs($a);
            $this->error($this->post($path,['value'=>'0','generation'=>'0']),409,$locale)
                ->assertSee('href="'.self::PAGE.'"',false);
            $this->error($this->post($path,['value'=>self::MARKER,'generation'=>'1']),422,$locale);
            $this->error($this->post($path.'?return_to=https://example.invalid',['value'=>'0','generation'=>'1']),422,$locale);
            $this->error($this->post(self::PAGE.'/4294967295',['value'=>'1','generation'=>'1']),404,$locale);
        }
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->withSession(['_token'=>'synthetic-favorite-native-error-token']);
        foreach (['de','en','es'] as $locale) {
            $this->error($this->post($path,['value'=>'0','generation'=>'1','_token'=>self::MARKER],['Accept-Language'=>$locale]),419,$locale);
        }
        $this->withHeader('X-CSRF-TOKEN','synthetic-favorite-native-error-token');
        $this->error($this->get($path,['Accept-Language'=>'de']),405,'de')->assertHeader('Allow');
        $this->postJson($path,['value'=>'0','generation'=>'0'])->assertConflict()
            ->assertExactJson(['message'=>'Resource favorites request rejected.']);
        $this->assertDatabaseCount('user_resource_favorites',2);
        $this->post($path,['value'=>'0','generation'=>'1'])->assertStatus(303)->assertRedirect(self::PAGE);
        $this->assertDatabaseMissing('user_resource_favorites',['user_id'=>$a->id]);
        $this->assertDatabaseHas('user_resource_favorites',['user_id'=>$b->id,'resource_id'=>$id]);
        $this->assertDatabaseHas('resources',['id'=>$id]);
    }

    public function test_throttle_and_unexpected_failure_are_private(): void
    {
        config(['resource_library.enabled'=>true]);
        $a=ArchiveFixtures::account('favorite-native-error-throttle');
        $id=$this->resource($a);
        $path=self::PAGE.'/'.$id;
        $this->actingAs($a);
        for ($i=0;$i<30;$i++) $this->post($path,['value'=>'1','generation'=>'0'])->assertStatus(303);
        $this->error($this->post($path,['value'=>'0','generation'=>'0'],['Accept-Language'=>'en']),429,'en')->assertHeader('Retry-After');
        $this->assertDatabaseHas('user_resource_favorites',['user_id'=>$a->id,'resource_id'=>$id]);
        $handler=app(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        $original=app('request');
        $request=Request::create($path.'?secret='.self::MARKER,'GET',[],[],[],['HTTP_ACCEPT'=>'text/html']);
        Log::spy();
        try {
            app()->instance('request',$request);
            $exception=new \RuntimeException(self::MARKER);
            $handler->report($exception);
            $response=$handler->render($request,$exception);
            $this->assertSame(503,$response->getStatusCode());
            $this->assertSame('no-store, private',$response->headers->get('Cache-Control'));
            $this->assertStringContainsString('data-resource-favorite-error="503"',$response->getContent());
            $this->assertStringNotContainsString(self::MARKER,$response->getContent());
            Log::shouldNotHaveReceived('error');
        } finally {app()->instance('request',$original);}
    }
}
