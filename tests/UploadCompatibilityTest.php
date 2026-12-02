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

    public function test_gamefile_form_preserves_fields_and_publishes_staged_file(): void
    {
        $user = $this->uploader();
        $game = ArchiveFixtures::game($user);
        $record = DB::table('games_files')->where('id', $game['file'])->first();
        $path = '/games/'.$game['game'].'/gamefiles';
        $this->actingAs($user)->get($path)->assertOk()->assertSee('rm-gamefile-grid', false)
            ->assertSee('for="releasedate_year"', false)->assertSee('data-gamefile-save disabled', false);
        $data = ['version'=>'2.0 fixture','releasedate_day'=>1,'releasedate_month'=>2,'releasedate_year'=>2000,
            'filetype'=>$record->release_type,'language'=>$record->language_id,'notes'=>'Version notes'];
        $this->from($path)->post($path, $data)->assertRedirect($path)->assertSessionHasErrors('uuid');
        $this->get($path)->assertOk()->assertSee('value="2.0 fixture"', false)->assertSee('Version notes');
        $bytes = ArchiveFixtures::zipBytes('new version fixture');
        $uuid = $this->post($path.'/upload', ['qqfile'=>UploadedFile::fake()->createWithContent('fixture.zip',$bytes)],
            ['Accept'=>'application/json'])->assertOk()->json('uuid');
        $this->post($path, [...$data, 'uuid'=>$uuid,'filename'=>'file','ext'=>'zip'], ['Accept'=>'text/html'])->assertRedirect($path);
        $newFile = DB::table('games_files')->where('game_id',$game['game'])->where('release_version','2.0 fixture')->first();
        $this->assertNotNull($newFile);
        $this->assertSame($bytes, Storage::disk('local')->get($newFile->filename));
        $this->get($path)->assertOk()->assertSee('2.0 fixture')->assertSee('Version notes');
        $this->post($path.'/edit/'.$newFile->id.'/update', [...$data,'version'=>'2.1 fixture'])->assertRedirect($path);
        $this->assertDatabaseHas('games_files',['id'=>$newFile->id,'release_version'=>'2.1 fixture','filename'=>$newFile->filename]);
        $this->assertSame($bytes, Storage::disk('local')->get($newFile->filename));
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
