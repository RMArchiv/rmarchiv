<?php

declare(strict_types=1);

namespace Tests;

use App\Services\BackupPermission;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class BackupAuditRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_cutoff_batches_and_idempotence_preserve_current_security_state(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-09 12:00:00','UTC'));
        $this->assertSame(90,(int)config('backup.audit_retention_days'));
        $account=ArchiveFixtures::account('audit-retention-member');
        $permission=app(BackupPermission::class)->id();
        DB::table('permission_user')->insert(['user_id'=>$account->id,
            'user_type'=>\App\Models\User::class,'permission_id'=>$permission]);
        $metadata=['backup_token_hash'=>hash('sha256','synthetic-retention-only'),
            'backup_token_created_at'=>now(),'backup_token_last_used_at'=>now()];
        DB::table('users')->where('id',$account->id)->update($metadata);
        $event=['actor_id'=>null,'target_user_id'=>$account->id,'granted'=>true];
        $older=$event+['created_at'=>now()->subDays(91)];
        // Exercise the second batch without relying on auto-increment IDs.
        DB::table('backup_permission_audit')->insert(array_fill(0,1001,$older));
        $expired=DB::table('backup_permission_audit')->insertGetId($event+['created_at'=>now()->subDays(90)->subSecond()]);
        $boundary=DB::table('backup_permission_audit')->insertGetId($event+['created_at'=>now()->subDays(90)]);
        $newer=DB::table('backup_permission_audit')->insertGetId($event+['created_at'=>now()->subDays(89)]);
        $this->artisan('security:prune-backup-audit')->expectsOutput('Expired Backup audit events removed: 1002')->assertSuccessful();
        $this->assertDatabaseMissing('backup_permission_audit',['id'=>$expired]);
        $this->assertDatabaseHas('backup_permission_audit',['id'=>$boundary]);
        $this->assertDatabaseHas('backup_permission_audit',['id'=>$newer]);
        $this->assertDatabaseCount('backup_permission_audit',2);
        $this->assertDatabaseHas('users',['id'=>$account->id]+$metadata);
        $this->assertTrue(app(BackupPermission::class)->assigned($account->fresh()));
        $this->artisan('security:prune-backup-audit')->expectsOutput('Expired Backup audit events removed: 0')->assertSuccessful();
    }

    public function test_configured_retention_and_invalid_values(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-09 12:00:00','UTC'));
        $event=['actor_id'=>null,'target_user_id'=>null,'granted'=>false];
        $old=DB::table('backup_permission_audit')->insertGetId($event+['created_at'=>now()->subDays(31)]);
        $boundary=DB::table('backup_permission_audit')->insertGetId($event+['created_at'=>now()->subDays(30)]);
        foreach ([0,-1,'abc','90.5',null,true,3651] as $invalid) {
            config(['backup.audit_retention_days'=>$invalid]);
            $this->artisan('security:prune-backup-audit')->expectsOutput('Invalid Backup audit retention.')->assertFailed();
            $this->assertDatabaseCount('backup_permission_audit',2);
        }
        config(['backup.audit_retention_days'=>'30']);
        $this->artisan('security:prune-backup-audit')->expectsOutput('Expired Backup audit events removed: 1')->assertSuccessful();
        $this->assertDatabaseMissing('backup_permission_audit',['id'=>$old]);
        $this->assertDatabaseHas('backup_permission_audit',['id'=>$boundary]);
    }

    public function test_daily_schedule_is_registered(): void
    {
        $events=array_values(array_filter(app(Schedule::class)->events(),
            fn($event)=>str_contains((string)$event->command,'security:prune-backup-audit')));
        $this->assertCount(1,$events);
        $this->assertSame('15 3 * * *',$events[0]->expression);
        $this->assertSame('UTC',$events[0]->timezone);
        $this->assertTrue($events[0]->withoutOverlapping);
    }
}
