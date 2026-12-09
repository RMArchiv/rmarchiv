<?php

declare(strict_types=1);

namespace Tests;

use App\Services\StagedUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ArchiveFixtures;

final class StagedUploadSafetyTest extends TestCase
{
    use RefreshDatabase;

    private function uploader(): \App\Models\User
    {
        $user = ArchiveFixtures::account('staging-safety', 'uploader');
        $role = DB::table('user_roles')->where('name', 'uploader')->value('id');
        $permission = DB::table('user_permissions')->insertGetId(['name' => 'create-games']);
        DB::table('user_permission_role')->insert(['role_id' => $role, 'permission_id' => $permission]);
        return $user;
    }

    private function submit(string $path, UploadedFile $file)
    {
        return $this->post($path, ['qqfile' => $file], ['Accept' => 'application/json']);
    }

    public function test_content_and_byte_limits_and_publish_revalidation(): void
    {
        $user = $this->uploader();
        $game = ArchiveFixtures::game($user);
        $this->actingAs($user);
        $path = '/games/'.$game['game'].'/gamefiles/upload';
        $this->submit($path, UploadedFile::fake()->createWithContent('fixture.zip', 'not a zip'))->assertUnprocessable();
        $this->submit($path, UploadedFile::fake()->createWithContent('fixture.php', '<?php /* inert fixture */'))->assertUnprocessable();
        $this->submit('/resources/upload', UploadedFile::fake()->create('oversize.zip', 262145))->assertUnprocessable();
        $this->submit($path, UploadedFile::fake()->create('oversize.zip', 2097152))->assertUnprocessable();
        $this->submit('/resources/upload', UploadedFile::fake()->image('oversize.png', 2100, 2100))->assertUnprocessable();
        $this->submit('/resources/upload', UploadedFile::fake()->createWithContent('fixture.png', 'not a PNG'))->assertUnprocessable();
        $this->post('/attachment/upload', ['upload' => UploadedFile::fake()->image('large.png', 2100, 2100)], ['Accept'=>'application/json'])->assertUnprocessable();
        $this->post('/attachment/upload', ['upload' => UploadedFile::fake()->image('fixture.png', 32, 32)], ['Accept'=>'application/json'])->assertOk();

        $uuid = $this->submit('/resources/upload', UploadedFile::fake()->createWithContent('fixture.zip', ArchiveFixtures::zipBytes('valid fixture')))
            ->assertOk()->json('uuid');
        $staging = Storage::disk('staged_uploads');
        $relative = $user->id.'/resources/'.$uuid.'/file.zip';
        $data = ['step'=>5,'type'=>'gfx','cat'=>'fixture','title'=>'Fixture','desc'=>'Fixture','content_type'=>'image','uuid'=>$uuid,'ext'=>'zip'];
        $this->postJson('/resources/create/store', $data)->assertUnprocessable();
        $staging->assertExists($relative);
        $staging->put($relative, 'modified bytes');
        $this->postJson('/resources/create/store', [...$data, 'content_type'=>'archive'])->assertUnprocessable();
        Storage::disk('local')->assertMissing('resources/'.$uuid.'.zip');
        $this->assertDatabaseMissing('resources', ['content_path'=>'resources/'.$uuid.'.zip']);
    }

    public function test_failed_persistence_rolls_back_new_link_and_preserves_retry(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
        $user = $this->uploader();
        $this->actingAs($user);
        $bytes = ArchiveFixtures::zipBytes('retry fixture');
        $uuid = $this->submit('/resources/upload', UploadedFile::fake()->createWithContent('fixture.zip', $bytes))->assertOk()->json('uuid');
        $request = Request::create('/resources/create/store', 'POST', ['uuid'=>$uuid,'ext'=>'zip','content_type'=>'archive']);
        $request->setUserResolver(fn () => $user);
        $service = app(StagedUpload::class);
        $relative = $user->id.'/resources/'.$uuid.'/file.zip';
        $destination = 'resources/'.$uuid.'.zip';
        try {
            $service->publish($request, null, fn () => throw new \RuntimeException('synthetic persistence failure'));
            $this->fail('Expected failure.');
        } catch (\RuntimeException $e) {
            $this->assertSame('synthetic persistence failure', $e->getMessage());
        }
        Storage::disk('local')->assertMissing($destination);
        $this->assertSame($bytes, Storage::disk('staged_uploads')->get($relative));
        $this->post('/resources/create/store', ['step'=>5,'type'=>'gfx','cat'=>'fixture','title'=>'Fixture','desc'=>'Fixture',
            'content_type'=>'archive','uuid'=>$uuid,'ext'=>'zip'])->assertRedirect();
        $this->assertSame($bytes, Storage::disk('local')->get($destination));
        Storage::disk('staged_uploads')->assertMissing($relative);
        $this->assertDatabaseHas('resources', ['content_path'=>$destination]);
    }

