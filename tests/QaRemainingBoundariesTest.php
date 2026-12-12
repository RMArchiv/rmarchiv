<?php

declare(strict_types=1);

namespace Tests;

use App\Helpers\DatabaseHelper;
use App\Models\Game;
use App\Models\Shoutbox;
use App\Models\UserList;
use App\Services\CollectionMetadata;
use App\Support\GameListOrder;
use App\Support\PublicCatalogStatistics;
use App\Support\RelatedGames;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class QaRemainingBoundariesTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_developer_relations_and_qa_game_do_not_affect_public_recommendations_or_totals(): void
    {
        $owner = ArchiveFixtures::account('qa-boundary-owner','owner');
        $source = ArchiveFixtures::game($owner);
        $candidate = ArchiveFixtures::game($owner);
        $qa = ArchiveFixtures::game($owner);
        $base = DB::table('games')->where('id',$source['game'])->first();
        DB::table('games')->where('id',$qa['game'])->update(['internal_qa'=>1,'views'=>999999,'maker_id'=>$base->maker_id]);
        DB::table('games')->where('id',$source['game'])->update(['views'=>11]);
        DB::table('games_files')->where('id',$qa['file'])->update(['downloadcount'=>500]);
        DB::table('games_files')->where('id',$source['file'])->update(['downloadcount'=>3]);
        $dev = DB::table('developer')->insertGetId(['name'=>'Hidden QA studio','short'=>'','website_url'=>'','user_id'=>$owner->id,'internal_qa'=>1]);
        foreach ([$source,$candidate] as $entry) {
            DB::table('games_developer')->insert(['game_id'=>$entry['game'],'developer_id'=>$dev,'user_id'=>$owner->id]);
        }
        foreach ([null,$owner] as $viewer) {
            $result=app(RelatedGames::class)->forVisibleGame(Game::with('maker')->findOrFail($source['game']),$viewer);
            $this->assertCount(0,$result);
        }
        $this->assertSame(11,(int)DatabaseHelper::getGameViewsMax());
        $this->assertSame(3,PublicCatalogStatistics::totals()['stats_downloadcount']);
        $this->assertSame(2,PublicCatalogStatistics::totals()['stats_gamecount']);
        $public = DB::table('developer')->insertGetId(['name'=>'Visible public studio','short'=>'','website_url'=>'','user_id'=>$owner->id]);
        DB::table('games_developer')->insert(['game_id'=>$candidate['game'],'developer_id'=>$public,'user_id'=>$owner->id]);
        $sorted=GameListOrder::apply(Game::catalogVisible(),'developer.name','asc')->pluck('games.id')->all();
        $this->assertSame([$source['game'],$candidate['game']],$sorted);
        $this->get('/users/'.$owner->id)->assertOk()->assertDontSee('Hidden QA studio')->assertSee('Visible public studio');
    }

    public function test_exact_historical_transfer_is_atomic_audited_and_idempotent(): void
    {
        $owner=ArchiveFixtures::account('qa-historical-owner','owner');
        $fixture=\Tests\Support\HistoricalQaFixtures::seed($owner);
        $baseId=$fixture['publicGame'];
        $args=['owner'=>(string)$owner->id];
        $preview=function () use ($args) {
            $this->assertSame(0,\Artisan::call('qa:historical-fixtures',$args));
            return json_decode(\Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        };
        $before=$preview();
        $this->assertSame(2,DB::table('games')->whereIn('id',[3794,3795])->where('lost_register_public',1)->count());
        $this->assertSame(['games'=>2,'developers'=>2],$before['changes']);
        $this->assertSame(0,DB::table('games')->whereIn('id',[3794,3795])->where('internal_qa',1)->count());
        $this->artisan('qa:historical-fixtures',$args+['--force'=>true])->assertExitCode(2);
        $apply=$args+['--force'=>true,'--expect'=>$before['digest']];
        DB::table('games_developer')->insert(['game_id'=>$baseId,'developer_id'=>2580,'user_id'=>$owner->id]);
        $this->artisan('qa:historical-fixtures',$apply)->assertFailed();
        $this->assertSame(0,DB::table('internal_qa_audit')->count());
        $this->assertSame(0,DB::table('internal_qa_developer_audit')->count());
        DB::table('games_developer')->where('game_id',$baseId)->where('developer_id',2580)->delete();
        DB::table('games_files')->where('id',5117)->update(['release_version'=>'Drift']);
        $this->artisan('qa:historical-fixtures',$apply)->assertFailed();
        $this->assertSame(0,DB::table('internal_qa_audit')->count());
        DB::table('games_files')->where('id',5117)->update(['release_version'=>'recommended']);
        $before=$preview();
        $this->artisan('qa:historical-fixtures',$args+['--force'=>true,'--expect'=>$before['digest']])->assertSuccessful();
        $after=$preview();
        $this->assertSame($before['preserved_digest'],$after['preserved_digest']);
        $this->assertNotSame($before['digest'],$after['digest']);
        $this->assertSame(2,DB::table('games')->whereIn('id',[3794,3795])->where('lost_register_public',0)->count());
        $this->assertSame(['games'=>0,'developers'=>0],$after['changes']);
        $this->artisan('qa:historical-fixtures',$args+['--force'=>true,'--expect'=>$after['digest']])->assertSuccessful();
        $this->assertSame(2,DB::table('games')->whereIn('id',[3794,3795])->where('internal_qa',1)->count());
        $this->assertSame(2,DB::table('developer')->whereIn('id',[2579,2580])->where('internal_qa',1)->count());
        $this->assertSame(2,DB::table('internal_qa_audit')->count());
        $this->assertSame(2,DB::table('internal_qa_developer_audit')->count());
        $this->assertDatabaseHas('games',['id'=>$baseId,'internal_qa'=>0]);
        $this->assertSame(2,DB::table('games_developer')->where('game_id',3794)->count());
    }

    public function test_historical_preflight_refuses_uninventoried_dependents_without_writes(): void
    {
        $owner=ArchiveFixtures::account('qa-extra-dependency-owner','owner');
        $fixture=\Tests\Support\HistoricalQaFixtures::seed($owner);
        $args=['owner'=>(string)$owner->id];
        $this->assertSame(0,\Artisan::call('qa:historical-fixtures',$args));
        $preview=json_decode(\Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $apply=$args+['--force'=>true,'--expect'=>$preview['digest']];
        $cases=[
            ['games_coupdecoeur',['game_id'=>3794]],
            ['user_credits',['game_id'=>3795,'credit_type_id'=>1]],
            ['games_awards',['game_id'=>$fixture['publicGame'],'developer_id'=>2580,'award_cat_id'=>1,'award_page_id'=>1]],
            ['users_developers',['developer_id'=>2579,'approved'=>0,'approval_note'=>'Synthetic']],
            ['tag_relations',['content_type'=>'game','content_id'=>3795,'tag_id'=>1]],
            ['user_reports',['content_type'=>'comment','content_id'=>966,'reason'=>'Synthetic','closed'=>0,'closed_at'=>now()]],
            ['player_feedback',['gamefile_id'=>5117,'issue_desc'=>'Synthetic','known_patches'=>'','steps_to'=>'','savegame_slot'=>1]],
            ['easyticket',['gamefile_id'=>5117,'userreport'=>'Synthetic','player_version'=>'0','known_patches'=>'']],
            ['archive_sources',['game_id'=>$fixture['publicGame'],'gamefile_id'=>5117,'kind'=>'other','source_label'=>'Synthetic','evidence'=>'Synthetic']],
            ['play_sessions',['game_id'=>$fixture['publicGame'],'gamefile_id'=>5117,'session_key'=>'00000000-0000-4000-8000-000000000001',
                'state'=>'active','last_event'=>'start','started_at_epoch'=>1,'last_seen_epoch'=>1]],
        ];
        foreach ($cases as [$table,$values]) {
            $actor=in_array($table,['archive_sources'],true)?[]:['user_id'=>$owner->id];
            $id=DB::table($table)->insertGetId($values+$actor+['created_at'=>now(),'updated_at'=>now()]);
            $this->assertSame(1,\Artisan::call('qa:historical-fixtures',$args),$table);
            $this->assertStringContainsString('Historical inventory drift:',\Artisan::output(),$table);
            $this->assertSame(1,\Artisan::call('qa:historical-fixtures',$apply),$table);
            $this->assertDatabaseCount('internal_qa_audit',0);
            $this->assertDatabaseCount('internal_qa_developer_audit',0);
            $this->assertDatabaseHas($table,['id'=>$id]);
            DB::table($table)->where('id',$id)->delete();
        }
        $this->assertSame(0,\Artisan::call('qa:historical-fixtures',$args));
        $this->assertSame($preview,json_decode(\Artisan::output(),true,512,JSON_THROW_ON_ERROR));
    }

    public function test_historical_preflight_refuses_lost_register_dependencies(): void
    {
        $owner=ArchiveFixtures::account('qa-register-dependency-owner','owner');
        \Tests\Support\HistoricalQaFixtures::seed($owner);
        $args=['owner'=>(string)$owner->id];
        $this->assertSame(0,\Artisan::call('qa:historical-fixtures',$args));
        $preview=json_decode(\Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $apply=$args+['--force'=>true,'--expect'=>$preview['digest']];
        DB::table('lost_game_visibility_guards')->insert(['game_id'=>3794,'public_key'=>1]);
        $this->artisan('qa:historical-fixtures',$args)->expectsOutput('Historical inventory drift: lost_game_visibility_guards. Reconcile the inventory before any transfer.')->assertFailed();
        $this->artisan('qa:historical-fixtures',$apply)->assertFailed();
        DB::table('lost_game_visibility_guards')->where('game_id',3794)->delete();
        DB::table('lost_game_search_events')->insert(['game_id'=>3794,'revision'=>1,'state'=>'withdrawn','actor_id'=>$owner->id,'created_at'=>now()]);
        $this->artisan('qa:historical-fixtures',$args)->expectsOutput('Historical inventory drift: lost_game_search_events. Reconcile the inventory before any transfer.')->assertFailed();
        $this->artisan('qa:historical-fixtures',$apply)->assertFailed();
        $this->assertDatabaseCount('internal_qa_audit',0);
        $this->assertDatabaseCount('internal_qa_developer_audit',0);
        $this->assertDatabaseHas('games',['id'=>3794,'internal_qa'=>0,'lost_register_public'=>1]);
        $this->assertDatabaseHas('lost_game_search_events',['game_id'=>3794,'revision'=>1,'state'=>'withdrawn']);
    }

    public function test_historical_preflight_refuses_mixed_or_unrelated_classification_audit(): void
    {
        $owner=ArchiveFixtures::account('qa-audit-drift-owner','owner');
        \Tests\Support\HistoricalQaFixtures::seed($owner);
        $args=['owner'=>(string)$owner->id];
        $this->assertSame(0,\Artisan::call('qa:historical-fixtures',$args));
        $preview=json_decode(\Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $apply=$args+['--force'=>true,'--expect'=>$preview['digest']];
        DB::table('games')->where('id',3794)->update(['internal_qa'=>1]);
        $this->artisan('qa:historical-fixtures',$args)->expectsOutput('Historical identity mismatch: mixed classification.')->assertFailed();
        $this->artisan('qa:historical-fixtures',$apply)->assertFailed();
        $this->assertDatabaseHas('games',['id'=>3795,'internal_qa'=>0]);
        $this->assertDatabaseCount('internal_qa_audit',0);
        DB::table('games')->where('id',3794)->update(['internal_qa'=>0]);
        $id=DB::table('internal_qa_developer_audit')->insertGetId(['developer_id'=>2579,'old_value'=>1,'new_value'=>0,'reason'=>'Unrelated synthetic mark','created_at'=>now()]);
        $this->artisan('qa:historical-fixtures',$args)->assertFailed();
        $this->artisan('qa:historical-fixtures',$apply)->assertFailed();
        $this->assertDatabaseHas('internal_qa_developer_audit',['id'=>$id,'reason'=>'Unrelated synthetic mark']);
        DB::table('internal_qa_developer_audit')->where('id',$id)->delete();
        $this->artisan('qa:historical-fixtures',$apply)->assertSuccessful();
        $this->assertSame(0,\Artisan::call('qa:historical-fixtures',$args));
        $after=json_decode(\Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(['games'=>0,'developers'=>0],$after['changes']);
        DB::table('internal_qa_developer_audit')->where('developer_id',2579)->update(['reason'=>'Wrong synthetic audit reason']);
        $this->artisan('qa:historical-fixtures',$args)->assertFailed();
        $this->artisan('qa:historical-fixtures',$args+['--force'=>true,'--expect'=>$after['digest']])->assertFailed();
        $this->assertDatabaseCount('internal_qa_audit',2);
        $this->assertDatabaseCount('internal_qa_developer_audit',2);
    }

    public function test_backup_inventory_cannot_be_combined_with_writes_or_unverified_identity(): void
    {
        $args=['owner'=>'1','--backup-inventory'=>true];
        $this->artisan('qa:historical-fixtures',$args)->assertExitCode(2);
        $this->artisan('qa:historical-fixtures',$args+['--force'=>true,'--expect'=>str_repeat('a',64),
            '--expected-database'=>'rmarchiv_test','--expected-server'=>str_repeat('a',64)])->assertExitCode(2);
        $this->artisan('qa:historical-fixtures',['owner'=>'1','--expected-server'=>str_repeat('a',64)])->assertExitCode(2);
        $this->artisan('qa:historical-fixtures',$args+['--expected-database'=>'rmarchiv_test','--expected-server'=>str_repeat('a',64)])->assertFailed();
        $this->assertDatabaseCount('internal_qa_audit',0);
        $this->assertDatabaseCount('internal_qa_developer_audit',0);
    }

    public function test_historical_marker_cannot_be_published_or_renamed_and_public_shouts_remain_visible(): void
    {
        $owner=ArchiveFixtures::account('qa-content-owner','owner');
        $member=ArchiveFixtures::account('qa-content-member');
        $title='RMArchiv-QA-TEST-589 COLLECTION (synthetic)';
        $id=DB::table('user_lists')->insertGetId(['user_id'=>$owner->id,'title'=>$title,'desc_md'=>'QA fixture','desc_html'=>'QA fixture','is_public'=>0,'created_at'=>now(),'updated_at'=>now()]);
        $public=DB::table('user_lists')->insertGetId(['user_id'=>$owner->id,'title'=>'Ordinary public list','desc_md'=>'Ordinary','desc_html'=>'Ordinary','is_public'=>1,'created_at'=>now(),'updated_at'=>now()]);
        $qaShout='[RMArchiv-QA TEST DEV] hidden synthetic shout';
        foreach ([$qaShout,'Ordinary public shout'] as $shout) {
            DB::table('shoutbox')->insert(['user_id'=>$owner->id,'shout_md'=>$shout,'shout_html'=>$shout,'created_at'=>now()]);
        }
        \Cache::put('home.shoutbox', Shoutbox::with('user:id,name')->get(),600);
        $this->actingAs($owner)->get('/')->assertOk()->assertDontSee($qaShout)->assertSee('Ordinary public shout');
        $this->actingAs($member)->get('/')->assertOk()->assertDontSee($qaShout)->assertSee('Ordinary public shout');
        $path='/lists/'.$owner->id.'/show/'.$id;
        $this->actingAs($owner)->get($path)->assertOk()->assertSee($title)->assertDontSee('data-collection-share',false)->assertDontSee('data-list-visibility-form',false);
        $this->postJson('/lists/'.$id.'/visibility',['visibility'=>'public','confirm'=>'1'])->assertUnprocessable();
        $this->postJson('/lists/'.$id.'/edit',['title'=>'Unmarked title','desc'=>'QA fixture','revision'=>CollectionMetadata::revision(UserList::findOrFail($id))])->assertUnprocessable();
        $this->postJson('/lists/create',['title'=>$title,'desc'=>'Fixture','visibility'=>'public'])->assertUnprocessable();
        $this->assertDatabaseHas('user_lists',['id'=>$id,'title'=>$title,'is_public'=>0]);
        // Even a historically inconsistent public flag must not expose the fixture.
        DB::table('user_lists')->where('id',$id)->update(['is_public'=>1]);
        foreach ([$member,null] as $viewer) {
            if ($viewer) $this->actingAs($viewer); else auth()->logout();
            $this->get($path)->assertNotFound();
            $this->get('/lists/'.$owner->id)->assertOk()->assertDontSee($title)->assertSee('Ordinary public list');
            $this->getJson('/api/v3/lists/'.$id)->assertNotFound();
            $this->getJson('/api/v3/lists/'.$public)->assertOk();
            $this->get('/shoutbox')->assertOk()->assertDontSee($qaShout)->assertSee('Ordinary public shout');
            $this->get('/users/'.$owner->id)->assertOk()->assertDontSee($title)->assertDontSee($qaShout);
        }
        $this->assertSame(['Ordinary public shout'],Shoutbox::publiclyVisible()->pluck('shout_md')->all());
        $this->assertDatabaseHas('shoutbox',['shout_md'=>$qaShout]);
    }
}
