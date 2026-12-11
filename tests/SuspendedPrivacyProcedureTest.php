<?php

declare(strict_types=1);

namespace Tests;

use App\Services\IsolatedSuspendedPrivacyGrant;
use App\Services\IsolatedAccountExportDelivery;
use App\Services\P04Privacy;
use App\Services\PersonalLibrary;
use App\Services\ManualPlaytime;
use App\Services\CollectionMetadata;
use App\Services\ContentAttachments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ArchiveFixtures;

final class SuspendedPrivacyProcedureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1') {
            $this->markTestSkipped('S1 privacy operator rehearsal runs only in disposable CI.');
        }
        parent::setUp();
    }

    private function review($actor,string $action,string $case): array
    {
        return ['case'=>'ci-s1-'.$case,'subject'=>(int)$actor->id,'action'=>$action,
            'identity_method'=>'verified-channel','identity_verified'=>true,'separately_approved'=>true,
            'expires'=>now()->timestamp+600,'delivery'=>$action==='export'?'secure-expiring-transfer':'confirmation-only'];
    }

    private function reject(callable $fn,int $status=403): void
    {
        try {$fn();} catch (HttpExceptionInterface $e) {
            $this->assertSame($status,$e->getStatusCode());
            return;
        }
        $this->fail('Unapproved S1 action was accepted.');
    }

    public function test_s1_manual_review_rehearsal_keeps_suspension_and_foreign_data_intact(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $a=ArchiveFixtures::account('ci-suspended-privacy-a');
        $b=ArchiveFixtures::account('ci-suspended-privacy-b','admin');
        $game=ArchiveFixtures::game($b);
        $favorites=[];
        $resourceCollections=[];
        foreach ([$a,$b] as $i=>$actor) {
            $favorites[]=DB::table('resources')->insertGetId([
                'type'=>'gfx','cat'=>'tiles','user_id'=>$b->id,'title'=>'Synthetic suspended favorite '.$i,
                'desc_md'=>'','desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/fixture',
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('user_resource_favorites')->insert(['user_id'=>$actor->id,'resource_id'=>$favorites[$i],'created_at'=>'2020-03-04 05:06:07']);
            $resourceCollections[]=DB::table('user_resource_collections')->insertGetId([
                'user_id'=>$actor->id,'title'=>'S1-resource-collection-'.$i,'revision'=>1,'created_at'=>'2020-03-04 05:06:07','updated_at'=>'2020-03-04 05:06:07',
            ]);
            DB::table('user_resource_collection_items')->insert(['collection_id'=>$resourceCollections[$i],'resource_id'=>$favorites[$i],'created_at'=>'2020-03-04 05:06:07']);
            app(PersonalLibrary::class)->save($actor,$game['game'],['status'=>'playing','favorite'=>true,'note'=>'S1-private-'.$i]);
            app(ManualPlaytime::class)->replace($actor,$game['game'],['seconds'=>20+$i,'revision'=>0],0);
            $list=app(CollectionMetadata::class)->create($actor,['title'=>'S1-list-'.$i,'desc'=>'Fixture','visibility'=>'private']);
            $name=sprintf('00000000-0000-4000-8000-%012d.png',$i+700);
            DB::table('content_attachments')->insert(['filename'=>$name,'user_id'=>$actor->id,'context'=>'list',
                'list_id'=>$list->id,'bound_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            Storage::disk(ContentAttachments::DISK)->put('images/'.$name,'S1-bytes-'.$i);
            ArchiveFixtures::savegame($actor,$game['file'],3);
        }
        DB::table('users')->whereIn('id',[$a->id,$b->id])->update(['banned_at'=>now()]);
        DB::table('user_settings')->whereIn('user_id',[$a->id,$b->id])->update(['is_banned'=>1]);
        $a->refresh();$b->refresh();
        $ban=$a->banned_at;
        $this->assertTrue($a->isBanned());
        $this->assertTrue($b->isBanned());
        $this->reject(fn()=>iterator_to_array(app(P04Privacy::class)->records($a)));
        $this->reject(fn()=>app(P04Privacy::class)->erase($a,0));
        $review=$this->review($a,'export','export');
        foreach (['identity_verified'=>false,'separately_approved'=>false,'subject'=>(int)$b->id,
            'identity_method'=>'unverified-email','delivery'=>'email','expires'=>now()->timestamp-1] as $key=>$value) {
            $this->reject(fn()=>IsolatedSuspendedPrivacyGrant::approve($a,array_replace($review,[$key=>$value])));
        }
        $grant=IsolatedSuspendedPrivacyGrant::approve($a,$review);
        $this->reject(fn()=>iterator_to_array(app(P04Privacy::class)->records($a,$grant)));
        $this->reject(fn()=>$grant->export($b));
        $this->reject(fn()=>$grant->erase($a,0));
        $rows=collect($grant->export($a));
        $this->assertSame('S1-private-0',$rows->firstWhere('kind','library')['note']);
        $this->assertSame([['kind'=>'resource_favorite','resource_id'=>$favorites[0],'created_at'=>'2020-03-04 05:06:07']],
            $rows->where('kind','resource_favorite')->values()->all());
        $this->assertSame([['kind'=>'resource_collection','id'=>$resourceCollections[0],'title'=>'S1-resource-collection-0','revision'=>1,
            'created_at'=>'2020-03-04 05:06:07','updated_at'=>'2020-03-04 05:06:07']],$rows->where('kind','resource_collection')->values()->all());
        $this->assertSame([['kind'=>'resource_collection_item','collection_id'=>$resourceCollections[0],'resource_id'=>$favorites[0],'created_at'=>'2020-03-04 05:06:07']],
            $rows->where('kind','resource_collection_item')->values()->all());
        $this->assertSame('S1-list-0',$rows->firstWhere('kind','collection')['title']);
        $this->assertSame(20,$rows->firstWhere('kind','manual')['seconds']);
        $this->assertSame('synthetic-save-data',base64_decode($rows->firstWhere('kind','savegame')['stored_base64'],true));
        $this->assertSame('S1-bytes-0',base64_decode($rows->firstWhere('kind','collection_attachment')['bytes_base64'],true));
        $this->assertCount(1,$rows->where('kind','savegame'));
        $this->assertSame(['case'=>'ci-s1-export','action'=>'export','consumed'=>true,'outcome'=>'completed','production_authorized'=>false],$grant->receipt());
        $this->reject(fn()=>$grant->export($a));
        $erase=IsolatedSuspendedPrivacyGrant::approve($a,array_replace($this->review($a,'erase','erase'),
            ['identity_method'=>'alternative-reviewed']));
        $this->assertSame(1,$erase->erase($a,0));
        $this->assertSame('completed',$erase->receipt()['outcome']);
        $this->reject(fn()=>$erase->erase($a,1));
        foreach (['user_game_states','user_manual_playtimes','games_savegames','user_lists','content_attachments','user_resource_favorites'] as $table) {
            $this->assertDatabaseMissing($table,['user_id'=>$a->id]);
            $this->assertDatabaseHas($table,['user_id'=>$b->id]);
        }
        $this->assertDatabaseCount('user_resource_favorites',1);
        $this->assertDatabaseHas('user_resource_favorites',['user_id'=>$b->id,'resource_id'=>$favorites[1],'created_at'=>'2020-03-04 05:06:07']);
        $this->assertDatabaseMissing('user_resource_collections',['user_id'=>$a->id]);
        $this->assertDatabaseMissing('user_resource_collection_items',['collection_id'=>$resourceCollections[0]]);
        $this->assertDatabaseCount('user_resource_collections',1);
        $this->assertDatabaseCount('user_resource_collection_items',1);
        $this->assertDatabaseHas('user_resource_collection_items',['collection_id'=>$resourceCollections[1],'resource_id'=>$favorites[1],'created_at'=>'2020-03-04 05:06:07']);
        foreach ($favorites as $id) $this->assertDatabaseHas('resources',['id'=>$id]);
        Storage::disk(ContentAttachments::DISK)->assertMissing('images/00000000-0000-4000-8000-000000000700.png');
        Storage::disk(ContentAttachments::DISK)->assertExists('images/00000000-0000-4000-8000-000000000701.png');
        $this->assertTrue($a->refresh()->isBanned());
        $this->assertEquals($ban,$a->banned_at);
        $this->assertDatabaseHas('user_settings',['user_id'=>$a->id,'is_banned'=>1]);
        $this->reject(fn()=>iterator_to_array(app(P04Privacy::class)->records($a)));
        $this->reject(fn()=>app(P04Privacy::class)->erase($a,1));
    }

    public function test_account_bound_delivery_proposal_rejects_replay_foreign_session_expiry_and_generation(): void
    {
        $a=ArchiveFixtures::account('ci-suspended-privacy-delivery-a');
        $b=ArchiveFixtures::account('ci-suspended-privacy-delivery-b');
        $game=ArchiveFixtures::game($b);
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        app(PersonalLibrary::class)->save($a,$game['game'],['status'=>'playing','favorite'=>false,'note'=>'S1-delivery-own']);
        app(PersonalLibrary::class)->save($b,$game['game'],['status'=>'playing','favorite'=>false,'note'=>'S1-delivery-foreign']);
        DB::table('users')->whereIn('id',[$a->id,$b->id])->update(['banned_at'=>now()]);
        DB::table('user_settings')->whereIn('user_id',[$a->id,$b->id])->update(['is_banned'=>1]);
        $a->refresh();$b->refresh();
        // A synthetic authenticated identity, not a bypass of actual web login.
        $this->actingAs($b,'web');
        $this->reject(fn()=>IsolatedAccountExportDelivery::prepare($a,$this->review($a,'export','wrong-account')));
        $this->actingAs($a,'web');
        $delivery=IsolatedAccountExportDelivery::prepare($a,$this->review($a,'export','delivery'));
        $this->actingAs($b,'web');
        $this->reject(fn()=>$delivery->download());
        $this->actingAs($a,'web');
        $response=$delivery->download();
        $this->assertSame(200,$response->getStatusCode());
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $this->assertStringContainsString('attachment',$response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('S1-delivery-own',$response->getContent());
        $this->assertStringNotContainsString('S1-delivery-foreign',$response->getContent());
        $this->assertStringEndsWith("{\"kind\":\"end\"}\n",$response->getContent());
        $this->reject(fn()=>$delivery->download());
        $changed=IsolatedAccountExportDelivery::prepare($a,$this->review($a,'export','changed-session'));
        session()->migrate(true);
        $this->reject(fn()=>$changed->download());
        $expired=IsolatedAccountExportDelivery::prepare($a,$this->review($a,'export','expired-download'));
        $this->travel(601)->seconds();
        $this->reject(fn()=>$expired->download());
        $stale=IsolatedAccountExportDelivery::prepare($a,$this->review($a,'export','stale-generation'));
        DB::table('playtime_generations')->insert(['user_id'=>$a->id,'generation'=>1]);
        $this->reject(fn()=>$stale->download(),409);
        $this->assertTrue($a->refresh()->isBanned());
        $this->reject(fn()=>iterator_to_array(app(P04Privacy::class)->records($a)));
    }

    public function test_s1_approved_case_expiry_and_legacy_conflict_fail_closed(): void
    {
        $a=ArchiveFixtures::account('ci-suspended-privacy-conflict');
        $list=app(CollectionMetadata::class)->create($a,['title'=>'S1-conflict','desc'=>'Fixture','visibility'=>'private']);
        DB::table('user_lists')->where('id',$list->id)->update(['desc_md'=>'/storage/attachments/unverified.png']);
        DB::table('users')->where('id',$a->id)->update(['banned_at'=>now()]);
        DB::table('user_settings')->where('user_id',$a->id)->update(['is_banned'=>1]);
        $a->refresh();
        $grant=IsolatedSuspendedPrivacyGrant::approve($a,$this->review($a,'export','conflict'));
        $this->reject(fn()=>$grant->export($a),409);
        $this->assertSame('failed',$grant->receipt()['outcome']);
        $erase=IsolatedSuspendedPrivacyGrant::approve($a,$this->review($a,'erase','conflict'));
        $this->reject(fn()=>$erase->erase($a,0),409);
        $this->assertDatabaseHas('user_lists',['id'=>$list->id,'user_id'=>$a->id]);
        $this->assertDatabaseMissing('playtime_generations',['user_id'=>$a->id]);
        $expired=IsolatedSuspendedPrivacyGrant::approve($a,$this->review($a,'export','expired'));
        $this->travel(601)->seconds();
        $this->reject(fn()=>$expired->export($a));
        $this->assertSame('failed',$expired->receipt()['outcome']);
        $this->assertTrue($a->refresh()->isBanned());
    }
}
