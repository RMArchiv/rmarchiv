<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class LegacyUploadTest extends TestCase
{
    use RefreshDatabase;

    private function uploader(string $name): \App\Models\User
    {
        $user = ArchiveFixtures::account($name, 'uploader');
        $role = DB::table('user_roles')->where('name', 'uploader')->value('id');
        $permission = DB::table('user_permissions')->where('name', 'create-games')->value('id');
        if (!$permission) {
            $permission = DB::table('user_permissions')->insertGetId(['name' => 'create-games']);
            DB::table('user_permission_role')->insert(['role_id' => $role, 'permission_id' => $permission]);
        }
        return $user;
    }

    public function test_owner_can_upload_list_and_delete_legacy_file(): void
    {
        $user = $this->uploader('legacy-owner');
        $response = $this->actingAs($user)->post('/gameupload', [
            'base_directory' => 'games', 'sub_directory' => 'fixture',
            'qqfile' => UploadedFile::fake()->createWithContent('fixture.zip', 'fixture data'),
        ], ['Accept' => 'application/json']);
        $response->assertOk()->assertJsonPath('success', true)->assertJsonPath('type', 'upload')
            ->assertJsonPath('original_name', 'fixture.zip')->assertJsonPath('file_type', 'file');
        $uuid = $response->json('uuid');
        $path = $response->json('upload_path');
        $this->assertSame('games/fixture/'.$uuid, $path);
        Storage::disk('legacy_uploads')->assertExists('users/'.$user->id.'/'.$uuid.'/payload');
        $this->getJson('/gameupload/session?'.http_build_query(['optimus_uploader_files' => [$path.'.zip']]))
            ->assertOk()->assertJsonPath('0.type', 'session')->assertJsonPath('0.upload_path', $path.'.zip');
        $this->deleteJson('/gameupload/delete/'.$uuid, ['upload_path' => $path])
            ->assertOk()->assertJsonPath('deleted.0', $path);
        Storage::disk('legacy_uploads')->assertMissing('users/'.$user->id.'/'.$uuid.'/payload');
    }

    public function test_other_user_cannot_list_or_delete_upload(): void
    {
        $owner = $this->uploader('legacy-owner');
        $other = $this->uploader('legacy-other');
        $res = $this->actingAs($owner)->post('/gameupload', [
            'qqfile' => UploadedFile::fake()->createWithContent('test.zip', 'data'),
        ], ['Accept' => 'application/json'])->assertOk();
        $id = $res->json('uuid');
        $this->actingAs($other)->getJson('/gameupload/session?'.http_build_query(['optimus_uploader_files' => [$id]]))
            ->assertOk()->assertJsonPath('0.error_code', 'S0001');
        $this->deleteJson('/gameupload/delete/'.$id)->assertNotFound();
        Storage::disk('legacy_uploads')->assertExists('users/'.$owner->id.'/'.$id.'/payload');
    }

    public function test_invalid_inputs_and_unauthorized_requests_are_rejected(): void
    {
        $this->actingAs(ArchiveFixtures::account('legacy-member'))->postJson('/gameupload', [])->assertForbidden();
        $this->actingAs($this->uploader('legacy-owner'))->post('/gameupload', [
            'base_directory' => '../outside',
            'qqfile' => UploadedFile::fake()->createWithContent('test.zip', 'data'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post('/gameupload', [
            'qqtotalparts' => 2,
            'qqfile' => UploadedFile::fake()->createWithContent('test.zip', 'data'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->deleteJson('/gameupload/delete/not-a-uuid', ['upload_path' => '*'])->assertNotFound();
        $this->assertSame([], Storage::disk('legacy_uploads')->allFiles('users'));
    }

    public function test_multipart_upload_can_resume_and_retry_without_duplicate_payload(): void
    {
        $user = $this->uploader('legacy-chunks');
        $this->actingAs($user);
        $client = (string) \Illuminate\Support\Str::uuid();
        $params = ['qquuid' => $client, 'qqtotalparts' => 3, 'qqtotalfilesize' => 9,
            'qqfilename' => 'example.zip', 'base_directory' => 'games'];
        $send = fn ($index, $content, $extra = []) => $this->post('/gameupload', [
            ...$params, 'qqpartindex' => $index, ...$extra,
            'qqfile' => UploadedFile::fake()->createWithContent('blob', $content),
        ], ['Accept' => 'application/json']);
        $id = $send(0, 'abc')->assertOk()->assertJsonPath('success', true)->assertJsonPath('chunk', true)->json('uuid');
        $send(0, 'abc')->assertOk()->assertJsonPath('uuid', $id);
        $send(0, 'xxx')->assertUnprocessable();
        $send(1, 'def', ['qqtotalfilesize' => 10])->assertUnprocessable();
        $send(2, 'ghi')->assertOk();
        Storage::disk('legacy_uploads')->assertMissing('users/'.$user->id.'/'.$id.'/payload');
        $send(1, 'def')->assertOk()->assertJsonPath('type', 'upload')->assertJsonPath('uuid', $id);
        $send(2, 'ghi')->assertOk()->assertJsonPath('type', 'upload')->assertJsonPath('uuid', $id);
        $this->assertSame('abcdefghi', Storage::disk('legacy_uploads')->get('users/'.$user->id.'/'.$id.'/payload'));
        $send(2, 'xxx')->assertUnprocessable();
        // Missing accepted-part receipt must not make an arbitrary retry
        // succeed against an already published payload.
        $disk=Storage::disk('legacy_uploads');
        $root='users/'.$user->id.'/'.$id;
        $disk->delete($root.'/hashes/2');
        $send(2, 'xxx')->assertStatus(503);
        $send(2, 'ghi')->assertStatus(503);
        $this->assertSame('abcdefghi',$disk->get($root.'/payload'));
        $disk->assertMissing($root.'/hashes/2');
        $this->deleteJson('/gameupload/delete/'.$id)->assertOk();
    }

    public function test_multipart_total_limit_and_owner_isolation(): void
    {
        $owner = $this->uploader('legacy-part-owner');
        $other = $this->uploader('legacy-part-other');
        $params = ['qquuid' => (string) \Illuminate\Support\Str::uuid(), 'qqtotalparts' => 2,
            'qqtotalfilesize' => 4, 'qqfilename' => 'example.zip', 'qqpartindex' => 0];
        $send = fn ($extra = []) => $this->post('/gameupload', [...$params, ...$extra,
            'qqfile' => UploadedFile::fake()->createWithContent('blob', 'abc'),
        ], ['Accept' => 'application/json']);
        $id = $this->actingAs($owner)->post('/gameupload', [...$params,
            'qqfile' => UploadedFile::fake()->createWithContent('blob', 'abc'),
        ], ['Accept' => 'application/json'])->assertOk()->json('uuid');
        $send(['qqpartindex' => 1])->assertUnprocessable();
        $this->actingAs($other);
        $otherId = $send()->assertOk()->json('uuid');
        $this->assertNotSame($id, $otherId);
        $this->deleteJson('/gameupload/delete/'.$id)->assertNotFound();
        $send(['qqtotalfilesize' => 20971521])->assertUnprocessable();
        $send(['qqtotalparts' => 129])->assertUnprocessable();
        $this->deleteJson('/gameupload/delete/'.$otherId)->assertOk();
        Storage::disk('legacy_uploads')->assertMissing('users/'.$other->id.'/'.$otherId.'/chunks.json');
        Storage::disk('legacy_uploads')->assertExists('users/'.$owner->id.'/'.$id.'/chunks.json');
    }

    public function test_capacity_reserves_partial_jobs_and_allows_resume_at_owner_limit(): void
    {
        $owner = $this->uploader('legacy-capacity-owner');
        $this->actingAs($owner);
        $disk = Storage::disk('legacy_uploads');
        $params = ['qquuid'=>(string) \Illuminate\Support\Str::uuid(), 'qqtotalparts'=>2,
            'qqtotalfilesize'=>6, 'qqfilename'=>'fixture.zip'];
        $part = fn ($index,$bytes) => $this->post('/gameupload', [...$params, 'qqpartindex'=>$index,
            'qqfile'=>UploadedFile::fake()->createWithContent('blob',$bytes)], ['Accept'=>'application/json']);
        $id = $part(0,'abc')->assertOk()->json('uuid');
        $ids = [];
        for ($i=0; $i<15; $i++) {
            $ids[] = $this->post('/gameupload', [
                'qqfile'=>UploadedFile::fake()->createWithContent('fixture.zip','data'),
            ], ['Accept'=>'application/json'])->assertOk()->json('uuid');
        }
        $this->post('/gameupload', ['qqfile'=>UploadedFile::fake()->createWithContent('fixture.zip','data')],
            ['Accept'=>'application/json'])->assertStatus(429);
        $part(0,'abc')->assertOk()->assertJsonPath('uuid',$id);
        $part(1,'def')->assertOk()->assertJsonPath('type','upload');
        $this->assertSame('abcdef',$disk->get('users/'.$owner->id.'/'.$id.'/payload'));
        $this->deleteJson('/gameupload/delete/'.$ids[0],['upload_path'=>$ids[1]])->assertNotFound();
        $disk->assertExists(['users/'.$owner->id.'/'.$ids[0].'/payload','users/'.$owner->id.'/'.$ids[1].'/payload']);
        $this->deleteJson('/gameupload/delete/'.$ids[0])->assertOk();
        $this->post('/gameupload', ['qqfile'=>UploadedFile::fake()->createWithContent('fixture.zip','data')],
            ['Accept'=>'application/json'])->assertOk();
    }

    public function test_global_capacity_and_untrusted_layout_refuse_new_uploads(): void
    {
        $user = $this->uploader('legacy-global-capacity');
        $this->actingAs($user);
        $disk = Storage::disk('legacy_uploads');
        $send = fn () => $this->post('/gameupload', [
            'qqfile'=>UploadedFile::fake()->createWithContent('fixture.zip','data'),
        ], ['Accept'=>'application/json']);
        // Reserve actual synthetic directories across many hypothetical owners.
        for ($i=1000; $i<1016; $i++) {
            for ($j=0; $j<16; $j++) {
                $disk->makeDirectory('users/'.$i.'/'.\Illuminate\Support\Str::uuid());
            }
        }
        $send()->assertStatus(503);
        $this->assertCount(16,$disk->directories('users'));
        $disk->deleteDirectory('users/1000');
        $send()->assertOk();
        $disk->put('users/unexpected','fixture');
        $send()->assertStatus(503);
        $disk->assertExists('users/unexpected');
    }

    public function test_linked_or_unknown_job_entries_are_not_read_or_deleted(): void
    {
        $user = $this->uploader('legacy-linked-job');
        $this->actingAs($user);
        $disk = Storage::disk('legacy_uploads');
        $original = Storage::disk('local');
        $original->put('outside-fixture','private original');
        $response = $this->post('/gameupload', ['qqfile'=>UploadedFile::fake()->createWithContent('fixture.zip','data')],
            ['Accept'=>'application/json'])->assertOk();
        $id = $response->json('uuid');
        $root = 'users/'.$user->id.'/'.$id;
        $disk->delete($root.'/payload');
        symlink($original->path('outside-fixture'),$disk->path($root.'/payload'));
        $this->getJson('/gameupload/session?'.http_build_query(['optimus_uploader_files'=>[$id]]))
            ->assertOk()->assertJsonPath('0.error_code','S0001');
        $this->deleteJson('/gameupload/delete/'.$id)->assertNotFound();
        $this->assertTrue(is_link($disk->path($root.'/payload')));
        $this->assertSame('private original',$original->get('outside-fixture'));
        unlink($disk->path($root.'/payload'));
        $disk->put($root.'/payload','data');
        $disk->put($root.'/unexpected','fixture');
        $this->deleteJson('/gameupload/delete/'.$id)->assertStatus(503);
        $disk->assertExists($root.'/unexpected');
    }

    public function test_legacy_upload_request_rate_is_bounded(): void
    {
        $this->actingAs($this->uploader('legacy-rate'));
        for ($i=0; $i<120; $i++) {
            $this->postJson('/gameupload',[])->assertUnprocessable();
        }
        $this->postJson('/gameupload',[])->assertStatus(429);
        $this->assertSame([],Storage::disk('legacy_uploads')->allFiles('users'));
    }

    public function test_historical_client_overrides_only_narrow_limits_and_keep_json_private(): void
    {
        $owner=$this->uploader('legacy-client-overrides');
        $this->actingAs($owner);
        $disk=Storage::disk('legacy_uploads');
        $send=fn(array $fields=[],string $name='example.ZIP',string $bytes='abc')=>$this->post('/gameupload',[
            ...$fields,'qqfile'=>UploadedFile::fake()->createWithContent($name,$bytes),
        ],['Accept'=>'*/*','X-Requested-With'=>'XMLHttpRequest']);
        foreach ([
            ['optimus_uploader_allowed_extensions'=>'png'],
            ['optimus_uploader_allowed_extensions'=>['zip']],
            ['optimus_uploader_allowed_extensions'=>'zip,../png'],
            ['optimus_uploader_size_limit'=>'2'],
            ['optimus_uploader_size_limit'=>'-1'],
            ['optimus_uploader_size_limit'=>['3']],
        ] as $fields) {
            $response=$send($fields)->assertUnprocessable()->assertJsonPath('success',false)
                ->assertHeader('Content-Type','application/json')->assertHeader('X-Content-Type-Options','nosniff');
            $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        }
        $this->assertSame([],$disk->allFiles('users'));
        $this->post('/gameupload',[
            'optimus_uploader_size_limit'=>'9999999999',
            'qqfile'=>UploadedFile::fake()->create('too-big.zip',20481),
        ],['Accept'=>'application/json'])->assertUnprocessable();
        $result=$send(['optimus_uploader_allowed_extensions'=>'PNG, ZIP,zip','optimus_uploader_size_limit'=>'3'])
            ->assertOk()->assertJsonPath('original_name','example.ZIP')->assertJsonPath('success',true)
            ->assertHeader('Content-Type','application/json')->assertHeader('X-Content-Type-Options','nosniff');
        $this->assertStringContainsString('private',$result->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store',$result->headers->get('Cache-Control'));
        $id=$result->json('uuid');
        $path=$result->json('upload_path').'.zip';
        $list=$this->get('/gameupload/session?'.http_build_query(['optimus_uploader_files'=>[$path]]),['Accept'=>'*/*'])
            ->assertOk()->assertJsonPath('0.upload_path',$path)->assertHeader('Content-Type','application/json');
        $this->assertStringContainsString('no-store',$list->headers->get('Cache-Control'));
        $this->deleteJson('/gameupload/delete/'.$id,['upload_path'=>$path])->assertOk()->assertJsonPath('deleted.0',$path);
        $this->assertSame([],$disk->allFiles('users'));
    }

    public function test_narrowed_multipart_contract_is_stable_across_retries(): void
    {
        $owner=$this->uploader('legacy-client-multipart');
        $this->actingAs($owner);
        $params=['qquuid'=>(string)\Illuminate\Support\Str::uuid(),'qqtotalparts'=>2,
            'qqtotalfilesize'=>6,'qqfilename'=>'example.zip',
            'optimus_uploader_allowed_extensions'=>'zip,png','optimus_uploader_size_limit'=>'6'];
        $send=fn($index,$bytes,$overrides=[])=>$this->post('/gameupload',[
            ...$params,'qqpartindex'=>$index,...$overrides,
            'qqfile'=>UploadedFile::fake()->createWithContent('blob',$bytes),
        ],['Accept'=>'application/json']);
        $send(0,'abc',['optimus_uploader_size_limit'=>'5'])->assertUnprocessable();
        $id=$send(0,'abc')->assertOk()->assertJsonPath('chunk',true)->json('uuid');
        $send(1,'def',['optimus_uploader_size_limit'=>'0'])->assertUnprocessable();
        $send(1,'def',['optimus_uploader_allowed_extensions'=>'zip'])->assertUnprocessable();
        $send(1,'def',['optimus_uploader_allowed_extensions'=>'PNG,ZIP,zip'])->assertOk()
            ->assertJsonPath('type','upload')->assertJsonPath('uuid',$id);
        $this->assertSame('abcdef',Storage::disk('legacy_uploads')->get('users/'.$owner->id.'/'.$id.'/payload'));
        $this->deleteJson('/gameupload/delete/'.$id)->assertOk();
    }

    public function test_missing_thumbnail_session_code_is_only_visible_to_owner(): void
    {
        $owner=$this->uploader('legacy-preview-owner');
        $other=$this->uploader('legacy-preview-other');
        $response=$this->actingAs($owner)->post('/gameupload',[
            'qqfile'=>UploadedFile::fake()->image('fixture.png',640,480),
        ],['Accept'=>'application/json'])->assertOk()->assertJsonPath('file_type','image');
        $id=$response->json('uuid');
        $path=$response->json('upload_path').'.png';
        $url='/gameupload/session?'.http_build_query(['optimus_uploader_files'=>[$path]]);
        $disk=Storage::disk('legacy_uploads');
        $root='users/'.$owner->id.'/'.$id;
        $disk->delete($root.'/thumbnail.png');
        $this->getJson($url)->assertOk()->assertJsonPath('0.type','error')
            ->assertJsonPath('0.error_code','S0002')->assertJsonPath('0.error','S0002')
            ->assertJsonPath('0.uuid',$id)->assertJsonMissingPath('0.thumbnailUrl');
        $this->get($response->json('thumbnailUrl'))->assertNotFound();
        $this->actingAs($other)->getJson($url)->assertOk()->assertJsonPath('0.error_code','S0001')
            ->assertJsonMissingPath('0.uuid')->assertJsonMissingPath('0.upload_path');
        $disk->assertExists($root.'/payload');
        $this->actingAs($owner)->deleteJson('/gameupload/delete/'.$id,['upload_path'=>$path])->assertOk();
    }

    public function test_image_thumbnail_is_private_and_resized(): void
    {
        $owner = $this->uploader('legacy-image-owner');
        $other = $this->uploader('legacy-image-other');
        $res = $this->actingAs($owner)->post('/gameupload', [
            'qqfile' => UploadedFile::fake()->image('fixture.png', 640, 480),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('file_type', 'image');
        $id = $res->json('uuid');
        $url = $res->json('thumbnailUrl');
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $dimensions = getimagesize(Storage::disk('legacy_uploads')->path('users/'.$owner->id.'/'.$id.'/thumbnail.png'));
        $this->assertSame([320, 240], [$dimensions[0], $dimensions[1]]);
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->actingAs($owner)->getJson('/gameupload/session?'.http_build_query(['optimus_uploader_files' => [$id]]))
            ->assertOk()->assertJsonPath('0.thumbnailUrl', $url);
    }

}
