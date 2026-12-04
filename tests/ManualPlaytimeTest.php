<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ManualPlaytime;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ArchiveFixtures;

final class ManualPlaytimeTest extends TestCase
{
    use RefreshDatabase;

    private function assertHttpFailure(int $status,callable $call): void
    {
        try {
            $call();
            $this->fail('Expected HTTP exception '.$status);
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status,$e->getStatusCode());
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->assertSame(404,$status);
        }
    }

    public function test_private_manual_total_corrections_and_retries(): void
    {
        $owner=ArchiveFixtures::account('manual-time-owner');
        $other=ArchiveFixtures::account('manual-time-other','admin');
        $game=ArchiveFixtures::game($owner)['game'];
        $service=app(ManualPlaytime::class);
        $this->assertHttpFailure(404,fn()=>$service->get($owner,$game));
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $this->assertSame(['seconds'=>0,'revision'=>0],$service->get($owner,$game));
        $this->assertSame(['seconds'=>0,'revision'=>0],$service->clear($owner,$game,0));
        $this->assertDatabaseCount('user_manual_playtimes',0);
        $input=['seconds'=>3600,'revision'=>0];
        $first=$service->replace($owner,$game,$input);
        $this->assertSame(['seconds'=>3600,'revision'=>1],$first);
        $row=DB::table('user_manual_playtimes')->first();
        $this->assertSame($first,$service->replace($owner,$game,$input));
        $this->assertEquals($row,DB::table('user_manual_playtimes')->first());
        $this->assertSame(['seconds'=>0,'revision'=>0],$service->get($other,$game));
        $this->assertSame([] ,iterator_to_array($service->export($other)));
        $this->assertHttpFailure(409,fn()=>$service->replace($owner,$game,['seconds'=>7200,'revision'=>0]));
        $this->assertSame(['seconds'=>1800,'revision'=>2],$service->replace($owner,$game,['seconds'=>1800,'revision'=>1]));
        $this->assertSame(['seconds'=>0,'revision'=>3],$service->clear($owner,$game,2));
        $this->assertSame(['seconds'=>0,'revision'=>3],$service->clear($owner,$game,2));
        $this->assertHttpFailure(409,fn()=>$service->replace($owner,$game,$input));
        $this->assertSame([['game_id'=>$game,'seconds'=>0,'revision'=>3]],iterator_to_array($service->export($owner)));
        $this->assertDatabaseCount('user_manual_playtimes',1);
        $this->assertDatabaseCount('user_game_states',0);
        $this->assertDatabaseCount('user_lists',0);
    }

    public function test_validation_visibility_ban_and_feature_boundaries(): void
    {
        config(['library.enabled'=>true,'playtime.enabled'=>true]);
        $owner=ArchiveFixtures::account('manual-time-validation');
        $banned=ArchiveFixtures::account('manual-time-banned','member',true);
        $game=ArchiveFixtures::game($owner)['game'];
        $hidden=ArchiveFixtures::game($owner,true)['game'];
        $service=app(ManualPlaytime::class);
        foreach ([-1,315360001,1.5,'NaN',[],null] as $seconds) {
            try {
                $service->replace($owner,$game,['seconds'=>$seconds,'revision'=>0]);
                $this->fail('Invalid seconds accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('seconds',$e->errors());
            }
        }
        $this->assertHttpFailure(422,fn()=>$service->replace($owner,$game,['seconds'=>1,'revision'=>0,'user_id'=>$banned->id]));
        $this->assertHttpFailure(403,fn()=>$service->replace($banned,$game,['seconds'=>1,'revision'=>0]));
        $this->assertHttpFailure(404,fn()=>$service->replace($owner,$hidden,['seconds'=>1,'revision'=>0]));
        $this->assertDatabaseCount('user_manual_playtimes',0);
        $this->assertSame(['seconds'=>315360000,'revision'=>1],$service->replace($owner,$game,['seconds'=>315360000,'revision'=>0]));
        DB::table('games')->where('id',$game)->update(['nsfw'=>1]);
        $this->assertHttpFailure(404,fn()=>$service->get($owner,$game));
        $this->assertSame([['game_id'=>$game,'seconds'=>315360000,'revision'=>1]],iterator_to_array($service->export($owner)));
        config(['library.enabled'=>false]);
        $this->assertHttpFailure(404,fn()=>iterator_to_array($service->export($owner)));
    }

    public function test_schema_rejects_duplicate_out_of_range_and_missing_parents(): void
    {
        $owner=ArchiveFixtures::account('manual-time-schema');
        $game=ArchiveFixtures::game($owner)['game'];
        $row=['user_id'=>$owner->id,'game_id'=>$game,'seconds'=>10,'revision'=>1];
        DB::table('user_manual_playtimes')->insert($row);
        foreach ([$row,array_replace($row,['game_id'=>2147483647]),array_replace($row,['user_id'=>2147483647])] as $invalid) {
            try {
                DB::table('user_manual_playtimes')->insert($invalid);
                $this->fail('Invalid database row accepted');
            } catch (QueryException $e) {
                $this->assertNotEmpty($e->errorInfo);
            }
        }
        foreach (['seconds'=>315360001,'revision'=>0] as $column=>$value) {
            try {
                DB::table('user_manual_playtimes')->where('user_id',$owner->id)->update([$column=>$value]);
                $this->fail('Invalid database correction accepted');
            } catch (QueryException $e) {
                $this->assertNotEmpty($e->errorInfo);
            }
        }
        $this->assertDatabaseHas('user_manual_playtimes',$row);
    }
}
