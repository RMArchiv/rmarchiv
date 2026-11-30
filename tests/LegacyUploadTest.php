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
