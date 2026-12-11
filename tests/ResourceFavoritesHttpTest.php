<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use App\Services\PlaytimeGeneration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceFavoritesHttpTest extends TestCase
{
    use RefreshDatabase;

    private const PATH='/library/resource-favorites';

    private function resource(User $owner): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$owner->id,'title'=>'Synthetic HTTP favorite',
            'desc_md'=>'','desc_html'=>'','content_type'=>'url',
            'content_path'=>'https://example.invalid/fixture','created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function headers($response)
    {
        return $response->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeader('Referrer-Policy','no-referrer')
            ->assertHeaderMissing('ETag')->assertHeaderMissing('Last-Modified');
    }

    public function test_private_explicit_state_strict_input_and_erasure_fence(): void
    {
        $a=ArchiveFixtures::account('resource-http-a');
        $b=ArchiveFixtures::account('resource-http-b','owner');
        $id=$this->resource($a);
        $other=$this->resource($b);
        $path=self::PATH.'/'.$id;
        $data=['value'=>'1','generation'=>'0'];
        $this->headers($this->getJson(self::PATH))->assertUnauthorized();
        $this->headers($this->postJson($path,$data))->assertUnauthorized();
        $this->actingAs($a);
        $this->headers($this->getJson(self::PATH))->assertNotFound();
        $this->headers($this->postJson($path,$data))->assertNotFound();
        config(['resource_library.enabled'=>true]);
        $this->headers($this->getJson(self::PATH))->assertOk()->assertExactJson([
            'generation'=>'0','page'=>1,'total'=>0,'per_page'=>25,'favorites'=>[],
        ]);
        $this->headers($this->head(self::PATH))->assertOk();
        $this->headers($this->getJson($path))->assertStatus(405);
        foreach (['?page=0','?page=01','?page[]=1','?page=100001','?user_id='.$b->id] as $query) {
            $this->headers($this->getJson(self::PATH.$query))->assertUnprocessable();
        }
        foreach ([['value'=>true,'generation'=>'0'],['value'=>'1'],['value'=>'1','generation'=>0],
            ['value'=>'1','generation'=>'00'],['value'=>'1','generation'=>'9223372036854775808'],
            $data+['user_id'=>$b->id],$data+['return_to'=>'https://example.invalid']] as $bad) {
            $this->headers($this->postJson($path,$bad))->assertUnprocessable();
        }
        $this->headers($this->postJson($path.'?value=1',$data))->assertUnprocessable();
        $this->headers($this->postJson(self::PATH.'/4294967296',$data))->assertUnprocessable();
        $this->headers($this->postJson(self::PATH.'/4294967295',$data))->assertNotFound();
        $this->assertDatabaseCount('user_resource_favorites',0);

        // Enforce actual CSRF token validation, including a same-origin request.
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->withSession(['_token'=>'synthetic-favorite-token']);
        $this->headers($this->postJson($path,$data,['Sec-Fetch-Site'=>'same-origin']))->assertStatus(419);
        $this->withHeader('X-CSRF-TOKEN','synthetic-favorite-token');
        $this->headers($this->postJson($path,$data))->assertOk()->assertExactJson(['resource_id'=>$id,'favorite'=>true]);
        $stamp=DB::table('user_resource_favorites')->where('user_id',$a->id)->value('created_at');
        $this->postJson($path,$data)->assertOk();
        $this->assertDatabaseCount('user_resource_favorites',1);
        $this->assertSame($stamp,DB::table('user_resource_favorites')->where('user_id',$a->id)->value('created_at'));
        $this->actingAs($b);
        $this->headers($this->getJson(self::PATH))->assertOk()->assertJsonPath('favorites',[]);
        $this->postJson($path,['value'=>'0','generation'=>'0'])->assertOk();
        $this->assertDatabaseHas('user_resource_favorites',['user_id'=>$a->id,'resource_id'=>$id]);
        $this->postJson(self::PATH.'/'.$other,$data)->assertOk();
        $this->headers($this->getJson(self::PATH))->assertOk()->assertJsonPath('favorites.0.resource_id',$other)->assertJsonCount(1,'favorites');
        $this->actingAs($a);
        $this->headers($this->getJson(self::PATH))->assertOk()->assertJsonPath('favorites.0.resource_id',$id)->assertJsonCount(1,'favorites');
        $this->headers($this->getJson(self::PATH.'?page=2'))->assertOk()->assertJsonPath('favorites',[]);
        // Simulate the shared P04 generation advance under its actual user lock.
        DB::transaction(function () use ($a) {
            $fresh=User::query()->lockForUpdate()->findOrFail($a->id);
            app(PlaytimeGeneration::class)->advance($fresh,0);
            DB::table('user_resource_favorites')->where('user_id',$a->id)->delete();
        });
        $this->headers($this->postJson($path,$data))->assertConflict();
        $this->headers($this->postJson($path,['value'=>'0','generation'=>'0']))->assertConflict();
        $this->assertDatabaseMissing('user_resource_favorites',['user_id'=>$a->id]);
        $this->getJson(self::PATH)->assertJsonPath('generation','1');
        $this->postJson($path,['value'=>'1','generation'=>'1'])->assertOk();
        $this->postJson($path,['value'=>'0','generation'=>'1'])->assertOk();
        $this->assertDatabaseCount('user_resource_favorites',1);
        $this->assertDatabaseHas('user_resource_favorites',['user_id'=>$b->id,'resource_id'=>$other]);
        // Feature flag alone cannot authorize a non-testing runtime.
        $env=app()->environment();
        try {
            app()->instance('env','production');
            $this->headers($this->getJson(self::PATH))->assertNotFound();
            $this->headers($this->postJson($path,['value'=>'1','generation'=>'1']))->assertNotFound();
        } finally {app()->instance('env',$env);}
        DB::table('users')->where('id',$a->id)->update(['banned_at'=>now()]);
        $this->headers($this->getJson(self::PATH))->assertForbidden();
        $this->headers($this->postJson($path,['value'=>'1','generation'=>'1']))->assertForbidden();
        $this->assertDatabaseCount('user_resource_favorites',1);
    }

    public function test_bounded_pages_and_independent_write_throttle(): void
    {
        config(['resource_library.enabled'=>true]);
        $a=ArchiveFixtures::account('resource-http-pages-a');
        $b=ArchiveFixtures::account('resource-http-pages-b');
        $service=app(\App\Services\ResourceFavorites::class);
        $ids=[];
        for ($i=0;$i<26;$i++) {
            $id=$this->resource($a);
            $ids[]=$id;
            $service->add($a,$id,0);
        }
        $this->actingAs($a);
        $one=$this->headers($this->getJson(self::PATH))->assertOk()->assertJsonPath('total',26)->assertJsonCount(25,'favorites')->json('favorites');
        $this->assertSame(array_slice(array_reverse($ids),0,25),array_column($one,'resource_id'));
        $two=$this->headers($this->getJson(self::PATH.'?page=2'))->assertOk()->assertJsonPath('total',26)->assertJsonCount(1,'favorites')->json('favorites');
        $this->assertSame([$ids[0]],array_column($two,'resource_id'));
        $path=self::PATH.'/'.$ids[0];
        $data=['value'=>'1','generation'=>'0'];
        for ($i=0;$i<30;$i++) $this->postJson($path,$data)->assertOk();
        $this->headers($this->postJson($path,['value'=>'0','generation'=>'0']))->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertDatabaseCount('user_resource_favorites',26);
        $this->actingAs($b)->postJson($path,$data)->assertOk();
        $this->assertDatabaseCount('user_resource_favorites',27);
        $this->headers($this->getJson(self::PATH))->assertOk()->assertJsonPath('total',1);
    }
}
