<?php

declare(strict_types=1);

namespace Tests;

use App\Services\LostGamePrivacy;
use App\Services\LostGameRecoveryHints;
use App\Services\LostGameSearchRegister;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class LostGamePrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const EXPORT='/library/privacy/all/export';

    private function records(): array
    {
        $response=$this->get(self::EXPORT)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeader('Referrer-Policy','no-referrer');
        $rows=array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),
            explode("\n",trim($response->streamedContent())));
        $this->assertSame(['kind'=>'end'],array_pop($rows));
        return array_values(array_filter($rows,fn($row)=>str_starts_with($row['kind'],'lost_game_')));
    }

    public function test_export_only_own_hint_and_actions_even_with_flag_off_and_hidden_game(): void
    {
        config(['preservation.lost_game_register_enabled'=>true]);
        $admin=ArchiveFixtures::account('lost-export-admin','admin');
        $owner=ArchiveFixtures::account('lost-export-owner','owner');
        $a=ArchiveFixtures::account('lost-export-a');
        $b=ArchiveFixtures::account('lost-export-b');
        $banned=ArchiveFixtures::account('lost-export-banned','member',true);
        $game=ArchiveFixtures::game($admin);
        $id=$game['game'];
        $register=app(LostGameSearchRegister::class);
        $register->transition($admin,$id,0,'pending');
        $register->transition($owner,$id,1,'searching');
        $hints=app(LostGameRecoveryHints::class);
        $hints->submit($a,$id,2,"OWN-HINT-A\nsecond line",0);
        $hints->submit($b,$id,2,'FOREIGN-HINT-B',0);
        // Synthetic review history. This test exercises export, not approval.
        $event=DB::table('lost_game_search_events')->where('game_id',$id)->where('revision',2)->value('id');
        $hint=DB::table('lost_game_recovery_hints')->where('submitted_by',$a->id)->value('id');
        $source=DB::table('archive_sources')->insertGetId([
            'game_id'=>$id,'kind'=>'other','source_label'=>'PRIVATE-SOURCE-CANARY','evidence'=>'PRIVATE-EVIDENCE-CANARY',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('lost_game_recovery_reviews')->insert([
            'search_event_id'=>$event,'hint_id'=>$hint,'source_id'=>$source,'source_revision'=>1,
            'proposed_by'=>$admin->id,'reviewed_by'=>$owner->id,'state'=>'rejected',
            'created_at'=>now(),'reviewed_at'=>now(),
        ]);
        app(\App\Services\LostGameVisibilityGuard::class)->change($owner,$id,['internal_qa'=>1]);
        config(['preservation.lost_game_register_enabled'=>false]);
        $this->getJson(self::EXPORT)->assertUnauthorized();
        $this->actingAs($banned)->getJson(self::EXPORT)->assertForbidden();
        foreach ([[$a,"OWN-HINT-A\nsecond line"],[$b,'FOREIGN-HINT-B']] as [$actor,$value]) {
            $this->actingAs($actor)->get('/library/privacy/all')->assertOk()->assertSee(__('p04privacy.lost_game_export'));
            $this->getJson(self::EXPORT.'?user_id='.$owner->id)->assertUnprocessable();
            $rows=$this->records();
            $this->assertCount(1,$rows);
            $this->assertSame(['kind','game_id','revision','hint','created_at'],array_keys($rows[0]));
            $this->assertSame($value,$rows[0]['hint']);
            $this->assertSame($id,$rows[0]['game_id']);
            $this->assertSame(2,$rows[0]['revision']);
        }
        foreach ([[$admin,['pending'],['proposed']],[$owner,['searching','withdrawn'],['rejected']]] as [$actor,$states,$actions]) {
            $this->actingAs($actor);
            $rows=collect($this->records());
            $this->assertSame($states,$rows->where('kind','lost_game_search_action')->pluck('state')->all());
            $this->assertSame($actions,$rows->where('kind','lost_game_recovery_action')->pluck('action')->all());
            $this->assertCount(0,$rows->where('kind','lost_game_recovery_hint'));
            foreach ($rows as $row) {
                $this->assertSame(['kind','game_id','revision',$row['kind']==='lost_game_search_action'?'state':'action','created_at'],array_keys($row));
            }
            $json=json_encode($rows,JSON_THROW_ON_ERROR);
            foreach (['OWN-HINT-A','FOREIGN-HINT-B','PRIVATE-SOURCE-CANARY','PRIVATE-EVIDENCE-CANARY','source_id','submitted_by','reviewed_by','actor_id'] as $canary) {
                $this->assertStringNotContainsString($canary,$json);
            }
        }
        $this->assertDatabaseCount('lost_game_recovery_hints',2);
        $this->assertDatabaseCount('lost_game_recovery_reviews',1);
    }

    public function test_erase_own_hints_and_refuse_stale_submission(): void
    {
        config(['preservation.lost_game_register_enabled'=>true]);
        $admin=ArchiveFixtures::account('hint-erase-admin','admin');
        $owner=ArchiveFixtures::account('hint-erase-owner','owner');
        $a=ArchiveFixtures::account('hint-erase-a');
        $b=ArchiveFixtures::account('hint-erase-b');
        $id=ArchiveFixtures::game($admin)['game'];
        $register=app(LostGameSearchRegister::class);
        $register->transition($admin,$id,0,'pending');
        $register->transition($owner,$id,1,'searching');
        $path='/preservation/lost-games/'.$id.'/hint';
        $data=['revision'=>2,'generation'=>0,'confirm'=>'1','hint'=>'PRIVATE-ERASE-CANARY'];
        $this->actingAs($a)->post($path,$data)->assertRedirect($path);
        $this->actingAs($b)->post($path,array_replace($data,['hint'=>'FOREIGN-KEEP-CANARY']))->assertRedirect($path);
        $hint=(int)DB::table('lost_game_recovery_hints')->where('submitted_by',$a->id)->value('id');
        $other=(array)DB::table('lost_game_recovery_hints')->where('submitted_by',$b->id)->first();
        config(['preservation.lost_game_register_enabled'=>false]);
        $this->actingAs($a)->postJson('/library/privacy/all/erase',['confirm'=>'1','generation'=>0,'user_id'=>$b->id])->assertUnprocessable();
        $this->post('/library/privacy/all/erase',['confirm'=>'1','generation'=>0])->assertRedirect('/library/privacy/all');
        $this->assertDatabaseHas('lost_game_recovery_hints',['id'=>$hint,'submitted_by'=>null,'hint'=>'']);
        $this->assertSame($other,(array)DB::table('lost_game_recovery_hints')->where('id',$other['id'])->first());
        $this->assertDatabaseHas('playtime_generations',['user_id'=>$a->id,'generation'=>1]);
        $this->assertSame([], $this->records());
        config(['preservation.lost_game_register_enabled'=>true]);
        $this->postJson($path,$data)->assertConflict();
        $this->postJson($path,array_diff_key($data,['generation'=>true]))->assertUnprocessable();
        $this->get($path)->assertOk()->assertSee('name="generation" value="1"',false);
        $this->actingAs($owner)->get('/preservation/lost-games/'.$id.'/hints')->assertOk()
            ->assertDontSee('PRIVATE-ERASE-CANARY')->assertSee('FOREIGN-KEEP-CANARY');
        $this->actingAs($a)->post($path,array_replace($data,['generation'=>1,'hint'=>'New intentional hint']))->assertRedirect($path);
        $this->assertSame('New intentional hint',$this->records()[0]['hint']);
        $this->assertDatabaseCount('lost_game_recovery_hints',3);
        $this->postJson('/library/privacy/all/erase',['confirm'=>'1','generation'=>0])->assertConflict();
    }

    public function test_partial_schema_refuses_export_before_streaming(): void
    {
        $actor=ArchiveFixtures::account('lost-export-partial');
        $this->assertTrue(app(LostGamePrivacy::class)->available(DB::connection()));
        $this->actingAs($actor);
        $this->assertSame([], $this->records());
        DB::table('migrations')->where('migration','2026_12_12_070000_create_lost_game_file_guards')->delete();
        $this->getJson(self::EXPORT)->assertConflict();
    }
}
