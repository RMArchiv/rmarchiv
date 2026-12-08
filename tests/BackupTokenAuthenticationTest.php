<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use App\Services\BackupPermission;
use App\Services\BackupTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class BackupTokenAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const ROUTE='/tako/downlbla';

    public function test_machine_authentication_rechecks_current_credential_and_permission(): void
    {
        $machine=ArchiveFixtures::account('backup-machine');
        $owner=ArchiveFixtures::account('backup-archive-owner','owner');
        $admin=ArchiveFixtures::account('backup-admin-no-grant','admin');
        $game=ArchiveFixtures::game($owner);
        $id=$game['file'];
        $file='games/backup-auth-fixture.zip';
        $bytes=ArchiveFixtures::zipBytes('synthetic backup authentication');
        Storage::disk('local')->put($file,$bytes);
        DB::table('games_files')->where('id',$id)->update(['filename'=>$file,'filesize'=>strlen($bytes)]);
        $legacy=bin2hex(random_bytes(32));
        // A stale deployment config must not become an alternative identity.
        config(['services.backup_download.token'=>$legacy,'backup.profile_enabled'=>false]);
        // Synthetic isolated process only, no real environment secret read.
        putenv('BACKUP_DOWNLOAD_TOKEN='.$legacy);
        try {
            $this->postJson(self::ROUTE,['id'=>$id],['Authorization'=>'Bearer '.$legacy])->assertForbidden();
            $raw=ArchiveFixtures::backupToken($machine);
            $this->postJson(self::ROUTE,['id'=>$id],['Authorization'=>'Bearer '.$legacy])->assertForbidden();
        } finally {
            putenv('BACKUP_DOWNLOAD_TOKEN');
        }
        $headers=['Authorization'=>'Bearer '.$raw];
        $this->postJson(self::ROUTE,['id'=>$id],['Authorization'=>'Bearer A'.substr($raw,1)])->assertForbidden();
        $this->postJson(self::ROUTE,['id'=>$id],['Authorization'=>'Bearer '.$raw.' trailing'])->assertForbidden();
        $this->postJson(self::ROUTE,['id'=>$id,'filename'=>'../private'])->assertForbidden();
        $this->actingAs($admin)->postJson(self::ROUTE,['id'=>$id])->assertForbidden();
        $this->assertNull($machine->fresh()->backup_token_last_used_at);
        $this->postJson(self::ROUTE,['id'=>$id,'filename'=>'../private'],$headers)->assertUnprocessable();
        $this->postJson(self::ROUTE.'?id='.$id,[],$headers)->assertUnprocessable();
        $this->assertNull($machine->fresh()->backup_token_last_used_at);
        $this->travelTo(now()->startOfSecond());
        $response=$this->postJson(self::ROUTE,['id'=>$id],$headers)->assertOk()
            ->assertDownload((string)$id)->assertHeader('Cache-Control','no-store, private');
        $this->assertTrue(hash_equals(hash('sha256',$bytes),hash_file('sha256',$response->baseResponse->getFile()->getPathname())));
        $firstUsed=$machine->fresh()->backup_token_last_used_at;
        $this->assertNotNull($firstUsed);
        $this->travel(2)->seconds();
        DB::table('games_files')->where('id',$id)->update(['forbidden'=>1]);
        $this->postJson(self::ROUTE,['id'=>$id],$headers)->assertForbidden();
        $this->assertSame($firstUsed,$machine->fresh()->backup_token_last_used_at);
        DB::table('games_files')->where('id',$id)->update(['forbidden'=>0]);
        $this->postJson(self::ROUTE,['id'=>$id],$headers)->assertOk();
        $this->assertTrue($machine->fresh()->backup_token_last_used_at>$firstUsed);

        $tokens=app(BackupTokens::class);
        $new=$tokens->rotate((int)$machine->id);
        $this->postJson(self::ROUTE,['id'=>$id],$headers)->assertForbidden();
        $newHeaders=['Authorization'=>'Bearer '.$new];
        $this->postJson(self::ROUTE,['id'=>$id],$newHeaders)->assertOk();
        $tokens->revoke((int)$machine->id);
        $this->postJson(self::ROUTE,['id'=>$id],$newHeaders)->assertForbidden();

        $raw=$tokens->rotate((int)$machine->id);
        $headers=['Authorization'=>'Bearer '.$raw];
        $permission=app(BackupPermission::class)->id();
        $adminPermission=DB::table('user_permissions')->where('name','admin-user')->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name'=>'admin-user']);
        DB::table('user_permission_role')->insertOrIgnore(['permission_id'=>$adminPermission,
            'role_id'=>DB::table('user_roles')->where('name','owner')->value('id')]);
        $role=DB::table('user_roles')->where('name','member')->value('id');
        $assignment='/users/perm/user/'.$machine->id;
        $this->actingAs($owner)->post($assignment,['roles'=>[$role]])->assertRedirect();
        $this->postJson(self::ROUTE,['id'=>$id],$headers)->assertForbidden();
        $this->post($assignment,['roles'=>[$role],'permissions'=>[$permission]])->assertRedirect();
        $this->postJson(self::ROUTE,['id'=>$id],$headers)->assertForbidden();
        $raw=$tokens->rotate((int)$machine->id);
        $headers=['Authorization'=>'Bearer '.$raw];
        $this->postJson(self::ROUTE,['id'=>$id],$headers)->assertOk();
        $machine->fresh()->ban(['comment'=>'Synthetic fixture','expired_at'=>now()->addDay()]);
        $this->postJson(self::ROUTE,['id'=>$id],$headers)->assertForbidden();
        $machine->fresh()->unban();
        $this->postJson(self::ROUTE,['id'=>$id],$headers)->assertForbidden();
        $this->assertDatabaseHas('games_files',['id'=>$id,'downloadcount'=>0]);
        $this->assertDatabaseMissing('user_download_log',['gamefile_id'=>$id]);
        $this->assertSame($bytes,Storage::disk('local')->get($file));
        $this->travelBack();
    }

    public function test_hash_without_direct_grant_or_with_role_only_never_authorizes(): void
    {
        $admin=ArchiveFixtures::account('backup-hash-admin','admin');
        $game=ArchiveFixtures::game($admin);
        config(['backup.profile_enabled'=>true]);
        $raw=bin2hex(random_bytes(32));
        DB::table('users')->where('id',$admin->id)->update([
            'backup_token_hash'=>hash('sha256',$raw),'backup_token_created_at'=>now(),
        ]);
        DB::table('user_permission_role')->insert([
            'permission_id'=>app(BackupPermission::class)->id(),
            'role_id'=>DB::table('user_roles')->where('name','admin')->value('id'),
        ]);
        $this->postJson(self::ROUTE,['id'=>$game['file']],['Authorization'=>'Bearer '.$raw])->assertForbidden();
        $this->artisan('security:backup-readiness')->expectsOutput('Backup download: no active authorized credential.')->assertExitCode(1);
        $this->assertNull($admin->fresh()->backup_token_last_used_at);
    }
}