    public function test_busy_lock_refuses_stage_publish_and_cleanup_then_allows_retry(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
        $user = $this->uploader();
        $this->actingAs($user);
        $bytes = ArchiveFixtures::zipBytes('lock fixture');
        $uuid = $this->submit('/resources/upload', UploadedFile::fake()->createWithContent('fixture.zip', $bytes))
            ->assertOk()->json('uuid');
        $disk = Storage::disk('staged_uploads');
        $relative = $user->id.'/resources/'.$uuid.'/file.zip';
        touch($disk->path($relative), now()->subDays(8)->timestamp);
        $lockPath = $disk->path('.staging.lock');
        $handle = fopen($lockPath, 'c');
        $this->assertIsResource($handle);
        $this->assertTrue(flock($handle, LOCK_EX | LOCK_NB));
        $identity = fstat($handle);
        $payload = ['step'=>5,'type'=>'gfx','cat'=>'fixture','title'=>'Fixture','desc'=>'Fixture',
            'content_type'=>'archive','uuid'=>$uuid,'ext'=>'zip'];
        try {
            // Independent open handles contend even within one PHP process.
            $this->submit('/resources/upload', UploadedFile::fake()->createWithContent('fixture.zip', $bytes))
                ->assertStatus(503)->assertHeader('Retry-After','2');
            $this->postJson('/resources/create/store', $payload)
                ->assertStatus(503)->assertHeader('Retry-After','2');
            $this->artisan('security:staged-uploads')->expectsOutput(
                '{"mode":"report","inventory_complete":false,"removed":0,"errors":1,"staging_unavailable":true}'
            )->assertFailed();
            $this->artisan('security:staged-uploads', ['--apply'=>true])->expectsOutput(
                '{"mode":"apply","inventory_complete":false,"removed":0,"errors":1,"staging_unavailable":true}'
            )->assertFailed();
            $this->assertSame($bytes, $disk->get($relative));
            $this->assertCount(1, array_filter($disk->allFiles(), fn ($name) => str_ends_with($name,'/file.zip')));
            Storage::disk('local')->assertMissing('resources/'.$uuid.'.zip');
            $this->assertDatabaseMissing('resources', ['content_path'=>'resources/'.$uuid.'.zip']);
        } finally {
            fclose($handle);
        }
        $this->post('/resources/create/store', $payload)->assertRedirect();
        $this->assertSame($bytes, Storage::disk('local')->get('resources/'.$uuid.'.zip'));
        $disk->assertMissing($relative);
        $this->assertDatabaseHas('resources', ['content_path'=>'resources/'.$uuid.'.zip']);
        clearstatcache(true, $lockPath);
        $this->assertSame($identity['ino'], fileinode($lockPath));
        $this->assertSame($identity['dev'], stat($lockPath)['dev']);
        $this->artisan('security:staged-uploads')->assertSuccessful();
        $this->submit('/resources/upload', UploadedFile::fake()->createWithContent('retry.zip', $bytes))->assertOk();
    }

