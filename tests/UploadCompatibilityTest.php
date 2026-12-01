<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ArchiveFixtures;

final class UploadCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    private function uploader(): \App\Models\User
    {
        $user = ArchiveFixtures::account('fixture-uploader', 'uploader');
        $role = DB::table('user_roles')->where('name', 'uploader')->value('id');
        $permission = DB::table('user_permissions')->insertGetId(['name' => 'create-games']);
        DB::table('user_permission_role')->insert(['role_id' => $role, 'permission_id' => $permission]);

        return $user;
    }

    public function test_game_upload_preserves_fineuploader_response_and_staging_path(): void
    {
        $user = $this->uploader();
        $game = ArchiveFixtures::game($user);
        $bytes = ArchiveFixtures::zipBytes('synthetic archive');
        $response = $this->actingAs($user)->post('/games/'.$game['game'].'/gamefiles/upload', [
            'qquuid' => 'client-supplied-id',
            'qqfile' => UploadedFile::fake()->createWithContent('fixture.ZIP', $bytes),
        ], ['Accept' => 'application/json']);

        $response->assertOk()->assertJsonPath('success', true)->assertJsonPath('ext', 'zip')
            ->assertJsonPath('uploadName', 'file');
        $uuid = $response->json('uuid');
        $this->assertTrue(Str::isUuid($uuid));
        $this->assertNotSame('client-supplied-id', $uuid);
        Storage::disk('staged_uploads')->assertExists($user->id.'/games/'.$game['game'].'/'.$uuid.'/file.zip');
        $this->assertSame($bytes, Storage::disk('staged_uploads')->get($user->id.'/games/'.$game['game'].'/'.$uuid.'/file.zip'));
    }

    public function test_resource_upload_uses_the_same_contract(): void
    {
        $user = $this->uploader();
        $response = $this->actingAs($user)->post('/resources/upload', [
            'qqfile' => UploadedFile::fake()->image('resource.png', 16, 16),
        ], ['Accept' => 'application/json']);
        $response->assertOk()->assertJsonPath('success', true)->assertJsonPath('ext', 'png');
        Storage::disk('staged_uploads')->assertExists($user->id.'/resources/'.$response->json('uuid').'/file.png');
    }

    public function test_missing_file_and_unsupported_chunks_are_rejected(): void
    {
        $this->actingAs($this->uploader())->postJson('/resources/upload', [])
            ->assertUnprocessable()->assertJsonPath('success', false);
        $this->post('/resources/upload', [
            'qqtotalparts' => 2,
            'qqfile' => UploadedFile::fake()->createWithContent('fixture.zip', 'chunk'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonPath('success', false);
        $this->assertSame([], Storage::disk('staged_uploads')->allFiles());
    }

    public function test_upload_requires_permission(): void
    {
        $this->actingAs(ArchiveFixtures::account('fixture-no-upload'))->post('/resources/upload', [
            'qqfile' => UploadedFile::fake()->createWithContent('fixture.zip', ArchiveFixtures::zipBytes('synthetic archive')),
        ], ['Accept' => 'application/json'])->assertForbidden();
        $this->assertSame([], Storage::disk('staged_uploads')->allFiles());
    }
}
