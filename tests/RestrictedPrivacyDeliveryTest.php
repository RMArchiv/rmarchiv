<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use App\Services\PrivacyDeliveryStore;
use App\Services\RestrictedPrivacyExport;
use App\Services\PersonalLibrary;
use App\Services\ManualPlaytime;
use App\Services\P04Privacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ArchiveFixtures;

final class RestrictedPrivacyDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $a;
    private User $b;
    private string $ownerPassword;
    private array $favoriteIds=[];
    private array $collectionIds=[];

    protected function setUp(): void
    {
        if (getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1') {
            $this->markTestSkipped('Restricted delivery uses disposable CI tmpfs and accounts.');
        }
        parent::setUp();
        config(['privacy_delivery.enabled'=>true,'library.enabled'=>true,'playtime.enabled'=>true]);
        $this->owner=ArchiveFixtures::account('ci-privacy-delivery-owner','owner');
        $this->ownerPassword=bin2hex(random_bytes(24));
        DB::table('users')->where('id',$this->owner->id)->update(['password'=>Hash::make($this->ownerPassword)]);
        $this->owner->refresh();
        $this->a=ArchiveFixtures::account('ci-privacy-delivery-a');
        $this->b=ArchiveFixtures::account('ci-privacy-delivery-b');
        $game=ArchiveFixtures::game($this->owner);
        foreach ([$this->a,$this->b] as $i=>$actor) {
            app(PersonalLibrary::class)->save($actor,$game['game'],['status'=>'playing','favorite'=>true,'note'=>'synthetic-delivery-'.$i]);
            app(ManualPlaytime::class)->replace($actor,$game['game'],['seconds'=>101+$i,'revision'=>0],0);
            ArchiveFixtures::savegame($actor,$game['file']);
            $this->favoriteIds[]=DB::table('resources')->insertGetId([
                'type'=>'gfx','cat'=>'tiles','user_id'=>$this->owner->id,'title'=>'Synthetic restricted favorite '.$i,
                'desc_md'=>'','desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/fixture',
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('user_resource_favorites')->insert(['user_id'=>$actor->id,'resource_id'=>$this->favoriteIds[$i],'created_at'=>'2020-03-04 05:06:07']);
            $this->collectionIds[]=DB::table('user_resource_collections')->insertGetId([
                'user_id'=>$actor->id,'title'=>'Restricted private collection '.$i,'revision'=>1,'created_at'=>'2020-03-04 05:06:07','updated_at'=>'2020-03-04 05:06:07',
            ]);
            DB::table('user_resource_collection_items')->insert(['collection_id'=>$this->collectionIds[$i],'resource_id'=>$this->favoriteIds[$i],'created_at'=>'2020-03-04 05:06:07']);
            DB::table('users')->where('id',$actor->id)->update(['banned_at'=>now()]);
            DB::table('user_settings')->where('user_id',$actor->id)->update(['is_banned'=>1]);
            $actor->refresh();
        }
    }

    private function refuse(callable $fn,int $status=403): void
    {
        try {$fn();} catch (HttpExceptionInterface $error) {
            $this->assertSame($status,$error->getStatusCode());
            return;
        }
        $this->fail('Invalid restricted privacy operation accepted.');
    }

    private function issue(?User $actor=null): array
    {
        $this->actingAs($this->owner,'web');
        $result=app(PrivacyDeliveryStore::class)->issue($this->owner,(int)($actor??$this->a)->id,
            'ci-case','known-contact',true,($actor??$this->a)->name);
        Auth::logout();
        return $result;
    }

    private function form(User $subject): array
    {
        return ['subject'=>(string)$subject->id,'subject_name'=>$subject->name,'case'=>'ci-case','method'=>'alternative-community',
            'verified'=>'1','password'=>$this->ownerPassword];
    }

    public function test_owner_review_only_restricted_http_session_and_complete_one_shot_export(): void
    {
        $id=(int)$this->a->id;
        DB::table('backup_permission_audit')->insert([
            ['actor_id'=>$this->owner->id,'target_user_id'=>$id,'granted'=>true,'created_at'=>'2020-01-02 03:04:05'],
            ['actor_id'=>$this->owner->id,'target_user_id'=>$this->b->id,'granted'=>false,'created_at'=>'2020-02-03 04:05:06'],
        ]);
        $this->get('/privacy-delivery')->assertOk()->assertHeader('Referrer-Policy','no-referrer');
        $this->post('/privacy-delivery/operator/issue',$this->form($this->a))->assertForbidden();
        $member=ArchiveFixtures::account('ci-privacy-delivery-member');
        $this->actingAs($member)->get('/privacy-delivery/operator')->assertForbidden();
        $this->post('/privacy-delivery/operator/issue',$this->form($this->a))->assertForbidden();
        $this->actingAs($this->owner);
        $this->get('/privacy-delivery/operator')->assertOk()->assertSee('data-privacy-issue',false);
        $this->post('/privacy-delivery/operator/issue',array_replace($this->form($this->a),['verified'=>'0']))->assertStatus(422);
        $this->post('/privacy-delivery/operator/issue',array_replace($this->form($this->a),['password'=>bin2hex(random_bytes(24))]))->assertForbidden();
        $this->post('/privacy-delivery/operator/issue',$this->form($member))->assertForbidden();
        $this->post('/privacy-delivery/operator/issue',array_replace($this->form($this->a),['subject_name'=>$this->b->name]))->assertForbidden();
        $issued=$this->post('/privacy-delivery/operator/issue',$this->form($this->a));
        $issued->assertOk()->assertHeader('X-Frame-Options','DENY');
        $this->assertTrue(str_contains((string)$issued->getContent(),'data-privacy-issued'));
        $this->assertTrue(preg_match('/data-privacy-code>([a-f0-9]{64})<\/p>/',(string)$issued->getContent(),$match)===1,'Expected a private one-time code');
        $code=$match[1];
        Auth::logout();
        $this->post('/privacy-delivery/login',['subject'=>(string)$this->b->id,'password'=>$code])->assertForbidden();
        $this->get('/privacy-delivery/download')->assertStatus(422);
        $login=$this->post('/privacy-delivery/login',['subject'=>(string)$id,'password'=>$code]);
        $login->assertRedirect(route('privacy-delivery.ready'));
        $this->assertGuest('web');
        $this->assertSame($id,session()->get(PrivacyDeliveryStore::SESSION_SUBJECT));
        $sessionId=session()->getId();
        $this->withCookie(config('session.cookie'),$login->getCookie(config('session.cookie'))->getValue());
        $this->get('/privacy-delivery/download')->assertOk()->assertSee('data-privacy-download',false);
        $this->get('/library/privacy/all')->assertRedirect('/login');
        $this->get('/user_settings')->assertRedirect('/login');
        $this->get('/library/resource-favorites')->assertUnauthorized();
        $this->post('/library/resource-favorites/'.$this->favoriteIds[0],['value'=>'0','generation'=>'0'])->assertUnauthorized();
        $this->assertDatabaseCount('user_resource_favorites',2);
        $this->post('/library/privacy/all/erase',['generation'=>0,'confirm'=>1])->assertRedirect('/login');
        $this->get('/privacy-delivery/download?subject='.$this->b->id)->assertStatus(422);
        $download=$this->post('/privacy-delivery/download');
        $download->assertOk()->assertHeader('Content-Type','application/x-ndjson')
            ->assertHeader('Content-Disposition','attachment; filename="rmarchiv-privacy.ndjson"');
        $this->assertStringContainsString('no-store',$download->headers->get('Cache-Control'));
        $this->assertStringContainsString('synthetic-delivery-0',$download->getContent());
        $this->assertStringNotContainsString('synthetic-delivery-1',$download->getContent());
        $records=collect(array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),
            explode("\n",trim($download->getContent()))));
        $this->assertSame([['kind'=>'backup_permission_event','performed_by_me'=>false,
            'affected_me'=>true,'action'=>'granted','created_at'=>'2020-01-02 03:04:05']],
            $records->where('kind','backup_permission_event')->values()->all());
        $this->assertStringNotContainsString('2020-02-03 04:05:06',$download->getContent());
        $this->assertSame([['kind'=>'resource_favorite','resource_id'=>$this->favoriteIds[0],'created_at'=>'2020-03-04 05:06:07']],
            $records->where('kind','resource_favorite')->values()->all());
        $this->assertDatabaseCount('user_resource_favorites',2);
        $this->assertSame([['kind'=>'resource_collection','id'=>$this->collectionIds[0],'title'=>'Restricted private collection 0','revision'=>1,
            'created_at'=>'2020-03-04 05:06:07','updated_at'=>'2020-03-04 05:06:07']],$records->where('kind','resource_collection')->values()->all());
        $this->assertSame([['kind'=>'resource_collection_item','collection_id'=>$this->collectionIds[0],'resource_id'=>$this->favoriteIds[0],'created_at'=>'2020-03-04 05:06:07']],
            $records->where('kind','resource_collection_item')->values()->all());
        $this->assertDatabaseCount('user_resource_collections',2);
        $this->assertDatabaseCount('user_resource_collection_items',2);
        $this->assertStringEndsWith("{\"kind\":\"end\"}\n",$download->getContent());
        $this->assertGuest('web');
        $this->assertNotSame($sessionId,session()->getId());
        $this->refuse(fn()=>app(PrivacyDeliveryStore::class)->claim($id,$sessionId));
        $this->post('/privacy-delivery/login',['subject'=>(string)$id,'password'=>$code])->assertForbidden();
        $this->assertTrue($this->a->refresh()->isBanned());
        $this->assertTrue($this->b->refresh()->isBanned());
        $this->refuse(fn()=>iterator_to_array(app(P04Privacy::class)->records($this->a)));
        $this->refuse(fn()=>app(P04Privacy::class)->erase($this->a,0));
        $this->assertDatabaseHas('user_game_states',['user_id'=>$id,'note'=>'synthetic-delivery-0']);
    }

    public function test_atomic_consumption_replacement_revoke_expiry_and_foreign_session(): void
    {
        $store=app(PrivacyDeliveryStore::class);$id=(int)$this->a->id;
        $first=$this->issue();$second=$this->issue();
        $this->refuse(fn()=>$store->login($id,$first['code'],'first'));
        $store->login($id,$second['code'],'session-a');
        $this->refuse(fn()=>$store->login($id,$second['code'],'session-b'));
        $this->refuse(fn()=>$store->claim($id,'session-b'));
        $claim=$store->claim($id,'session-a');
        $this->assertSame('claimed',$claim['state']);
        $this->assertNull($claim['code']);$this->assertNull($claim['session']);
        $this->refuse(fn()=>$store->claim($id,'session-a'));
        $this->assertSame($id,(int)$store->checkClaim($claim,$id)->id);
        $new=$this->issue();
        $this->refuse(fn()=>$store->checkClaim($claim,$id));
        $store->login($id,$new['code'],'session-c');
        $this->actingAs($this->owner);
        $store->revoke($this->owner,$id);
        Auth::logout();
        $this->refuse(fn()=>$store->claim($id,'session-c'));
        $expired=$this->issue();
        $store->login($id,$expired['code'],'session-d');
        $this->travel(PrivacyDeliveryStore::TTL)->seconds();
        $this->refuse(fn()=>$store->claim($id,'session-d'));
        $this->travelBack();
        $stale=$this->issue();
        $store->login($id,$stale['code'],'session-e');
        DB::table('playtime_generations')->insert(['user_id'=>$id,'generation'=>1]);
        $this->refuse(fn()=>$store->claim($id,'session-e'));
        $this->assertTrue($this->a->refresh()->isBanned());
    }

    public function test_final_claim_fencing_distinguishes_same_second_reissuance_and_minimizes_state(): void
    {
        $this->freezeTime();
        $store=app(PrivacyDeliveryStore::class);$id=(int)$this->a->id;
        $first=$this->issue();
        $store->login($id,$first['code'],'first-session');
        $oldClaim=$store->claim($id,'first-session');

        // Identical account, operator, case, generation, journal and expiry.
        $second=$this->issue();
        $this->assertSame($first['expires'],$second['expires']);
        $store->login($id,$second['code'],'second-session');
        $newClaim=$store->claim($id,'second-session');
        $this->assertNotSame($oldClaim['issuance'],$newClaim['issuance']);
        $this->refuse(fn()=>$store->checkClaim($oldClaim,$id));
        $this->assertFalse($store->finish($oldClaim,$id));
        $this->assertSame($id,(int)$store->checkClaim($newClaim,$id)->id);
        $this->assertTrue($store->finish($newClaim,$id));
        $this->assertFalse($store->finish($newClaim,$id));

        $third=$this->issue();
        $store->login($id,$third['code'],'third-session');
        $revoked=$store->claim($id,'third-session');
        $this->actingAs($this->owner);
        $store->revoke($this->owner,$id);
        Auth::logout();
        $this->assertFalse($store->finish($revoked,$id));

        $fourth=$this->issue();
        $store->login($id,$fourth['code'],'fourth-session');
        $expired=$store->claim($id,'fourth-session');
        $this->travel(PrivacyDeliveryStore::TTL)->seconds();
        $this->assertFalse($store->finish($expired,$id));
        $this->refuse(fn()=>$store->checkClaim($expired,$id));
        $this->travelBack();
    }

    public function test_failed_export_consumes_and_normal_suspended_guard_is_unchanged(): void
    {
        $id=(int)$this->a->id;
        // An unresolved historical attachment must never be delivered as a complete export.
        $this->actingAs($this->a)->get('/privacy-delivery')->assertForbidden();
        $this->get('/library/privacy/all/export')->assertForbidden();
        Auth::logout();
        DB::table('user_lists')->insert(['user_id'=>$id,'title'=>'synthetic-conflict',
            'desc_md'=>'/storage/attachments/unverified.png','desc_html'=>'','is_public'=>0,
            'created_at'=>now(),'updated_at'=>now()]);
        $grant=$this->issue();
        $store=app(PrivacyDeliveryStore::class);
        $store->login($id,$grant['code'],'conflicted');
        $this->refuse(fn()=>RestrictedPrivacyExport::download($id,'conflicted'),409);
        $this->refuse(fn()=>RestrictedPrivacyExport::download($id,'conflicted'));
        config(['privacy_delivery.enabled'=>false]);
        $this->get('/privacy-delivery')->assertNotFound();
    }
}
