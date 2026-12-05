<?php

declare(strict_types=1);

namespace Tests;

use App\Services\CommunityPlaytimeConsent;
use App\Services\ManualPlaytime;
use App\Services\PlaytimePrivacy;
use App\Services\PlaySessions;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class PlaytimeRetentionTest extends TestCase
{
    use RefreshDatabase;

    private function seedSessions(int $user, array $game, int $count): array
    {
        $states=['active','paused','ended','expired','superseded'];
        $expected=[];
        for ($i=0;$i<$count;$i++) {
            $state=$states[$i%count($states)];
            $seconds=$i;
            $start=978307200+$i*60; // Old synthetic history must not be discarded.
            $row=[
                'user_id'=>$user,'game_id'=>$game['game'],'gamefile_id'=>$game['file'],
                'session_key'=>sprintf('00000000-0000-4000-8000-%012d',$i+1),
                'state'=>$state,'seconds'=>$seconds,'last_sequence'=>$i===0?0:1,
                'last_event'=>$i===0?'start':match($state) {'paused'=>'pause','ended'=>'end',default=>'heartbeat'},
                'started_at_epoch'=>$start,'last_seen_epoch'=>$start+$seconds,
                'created_at'=>'2001-01-01 00:00:00','updated_at'=>'2001-01-01 00:00:00',
            ];
            DB::table('play_sessions')->insert($row);
            $expected[]=['kind'=>'automatic','game_id'=>$game['game'],'gamefile_id'=>$game['file'],
                'seconds'=>$seconds,'state'=>$state,'started_at_epoch'=>$start,'last_seen_epoch'=>$start+$seconds];
        }
        return $expected;
    }

    public function test_a2_all_states_and_export_pages_survive_age_and_catalog_removal_until_explicit_erasure(): void
    {
        $catalog=ArchiveFixtures::account('retention-catalog');
        $player=ArchiveFixtures::account('retention-player');
        $other=ArchiveFixtures::account('retention-other','admin');
        $game=ArchiveFixtures::game($catalog);
        $expected=$this->seedSessions($player->id,$game,205);
        $foreign=$this->seedSessions($other->id,$game,5);
        config(['library.enabled'=>false,'playtime.enabled'=>false,'playtime.maintenance_enabled'=>false]);
        $this->actingAs($player);
        $export=fn()=>json_decode($this->get('/playtime/data/export')->assertOk()
            ->assertHeader('Cache-Control','no-store, private')->streamedContent(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame($expected,$export());
        $this->artisan('playtime:expire')->assertExitCode(0);
        $this->assertSame($expected,$export());

        config(['playtime.maintenance_enabled'=>true]);
        $this->artisan('playtime:expire',['--limit'=>'500'])->assertExitCode(0);
        foreach ($expected as &$row) {
            if (in_array($row['state'],['active','paused'],true)) $row['state']='expired';
        }
        unset($row);
        $this->assertSame($expected,$export());
        $this->artisan('playtime:expire',['--limit'=>'500'])->expectsOutput('Expired sessions: 0')->assertExitCode(0);
        $this->assertDatabaseCount('play_sessions',210);

        // Physical removal of both catalog records must no longer cascade to sessions.
        DB::table('games_files')->where('id',$game['file'])->delete();
        $this->assertSame($expected,$export());
        DB::table('games')->where('id',$game['game'])->delete();
        $this->assertSame($expected,$export());
        $this->postJson('/playtime/data/privacy/erase',['confirm'=>true,'generation'=>0])
            ->assertOk()->assertJsonPath('data.generation',1);
        $this->assertDatabaseMissing('play_sessions',['user_id'=>$player->id]);
        $this->assertSame([],$export());
        $this->assertDatabaseCount('play_sessions',5);
        foreach ($foreign as &$row) {
            if (in_array($row['state'],['active','paused'],true)) $row['state']='expired';
        }
        unset($row);
        $this->actingAs($other);
        $this->assertSame($foreign,$export());
    }

    public function test_removed_catalog_keeps_history_but_cannot_receive_new_time_or_replays(): void
    {
        $catalog=ArchiveFixtures::account('retention-removed-catalog');
        $player=ArchiveFixtures::account('retention-removed-player');
        $game=ArchiveFixtures::game($catalog);
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $sessions=app(PlaySessions::class);
        $key='00000000-0000-4000-8000-000000000001';
        $this->freezeSecond();
        $sessions->start($player,$game['game'],$game['file'],$key);
        $this->travel(15)->seconds();
        $sessions->event($player,$key,1,'heartbeat');
        $before=iterator_to_array(app(PlaytimePrivacy::class)->records($player),false);
        DB::table('games_files')->where('id',$game['file'])->delete();
        foreach ([fn()=>$sessions->start($player,$game['game'],$game['file'],$key),
            fn()=>$sessions->start($player,$game['game'],$game['file'],'00000000-0000-4000-8000-000000000002'),
            fn()=>$sessions->event($player,$key,2,'heartbeat'),
            fn()=>$sessions->abandon($player,$key,0,$game['file'])] as $mutate) {
            try {
                $mutate();
                $this->fail('Removed catalog accepted a playtime mutation.');
            } catch (ModelNotFoundException $e) {
                $this->assertSame(15,$before[0]['seconds']);
            }
        }
        $this->assertSame($before,iterator_to_array(app(PlaytimePrivacy::class)->records($player),false));
        $this->assertDatabaseCount('play_sessions',1);
        DB::table('games')->where('id',$game['game'])->delete();
        DB::table('users')->where('id',$player->id)->delete();
        $this->assertDatabaseCount('play_sessions',0);
    }

    public function test_physical_account_deletion_cascades_all_playtime_data_and_replay_barriers(): void
    {
        $catalog=ArchiveFixtures::account('retention-account-catalog');
        $player=ArchiveFixtures::account('retention-account-player');
        $other=ArchiveFixtures::account('retention-account-other');
        $game=ArchiveFixtures::game($catalog);
        config(['library.enabled'=>true,'playtime.enabled'=>true,'playtime.community_consent_enabled'=>true]);
        app(PlaytimePrivacy::class)->erase($player,0);
        app(CommunityPlaytimeConsent::class)->replace($player,true,0,1,1);
        app(ManualPlaytime::class)->replace($player,$game['game'],['seconds'=>321,'revision'=>0],1);
        $this->seedSessions($player->id,$game,5);
        $this->seedSessions($other->id,$game,5);
        foreach (['play_sessions','user_manual_playtimes','playtime_generations','playtime_community_consents'] as $table) {
            $this->assertDatabaseHas($table,['user_id'=>$player->id]);
        }
        DB::table('users')->where('id',$player->id)->delete();
        foreach (['play_sessions','user_manual_playtimes','playtime_generations','playtime_community_consents'] as $table) {
            $this->assertDatabaseMissing($table,['user_id'=>$player->id]);
        }
        $this->assertDatabaseCount('play_sessions',5);
        $this->assertDatabaseHas('games',['id'=>$game['game']]);
        $this->assertDatabaseHas('games_files',['id'=>$game['file']]);
        $this->assertDatabaseHas('users',['id'=>$other->id]);
    }
}
