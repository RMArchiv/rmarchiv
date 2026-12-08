<?php

declare(strict_types=1);

namespace Tests;

use App\Services\BackupTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class BackupPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function exportRows(): array
    {
        $response=$this->get('/library/privacy/all/export')->assertOk()
            ->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Content-Type','application/x-ndjson');
        return array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),
            explode("\n",trim($response->streamedContent())));
    }

    public function test_private_export_is_scoped_to_own_audit_and_credential_metadata(): void
    {
        $owner=ArchiveFixtures::account('backup-privacy-owner','owner');
        $member=ArchiveFixtures::account('backup-privacy-member');
        $other=ArchiveFixtures::account('backup-privacy-other');
        $raw=ArchiveFixtures::backupToken($member);
        DB::table('users')->where('id',$member->id)->update(['backup_token_last_used_at'=>now()]);
        $digest=$member->fresh()->backup_token_hash;
        $event=['actor_id'=>$owner->id,'target_user_id'=>$member->id,'granted'=>true,
            'created_at'=>now()->subDays(100)];
        // Multiple keyset pages, old events and one unrelated event.
        for ($i=0;$i<101;$i++) DB::table('backup_permission_audit')->insert($event);
        DB::table('backup_permission_audit')->insert(array_replace($event,['granted'=>false,'created_at'=>now()]));
        DB::table('backup_permission_audit')->insert(['actor_id'=>$other->id,'target_user_id'=>$other->id,
            'granted'=>true,'created_at'=>now()]);
        config(['backup.profile_enabled'=>false,'library.enabled'=>false,'playtime.enabled'=>false]);
        $this->actingAs($member);
        $rows=collect($this->exportRows());
        $metadata=$rows->firstWhere('kind','backup_credential_metadata');
        $this->assertSame([
            'kind'=>'backup_credential_metadata','permission_assigned'=>true,'credential_present'=>true,
            'account_suspended'=>false,'created_at'=>$member->fresh()->backup_token_created_at,
            'last_used_at'=>$member->fresh()->backup_token_last_used_at,
        ],$metadata);
        $audit=$rows->where('kind','backup_permission_event')->values();
        $this->assertCount(102,$audit);
        $this->assertSame(['kind'=>'backup_permission_event','performed_by_me'=>false,'affected_me'=>true,
            'action'=>'granted','created_at'=>$event['created_at']->format('Y-m-d H:i:s')],$audit[0]);
        $this->assertSame('revoked',$audit[101]['action']);
        $encoded=json_encode($rows->all(),JSON_THROW_ON_ERROR);
        $this->assertFalse(str_contains($encoded,$raw));
        $this->assertFalse(str_contains($encoded,$digest));
        $this->assertFalse(str_contains($encoded,$owner->name));
        $this->assertFalse(str_contains($encoded,$other->name));
        $this->getJson('/library/privacy/all/export?user_id='.$other->id)->assertUnprocessable();
        $this->actingAs($owner);
        $own=collect($this->exportRows())->where('kind','backup_permission_event')->values();
        $this->assertCount(102,$own);
        $this->assertTrue($own[0]['performed_by_me']);
        $this->assertFalse($own[0]['affected_me']);
        $this->actingAs($other);
        $otherRows=collect($this->exportRows());
        $this->assertCount(1,$otherRows->where('kind','backup_permission_event'));
        $this->assertTrue($otherRows->firstWhere('kind','backup_permission_event')['performed_by_me']);
        $this->assertTrue($otherRows->firstWhere('kind','backup_permission_event')['affected_me']);
        $this->assertNull($otherRows->firstWhere('kind','backup_credential_metadata'));
        $this->actingAs($member);
        $this->post('/library/privacy/all/erase',['generation'=>0,'confirm'=>1])->assertRedirect();
        // Library deletion must not silently change a separate account/security scope.
        $this->assertDatabaseCount('backup_permission_audit',103);
        $this->assertTrue(hash_equals($digest,$member->fresh()->backup_token_hash));
        config(['backup.profile_enabled'=>true]);
        app(BackupTokens::class)->revoke((int)$member->id);
        $this->assertDatabaseHas('users',['id'=>$member->id,'backup_token_hash'=>null,
            'backup_token_created_at'=>null,'backup_token_last_used_at'=>null]);
        $this->assertDatabaseCount('backup_permission_audit',103);
        $this->assertFalse(collect($this->exportRows())->firstWhere('kind','backup_credential_metadata')['credential_present']);
    }
}