    public function test_unsafe_lock_types_refuse_work_without_touching_targets(): void
    {
        $user = $this->uploader();
        $this->actingAs($user);
        $disk = Storage::disk('staged_uploads');
        $disk->put('sentinel.txt', 'untouched');
        $target = $disk->path('sentinel.txt');
        $lock = $disk->path('.staging.lock');
        $bytes = ArchiveFixtures::zipBytes('invalid lock fixture');
        $reject = function () use ($bytes, $disk, $user) {
            $this->submit('/resources/upload', UploadedFile::fake()->createWithContent('fixture.zip', $bytes))
                ->assertStatus(503)->assertHeaderMissing('Retry-After');
            $this->artisan('security:staged-uploads', ['--apply'=>true])->expectsOutput(
                '{"mode":"apply","inventory_complete":false,"removed":0,"errors":1,"staging_unavailable":true}'
            )->assertFailed();
            $this->assertSame('untouched', $disk->get('sentinel.txt'));
            $this->assertDirectoryDoesNotExist($disk->path((string) $user->id));
        };
        $this->assertTrue(symlink($target, $lock));
        $reject();
        $this->assertTrue(is_link($lock));
        $this->assertTrue(unlink($lock));
        $this->assertTrue(link($target, $lock));
        $reject();
        clearstatcache(true, $lock);
        $this->assertSame(2, stat($lock)['nlink']);
        $this->assertTrue(unlink($lock));
        $this->assertTrue(mkdir($lock));
        $reject();
        $this->assertTrue(is_dir($lock));
        $this->assertTrue(rmdir($lock));
        $this->assertTrue(symlink($disk->path('missing-target'), $lock));
        $reject();
        $this->assertTrue(is_link($lock));
        $this->assertFileDoesNotExist($disk->path('missing-target'));
        $this->assertTrue(unlink($lock));
        $disk->delete('sentinel.txt');
        $this->submit('/resources/upload', UploadedFile::fake()->createWithContent('retry.zip', $bytes))->assertOk();
    }

    public function test_private_cleanup_report_and_apply_never_remove_linked_or_unexpected_files(): void
    {
        $disk = Storage::disk('staged_uploads');
        $path = fn () => '1/resources/'.Str::uuid().'/file.zip';
        $old = $path();
        $fresh = $path();
        $linked = $path();
        foreach ([$old,$fresh,$linked] as $file) {
            $disk->put($file, 'fixture');
        }
        $disk->put('unexpected.txt','unknown');
        $outside = Storage::disk('local');
        $outside->makeDirectory('games');
        link($disk->path($linked), $outside->path('games/linked.zip'));
        symlink($outside->path('games/linked.zip'), $disk->path('unexpected-link'));
        touch($disk->path($old), now()->subDays(8)->timestamp);
        touch($disk->path($linked), now()->subDays(8)->timestamp);
        $cutoff = now()->subDays(7)->timestamp;
        $service = app(StagedUpload::class);
        $report = $service->cleanup(false, $cutoff);
        $this->assertSame(1,$report['candidates']);
        $this->assertSame(1,$report['linked']);
        $this->assertSame(2,$report['unknown']);
        $this->assertSame(0,$report['removed']);
        $disk->assertExists($old);
        $result = $service->cleanup(true,$cutoff);
        $this->assertSame(1,$result['removed']);
        $this->assertSame(0,$result['errors']);
        $disk->assertMissing($old);
        $disk->assertExists([$fresh,$linked,'unexpected.txt']);
        $this->assertTrue(is_link($disk->path('unexpected-link')));
        $outside->assertExists('games/linked.zip');
    }

    public function test_inventory_budget_includes_empty_directories_and_refuses_partial_cleanup(): void
    {
        $user=$this->uploader();
        $disk=Storage::disk('staged_uploads');
        $old=$user->id.'/resources/'.Str::uuid().'/file.zip';
        $disk->put($old,'fixture');
        touch($disk->path($old),now()->subDays(8)->timestamp);
        // Four entries for this file, 4091 empty owners and one lock.
        for ($i=100000;$i<104091;$i++) $disk->makeDirectory((string)$i);
        $service=app(StagedUpload::class);
        $cutoff=now()->subDays(7)->timestamp;
        $atLimit=$service->cleanup(false,$cutoff);
        $this->assertTrue($atLimit['inventory_complete']);
        $this->assertSame(4096,$atLimit['entries_scanned']);
        $this->assertSame(1,$atLimit['candidates']);
        $this->actingAs($user)->submit('/resources/upload',
            UploadedFile::fake()->createWithContent('fixture.zip',ArchiveFixtures::zipBytes('no remaining entries')))->assertStatus(503);
        $disk->makeDirectory('104091');
        $report=$service->cleanup(false,$cutoff);
        $this->assertFalse($report['inventory_complete']);
        $this->assertSame(4096,$report['entries_scanned']);
        $this->assertSame(1,$report['errors']);
        $this->assertSame(0,$report['removed']);
        $this->assertSame(0,$report['candidates']);
        $this->actingAs($user)->submit('/resources/upload',
            UploadedFile::fake()->createWithContent('fixture.zip',ArchiveFixtures::zipBytes('inventory fixture')))->assertStatus(503);
        $apply=$service->cleanup(true,$cutoff);
        $this->assertFalse($apply['inventory_complete']);
        $this->assertSame(0,$apply['removed']);
        $this->assertSame(1,$apply['errors']);
        $disk->assertExists($old);
        $this->artisan('security:staged-uploads')->assertFailed();
    }

