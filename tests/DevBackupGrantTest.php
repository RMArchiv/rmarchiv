<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use App\Services\BackupPermission;
use App\Services\BackupTokens;
use App\Services\DevBackupGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\ArchiveFixtures;

final class DevBackupGrantTest extends TestCase
{
    use RefreshDatabase;

    private function refused(callable $action): void
    {
        try {
            $action();
            $this->fail('Invalid operator change accepted.');
        } catch (RuntimeException $error) {
            $this->assertSame('DEV grant refused.',$error->getMessage());
        }
    }

    public function test_exclusive_grant_revoke_and_regrant_are_audited_and_invalidate_credentials(): void
    {
        config(['backup.profile_enabled'=>true]);
        $target=ArchiveFixtures::account('fixture-backup-target');
        $other=ArchiveFixtures::account('fixture-backup-other');
        $grant=app(DevBackupGrant::class);
        $id=app(BackupPermission::class)->id();
        $this->assertSame(['changed'=>true,'target_granted'=>true,'direct_grants'=>1,
            'role_grants'=>0,'audit_written'=>true,'promotion_authorized'=>false],
            $grant->change($target->name,true));
        $this->assertDatabaseHas('permission_user',['permission_id'=>$id,'user_id'=>$target->id,'user_type'=>User::class]);
        $this->assertDatabaseHas('backup_permission_audit',['actor_id'=>null,'target_user_id'=>$target->id,'granted'=>1]);
        $this->assertFalse($grant->change($target->name,true)['changed']);
        $this->refused(fn()=>$grant->change($other->name,true));
        $this->refused(fn()=>$grant->change($other->name,false));
        $this->assertDatabaseCount('backup_permission_audit',1);
        $raw=app(BackupTokens::class)->rotate((int)$target->id);
        $this->assertTrue($grant->change($target->name,false)['changed']);
        $this->assertDatabaseMissing('permission_user',['permission_id'=>$id,'user_id'=>$target->id]);
        $this->assertDatabaseHas('backup_permission_audit',['actor_id'=>null,'target_user_id'=>$target->id,'granted'=>0]);
        $this->assertDatabaseHas('users',['id'=>$target->id]+BackupTokens::emptyMetadata());
        $this->assertFalse($grant->change($target->name,false)['changed']);
        $this->assertTrue($grant->change($target->name,true)['changed']);
        $this->assertDatabaseCount('backup_permission_audit',3);
        $this->assertDatabaseHas('users',['id'=>$target->id]+BackupTokens::emptyMetadata());
        $this->postJson('/tako/downlbla',['id'=>1],['Authorization'=>'Bearer '.$raw])->assertForbidden();
        $this->assertSame(1,DB::table('permission_user')->where('permission_id',$id)->count());
    }

    public function test_wrong_epoch_disabled_profile_banned_wrong_case_and_role_grants_are_refused(): void
    {
        $target=ArchiveFixtures::account('fixture-backup-exact');
        $banned=ArchiveFixtures::account('fixture-backup-banned','member',true);
        $grant=app(DevBackupGrant::class);
        $id=app(BackupPermission::class)->id();
        config(['backup.profile_enabled'=>false]);
        $this->refused(fn()=>$grant->change($target->name,true));
        $epoch=config('backup.restore_epoch');
        config(['backup.profile_enabled'=>true,'backup.restore_epoch'=>str_repeat('a',64)]);
        $this->refused(fn()=>$grant->change($target->name,true));
        config(['backup.restore_epoch'=>$epoch]);
        $this->refused(fn()=>$grant->change(strtoupper($target->name),true));
        $this->refused(fn()=>$grant->change($banned->name,true));
        $this->refused(fn()=>$grant->change('missing-fixture',true));
        $role=DB::table('user_roles')->where('name','member')->value('id');
        DB::table('user_permission_role')->insert(['role_id'=>$role,'permission_id'=>$id]);
        $this->refused(fn()=>$grant->change($target->name,true));
        $this->assertDatabaseMissing('permission_user',['permission_id'=>$id]);
        $this->assertDatabaseCount('backup_permission_audit',0);
    }
}
