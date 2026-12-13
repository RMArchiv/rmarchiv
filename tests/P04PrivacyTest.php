<?php

declare(strict_types=1);

namespace Tests;

use App\Models\UserList;
use App\Services\CollectionMetadata;
use App\Services\ContentAttachments;
use App\Services\ManualPlaytime;
use App\Services\PersonalLibrary;
use App\Services\PlaySessions;
use App\Services\CommunityPlaytimeConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class P04PrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE='/library/privacy/all';
    private const EXPORT=self::PAGE.'/export';
    private const ERASE=self::PAGE.'/erase';

    protected function setUp(): void
    {
        if (getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1') {
            $this->markTestSkipped('P04 destructive privacy journey runs only in disposable CI.');
        }
        parent::setUp();
    }

    private function rows(): array
    {
        $response=$this->get(self::EXPORT)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer')
            ->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeader('Content-Type','application/x-ndjson');
        $rows=array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),explode("\n",trim($response->streamedContent())));
        $this->assertSame('manifest',$rows[0]['kind']);
        $this->assertSame(['kind'=>'end'],array_pop($rows));
        return $rows;
    }

    private function attachment($actor,string $name,?int $list,string $bytes,string $context='list',bool $missing=false): void
    {
        DB::table('content_attachments')->insert([
            'filename'=>$name,'user_id'=>$actor->id,'context'=>$context,'list_id'=>$list,
            'bound_at'=>$list===null?null:now(),'created_at'=>now(),'updated_at'=>now(),
        ]);
        if (!$missing) Storage::disk(ContentAttachments::DISK)->put('images/'.$name,$bytes);
    }

    public function test_two_accounts_export_and_erase_all_owned_p04_data_including_bytes_with_flags_off(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true,'playtime.community_consent_enabled'=>true]);
        $a=ArchiveFixtures::account('p04-privacy-a');
        $b=ArchiveFixtures::account('p04-privacy-b','admin');
        $game=ArchiveFixtures::game($b);
        $disk=Storage::disk(ContentAttachments::DISK);
        config(['resource_library.enabled'=>true,'resource_library.collections_enabled'=>true]);
        $resources=[];
        $resourceCollections=[];
        foreach ([$a,$b] as $actor) {
            $resources[]=DB::table('resources')->insertGetId([
                'type'=>'gfx','cat'=>'tiles','user_id'=>$b->id,'title'=>'Synthetic privacy favorite',
                'desc_md'=>'','desc_html'=>'','content_type'=>'url',
                'content_path'=>'https://example.invalid/fixture','created_at'=>now(),'updated_at'=>now(),
            ]);
            app(\App\Services\ResourceFavorites::class)->add($actor,end($resources));
            $collections=app(\App\Services\ResourceCollections::class);
            $resourceCollections[]=$collections->create($actor,'Private assets 🎮 '.count($resourceCollections),0);
            $collections->replaceItem($actor,end($resourceCollections),end($resources),true,0);
        }
        config(['resource_library.enabled'=>false,'resource_library.collections_enabled'=>false]);
        $data=[];
        foreach ([$a,$b] as $i=>$actor) {
            app(PersonalLibrary::class)->save($actor,$game['game'],['status'=>'playing','favorite'=>true,'note'=>'PRIVATE-P04-'.$i]);
            app(ManualPlaytime::class)->replace($actor,$game['game'],['seconds'=>20+$i,'revision'=>0]);
            app(CommunityPlaytimeConsent::class)->replace($actor,true,0,1,0);
            $key=sprintf('00000000-0000-4000-8000-%012d',$i+1);
            $this->freezeSecond();
            app(PlaySessions::class)->start($actor,$game['game'],$game['file'],$key);
            $this->travel(15+$i)->seconds();
            app(PlaySessions::class)->event($actor,$key,1,'end');
            $list=app(CollectionMetadata::class)->create($actor,['title'=>'P04-list-'.$i,'desc'=>'Fixture','visibility'=>$i?'private':'public']);
            $item=DB::table('user_list_items')->insertGetId([
                'list_id'=>$list->id,'user_id'=>$actor->id,'content_id'=>$game['game'],'content_type'=>'game','created_at'=>now(),'updated_at'=>now(),
            ]);
            $revision=DB::table('revisions')->insertGetId(['revisionable_type'=>UserList::class,'revisionable_id'=>$list->id,
                'user_id'=>$actor->id,'key'=>'title','old_value'=>'Prior-'.$i,'new_value'=>'P04-list-'.$i,'created_at'=>now(),'updated_at'=>now()]);
            $name=sprintf('00000000-0000-4000-8000-%012d.png',$i+10);
            $bytes="\x00\xffP04-binary-".$i;
            $this->attachment($actor,$name,$list->id,$bytes);
            $save=ArchiveFixtures::savegame($actor,$game['file'],3);
            DB::update('UPDATE games_savegames SET save_data=UNHEX(?) WHERE id=?',[bin2hex($bytes),$save]);
            // Historical duplicates, multiple keyset pages and orphaned versions are retained individually.
            $duplicates=[];
            for ($n=0;$n<21;$n++) $duplicates[]=ArchiveFixtures::savegame($actor,$game['file'],3);
            $orphan=ArchiveFixtures::savegame($actor,2000000000,3);
            DB::table('games_savegames')->where('id',$orphan)->update(['save_data'=>'{"legacy":'.$i.'}']);
            $data[]=compact('list','item','revision','name','bytes','save','orphan','key','duplicates');
        }
        $draft='00000000-0000-4000-8000-000000000030.png';
        $detached='00000000-0000-4000-8000-000000000031.png';
        $missing='00000000-0000-4000-8000-000000000032.png';
        $unrelated='00000000-0000-4000-8000-000000000033.png';
        $this->attachment($a,$draft,null,'draft bytes');
        $this->attachment($a,$detached,null,'detached bytes');
        DB::table('content_attachments')->where('filename',$detached)->update(['bound_at'=>now()]);
        $this->attachment($a,$missing,null,'',missing:true);
        $this->attachment($a,$unrelated,null,'outside P04','comment');
        config(['library.enabled'=>false,'playtime.enabled'=>false,'playtime.community_consent_enabled'=>false]);
        $this->getJson(self::EXPORT)->assertUnauthorized()->assertHeader('Cache-Control','no-store, private');
        $this->postJson(self::ERASE,['confirm'=>'1','generation'=>0])->assertUnauthorized();
        foreach ([$a,$b] as $i=>$actor) {
            $this->actingAs($actor)->get(self::PAGE)->assertOk()->assertSee(__('p04privacy.backup'));
            $this->getJson(self::EXPORT.'?user_id='.($i?$a->id:$b->id))->assertUnprocessable();
            $rows=collect($this->rows());
            $this->assertSame('PRIVATE-P04-'.$i,$rows->firstWhere('kind','library')['note']);
            $favorites=$rows->where('kind','resource_favorite')->values()->all();
            $this->assertCount(1,$favorites);
            $this->assertSame($resources[$i],$favorites[0]['resource_id']);
            $this->assertSame(['kind','resource_id','created_at'],array_keys($favorites[0]));
            $collections=$rows->where('kind','resource_collection')->values()->all();
            $this->assertCount(1,$collections);
            $this->assertSame($resourceCollections[$i],$collections[0]['id']);
            $this->assertSame('Private assets 🎮 '.$i,$collections[0]['title']);
            $this->assertSame(['kind','id','title','revision','created_at','updated_at'],array_keys($collections[0]));
            $this->assertSame(1,$collections[0]['revision']);
            $items=$rows->where('kind','resource_collection_item')->values()->all();
            $this->assertCount(1,$items);
            $this->assertSame($resourceCollections[$i],$items[0]['collection_id']);
            $this->assertSame($resources[$i],$items[0]['resource_id']);
            $this->assertSame(['kind','collection_id','resource_id','created_at'],array_keys($items[0]));
            $this->assertSame('P04-list-'.$i,$rows->firstWhere('kind','collection')['title']);
            $this->assertSame($data[$i]['item'],$rows->firstWhere('kind','collection_item')['id']);
            $this->assertSame('Prior-'.$i,base64_decode($rows->firstWhere('kind','collection_revision')['old_base64'],true));
            $this->assertSame(20+$i,$rows->firstWhere('kind','manual')['seconds']);
            $this->assertSame(15+$i,$rows->firstWhere('kind','automatic')['seconds']);
            $this->assertCount(1,$rows->firstWhere('kind','automatic')['confirmed_intervals']);
            $saves=$rows->where('kind','savegame')->keyBy('id');
            $this->assertCount(23,$saves);
            foreach ($data[$i]['duplicates'] as $duplicate) {
                $this->assertSame('synthetic-save-data',base64_decode($saves[$duplicate]['stored_base64'],true));
                $this->assertSame(3,$saves[$duplicate]['slot_id']);
            }
            $this->assertSame($data[$i]['bytes'],base64_decode($saves[$data[$i]['save']]['stored_base64'],true));
            $this->assertSame('{"legacy":'.$i.'}',base64_decode($saves[$data[$i]['orphan']]['stored_base64'],true));
            $media=$rows->where('kind','collection_attachment')->keyBy('filename');
            $this->assertCount($i?1:4,$media);
            $this->assertSame($data[$i]['bytes'],base64_decode($media[$data[$i]['name']]['bytes_base64'],true));
            $this->assertSame(hash('sha256',$data[$i]['bytes']),$media[$data[$i]['name']]['sha256']);
            $this->assertFalse($media->has($unrelated));
            $this->assertFalse($media->has($data[1-$i]['name']));
            if (!$i) {
                $this->assertSame('missing',$media[$missing]['status']);
                $this->assertSame('draft bytes',base64_decode($media[$draft]['bytes_base64'],true));
                $this->assertSame('detached bytes',base64_decode($media[$detached]['bytes_base64'],true));
            }
        }
        $before=$this->rows();
        $this->actingAs($a);
        $this->get(self::ERASE)->assertStatus(405);
        $this->postJson(self::ERASE,['confirm'=>'1','generation'=>0,'user_id'=>$b->id])->assertUnprocessable();
        $this->postJson(self::ERASE,['generation'=>0])->assertUnprocessable();
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->withSession(['_token'=>'p04-synthetic-csrf']);
        $this->postJson(self::ERASE,['confirm'=>'1','generation'=>0],['X-CSRF-TOKEN'=>'wrong'])->assertStatus(419);
        $this->withHeader('X-CSRF-TOKEN','p04-synthetic-csrf');
        $this->post(self::ERASE,['confirm'=>'1','generation'=>0])->assertRedirect(self::PAGE);
        foreach (['user_game_states','user_manual_playtimes','play_sessions','games_savegames','user_lists','user_list_items','revisions'] as $table) {
            $this->assertDatabaseMissing($table,['user_id'=>$a->id]);
        }
        $this->assertDatabaseMissing('user_resource_favorites',['user_id'=>$a->id]);
        $this->assertDatabaseHas('user_resource_favorites',['user_id'=>$b->id,'resource_id'=>$resources[1]]);
        $this->assertDatabaseCount('user_resource_favorites',1);
        $this->assertDatabaseMissing('user_resource_collections',['user_id'=>$a->id]);
        $this->assertDatabaseMissing('user_resource_collection_items',['collection_id'=>$resourceCollections[0]]);
        $this->assertDatabaseHas('user_resource_collections',['id'=>$resourceCollections[1],'user_id'=>$b->id]);
        $this->assertDatabaseHas('user_resource_collection_items',['collection_id'=>$resourceCollections[1],'resource_id'=>$resources[1]]);
        $this->assertDatabaseCount('user_resource_collections',1);
        $this->assertDatabaseCount('user_resource_collection_items',1);
        foreach ($resources as $resource) $this->assertDatabaseHas('resources',['id'=>$resource]);
        $this->assertDatabaseCount('play_session_credits',1);
        $this->assertDatabaseHas('playtime_generations',['user_id'=>$a->id,'generation'=>1]);
        $this->assertDatabaseHas('playtime_community_consents',['user_id'=>$a->id,'enabled'=>false]);
        foreach ([$data[0]['name'],$draft,$detached,$missing] as $name) {
            $this->assertDatabaseMissing('content_attachments',['filename'=>$name]);
            $disk->assertMissing('images/'.$name);
        }
        $disk->assertExists('images/'.$unrelated);
        $disk->assertExists('images/'.$data[1]['name']);
        $this->assertDatabaseHas('users',['id'=>$a->id]);
        $this->assertDatabaseHas('games_files',['id'=>$game['file']]);
        $this->assertSame(['manifest','community_consent'],array_column($this->rows(),'kind'));
        $this->travel(61)->seconds(); // avoid the intentional per-minute mutation limit
        $this->postJson(self::ERASE,['confirm'=>'1','generation'=>0])->assertConflict();
        $this->actingAs($b);
        $this->assertSame($before,$this->rows());
    }

    public function test_unsafe_attachment_cleanup_fails_closed_and_can_retry_without_rebinding(): void
    {
        $a=ArchiveFixtures::account('p04-privacy-retry');
        $name='00000000-0000-4000-8000-000000000040.png';
        $this->attachment($a,$name,null,'test bytes');
        $disk=Storage::disk(ContentAttachments::DISK);
        $path=$disk->path('images/'.$name);
        unlink($path);
        $target=$disk->path('unrelated.txt');
        file_put_contents($target,'do not remove');
        symlink($target,$path);
        $this->actingAs($a)->postJson(self::ERASE,['confirm'=>'1','generation'=>0])->assertConflict();
        $this->assertDatabaseHas('playtime_generations',['user_id'=>$a->id,'generation'=>1]);
        $this->assertNotNull(DB::table('content_attachments')->where('filename',$name)->value('bound_at'));
        $this->assertFalse(app(ContentAttachments::class)->readable($name,$a));
        $this->assertSame('do not remove',file_get_contents($target));
        $this->assertSame('unavailable',collect($this->rows())->firstWhere('kind','collection_attachment')['status']);
        unlink($path);
        $this->post(self::ERASE,['confirm'=>'1','generation'=>1])->assertRedirect(self::PAGE);
        $this->assertDatabaseMissing('content_attachments',['filename'=>$name]);
        $this->assertSame('do not remove',file_get_contents($target));
    }

    public function test_cross_owner_legacy_attachment_binding_blocks_erasure_without_mutating_either_account(): void
    {
        $a=ArchiveFixtures::account('p04-privacy-conflict-a');
        $b=ArchiveFixtures::account('p04-privacy-conflict-b');
        $list=app(CollectionMetadata::class)->create($b,['title'=>'Foreign fixture','desc'=>'Private','visibility'=>'private']);
        $name='00000000-0000-4000-8000-000000000050.png';
        $this->attachment($a,$name,$list->id,'ambiguous fixture');
        $this->actingAs($a);
        $record=collect($this->rows())->firstWhere('kind','collection_attachment');
        $this->assertSame('ownership_conflict',$record['status']);
        $this->assertArrayNotHasKey('bytes_base64',$record);
        $this->assertArrayNotHasKey('list_id',$record);
        $this->postJson(self::ERASE,['confirm'=>'1','generation'=>0])->assertConflict();
        $this->assertDatabaseMissing('playtime_generations',['user_id'=>$a->id]);
        $this->assertDatabaseHas('user_lists',['id'=>$list->id,'user_id'=>$b->id]);
        $this->assertDatabaseHas('content_attachments',['filename'=>$name,'list_id'=>$list->id]);
        Storage::disk(ContentAttachments::DISK)->assertExists('images/'.$name);
    }

    public function test_ambiguous_historical_attribution_requires_review_without_exporting_or_deleting_foreign_payloads(): void
    {
        $a=ArchiveFixtures::account('p04-history-a');
        $b=ArchiveFixtures::account('p04-history-b','admin');
        $game=ArchiveFixtures::game($b);
        $la=app(CollectionMetadata::class)->create($a,['title'=>'Owned fixture','visibility'=>'private']);
        $lb=app(CollectionMetadata::class)->create($b,['title'=>'Unrelated public fixture','visibility'=>'public']);
        $item=function ($actor,int $list) use ($game) {
            return DB::table('user_list_items')->insertGetId(['user_id'=>$actor->id,'list_id'=>$list,
                'content_id'=>$game['game'],'content_type'=>'game','created_at'=>now(),'updated_at'=>now()]);
        };
        $revision=function ($actor,string $type,int $target,string $payload) {
            return DB::table('revisions')->insertGetId(['user_id'=>$actor->id,'revisionable_type'=>$type,
                'revisionable_id'=>$target,'key'=>'title','old_value'=>$payload,'new_value'=>$payload,
                'created_at'=>now(),'updated_at'=>now()]);
        };
        $owned=$item($a,$la->id);
        $foreign=$item($b,$lb->id);
        $cross=$item($a,$lb->id);
        $reverse=$item($b,$la->id);
        $orphan=$item($a,2000000000);
        $ownRevision=$revision($a,UserList::class,$la->id,'OWN-HISTORY');
        $foreignRevision=$revision($b,UserList::class,$lb->id,'FOREIGN-HISTORY');
        $foreignEdit=$revision($b,UserList::class,$la->id,'FOREIGN-EDIT');
        $ownForeignEdit=$revision($a,UserList::class,$lb->id,'FOREIGN-TARGET');
        $orphanRevision=$revision($a,UserList::class,2000000000,'UNPROVEN-ORPHAN');
        $legacyRevision=$revision($a,'App\\UserList',$la->id,'UNPROVEN-LEGACY');
        $itemRevision=$revision($a,\App\Models\UserListItem::class,$cross,'UNPROVEN-ITEM');
        $save=ArchiveFixtures::savegame($a,$game['file'],3);
        $this->actingAs($a);
        $rows=collect($this->rows());
        $this->assertSame([$owned],$rows->where('kind','collection_item')->pluck('id')->all());
        $this->assertSame([$ownRevision],$rows->where('kind','collection_revision')->pluck('id')->all());
        $this->assertSame(['collection_item','collection_revision'],$rows->where('kind','ownership_review_required')->pluck('scope')->values()->all());
        $this->postJson(self::ERASE,['confirm'=>'1','generation'=>0])->assertConflict();
        $this->assertDatabaseMissing('playtime_generations',['user_id'=>$a->id]);
        $this->assertDatabaseHas('games_savegames',['id'=>$save,'user_id'=>$a->id]);
        $this->actingAs($b);
        $rows=collect($this->rows());
        $this->assertSame([$foreign],$rows->where('kind','collection_item')->pluck('id')->all());
        $this->assertSame([$foreignRevision],$rows->where('kind','collection_revision')->pluck('id')->all());
        $this->assertSame(['collection_item','collection_revision'],$rows->where('kind','ownership_review_required')->pluck('scope')->values()->all());
        $this->postJson(self::ERASE,['confirm'=>'1','generation'=>0])->assertConflict();
        foreach ([$owned,$foreign,$cross,$reverse,$orphan] as $id) $this->assertDatabaseHas('user_list_items',['id'=>$id]);
        foreach ([$ownRevision,$foreignRevision,$foreignEdit,$ownForeignEdit,$orphanRevision,$legacyRevision,$itemRevision] as $id) {
            $this->assertDatabaseHas('revisions',['id'=>$id]);
        }
        $this->assertDatabaseHas('user_lists',['id'=>$lb->id,'is_public'=>true]);
        $this->assertDatabaseMissing('playtime_generations',['user_id'=>$b->id]);
    }

    public function test_historical_revision_scope_requires_exact_model_fields_and_consistent_owner_and_parent_evidence(): void
    {
        $a=ArchiveFixtures::account('p04-exact-history-a');
        $b=ArchiveFixtures::account('p04-exact-history-b','admin');
        $game=ArchiveFixtures::game($b);
        $safe=app(CollectionMetadata::class)->create($a,['title'=>'Verified history','visibility'=>'private']);
        $changed=app(CollectionMetadata::class)->create($a,['title'=>'Changed owner','visibility'=>'private']);
        $other=app(CollectionMetadata::class)->create($b,['title'=>'Foreign history','visibility'=>'private']);
        $item=DB::table('user_list_items')->insertGetId(['user_id'=>$a->id,'list_id'=>$safe->id,
            'content_id'=>$game['game'],'content_type'=>'game','created_at'=>now(),'updated_at'=>now()]);
        $revision=function ($actor,string $type,int $target,string $key,?string $old,?string $new) {
            return DB::table('revisions')->insertGetId(['user_id'=>$actor->id,'revisionable_type'=>$type,
                'revisionable_id'=>$target,'key'=>$key,'old_value'=>$old,'new_value'=>$new,'created_at'=>now(),'updated_at'=>now()]);
        };
        $verified=$revision($a,UserList::class,$safe->id,'title','Verified prior','Verified history');
        $creation=$revision($a,UserList::class,$safe->id,'user_id',null,(string)$a->id);
        $caseVariant=$revision($a,strtolower(UserList::class),$safe->id,'title','UNKNOWN-MODEL','Unknown');
        $unknownField=$revision($a,UserList::class,$safe->id,'unknown_field','UNKNOWN-FIELD','Unknown');
        $oldOwner=$revision($a,UserList::class,$changed->id,'user_id',(string)$b->id,(string)$a->id);
        $prior=$revision($a,UserList::class,$changed->id,'title','FOREIGN-OWNER-HISTORY','Changed owner');
        $oldParent=$revision($a,\App\Models\UserListItem::class,$item,'list_id',(string)$other->id,(string)$safe->id);
        $itemPrior=$revision($a,\App\Models\UserListItem::class,$item,'content_id','FOREIGN-PARENT-HISTORY',(string)$game['game']);
        $changedItem=DB::table('user_list_items')->insertGetId(['user_id'=>$a->id,'list_id'=>$changed->id,
            'content_id'=>$game['game'],'content_type'=>'game','created_at'=>now(),'updated_at'=>now()]);
        $changedItemPrior=$revision($a,\App\Models\UserListItem::class,$changedItem,'position','0','1');
        $foreign=$revision($b,UserList::class,$other->id,'title','Foreign verified','Foreign history');
        $this->actingAs($a);
        $rows=collect($this->rows());
        $this->assertSame([$verified],$rows->where('kind','collection_revision')->pluck('id')->all());
        $this->assertSame(['collection_revision'],$rows->where('kind','ownership_review_required')->pluck('scope')->values()->all());
        $this->postJson(self::ERASE,['confirm'=>'1','generation'=>0])->assertConflict();
        foreach ([$verified,$creation,$caseVariant,$unknownField,$oldOwner,$prior,$oldParent,$itemPrior,$changedItemPrior,$foreign] as $id) {
            $this->assertDatabaseHas('revisions',['id'=>$id]);
        }
        $this->assertDatabaseMissing('playtime_generations',['user_id'=>$a->id]);
        $this->actingAs($b);
        $this->assertSame([$foreign],collect($this->rows())->where('kind','collection_revision')->pluck('id')->all());
        // Remove only synthetic ambiguous evidence to demonstrate that exact,
        // consistent history remains fully erasable without touching foreign data.
        DB::table('revisions')->whereIn('id',[$caseVariant,$unknownField,$oldOwner,$prior,$oldParent,$itemPrior,$changedItemPrior])->delete();
        $unregistered='images/00000000-0000-4000-8000-000000000176.png';
        Storage::disk(ContentAttachments::DISK)->put($unregistered,'Unattributed bytes');
        Storage::disk('local')->put('attachments/unattributed-fixture.png','Unattributed public bytes');
        $this->actingAs($a);
        $this->travel(61)->seconds();
        $this->postJson(self::ERASE,['confirm'=>'1','generation'=>0])->assertRedirect(self::PAGE);
        $this->assertSame('Unattributed bytes',Storage::disk(ContentAttachments::DISK)->get($unregistered));
        $this->assertSame('Unattributed public bytes',Storage::disk('local')->get('attachments/unattributed-fixture.png'));
        $this->assertDatabaseMissing('revisions',['id'=>$verified]);
        $this->assertDatabaseMissing('revisions',['id'=>$creation]);
        $this->assertDatabaseHas('revisions',['id'=>$foreign]);
        $this->assertDatabaseHas('user_lists',['id'=>$other->id,'user_id'=>$b->id]);
    }

    public function test_legacy_public_and_unregistered_private_media_are_never_claimed_or_deleted(): void
    {
        $a=ArchiveFixtures::account('p04-legacy-media-a');
        $b=ArchiveFixtures::account('p04-legacy-media-b');
        $list=app(CollectionMetadata::class)->create($a,['title'=>'Legacy fixture','visibility'=>'private']);
        $foreign=app(CollectionMetadata::class)->create($b,['title'=>'Foreign fixture','visibility'=>'public']);
        $public='attachments/legacy-shared-fixture.png';
        Storage::disk('local')->put($public,'public legacy bytes');
        $name='00000000-0000-4000-8000-000000000075.png';
        Storage::disk(ContentAttachments::DISK)->put('images/'.$name,'unregistered private bytes');
        DB::table('user_lists')->where('id',$list->id)->update([
            'desc_md'=>'![](/storage/attachments/legacy-shared-fixture.png)',
            'desc_html'=>'<img src="/storage/content-attachments/'.$name.'">',
        ]);
        DB::table('user_lists')->where('id',$foreign->id)->update([
            'desc_md'=>'![](/storage/attachments/legacy-shared-fixture.png)',
        ]);
        $this->actingAs($a);
        $rows=collect($this->rows());
        $this->assertSame(['legacy_media'],$rows->where('kind','ownership_review_required')->pluck('scope')->values()->all());
        $this->assertCount(0,$rows->where('kind','collection_attachment'));
        $this->postJson(self::ERASE,['confirm'=>'1','generation'=>0])->assertConflict();
        $this->assertDatabaseMissing('playtime_generations',['user_id'=>$a->id]);
        $this->assertDatabaseHas('user_lists',['id'=>$list->id]);
        $this->assertDatabaseHas('user_lists',['id'=>$foreign->id,'is_public'=>true]);
        $this->assertSame('public legacy bytes',Storage::disk('local')->get($public));
        $this->assertSame('unregistered private bytes',Storage::disk(ContentAttachments::DISK)->get('images/'.$name));
        // The unregistered private reference alone must also block deletion.
        DB::table('user_lists')->where('id',$list->id)->update(['desc_md'=>'']);
        $this->assertSame(['legacy_media'],collect($this->rows())->where('kind','ownership_review_required')->pluck('scope')->values()->all());
        // Historical descriptions remain relevant after the current reference is removed.
        DB::table('user_lists')->where('id',$list->id)->update(['desc_html'=>'']);
        DB::table('revisions')->insert(['revisionable_type'=>UserList::class,'revisionable_id'=>$list->id,
            'user_id'=>$a->id,'key'=>'desc_md','old_value'=>'/storage/%61ttachments/legacy-shared-fixture.png',
            'new_value'=>'','created_at'=>now(),'updated_at'=>now()]);
        $this->assertSame(['legacy_media'],collect($this->rows())->where('kind','ownership_review_required')->pluck('scope')->values()->all());
    }

    public function test_offline_physical_account_deletion_cleans_p04_and_account_local_rows_only(): void
    {
        $a=ArchiveFixtures::account('ci-account-erasure-clean');
        $b=ArchiveFixtures::account('ci-account-erasure-foreign','admin');
        $game=ArchiveFixtures::game($b);
        $forum=ArchiveFixtures::forumThread($b, 2, now()->toDateTimeString());
        \App\Support\BoardUnread::markPage($a->id, $forum['thread'], [$forum['posts'][0]]);
        \App\Support\BoardUnread::markPage($b->id, $forum['thread'], [$forum['posts'][1]]);
        // Seed account-local records independently of the separate HTTP permission tests.
        DB::table('board_post_reactions')->insert([
            ['user_id'=>$a->id,'post_id'=>$forum['posts'][0],'created_at'=>now()],
            ['user_id'=>$b->id,'post_id'=>$forum['posts'][1],'created_at'=>now()],
        ]);
        $foreignForum=ArchiveFixtures::forumThread($b, 1, now()->toDateTimeString());
        DB::table('board_thread_subscriptions')->insert([
            ['user_id'=>$a->id,'thread_id'=>$forum['thread'],'created_at'=>now()],
            ['user_id'=>$b->id,'thread_id'=>$foreignForum['thread'],'created_at'=>now()],
        ]);
        config(['library.enabled'=>true,'playtime.enabled'=>true,'playtime.community_consent_enabled'=>true]);
        $this->actingAs($a);
        $ownRows=array_values(array_filter($this->rows(),fn($r)=>str_starts_with($r['kind'],'forum_read_')));
        $this->assertSame(['forum_read_legacy','forum_read_state','forum_read_post'],array_column($ownRows,'kind'));
        $this->assertSame($forum['posts'][0],$ownRows[2]['post_id']);
        $this->assertSame([$forum['posts'][0]],collect($this->rows())->where('kind','forum_reaction')->pluck('post_id')->values()->all());
        $this->assertSame([$forum['thread']],collect($this->rows())->where('kind','forum_subscription')->pluck('thread_id')->values()->all());
        $this->actingAs($b);
        $foreignRows=array_values(array_filter($this->rows(),fn($r)=>$r['kind']==='forum_read_post'));
        $this->assertSame([['kind'=>'forum_read_post','thread_id'=>$forum['thread'],'post_id'=>$forum['posts'][1]]],$foreignRows);
        $this->assertSame([$forum['posts'][1]],collect($this->rows())->where('kind','forum_reaction')->pluck('post_id')->values()->all());
        $this->assertSame([$foreignForum['thread']],collect($this->rows())->where('kind','forum_subscription')->pluck('thread_id')->values()->all());
        app(PersonalLibrary::class)->save($a,$game['game'],['status'=>'playing','favorite'=>true,'note'=>'synthetic']);
        app(ManualPlaytime::class)->replace($a,$game['game'],['seconds'=>42,'revision'=>0]);
        app(CommunityPlaytimeConsent::class)->replace($a,true,0,1,0);
        app(PlaySessions::class)->start($a,$game['game'],$game['file'],'00000000-0000-4000-8000-000000000081');
        $this->travel(15)->seconds();
        app(PlaySessions::class)->event($a,'00000000-0000-4000-8000-000000000081',1,'end');
        $la=app(CollectionMetadata::class)->create($a,['title'=>'Own fixture','visibility'=>'private']);
        $lb=app(CollectionMetadata::class)->create($b,['title'=>'Foreign public fixture','visibility'=>'public']);
        $name='00000000-0000-4000-8000-000000000081.png';
        $this->attachment($a,$name,$la->id,'owned bytes');
        $foreignName='00000000-0000-4000-8000-000000000082.png';
        $this->attachment($b,$foreignName,$lb->id,'foreign bytes');
        // Unregistered private/public bytes have no ownership evidence and must
        // survive even a successful synthetic physical-account deletion.
        $unregisteredPrivate='00000000-0000-4000-8000-000000000083.png';
        Storage::disk(ContentAttachments::DISK)->put('images/'.$unregisteredPrivate,'unregistered private bytes');
        $unregisteredPublic='attachments/ci-unregistered-public-083.png';
        Storage::disk('local')->put($unregisteredPublic,'unregistered public bytes');
        $ownSave=ArchiveFixtures::savegame($a,$game['file'],3);
        $foreignSave=ArchiveFixtures::savegame($b,$game['file'],3);
        DB::table('sessions')->insert(['id'=>'ci-account-erasure-session','user_id'=>$a->id,'payload'=>'synthetic','last_activity'=>1]);
        ArchiveFixtures::backupToken($a);
        $foreignToken=ArchiveFixtures::backupToken($b);
        $foreignHash=hash('sha256',$foreignToken);
        unset($foreignToken);
        $audit1=DB::table('backup_permission_audit')->insertGetId(['actor_id'=>$b->id,'target_user_id'=>$a->id,'granted'=>true,'created_at'=>now()]);
        $audit2=DB::table('backup_permission_audit')->insertGetId(['actor_id'=>$a->id,'target_user_id'=>$b->id,'granted'=>false,'created_at'=>now()]);
        $audit3=DB::table('backup_permission_audit')->insertGetId(['actor_id'=>$b->id,'target_user_id'=>$b->id,'granted'=>true,'created_at'=>now()]);
        $metadataResource=DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$b->id,'title'=>'Synthetic metadata pseudonym fixture',
            'desc_md'=>'','desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/fixture',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $stamp=now()->subMinute();
        $metadataClaim=DB::table('resource_metadata_claims')->insertGetId([
            'resource_id'=>$metadataResource,'kind'=>'license','label'=>'Private reviewed license',
            'source_label'=>'PRIVATE_P04_METADATA_SOURCE','source_url'=>'https://example.invalid/private-source',
            'evidence'=>'PRIVATE_P04_METADATA_EVIDENCE','recorded_by'=>$a->id,'reviewed_by'=>$b->id,
            'published_by'=>$b->id,'withdrawn_by'=>$a->id,'status'=>'withdrawn','reviewed_at'=>now()->subMinute(),
            'published_at'=>$stamp,'publication_verified_at'=>$stamp,'withdrawn_at'=>now(),'withdrawn_from_status'=>'accepted',
            'withdrawal_reason'=>'Synthetic correction','revision'=>2,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $stamp=now();
        $metadataClaim2=DB::table('resource_metadata_claims')->insertGetId([
            'resource_id'=>$metadataResource,'kind'=>'creator','label'=>'Verified synthetic creator',
            'source_label'=>'PRIVATE_P04_CREATOR_SOURCE','source_url'=>'https://example.invalid/private-creator',
            'evidence'=>'PRIVATE_P04_CREATOR_EVIDENCE','recorded_by'=>$b->id,'reviewed_by'=>$a->id,
            'published_by'=>$a->id,'withdrawn_by'=>null,'status'=>'accepted','reviewed_at'=>now()->subMinute(),
            'published_at'=>$stamp,'publication_verified_at'=>$stamp,'revision'=>1,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $metadataPseudonym=app(\App\Services\ResourceMetadataActorPrivacy::class)->pseudonym((int)$a->id);
        // Historical register attribution must not be silently nulled by
        // ON DELETE SET NULL while leaving a person's hint body behind.
        $event=DB::table('lost_game_search_events')->insertGetId([
            'game_id'=>$game['game'],'revision'=>1,'state'=>'pending','actor_id'=>$a->id,'created_at'=>now(),
        ]);
        $search=DB::table('lost_game_search_events')->insertGetId([
            'game_id'=>$game['game'],'revision'=>2,'state'=>'searching','actor_id'=>$b->id,'created_at'=>now(),
        ]);
        $hint=DB::table('lost_game_recovery_hints')->insertGetId([
            'search_event_id'=>$search,'submitted_by'=>$a->id,'hint'=>'PRIVATE-DELETED-REGISTER-HINT','created_at'=>now(),
        ]);
        $otherHint=DB::table('lost_game_recovery_hints')->insertGetId([
            'search_event_id'=>$search,'submitted_by'=>$b->id,'hint'=>'FOREIGN-REGISTER-HINT','created_at'=>now(),
        ]);
        $source=DB::table('archive_sources')->insertGetId([
            'game_id'=>$game['game'],'kind'=>'other','source_label'=>'Synthetic source',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $review=DB::table('lost_game_recovery_reviews')->insertGetId([
            'search_event_id'=>$search,'hint_id'=>$hint,'source_id'=>$source,'source_revision'=>1,
            'proposed_by'=>$a->id,'reviewed_by'=>$b->id,'state'=>'rejected','created_at'=>now(),'reviewed_at'=>now(),
        ]);
        $otherReview=DB::table('lost_game_recovery_reviews')->insertGetId([
            'search_event_id'=>$search,'hint_id'=>$otherHint,'source_id'=>$source,'source_revision'=>1,
            'proposed_by'=>$b->id,'reviewed_by'=>$a->id,'state'=>'rejected','created_at'=>now(),'reviewed_at'=>now(),
        ]);
        app(\App\Services\IsolatedAccountErasure::class)->erase($a,0);
        $this->assertDatabaseHas('lost_game_search_events',['id'=>$event,'actor_id'=>null,'state'=>'pending']);
        $this->assertDatabaseHas('lost_game_search_events',['id'=>$search,'actor_id'=>$b->id,'state'=>'searching']);
        $this->assertDatabaseHas('lost_game_recovery_hints',['id'=>$hint,'submitted_by'=>null,'hint'=>'']);
        $this->assertDatabaseHas('lost_game_recovery_hints',['id'=>$otherHint,'submitted_by'=>$b->id,'hint'=>'FOREIGN-REGISTER-HINT']);
        $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$review,'proposed_by'=>null,'reviewed_by'=>$b->id,'state'=>'rejected','hint_id'=>$hint]);
        $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$otherReview,'proposed_by'=>$b->id,'reviewed_by'=>null,'state'=>'rejected','hint_id'=>$otherHint]);
        app(\App\Services\LostGamePrivacy::class)->requireNoRawActor(DB::connection(),(int)$a->id);
        $this->assertDatabaseMissing('users',['id'=>$a->id]);
        foreach (['board_threads_tracker','board_read_states','board_read_posts','board_post_reactions','board_thread_subscriptions'] as $table) {
            $this->assertDatabaseMissing($table,['user_id'=>$a->id]);
            $this->assertDatabaseHas($table,['user_id'=>$b->id]);
        }
        $this->assertDatabaseHas('board_read_posts',['user_id'=>$b->id,'post_id'=>$forum['posts'][1]]);
        $this->assertDatabaseHas('backup_permission_audit',['id'=>$audit1,'actor_id'=>$b->id,'target_user_id'=>null,'granted'=>1]);
        $this->assertDatabaseHas('backup_permission_audit',['id'=>$audit2,'actor_id'=>null,'target_user_id'=>$b->id,'granted'=>0]);
        $this->assertDatabaseHas('backup_permission_audit',['id'=>$audit3,'actor_id'=>$b->id,'target_user_id'=>$b->id,'granted'=>1]);
        $this->assertDatabaseMissing('backup_permission_audit',['actor_id'=>$a->id]);
        $this->assertDatabaseMissing('backup_permission_audit',['target_user_id'=>$a->id]);
        $this->assertDatabaseMissing('permission_user',['user_id'=>$a->id]);
        $this->assertDatabaseHas('resource_metadata_claims',[
            'id'=>$metadataClaim,'recorded_by'=>null,'recorded_by_pseudonym'=>$metadataPseudonym,
            'reviewed_by'=>$b->id,'reviewed_by_pseudonym'=>null,'published_by'=>$b->id,
            'published_by_pseudonym'=>null,'withdrawn_by'=>null,'withdrawn_by_pseudonym'=>$metadataPseudonym,
            'evidence'=>'PRIVATE_P04_METADATA_EVIDENCE',
        ]);
        $this->assertDatabaseHas('resource_metadata_claims',[
            'id'=>$metadataClaim2,'recorded_by'=>$b->id,'recorded_by_pseudonym'=>null,
            'reviewed_by'=>null,'reviewed_by_pseudonym'=>$metadataPseudonym,
            'published_by'=>null,'published_by_pseudonym'=>$metadataPseudonym,
        ]);
        $this->assertDatabaseHas('resources',['id'=>$metadataResource,'user_id'=>$b->id]);
        config(['resource_metadata.read_enabled'=>true]);
        $this->get('/resources/gfx/tiles/'.$metadataResource)->assertOk()
            ->assertSee('data-resource-license="unknown"',false)->assertSee('Verified synthetic creator')
            ->assertDontSee('PRIVATE_P04_METADATA_SOURCE')->assertDontSee('PRIVATE_P04_METADATA_EVIDENCE')
            ->assertDontSee('PRIVATE_P04_CREATOR_SOURCE')->assertDontSee('PRIVATE_P04_CREATOR_EVIDENCE')
            ->assertDontSee($metadataPseudonym);
        $this->assertTrue(hash_equals($foreignHash,$b->fresh()->backup_token_hash));
        foreach (['user_settings','user_role_user','sessions','user_game_states','user_manual_playtimes','play_sessions',
            'playtime_generations','playtime_community_consents','user_lists','games_savegames','content_attachments'] as $table) {
            $this->assertDatabaseMissing($table,['user_id'=>$a->id]);
        }
        $this->assertDatabaseCount('play_session_credits',0);
        $this->assertDatabaseMissing('games_savegames',['id'=>$ownSave]);
        Storage::disk(ContentAttachments::DISK)->assertMissing('images/'.$name);
        $this->assertDatabaseMissing('content_attachments',['filename'=>$unregisteredPrivate]);
        $this->assertSame('unregistered private bytes',Storage::disk(ContentAttachments::DISK)->get('images/'.$unregisteredPrivate));
        $this->assertSame('unregistered public bytes',Storage::disk('local')->get($unregisteredPublic));
        $this->assertDatabaseHas('users',['id'=>$b->id]);
        $this->assertDatabaseHas('user_lists',['id'=>$lb->id,'is_public'=>true]);
        $this->assertDatabaseHas('games_files',['id'=>$game['file']]);
        $this->assertDatabaseHas('games_savegames',['id'=>$foreignSave]);
        $this->assertSame('foreign bytes',Storage::disk(ContentAttachments::DISK)->get('images/'.$foreignName));
    }

    public function test_offline_physical_account_deletion_refuses_public_archive_dependencies_before_erasure(): void
    {
        $a=ArchiveFixtures::account('ci-account-erasure-blocked');
        $game=ArchiveFixtures::game($a);
        $save=ArchiveFixtures::savegame($a,$game['file'],3);
        try {
            app(\App\Services\IsolatedAccountErasure::class)->erase($a,0);
            $this->fail('Account with unresolved public dependencies was deleted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            $this->assertSame(409,$e->getStatusCode());
        }
        $this->assertDatabaseHas('users',['id'=>$a->id]);
        $this->assertDatabaseHas('games',['id'=>$game['game'],'user_id'=>$a->id]);
        $this->assertDatabaseHas('games_savegames',['id'=>$save]);
        $this->assertDatabaseMissing('playtime_generations',['user_id'=>$a->id]);
    }

    public function test_suspension_retains_privacy_contact_without_granting_data_access(): void
    {
        $a=ArchiveFixtures::account('p04-privacy-suspended','member',true);
        $this->actingAs($a)->get(self::PAGE)->assertForbidden()->assertSee('data-p04-suspended-contact',false);
        $this->getJson(self::EXPORT)->assertForbidden();
        $this->postJson(self::ERASE,['confirm'=>'1','generation'=>0])->assertForbidden();
    }
}
