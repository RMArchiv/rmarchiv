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
        $this->assertSame([], Storage::disk('legacy_uploads')->allFiles());
    }
}
