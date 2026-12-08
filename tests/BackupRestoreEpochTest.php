<?php

declare(strict_types=1);

namespace Tests;

use App\Services\BackupRestoreEpoch;
use App\Services\BackupTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\ArchiveFixtures;

final class BackupRestoreEpochTest extends TestCase
{
    use RefreshDatabase;

    private function refused(callable $action): void
    {
        try {
            $action();
            $this->fail('Restore acknowledgement unexpectedly accepted.');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_older_database_cannot_reactivate_revoked_credentials_or_issue_before_clearance(): void
    {
        $member=ArchiveFixtures::account('backup-restore-epoch-member');
        $other=ArchiveFixtures::account('backup-restore-epoch-other');
        $game=ArchiveFixtures::game($member);
        $file='games/backup-restore-epoch.zip';
        $bytes=ArchiveFixtures::zipBytes('synthetic restore bytes');
        Storage::disk('local')->put($file,$bytes);
        DB::table('games_files')->where('id',$game['file'])->update(['filename'=>$file,'filesize'=>strlen($bytes)]);
        $first=ArchiveFixtures::backupToken($member);
        $otherRaw=ArchiveFixtures::backupToken($other);
        $oldEpoch=config('backup.restore_epoch');
        $this->assertIsString($oldEpoch);
        $tokens=app(BackupTokens::class);
        $epochs=app(BackupRestoreEpoch::class);
        $route='/tako/downlbla';
        $body=['id'=>$game['file']];
        $this->postJson($route,$body,['Authorization'=>'Bearer '.$first])->assertOk();
        $oldMetadata=DB::table('users')->where('id',$member->id)->first(array_keys(BackupTokens::emptyMetadata()));
        $oldOther=DB::table('users')->where('id',$other->id)->first(array_keys(BackupTokens::emptyMetadata()));
        $oldMarker=DB::table('backup_restore_epoch')->where('id',1)->first();
        $tokens->revoke((int)$member->id);
        $this->postJson($route,$body,['Authorization'=>'Bearer '.$first])->assertForbidden();

        // Before import, the operator fences writers and changes the
        // deployment epoch outside the restored database.
        config(['backup.profile_enabled'=>false,'backup.restore_epoch'=>bin2hex(random_bytes(32))]);
        DB::table('users')->where('id',$member->id)->update((array)$oldMetadata);
        DB::table('users')->where('id',$other->id)->update((array)$oldOther);
        DB::table('backup_restore_epoch')->where('id',1)->update(['epoch'=>$oldMarker->epoch,'cleared_at'=>$oldMarker->cleared_at]);
        config(['backup.profile_enabled'=>true]);
        $this->assertFalse(BackupTokens::enabled());
        $this->postJson($route,$body,['Authorization'=>'Bearer '.$first])->assertForbidden();
        $this->postJson($route,$body,['Authorization'=>'Bearer '.$otherRaw])->assertForbidden();
        $this->actingAs($member)->get('/user_settings/backup')->assertNotFound();
        $this->post('/user_settings/backup/rotate')->assertNotFound();
        $this->artisan('security:backup-readiness')->expectsOutput('Backup download: restore epoch not acknowledged.')->assertExitCode(1);
        $this->refused(fn()=>$epochs->acknowledge(DB::connection()));

        config(['backup.profile_enabled'=>false,'backup.restore_epoch'=>$oldEpoch]);
        $this->refused(fn()=>$epochs->acknowledge(DB::connection()));
        $newEpoch=bin2hex(random_bytes(32));
        config(['backup.restore_epoch'=>$newEpoch]);
        // RefreshDatabase encloses this feature test in an outer test
        // transaction. The internal acknowledgement runs atomically within it.
        $this->assertSame(2,$epochs->acknowledge(DB::connection()));
        foreach ([$member,$other] as $user) {
            $this->assertDatabaseHas('users',['id'=>$user->id]+BackupTokens::emptyMetadata());
        }
        $this->assertDatabaseHas('backup_restore_epoch',['id'=>1,'epoch'=>$newEpoch]);
        $this->assertFalse(BackupTokens::enabled()); // feature still disabled
        $this->refused(fn()=>$epochs->acknowledge(DB::connection()));
        config(['backup.profile_enabled'=>true]);
        $this->assertTrue(BackupTokens::enabled());
        $this->get('/user_settings/backup')->assertOk()->assertSee('data-backup-token-status="absent"',false);
        $this->postJson($route,$body,['Authorization'=>'Bearer '.$first])->assertForbidden();
        $this->postJson($route,$body,['Authorization'=>'Bearer '.$otherRaw])->assertForbidden();
        $fresh=$tokens->rotate((int)$member->id);
        $this->assertTrue($fresh!==$first);
        $this->postJson($route,$body,['Authorization'=>'Bearer '.$fresh])->assertOk();
        $this->assertSame($bytes,Storage::disk('local')->get($file));
    }

    public function test_managed_restore_quarantine_closes_even_matching_epoch_and_cannot_reuse_it(): void
    {
        $member=ArchiveFixtures::account('backup-restore-quarantine');
        ArchiveFixtures::backupToken($member);
        $epochs=app(BackupRestoreEpoch::class);
        $this->assertTrue(BackupTokens::enabled());
        $this->assertSame(1,$epochs->quarantine(DB::connection()));
        $this->assertFalse(BackupTokens::enabled());
        $this->assertDatabaseHas('users',['id'=>$member->id]+BackupTokens::emptyMetadata());
        $this->assertDatabaseHas('backup_restore_epoch',['id'=>1,'cleared_at'=>null]);
        config(['backup.profile_enabled'=>false]);
        $this->refused(fn()=>$epochs->acknowledge(DB::connection()));
        config(['backup.restore_epoch'=>null,'backup.profile_enabled'=>true]);
        $this->assertFalse(BackupTokens::enabled());
        config(['backup.restore_epoch'=>bin2hex(random_bytes(32))]);
        DB::table('backup_restore_epoch')->where('id',1)->delete();
        $this->assertFalse(BackupTokens::enabled());
    }
}
