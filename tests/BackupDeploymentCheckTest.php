<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use App\Services\BackupDeploymentCheck;
use App\Services\BackupPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class BackupDeploymentCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_activation_requires_every_initial_condition(): void
    {
        $receipt=['schema_complete'=>true,'reserved_permissions'=>1,'direct_grants'=>0,
            'role_grants'=>0,'credential_metadata_rows'=>0,'audit_rows'=>0,
            'epoch_rows'=>1,'external_epoch_configured'=>true];
        $this->assertTrue(BackupDeploymentCheck::allowsInitialActivation($receipt,true,true));
        $this->assertFalse(BackupDeploymentCheck::allowsInitialActivation($receipt,false,true));
        $this->assertFalse(BackupDeploymentCheck::allowsInitialActivation($receipt,true,false));
        foreach ($receipt as $key=>$value) {
            $modified=$receipt;
            unset($modified[$key]);
            $this->assertFalse(BackupDeploymentCheck::allowsInitialActivation($modified,true,true));
            $modified[$key]=is_bool($value)?!$value:$value+1;
            $this->assertFalse(BackupDeploymentCheck::allowsInitialActivation($modified,true,true));
        }
    }

    public function test_initial_unarmed_state_and_later_state_are_distinguished_without_values(): void
    {
        config(['backup.profile_enabled'=>false,'backup.restore_epoch'=>null]);
        DB::table('backup_restore_epoch')->where('id',1)->update(['epoch'=>null,'cleared_at'=>null]);
        $check=app(BackupDeploymentCheck::class);
        $receipt=$check->inspect(DB::connection());
        $this->assertSame([
            'schema_complete'=>true,'reserved_permissions'=>1,'direct_grants'=>0,
            'role_grants'=>0,'credential_metadata_rows'=>0,'audit_rows'=>0,'epoch_rows'=>1,
            'initial_unconfirmed_marker'=>true,'external_epoch_configured'=>false,
            'profile_disabled'=>true,'unarmed'=>true,
        ],$receipt);
        $member=ArchiveFixtures::account('backup-deployment-check');
        $permission=app(BackupPermission::class)->id();
        DB::table('permission_user')->insert(['user_id'=>$member->id,'user_type'=>User::class,'permission_id'=>$permission]);
        $this->assertFalse($check->inspect(DB::connection())['unarmed']);
        DB::table('permission_user')->where('user_id',$member->id)->where('permission_id',$permission)->delete();
        DB::table('users')->where('id',$member->id)->update(['backup_token_created_at'=>now()]);
        $this->assertSame(1,$check->inspect(DB::connection())['credential_metadata_rows']);
        $this->assertFalse($check->inspect(DB::connection())['unarmed']);
        DB::table('users')->where('id',$member->id)->update(['backup_token_created_at'=>null]);
        DB::table('backup_restore_epoch')->where('id',1)->update(['cleared_at'=>now()]);
        $this->assertFalse($check->inspect(DB::connection())['initial_unconfirmed_marker']);
        $this->assertFalse($check->inspect(DB::connection())['unarmed']);
    }
}