    public function test_unknown_directory_subtree_is_not_walked_or_removed(): void
    {
        $user=$this->uploader();
        $disk=Storage::disk('staged_uploads');
        $old=$user->id.'/resources/'.Str::uuid().'/file.zip';
        $disk->put($old,'fixture');
        touch($disk->path($old),now()->subDays(8)->timestamp);
        for ($i=0;$i<12;$i++) $disk->put('unexpected/nested-'.$i.'/file.zip','unknown fixture');
        $service=app(StagedUpload::class);
        $cutoff=now()->subDays(7)->timestamp;
        $report=$service->cleanup(false,$cutoff);
        $this->assertTrue($report['inventory_complete']);
        $this->assertSame(6,$report['entries_scanned']);
        $this->assertSame(1,$report['unknown']);
        $this->assertSame(1,$report['candidates']);
        $this->actingAs($user)->submit('/resources/upload',
            UploadedFile::fake()->createWithContent('fixture.zip',ArchiveFixtures::zipBytes('inventory fixture')))->assertStatus(503);
        $result=$service->cleanup(true,$cutoff);
        $this->assertSame(1,$result['removed']);
        $disk->assertMissing($old);
        $disk->assertExists('unexpected/nested-0/file.zip');
        $disk->assertExists('unexpected/nested-11/file.zip');
    }

    public function test_pending_file_count_and_request_rate_are_bounded(): void
    {
        $user = $this->uploader();
        $disk = Storage::disk('staged_uploads');
        for ($i=0; $i<16; $i++) {
            $disk->put($user->id.'/resources/'.Str::uuid().'/file.zip', 'fixture');
        }
        $this->actingAs($user);
        $this->submit('/resources/upload', UploadedFile::fake()->createWithContent('fixture.zip',ArchiveFixtures::zipBytes('quota')))->assertStatus(429);
        for ($i=0; $i<9; $i++) {
            $this->postJson('/resources/upload',[])->assertUnprocessable();
        }
        $this->postJson('/resources/upload',[])->assertStatus(429);
        $this->assertCount(16, array_filter($disk->allFiles(),fn ($name)=>str_ends_with($name,'/file.zip')));
    }

