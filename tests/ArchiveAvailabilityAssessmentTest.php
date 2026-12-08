<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ArchiveAvailabilityPaths;
use App\Services\ArchiveDownload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ArchiveFixtures;

final class ArchiveAvailabilityAssessmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_path_classification_never_enables_fallback_delivery(): void
    {
        $disk = Storage::disk('local');
        $disk->put('games/Case.ZIP','original');
        $disk->put('games/extension.rar','original');
        $disk->put('games/empty.zip','');
        $disk->makeDirectory('games/folder.zip');
        $disk->put('outside.zip','untouched');
        $this->assertTrue(symlink($disk->path('outside.zip'),$disk->path('games/link.zip')));
        $paths = app(ArchiveAvailabilityPaths::class);
        $case = $paths->inspect('games/case.zip',8);
        $this->assertSame(1,$case['missing_leaf']);
        $this->assertSame(1,$case['case_variant_candidate']);
        $this->assertSame(1,$case['variant_size_match']);
        $extension = $paths->inspect('games/extension.zip',9);
        $this->assertSame(1,$extension['extension_variant_candidate']);
        $this->assertSame(0,$extension['variant_size_match']);
        $this->assertSame(1,$paths->inspect('games/missing/file.zip',8)['missing_parent']);
        $this->assertSame(1,$paths->inspect('games/../outside.zip',9)['invalid_syntax']);
        $this->assertSame(1,$paths->inspect('outside.zip',9)['wrong_subtree']);
        $this->assertSame(1,$paths->inspect('games/link.zip',9)['symlink_or_alias']);
        $this->assertSame(1,$paths->inspect('games/folder.zip',1)['nonregular']);
        $this->assertSame(1,$paths->inspect('games/empty.zip',1)['empty']);
        $this->assertSame(1,$paths->inspect('old/Case.ZIP',8)['canonical_basename_candidate']);
        foreach (['games/case.zip','games/extension.zip','old/Case.ZIP','games/link.zip'] as $name) {
            try {
                app(ArchiveDownload::class)->path($name,'games');
                $this->fail('Diagnostic candidate must not enable delivery.');
            } catch (HttpExceptionInterface $e) {
                $this->assertSame(404,$e->getStatusCode());
            }
        }
        $this->assertSame('original',$disk->get('games/Case.ZIP'));
        $this->assertSame('untouched',$disk->get('outside.zip'));
    }

    public function test_sibling_metadata_match_is_not_an_actual_size_match(): void
    {
        $owner = ArchiveFixtures::account('availability-sibling-fixture');
        $game = ArchiveFixtures::game($owner);
        $disk = Storage::disk('local');
        $disk->put('games/sibling-fixture.zip','different');
        DB::table('games_files')->where('id',$game['file'])->update([
            'filename'=>'games/missing-sibling-fixture.zip','filesize'=>12,
        ]);
        $sibling = (array) DB::table('games_files')->where('id',$game['file'])->first();
        unset($sibling['id']);
        $sibling['filename'] = 'games/sibling-fixture.zip';
        DB::table('games_files')->insert($sibling);
        $file = \App\Models\GamesFile::findOrFail($game['file']);
        $result = app(\App\Services\PlayerArchiveAvailability::class)->inspect($file);
        $this->assertSame(1,$result['with_same_size_sibling']);
        $this->assertSame(0,$result['with_actual_size_matching_sibling']);
        $disk->put('games/sibling-fixture.zip','123456789012');
        $result = app(\App\Services\PlayerArchiveAvailability::class)->inspect($file);
        $this->assertSame(1,$result['with_actual_size_matching_sibling']);
        $this->assertFalse($disk->exists('games/missing-sibling-fixture.zip'));
    }

    public function test_broad_census_is_cursor_bounded_aggregate_only_and_read_only(): void
    {
        $owner = ArchiveFixtures::account('availability-private-uploader');
        $disk = Storage::disk('local');
        $disk->put('games/availability-current.zip','original');
        $disk->put('games/availability-old.rar','different');
        $present = ArchiveFixtures::game($owner);
        $missing = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner,true);
        $forbidden = ArchiveFixtures::game($owner,false,true);
        $qa = ArchiveFixtures::game($owner);
        $withdrawn = ArchiveFixtures::game($owner);
        $banned = ArchiveFixtures::game($owner);
        DB::table('games')->where('id',$qa['game'])->update(['internal_qa'=>1]);
        DB::table('games')->where('id',$banned['game'])->update(['is_banned'=>1]);
        DB::table('games_files')->where('id',$withdrawn['file'])->update(['deleted_at'=>now()]);
        DB::table('games_files')->where('id',$present['file'])->update([
            'filename'=>'games/availability-current.zip','filesize'=>8,
        ]);
        DB::table('games_files')->where('id',$missing['file'])->update([
            'filename'=>'games/availability-missing.rar','extension'=>'rar','filesize'=>12,
        ]);
        DB::table('revisions')->insert([
            'revisionable_type'=>\App\Models\GamesFile::class,'revisionable_id'=>$missing['file'],
            'key'=>'filename','old_value'=>'games/availability-old.rar','new_value'=>'games/availability-missing.rar',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $before = DB::table('games_files')->orderBy('id')->get();
        $history = DB::table('revisions')->orderBy('id')->get();
        $this->assertSame(0,Artisan::call('archive:assess-availability',['--limit'=>'1']));
        $first = json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(1,$first['availability']['available']);
        $this->assertTrue($first['has_more']);
        $this->assertSame(1,Artisan::call('archive:assess-availability',[
            '--after'=>(string)$first['next_after'],'--limit'=>'1000',
        ]));
        $receipt = json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(1,$receipt['checked']);
        $this->assertFalse($receipt['has_more']);
        $this->assertSame(1,$receipt['paths']['missing_leaf']);
        $this->assertSame(1,$receipt['availability']['with_available_historical_path']);
        $this->assertSame(0,$receipt['availability']['with_size_matching_historical_path']);
        $this->assertSame(1,$receipt['unavailable_by_format']['rar']);
        $this->assertSame(1,$receipt['unavailable_unindexed']);
        $this->assertSame(0,$receipt['unavailable_without_known_candidate']);
        foreach (['availability-private-uploader','availability-missing.rar','availability-old.rar'] as $private) {
            $this->assertStringNotContainsString($private,Artisan::output());
        }
        $this->assertEquals($before,DB::table('games_files')->orderBy('id')->get());
        $this->assertEquals($history,DB::table('revisions')->orderBy('id')->get());
        $this->assertSame('different',$disk->get('games/availability-old.rar'));
        $this->assertFalse($disk->exists('games/availability-missing.rar'));
        $this->artisan('archive:assess-availability',['--limit'=>'1001'])->assertExitCode(1);
    }
}
