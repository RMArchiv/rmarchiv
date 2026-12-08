<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use App\Services\BackupPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class BackupPermissionTest extends TestCase
{
    use RefreshDatabase;

    private function grantManagement(string $role): void
    {
        $permission=DB::table('user_permissions')->where('name','admin-user')->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name'=>'admin-user']);
        DB::table('user_permission_role')->insertOrIgnore([
            'role_id'=>DB::table('user_roles')->where('name',$role)->value('id'),
            'permission_id'=>$permission,
        ]);
    }

    public function test_direct_owner_grant_and_revoke_are_audited_and_never_implicit(): void
    {
        $owner=ArchiveFixtures::account('backup-assign-owner','owner');
        $admin=ArchiveFixtures::account('backup-assign-admin','admin');
        $member=ArchiveFixtures::account('backup-assign-member');
        $banned=ArchiveFixtures::account('backup-assign-banned','member',true);
        $this->grantManagement('owner');
        $this->grantManagement('admin');
        $backup=app(BackupPermission::class);
        $id=$backup->id();
        $this->assertIsInt($id);
        $this->assertDatabaseHas('user_permissions',['id'=>$id,'name'=>'backup','display_name'=>'Backup']);
        $this->assertDatabaseMissing('user_permission_role',['permission_id'=>$id]);
        foreach ([$owner,$admin,$member,$banned] as $user) {
            $this->assertFalse($backup->allows($user));
            $this->assertNull($user->backup_token_hash);
        }
        $role=(int)DB::table('user_roles')->where('name','member')->value('id');
        $url='/users/perm/user/'.$member->id;
        $payload=['roles'=>[$role],'permissions'=>[$id]];
        $this->actingAs($member)->postJson($url,$payload)->assertForbidden();
        $this->actingAs($admin)->postJson($url,$payload)->assertForbidden();
        $this->actingAs($owner)->postJson('/users/perm/role/'.$role,['perm'=>$id])->assertForbidden();
        $this->postJson('/users/perm/user/'.$banned->id,$payload)->assertForbidden();
        $this->assertDatabaseCount('backup_permission_audit',0);
        $this->get($url)->assertOk()->assertSee('id="permissions_'.$id.'"',false)->assertSee('Backup');
        $this->post($url,$payload)->assertRedirect();
        $this->assertTrue($backup->allows($member->fresh()));
        $this->assertDatabaseHas('permission_user',['user_id'=>$member->id,'user_type'=>User::class,'permission_id'=>$id]);
        $this->assertDatabaseHas('backup_permission_audit',['actor_id'=>$owner->id,'target_user_id'=>$member->id,'granted'=>1]);
        $this->assertDatabaseCount('backup_permission_audit',1);
        $this->post($url,$payload)->assertRedirect();
        $this->assertDatabaseCount('backup_permission_audit',1);

        // Only a synthetic digest is seeded. No issuance route exists yet.
        DB::table('users')->where('id',$member->id)->update([
            'backup_token_hash'=>hash('sha256','synthetic-test-only'),
            'backup_token_created_at'=>now(),'backup_token_last_used_at'=>now(),
        ]);
        $this->assertArrayNotHasKey('backup_token_hash',$member->fresh()->toArray());
        $this->assertArrayNotHasKey('backup_token_created_at',$member->fresh()->toArray());
        $this->assertArrayNotHasKey('backup_token_last_used_at',$member->fresh()->toArray());
        $adminView=$this->actingAs($admin)->get($url)->assertOk();
        $dom=new \DOMDocument();
        @$dom->loadHTML($adminView->getContent());
        $field=(new \DOMXPath($dom))->query('//*[@id="permissions_'.$id.'"]')->item(0);
        $this->assertInstanceOf(\DOMElement::class,$field);
        $this->assertTrue($field->hasAttribute('disabled'));
        $this->assertTrue($field->hasAttribute('checked'));
        $this->postJson($url,$payload)->assertForbidden();
        $this->post($url,['roles'=>[$role]])->assertRedirect();
        $this->assertTrue($backup->allows($member->fresh()));
        $this->assertNotNull($member->fresh()->backup_token_hash);
        $this->assertDatabaseCount('backup_permission_audit',1);

        $this->actingAs($owner)->post($url,['roles'=>[$role]])->assertRedirect();
        $this->assertFalse($backup->allows($member->fresh()));
        $this->assertDatabaseHas('users',['id'=>$member->id,'backup_token_hash'=>null,
            'backup_token_created_at'=>null,'backup_token_last_used_at'=>null]);
        $this->assertDatabaseHas('backup_permission_audit',['actor_id'=>$owner->id,'target_user_id'=>$member->id,'granted'=>0]);
        $this->assertDatabaseCount('backup_permission_audit',2);
        $this->post($url,$payload)->assertRedirect();
        $this->assertTrue($backup->allows($member->fresh()));
        $this->assertNull($member->fresh()->backup_token_hash);
        $this->assertDatabaseCount('backup_permission_audit',3);
        $this->assertFalse($backup->allows($admin->fresh()));
        $this->assertDatabaseMissing('user_permission_role',['permission_id'=>$id]);
        $this->assertDatabaseMissing('revisions',['revisionable_type'=>User::class,'revisionable_id'=>$member->id,'key'=>'backup_token_hash']);
    }

    public function test_role_inheritance_and_banned_account_cannot_supply_backup_access(): void
    {
        $member=ArchiveFixtures::account('backup-role-member');
        $backup=app(BackupPermission::class);
        $id=$backup->id();
        $role=DB::table('user_roles')->where('name','member')->value('id');
        // Simulate out-of-band legacy role configuration, not an authorized grant.
        DB::table('user_permission_role')->insert(['role_id'=>$role,'permission_id'=>$id]);
        $this->assertFalse($backup->allows($member->fresh()));
        DB::table('permission_user')->insert(['user_id'=>$member->id,'user_type'=>User::class,'permission_id'=>$id]);
        $this->assertTrue($backup->allows($member->fresh()));
        DB::table('users')->where('id',$member->id)->update(['banned_at'=>now()]);
        $this->assertFalse($backup->allows($member->fresh()));
    }
}