    public function test_image_uploads_preserve_existing_files_on_replacement_and_failure(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
        $user = $this->uploader();
        $role = DB::table('user_roles')->where('name', 'uploader')->value('id');
        $permission = DB::table('user_permissions')->insertGetId(['name' => 'create-game-screenshots']);
        DB::table('user_permission_role')->insert(['role_id' => $role, 'permission_id' => $permission]);
        $game = ArchiveFixtures::game($user);
        $this->actingAs($user);
        $url = '/games/'.$game['game'].'/screenshot/upload/1';
        $create = '/games/'.$game['game'].'/screenshot/create/1';
        $this->get($create)->assertOk()->assertSee('rm-screenshot-slots',false)
            ->assertSee(route('screenshot.create', [$game['game'],16]))
            ->assertSee('accept="image/png"',false)->assertSee(__('game_edit_ui.empty_slot'));
        $this->from($create)->post($url, [])->assertRedirect($create)->assertSessionHasErrors('file');
        $this->get($create)->assertOk()->assertSee('id="screenshot-error"',false);
        $this->get('/games/'.$game['game'].'/screenshot/create/17')->assertNotFound();
        $disk = Storage::disk('local');
        $this->post($url, ['file'=>UploadedFile::fake()->image('fixture.png', 32, 32)])->assertRedirect();
        $old = DB::table('screenshots')->where('game_id', $game['game'])->first();
        $this->assertNotNull($old);
        $disk->assertExists($old->filename);
        $this->get($create)->assertOk()->assertSee(__('game_edit_ui.replace'))
            ->assertSee(route('screenshot.preview',[$game['game'],1,960]));
        $this->post($url, ['file'=>UploadedFile::fake()->image('replacement.png', 48, 48)])->assertRedirect();
        $new = DB::table('screenshots')->where('game_id', $game['game'])->first();
        $this->assertSame($old->id, $new->id);
        $this->assertNotSame($old->filename, $new->filename);
        $this->assertDatabaseCount('screenshots',1);
        $disk->assertExists([$old->filename,$new->filename]);
        $this->get('/games/'.$game['game'].'/screenshot/show/1/1')->assertOk()->assertHeader('Content-Type','image/png');
        // A sparse slot must be reachable in the public gallery by its actual ID.
        DB::table('screenshots')->where('id',$new->id)->update(['screenshot_id'=>16]);
        $this->get('/games/'.$game['game'])->assertOk()
            ->assertSee(route('screenshot.preview',[$game['game'],16,960]))
            ->assertSee(route('screenshot.create',[$game['game'],1]));
        DB::table('screenshots')->where('id',$new->id)->update(['screenshot_id'=>1]);
        \App\Models\Screenshot::saving(fn () => false);
        $this->post($url, ['file'=>UploadedFile::fake()->image('failed.png', 64, 64)])->assertStatus(500);
        $this->assertDatabaseHas('screenshots',['id'=>$old->id,'filename'=>$new->filename]);
        $this->assertCount(2,$disk->files('screenshots'));
        $this->post('/submit/logo',['file'=>UploadedFile::fake()->image('logo.png',32,32),'logoname'=>'Fixture logo'])->assertRedirect();
        $logo = DB::table('logos')->where('user_id',$user->id)->first();
        $this->assertNotNull($logo);
        $disk->assertExists($logo->filename);
        $this->get('/logo/get/'.$logo->id)->assertOk()->assertHeader('Content-Type','image/png');
        \App\Models\Logo::saving(fn () => false);
        $this->post('/submit/logo',['file'=>UploadedFile::fake()->image('failed.png',32,32),'logoname'=>'Failed fixture'])->assertStatus(500);
        $this->assertDatabaseMissing('logos',['title'=>'Failed fixture']);
        $this->assertCount(1,$disk->files('logos'));
    }

    public function test_logo_submission_form_restores_title_without_reusing_file_input(): void
    {
        $user = $this->uploader();
        $path = '/submit/logo';
        $this->actingAs($user)->get($path)->assertOk()
            ->assertSee('rm-logo-submit', false)->assertSee('for="file"', false);
        $this->from($path)->post($path, ['logoname'=>'Synthetic logo title'])
            ->assertRedirect($path)->assertSessionHasErrors('file');
        $this->get($path)->assertOk()->assertSee('value="Synthetic logo title"', false)
            ->assertSee('id="logo-file-error"', false);
        $this->assertDatabaseCount('logos', 0);
    }

    public function test_byte_quota_accounts_for_actual_pending_file_size(): void
    {
        $user = $this->uploader();
        $disk = Storage::disk('staged_uploads');
        // Sparse test files exercise byte accounting without allocating gigabytes.
        $sparse = function (int $owner, int $size) use ($disk) {
            $name = $owner.'/resources/'.Str::uuid().'/file.zip';
            $disk->put($name, '');
            $handle = fopen($disk->path($name), 'r+');
            $this->assertTrue(ftruncate($handle,$size));
            fclose($handle);
            clearstatcache(true,$disk->path($name));
        };
        $sparse($user->id, 4 * 1024 * 1024 * 1024);
        $this->actingAs($user);
        $this->submit('/resources/upload', UploadedFile::fake()->createWithContent('fixture.zip',ArchiveFixtures::zipBytes('owner quota')))->assertStatus(429);
        $other = ArchiveFixtures::account('staging-byte-other','uploader');
        for ($i=0; $i<8; $i++) {
            $sparse(999000 + $i, 2 * 1024 * 1024 * 1024);
        }
        $this->actingAs($other)->submit('/resources/upload', UploadedFile::fake()->createWithContent('fixture.zip',ArchiveFixtures::zipBytes('global quota')))->assertStatus(503);
        $report = app(StagedUpload::class)->cleanup(false, now()->subDays(7)->timestamp);
        $this->assertSame(20 * 1024 * 1024 * 1024, $report['bytes']);
        $this->assertSame(0,$report['removed']);
    }
}
