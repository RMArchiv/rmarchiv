<?php

declare(strict_types=1);

namespace Tests;

use App\Services\StagedUpload;
use App\Support\StagedUploadQaFixture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ArchiveFixtures;

final class StagedUploadQaProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_exact_fixture_discard_preserves_other_scope_and_bytes(): void
    {
        $marker = str_repeat('a',32);
        $bytes = StagedUploadQaFixture::bytes($marker);
        $disk = Storage::disk('staged_uploads');
        $owner = ArchiveFixtures::account('qa-widget-probe');
        $game = ArchiveFixtures::game($owner);
        $scope = $owner->id.'/games/'.$game['game'].'/';
        $target = $scope.Str::uuid().'/file.zip';
        $other = $scope.Str::uuid().'/file.zip';
        $foreign = '999999/games/'.$game['game'].'/'.Str::uuid().'/file.zip';
        $disk->put($target,$bytes);
        $disk->put($other,StagedUploadQaFixture::bytes(str_repeat('b',32)));
        $disk->put($foreign,$bytes);
        $this->assertTrue(\App\Services\UploadContent::check($disk->path($target),'zip'));
        $service = app(StagedUpload::class);
        $report = $service->qaWidgetProbe($owner->id,$game['game'],$marker,false);
        $this->assertSame(1,$report['matched']);
        $this->assertSame(3,$report['files']);
        $this->assertSame(hash('sha256',$bytes),$report['sha256']);
        $disk->assertExists([$target,$other,$foreign]);
        $result = $service->qaWidgetProbe($owner->id,$game['game'],$marker,true);
        $this->assertSame(1,$result['removed']);
        $this->assertSame(0,$result['matched']);
        $this->assertSame(2,$result['files']);
        $disk->assertMissing($target);
        $this->assertSame($bytes,$disk->get($foreign));
        $this->assertSame(StagedUploadQaFixture::bytes(str_repeat('b',32)),$disk->get($other));
        $this->assertSame(0,$service->qaWidgetProbe($owner->id,$game['game'],$marker,true)['removed']);
    }

    public function test_linked_ambiguous_and_referenced_fixture_are_not_discarded(): void
    {
        $marker = str_repeat('c',32);
        $bytes = StagedUploadQaFixture::bytes($marker);
        $disk = Storage::disk('staged_uploads');
        $public = Storage::disk('local');
        $owner = ArchiveFixtures::account('qa-widget-protected');
        $game = ArchiveFixtures::game($owner);
        $uuid = (string)Str::uuid();
        $scope = $owner->id.'/games/'.$game['game'].'/';
        $target = $scope.$uuid.'/file.zip';
        $second = $scope.Str::uuid().'/file.zip';
        $disk->put($target,$bytes);
        $service = app(StagedUpload::class);
        $reject = function () use ($service,$owner,$game,$marker,$disk,$target,$bytes) {
            try {
                $service->qaWidgetProbe($owner->id,$game['game'],$marker,true);
                $this->fail('Expected protected probe refusal.');
            } catch (HttpException $e) {
                $this->assertSame(409,$e->getStatusCode());
            }
            $this->assertSame($bytes,$disk->get($target));
        };
        $disk->put($second,$bytes);
        $reject();
        $disk->delete($second);
        $public->makeDirectory('games');
        $this->assertTrue(link($disk->path($target),$public->path('games/linked.zip')));
        $reject();
        $this->assertSame($bytes,$public->get('games/linked.zip'));
        $public->delete('games/linked.zip');
        DB::table('games_files')->where('id',$game['file'])->update(['filename'=>'games/'.$uuid.'.zip','deleted_at'=>now()]);
        $reject();
        $this->assertDatabaseHas('games_files',['id'=>$game['file'],'filename'=>'games/'.$uuid.'.zip']);
    }

    public function test_dev_command_refuses_test_environment(): void
    {
        $this->artisan('qa:staged-upload-probe',['game'=>1,'marker'=>str_repeat('d',32)])
            ->expectsOutput('DEV staged upload probe refused or failed.')->assertFailed();
    }
}
