<?php

declare(strict_types=1);

namespace Tests;

use App\Services\MissingArchiveReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class MissingArchiveReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_aggregate_report_is_replaced_and_expired_without_catalog_changes(): void
    {
        $reports = Storage::fake('missing_archive_reports');
        $disk = Storage::disk('local');
        $owner = ArchiveFixtures::account('private-report-uploader');
        $present = ArchiveFixtures::game($owner);
        $missing = ArchiveFixtures::game($owner);
        $forbidden = ArchiveFixtures::game($owner, false, true);
        $nsfw = ArchiveFixtures::game($owner, true);
        $qa = ArchiveFixtures::game($owner);
        $banned = ArchiveFixtures::game($owner);
        $withdrawn = ArchiveFixtures::game($owner);
        DB::table('games')->where('id',$qa['game'])->update(['internal_qa'=>1]);
        DB::table('games')->where('id',$banned['game'])->update(['is_banned'=>1]);
        DB::table('games_files')->where('id',$withdrawn['file'])->update(['deleted_at'=>now()]);
        $original = 'games/private-report-present.zip';
        $disk->put($original,'synthetic archive');
        DB::table('games_files')->where('id',$present['file'])->update(['filename'=>$original]);
        DB::table('games_files')->where('id',$missing['file'])->update(['filename'=>'games/private-report-missing.zip']);
        $before = DB::table('games_files')->orderBy('id')->get();

        $this->assertSame(0,Artisan::call('debug:missingfiles'));
        $receipt = json_decode($reports->get('latest.json'),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(['schema','generated_at','expires_at','checked','unavailable'],array_keys($receipt));
        $this->assertSame(2,$receipt['checked']);
        $this->assertSame(1,$receipt['unavailable']);
        $this->assertSame(MissingArchiveReport::RETENTION_SECONDS,
            strtotime($receipt['expires_at'])-strtotime($receipt['generated_at']));
        $this->assertSame($receipt,json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR));
        foreach (['private-report-uploader','private-report-present.zip','private-report-missing.zip','Synthetic Public Game'] as $private) {
            $this->assertStringNotContainsString($private,$reports->get('latest.json'));
            $this->assertStringNotContainsString($private,Artisan::output());
        }
        $this->assertSame(0600,fileperms($reports->path('latest.json')) & 0777);
        $this->assertSame(0700,fileperms($reports->path('')) & 0777);
        $this->assertFalse($reports->exists('latest.json.tmp'));
        $this->assertSame(0,Artisan::call('debug:missingfiles'));
        $this->assertSame(['latest.json'],array_values(array_filter($reports->files(),fn ($name) => $name !== '.lock')));
        $this->assertSame(0,Artisan::call('debug:missingfiles',['--prune-only'=>true]));
        $reports->assertExists('latest.json');
        $reports->put('latest.json.tmp','interrupted synthetic publication','private');
        $this->assertTrue(chmod($reports->path('latest.json.tmp'),0600));
        $this->assertSame(0,Artisan::call('debug:missingfiles',['--prune-only'=>true]));
        $reports->assertMissing('latest.json.tmp');
        $reports->assertExists('latest.json');
        $this->assertTrue(touch($reports->path('latest.json'),now()->timestamp-MissingArchiveReport::RETENTION_SECONDS-1));
        $this->assertSame(0,Artisan::call('debug:missingfiles',['--prune-only'=>true]));
        $reports->assertMissing('latest.json');
        $this->assertSame(['retained'=>false],json_decode(Artisan::output(),true));
        $this->assertEquals($before,DB::table('games_files')->orderBy('id')->get());
        $this->assertSame('synthetic archive',$disk->get($original));
        $this->head('/missfiles.txt')->assertNotFound();
        $this->head('/storage/private/missing-archive-reports/latest.json')->assertNotFound();
    }

    public function test_report_refuses_link_and_does_not_modify_target(): void
    {
        $reports = Storage::fake('missing_archive_reports');
        $disk = Storage::disk('local');
        $disk->put('unrelated-fixture','untouched');
        $this->assertTrue(symlink($disk->path('unrelated-fixture'),$reports->path('latest.json')));
        $this->assertSame(1,Artisan::call('debug:missingfiles',['--prune-only'=>true]));
        $this->assertTrue(is_link($reports->path('latest.json')));
        $this->assertSame('untouched',$disk->get('unrelated-fixture'));
        $this->assertStringNotContainsString('unrelated-fixture',Artisan::output());
    }
}
