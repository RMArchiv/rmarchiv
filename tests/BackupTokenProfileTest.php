<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use App\Services\BackupPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class BackupTokenProfileTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE='/user_settings/backup';

    private function grant(User $user): void
    {
        DB::table('permission_user')->insert([
            'permission_id'=>app(BackupPermission::class)->id(),
            'user_id'=>$user->id,'user_type'=>User::class,
        ]);
    }

    private function rawOnce($response): string
    {
        $dom=new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $nodes=(new \DOMXPath($dom))->query('//*[@data-backup-token-once]');
        $this->assertSame(1,$nodes->length);
        $raw=$nodes->item(0)->textContent;
        // Never emit raw token in assertion diagnostics.
        $this->assertTrue(preg_match('/\A[a-f0-9]{64}\z/',$raw)===1);
        $this->assertSame(1,substr_count($response->getContent(),$raw));
        $this->assertFalse(str_contains(serialize(session()->all()),$raw));
        return $raw;
    }

    public function test_profile_lifecycle_only_for_own_direct_grant_and_no_retrieval(): void
    {
        $member=ArchiveFixtures::account('backup-profile-member');
        $other=ArchiveFixtures::account('backup-profile-other');
        $admin=ArchiveFixtures::account('backup-profile-admin','admin');
        $banned=ArchiveFixtures::account('backup-profile-banned','member',true);
        $this->grant($member);
        $this->grant($other);
        $this->grant($banned);
        $this->actingAs($member)->get(self::PAGE)->assertNotFound();
        $this->postJson(self::PAGE.'/rotate')->assertNotFound();
        config(['backup.profile_enabled'=>true]);
        $this->actingAs($admin)->get(self::PAGE)->assertForbidden();
        $this->postJson(self::PAGE.'/rotate')->assertForbidden();
        $this->postJson(self::PAGE.'/revoke')->assertForbidden();
        $this->actingAs($banned)->postJson(self::PAGE.'/rotate')->assertForbidden();
        $this->actingAs($member)->get('/user_settings')->assertOk()->assertSee('data-backup-token-link',false);
        $this->get(self::PAGE)->assertOk()->assertSee('data-backup-token-status="absent"',false)
            ->assertDontSee('data-backup-token-once',false);
        $this->get(self::PAGE.'/rotate')->assertStatus(405);
        $this->postJson(self::PAGE.'/rotate',['user_id'=>$other->id])->assertUnprocessable();
        $this->postJson(self::PAGE.'/rotate?user_id='.$other->id)->assertUnprocessable();

        $this->app->instance(VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->postJson(self::PAGE.'/rotate')->assertStatus(419);
        $this->withSession(['_token'=>'synthetic-csrf']);
        $this->travelTo(now()->startOfSecond());
        $response=$this->post(self::PAGE.'/rotate',['_token'=>'synthetic-csrf'])->assertOk()
            ->assertHeader('Cache-Control','max-age=0, no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeader('X-Frame-Options','DENY')
            ->assertHeader('X-Robots-Tag','noindex, nofollow');
        $this->assertStringContainsString("default-src 'none'",$response->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('https://stats.rmarchiv.de',$response->getContent());
        $raw=$this->rawOnce($response);
        $first=$member->fresh();
        $this->assertTrue(hash_equals(hash('sha256',$raw),$first->backup_token_hash));
        $this->assertNotNull($first->backup_token_created_at);
        $this->assertNull($first->backup_token_last_used_at);
        $this->assertNull($other->fresh()->backup_token_hash);
        $this->assertFalse(str_contains($first->toJson(),$raw));
        $this->assertFalse(str_contains($first->toJson(),$first->backup_token_hash));
        $this->post(self::PAGE.'/rotate',['_token'=>'synthetic-csrf'])->assertStatus(419);
        $page=$this->get(self::PAGE)->assertOk()->assertSee('data-backup-token-status="active"',false)
            ->assertSee('data-backup-date="created"',false)->assertSee('data-backup-date="last_used"',false)
            ->assertDontSee('data-backup-token-once',false);
        $this->assertFalse(str_contains($page->getContent(),$raw));
        $this->assertFalse(str_contains($page->getContent(),$first->backup_token_hash));
        DB::table('users')->where('id',$member->id)->update(['backup_token_last_used_at'=>now()]);
        $this->get(self::PAGE)->assertOk()->assertSee('<time datetime=',false);
        $this->travel(2)->seconds();
        $rotated=$this->post(self::PAGE.'/rotate',['_token'=>session()->token()])->assertOk();
        $secondRaw=$this->rawOnce($rotated);
        $second=$member->fresh();
        $this->assertTrue($raw!==$secondRaw && $first->backup_token_hash!==$second->backup_token_hash);
        $this->assertTrue(hash_equals(hash('sha256',$secondRaw),$second->backup_token_hash));
        $this->assertTrue($second->backup_token_created_at>$first->backup_token_created_at);
        $this->assertNull($second->backup_token_last_used_at);
        $this->post(self::PAGE.'/revoke',['_token'=>session()->token()])->assertRedirect(route('backup-token.show'));
        $this->assertDatabaseHas('users',['id'=>$member->id,'backup_token_hash'=>null,
            'backup_token_created_at'=>null,'backup_token_last_used_at'=>null]);
        $this->assertDatabaseMissing('revisions',['revisionable_type'=>User::class,'revisionable_id'=>$member->id,'key'=>'backup_token_hash']);
        $this->get(self::PAGE)->assertOk()->assertSee('data-backup-token-status="absent"',false);
        $this->travelBack();
    }

    public function test_suspension_clears_credential_and_direct_permission_is_rechecked(): void
    {
        config(['backup.profile_enabled'=>true]);
        $member=ArchiveFixtures::account('backup-profile-ban');
        $this->grant($member);
        $this->actingAs($member)->post(self::PAGE.'/rotate')->assertOk();
        $this->assertNotNull($member->fresh()->backup_token_hash);
        $fresh=$member->fresh();
        $fresh->ban(['comment'=>'Synthetic fixture','expired_at'=>now()->addDay()]);
        $this->assertDatabaseHas('users',['id'=>$member->id,'backup_token_hash'=>null]);
        $this->actingAs($member->fresh())->postJson(self::PAGE.'/rotate')->assertForbidden();
        $member->fresh()->unban();
        $this->assertNull($member->fresh()->backup_token_hash);
        $this->actingAs($member->fresh())->post(self::PAGE.'/rotate')->assertOk();
        DB::table('permission_user')->where('user_id',$member->id)
            ->where('permission_id',app(BackupPermission::class)->id())->delete();
        $this->postJson(self::PAGE.'/rotate')->assertForbidden();
        $this->postJson(self::PAGE.'/revoke')->assertForbidden();
    }
}
