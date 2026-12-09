<?php

declare(strict_types=1);

namespace Tests;

use App\Services\StagedUpload;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ArchiveFixtures;

final class StagedUploadRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_schedule_is_registered_once_with_explicit_apply_and_overlap_guard(): void
    {
        $events = array_values(array_filter(app(Schedule::class)->events(),
            fn ($event) => str_contains((string)$event->command, 'security:staged-uploads')));
        $this->assertCount(1, $events);
        $this->assertStringContainsString('security:staged-uploads --apply --scheduled', $events[0]->command);
        $this->assertSame('30 3 * * *', $events[0]->expression);
        $this->assertSame('UTC', $events[0]->timezone);
        $this->assertTrue($events[0]->withoutOverlapping);
        $this->assertSame(60, $events[0]->expiresAt);
    }

    public function test_report_and_apply_respect_exact_30_day_boundary_and_preserve_protected_files(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-09 12:00:00','UTC'));
        $cutoff = now('UTC')->subDays(30)->timestamp;
        $user = ArchiveFixtures::account('qa-staged-retention');
        $game = ArchiveFixtures::game($user);
        $disk = Storage::disk('staged_uploads');
        $public = Storage::disk('local');
        $make = function (string $scope, int $mtime, string $ext = 'zip') use ($user,$disk) {
            $uuid = (string)Str::uuid();
            $relative = $user->id.'/'.$scope.'/'.$uuid.'/file.'.$ext;
            $disk->put($relative, 'synthetic retention fixture');
            $this->assertTrue(touch($disk->path($relative), $mtime));
            return [$relative, $uuid.'.'.$ext];
        };
        [$expired] = $make('resources', $cutoff-1);
        [$expiredGame] = $make('games/'.$game['game'], $cutoff-86400);
        [$boundary] = $make('resources', $cutoff);
        [$fresh] = $make('resources', $cutoff+1);
        [$unknown] = $make('resources', $cutoff-1, 'unknown');
        [$linked] = $make('resources', $cutoff-1);
        [$gameCopy,$gameName] = $make('games/'.$game['game'], $cutoff-1);
        [$resourceCopy,$resourceName] = $make('resources', $cutoff-1);
        [$missingCopy,$missingName] = $make('games/'.$game['game'], $cutoff-1);
        [$orphanDestination,$orphanName] = $make('resources', $cutoff-1);
        $public->put('games/'.$gameName,'published game bytes');
        $public->put('resources/'.$resourceName,'published resource bytes');
        $public->put('resources/'.$orphanName,'existing destination bytes');
        $this->assertTrue(link($disk->path($linked), $public->path('resources/linked.zip')));
        $this->assertTrue(symlink($public->path('resources/linked.zip'), $disk->path('unknown-link')));
        $disk->put('unknown/nested/file.zip','unknown subtree');
        $this->assertTrue(touch($disk->path('unknown/nested/file.zip'),$cutoff-1));
        DB::table('games_files')->where('id',$game['file'])->update(['filename'=>'games/'.$gameName]);
        $withdrawn = (array)DB::table('games_files')->where('id',$game['file'])->sole();
        unset($withdrawn['id']);
        $withdrawn['filename'] = 'games/'.$missingName;
        $withdrawn['deleted_at'] = now();
        $withdrawnId = DB::table('games_files')->insertGetId($withdrawn);
        $resourceId = DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'charset','user_id'=>$user->id,'title'=>'Synthetic resource',
            'desc_md'=>'Fixture','desc_html'=>'<p>Fixture</p>','content_type'=>'archive',
            'content_path'=>'resources/'.$resourceName,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $keep = [$boundary,$fresh,$unknown,$linked,$gameCopy,$resourceCopy,$missingCopy,$orphanDestination,'unknown/nested/file.zip'];
        $snapshot = [];
        foreach ($keep as $file) $snapshot[$file] = $disk->get($file);
        $archiveSnapshot = [];
        foreach ($public->allFiles() as $file) $archiveSnapshot[$file] = $public->get($file);

        Log::spy();
        $this->assertSame(0,Artisan::call('security:staged-uploads'));
        $report = json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame('report',$report['mode']);
        $this->assertSame(2,$report['candidates']);
        $this->assertSame(4,$report['protected']);
        $this->assertSame(1,$report['linked']);
        $this->assertSame(3,$report['unknown']);
        $this->assertSame(0,$report['removed']);
        $disk->assertExists([$expired,$expiredGame,...$keep]);
        Log::shouldNotHaveReceived('log', ['info','Staged upload cleanup',\Mockery::any()]);

        $this->assertSame(0,Artisan::call('security:staged-uploads',['--apply'=>true]));
        $applied = json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame('apply',$applied['mode']);
        $this->assertSame(2,$applied['removed']);
        $this->assertSame(4,$applied['protected']);
        $this->assertSame(0,$applied['errors']);
        Log::shouldHaveReceived('log')->with('info','Staged upload cleanup',$applied)->once();
        $disk->assertMissing([$expired,$expiredGame]);
        foreach ($snapshot as $file=>$bytes) $this->assertSame($bytes,$disk->get($file));
        foreach ($archiveSnapshot as $file=>$bytes) $this->assertSame($bytes,$public->get($file));
        $this->assertTrue(is_link($disk->path('unknown-link')));
        $this->assertDatabaseHas('games_files',['id'=>$game['file'],'filename'=>'games/'.$gameName]);
        $this->assertDatabaseHas('games_files',['id'=>$withdrawnId,'filename'=>'games/'.$missingName,'deleted_at'=>$withdrawn['deleted_at']]);
        $this->assertDatabaseHas('resources',['id'=>$resourceId,'content_path'=>'resources/'.$resourceName]);

        $this->assertSame(0,Artisan::call('security:staged-uploads',['--apply'=>true]));
        $this->assertSame(0,json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR)['removed']);
    }

    public function test_scheduled_receipt_is_private_and_last_run_is_read_only(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 03:30:00','UTC'));
        $receipts = Storage::disk('staged_retention_receipts');
        $this->artisan('security:staged-uploads',['--last-run'=>true])
            ->expectsOutput('{"scheduled":false,"reason":"no-receipt"}')->assertFailed();
        $receipts->assertMissing('last-run.json');
        $this->artisan('security:staged-uploads')->assertSuccessful();
        $this->artisan('security:staged-uploads',['--apply'=>true])->assertSuccessful();
        $receipts->assertMissing('last-run.json');
        $this->artisan('security:staged-uploads',['--scheduled'=>true])->assertFailed();
        $this->artisan('security:staged-uploads',['--last-run'=>true,'--apply'=>true])->assertFailed();
        $this->artisan('security:staged-uploads',['--apply'=>true,'--scheduled'=>true])->assertSuccessful();
        $before = $receipts->get('last-run.json');
        $result = json_decode($before,true,512,JSON_THROW_ON_ERROR);
        $this->assertSame('2026-12-10T03:30:00Z',$result['finished_at_utc']);
        $this->assertTrue($result['success']);
        $this->assertSame(30,$result['retention_days']);
        $this->assertSame(0,$result['removed']);
        $this->assertSame(0600,fileperms($receipts->path('last-run.json')) & 0777);
        $disk = Storage::disk('staged_uploads');
        $old = '1/resources/'.Str::uuid().'/file.zip';
        $disk->put($old,'fixture');
        touch($disk->path($old),now('UTC')->subDays(31)->timestamp);
        $this->artisan('security:staged-uploads',['--last-run'=>true])->expectsOutput($before)->assertSuccessful();
        $disk->assertExists($old);
        $this->assertSame($before,$receipts->get('last-run.json'));
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-11 03:30:00','UTC'));
        $lock = fopen($disk->path('.staging.lock'),'c');
        $this->assertTrue(flock($lock,LOCK_EX|LOCK_NB));
        try {
            $this->artisan('security:staged-uploads',['--apply'=>true,'--scheduled'=>true])->assertFailed();
        } finally { fclose($lock); }
        $failed = json_decode($receipts->get('last-run.json'),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame('2026-12-11T03:30:00Z',$failed['finished_at_utc']);
        $this->assertFalse($failed['success']);
        $this->assertSame(1,$failed['errors']);
        $this->assertSame(0,$failed['removed']);
        $this->artisan('security:staged-uploads',['--last-run'=>true])->assertFailed();
        $disk->assertExists($old);
    }

    public function test_reference_lookup_failure_refuses_all_deletions(): void
    {
        $disk = Storage::disk('staged_uploads');
        $old = '1/resources/'.Str::uuid().'/file.zip';
        $disk->put($old,'fixture');
        touch($disk->path($old),now('UTC')->subDays(31)->timestamp);
        $manager = DB::getFacadeRoot();
        try {
            DB::shouldReceive('table')->with('games_files')->once()->andThrow(new \RuntimeException('synthetic reference lookup failure'));
            $result = app(StagedUpload::class)->cleanup(true,now('UTC')->subDays(30)->timestamp);
            $this->assertSame(1,$result['errors']);
            $this->assertSame(0,$result['candidates']);
            $this->assertSame(0,$result['removed']);
            $disk->assertExists($old);
        } finally {
            DB::swap($manager);
        }
    }
}
