<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceCollections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\ArchiveFixtures;

final class ResourceCollectionNativeErrorTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE='/library/resource-collections';
    private const MARKER='private-synthetic-payload';

    private function error($response,int $status,string $locale)
    {
        return $response->assertStatus($status)->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeaderMissing('ETag')->assertHeaderMissing('Last-Modified')
            ->assertSee('data-resource-collection-error="'.$status.'"',false)
            ->assertSee('lang="'.$locale.'"',false)
            ->assertSee(__('resource_collections.error_'.($status===503?'other':$status),[],$locale))
            ->assertDontSee(self::MARKER)->assertDontSee('https://example.invalid');
    }

    public function test_native_recovery_no_reflected_data_and_confirmed_delete(): void
    {
        config(['resource_library.collections_enabled'=>true]);
        $a=ArchiveFixtures::account('native-errors-a');
        $b=ArchiveFixtures::account('native-errors-b','owner');
        $service=app(ResourceCollections::class);
        $id=$service->create($a,self::MARKER,0);
        $foreign=$service->create($b,self::MARKER.' foreign',0);
        $detail=self::PAGE.'/'.$id;
        $this->error($this->get(self::PAGE.'?q='.self::MARKER,['Accept-Language'=>'en']),401,'en')->assertSee('/login',false);
        $this->actingAs($a);
        foreach (['de','en','es'] as $locale) {
            DB::table('user_settings')->where('user_id',$a->id)->update(['language'=>$locale]);
            $a->unsetRelation('settings');
            $this->actingAs($a);
            $this->error($this->get(self::PAGE.'/'.$foreign),404,$locale);
            $this->error($this->post($detail.'/rename',['title'=>self::MARKER,'revision'=>'1','generation'=>'0']),409,$locale)
                ->assertSee('href="'.self::PAGE.'"',false);
            $this->error($this->post($detail.'/remove',['revision'=>'0','generation'=>'0','confirm'=>'0']),422,$locale);
            $this->error($this->post(self::PAGE.'?return_to=https://example.invalid',['title'=>self::MARKER,'generation'=>'0']),422,$locale);
        }
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->withSession(['_token'=>'synthetic-native-error-token']);
        foreach (['de','en','es'] as $locale) {
            $this->error($this->post($detail.'/remove',['revision'=>'0','generation'=>'0','confirm'=>'1','_token'=>self::MARKER],['Accept-Language'=>$locale]),419,$locale);
        }
        $this->withHeader('X-CSRF-TOKEN','synthetic-native-error-token');
        $this->error($this->get($detail.'/remove',['Accept-Language'=>'de']),405,'de')->assertHeader('Allow');
        $this->assertDatabaseCount('user_resource_collections',2);
        // Existing JSON removal contract is still explicit and unchanged.
        $this->postJson($detail.'/remove',['revision'=>'0','generation'=>'0','confirm'=>'1'])
            ->assertUnprocessable()->assertExactJson(['message'=>'Resource collections request rejected.']);
        $this->post($detail.'/remove',['revision'=>'0','generation'=>'0','confirm'=>'1'])->assertStatus(303)->assertRedirect(self::PAGE);
        $this->assertDatabaseMissing('user_resource_collections',['id'=>$id]);
        $this->assertDatabaseHas('user_resource_collections',['id'=>$foreign,'user_id'=>$b->id]);
    }

    public function test_throttle_and_unexpected_failure_are_private_and_recoverable(): void
    {
        config(['resource_library.collections_enabled'=>true]);
        $a=ArchiveFixtures::account('native-errors-throttle');
        $id=app(ResourceCollections::class)->create($a,'Quota',0);
        $detail=self::PAGE.'/'.$id;
        $this->actingAs($a);
        for ($i=0;$i<30;$i++) {
            $this->post($detail.'/rename',['title'=>'Quota','revision'=>'0','generation'=>'0'])->assertStatus(303);
        }
        $this->error($this->post($detail.'/remove',['revision'=>'0','generation'=>'0','confirm'=>'1'],['Accept-Language'=>'en']),429,'en')
            ->assertHeader('Retry-After');
        $this->assertDatabaseHas('user_resource_collections',['id'=>$id]);
        $handler=app(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        $original=app('request');
        $request=Request::create($detail.'?secret='.self::MARKER,'GET',[],[],[],['HTTP_ACCEPT'=>'text/html']);
        Log::spy();
        try {
            app()->instance('request',$request);
            $exception=new \RuntimeException(self::MARKER);
            $handler->report($exception);
            $response=$handler->render($request,$exception);
            $this->assertSame(503,$response->getStatusCode());
            $this->assertSame('no-store, private',$response->headers->get('Cache-Control'));
            $this->assertStringContainsString('data-resource-collection-error="503"',$response->getContent());
            $this->assertStringNotContainsString(self::MARKER,$response->getContent());
            Log::shouldNotHaveReceived('error');
        } finally {app()->instance('request',$original);}
    }
}
