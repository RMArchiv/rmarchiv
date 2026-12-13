<?php

declare(strict_types=1);

namespace Tests;

use App\Models\GamesFile;
use App\Services\ArchiveFixity;
use App\Services\ArchiveProvenance;
use App\Services\LostGameRecoveryHints;
use App\Services\LostGameRecoveryReview;
use App\Services\LostGameSearchRegister;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ArchiveFixtures;

final class LostGameRecoveryReviewTest extends TestCase
{
    use RefreshDatabase;

    private function denied(callable $fn, int $status): void
    {
        try {
            $fn();
            $this->fail('Invalid recovery transition accepted');
        } catch (HttpExceptionInterface $error) {
            $this->assertSame($status, $error->getStatusCode());
        }
    }

    private function fixture(): array
    {
        config(['preservation.lost_game_register_enabled'=>true]);
        $admin=ArchiveFixtures::account('recovery-admin','admin');
        $owner=ArchiveFixtures::account('recovery-owner','owner');
        $member=ArchiveFixtures::account('recovery-member');
        $banned=ArchiveFixtures::account('recovery-banned','admin',true);
        $game=ArchiveFixtures::game($admin);
        $id=$game['game'];
        $file=$game['file'];
        $bytes=ArchiveFixtures::zipBytes('synthetic recovery evidence');
        $path='games/recovery-fixture.zip';
        Storage::disk('local')->put($path,$bytes);
        DB::table('games_files')->where('id',$file)->update(['filename'=>$path]);
        $snapshot=app(ArchiveFixity::class)->snapshot(GamesFile::findOrFail($file));
        $this->assertNotNull($snapshot);
        $receipt=['gamefile_id'=>$file,'sha256'=>hash('sha256',$bytes),'byte_size'=>strlen($bytes),
            'snapshot'=>$snapshot,'checked_at'=>now()];
        foreach (['reference','matched'] as $status) {
            DB::table('archive_file_checks')->insert($receipt+['request_key'=>(string)Str::uuid(),'status'=>$status]);
        }
        $sources=app(ArchiveProvenance::class);
        $source=$sources->record($admin,$id,[
            'kind'=>'original_file','gamefile_id'=>$file,'source_label'=>'PRIVATE-RECOVERY-SOURCE',
            'evidence'=>'PRIVATE-RECOVERY-EVIDENCE','original_name'=>'synthetic.zip',
        ]);
        $sources->review($owner,$id,$source,true);
        $register=app(LostGameSearchRegister::class);
        $register->transition($admin,$id,0,'pending');
        $register->transition($owner,$id,1,'searching');
        app(LostGameRecoveryHints::class)->submit($member,$id,2,'PRIVATE-RECOVERY-HINT',0);
        $hint=(int)DB::table('lost_game_recovery_hints')->value('id');
        return compact('admin','owner','member','banned','id','file','source','hint','register','sources','receipt');
    }

    public function test_independent_source_bound_approval_and_public_projection(): void
    {
        extract($this->fixture());
        $review=app(LostGameRecoveryReview::class);
        $path='/missing/lost-games?state=recovered';
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        $this->denied(fn()=>$review->propose($member,$id,2,$hint,$source,2),403);
        $this->denied(fn()=>$review->propose($banned,$id,2,$hint,$source,2),403);
        $this->denied(fn()=>$review->propose($admin,$id,1,$hint,$source,2),409);
        $this->denied(fn()=>$review->propose($admin,$id,2,$hint,$source,1),409);
        $this->denied(fn()=>$register->transition($owner,$id,2,'recovered'),422);
        $proposal=$review->propose($admin,$id,2,$hint,$source,2);
        $this->denied(fn()=>$review->propose($owner,$id,2,$hint,$source,2),409);
        $this->denied(fn()=>$review->review($admin,$id,2,$proposal,true),403);
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        $review->review($owner,$id,2,$proposal,false);
        $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$proposal,'state'=>'rejected','recovered_event_id'=>null]);
        $this->get('/missing/lost-games')->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        $proposal=$review->propose($admin,$id,2,$hint,$source,2);
        $approvalCheck=DB::table('archive_file_checks')->insertGetId($receipt+['request_key'=>(string)Str::uuid(),'status'=>'matched']);
        $review->review($owner,$id,2,$proposal,true);
        $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$proposal,'state'=>'approved','reviewed_by'=>$owner->id,'approval_check_id'=>$approvalCheck]);
        $this->assertSame(['pending','searching','recovered'],DB::table('lost_game_search_events')->orderBy('revision')->pluck('state')->all());
        $this->get('/missing/lost-games')->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false)
            ->assertSee('data-lost-state="recovered"',false)->assertDontSee('PRIVATE-RECOVERY')
            ->assertDontSee('actor_id')->assertDontSee($receipt['sha256'])
            ->assertHeader('Cache-Control','no-store, private');
        $this->denied(fn()=>$review->review($owner,$id,2,$proposal,true),409);
        // Direct file restriction must not bypass the approval guard.
        try {
            DB::table('games_files')->where('id',$file)->update(['forbidden'=>1]);
            $this->fail('Guarded restriction succeeded');
        } catch (\Illuminate\Database\QueryException $error) {
            $this->assertSame(1451,(int)$error->errorInfo[1]);
        }
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        DB::table('archive_file_checks')->insert($receipt+['request_key'=>(string)Str::uuid(),'status'=>'matched']);
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        DB::table('archive_file_checks')->insert($receipt+['request_key'=>(string)Str::uuid(),'status'=>'mismatch']);
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        DB::table('archive_file_checks')->insert($receipt+['request_key'=>(string)Str::uuid(),'status'=>'matched']);
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        $sources->withdraw($admin,$id,$source,2,'Synthetic source withdrawal');
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        $register->transition($admin,$id,3,'pending');
        $register->transition($owner,$id,4,'searching');
        $this->get('/missing/lost-games')->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
    }

    public function test_file_restriction_and_withdrawal_require_new_recovery_even_with_flag_off(): void
    {
        extract($this->fixture());
        foreach (['admin-games','create-games'] as $name) {
            $permission=DB::table('user_permissions')->where('name',$name)->value('id')
                ?: DB::table('user_permissions')->insertGetId(['name'=>$name]);
            DB::table('user_permission_role')->insertOrIgnore(['role_id'=>DB::table('user_roles')->where('name','admin')->value('id'),'permission_id'=>$permission]);
        }
        $review=app(LostGameRecoveryReview::class);
        $path='/missing/lost-games?state=recovered';
        $base='/games/'.$id.'/gamefiles';
        $update=$base.'/edit/'.$file.'/update';
        $fields=['version'=>'1.0','releasedate_day'=>1,'releasedate_month'=>1,'releasedate_year'=>2000,'filetype'=>1,'language'=>null,'notes'=>'synthetic'];
        $other=ArchiveFixtures::game($admin);
        $revision=2;
        foreach (['restriction','withdrawal'] as $kind) {
            $proposal=$review->propose($admin,$id,$revision,$hint,$source,2);
            $review->review($owner,$id,$revision,$proposal,true);
            $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
            $this->assertDatabaseHas('lost_game_file_guards',['game_id'=>$id,'gamefile_id'=>$file]);
            foreach ([['forbidden'=>1],['deleted_at'=>now()],['game_id'=>$other['game']]] as $change) {
                try {
                    DB::table('games_files')->where('id',$file)->update($change);
                    $this->fail('Direct file visibility loss bypassed guard');
                } catch (\Illuminate\Database\QueryException $error) {
                    $this->assertSame(1451,(int)$error->errorInfo[1]);
                }
            }
            config(['preservation.lost_game_register_enabled'=>false]);
            $this->actingAs($member)->postJson($base.'/delete/'.$file)->assertForbidden();
            $this->actingAs($admin);
            // Ordinary metadata edits and unrelated restrictions are harmless.
            $this->post($update,$fields)->assertRedirect($base);
            DB::table('games_files')->where('id',$other['file'])->update(['forbidden'=>1]);
            $this->assertDatabaseHas('lost_game_file_guards',['game_id'=>$id,'gamefile_id'=>$file]);
            // The archive mutation and register withdrawal share one transaction.
            DB::beginTransaction();
            try {
                app(\App\Services\ArchiveLifecycle::class)->withdraw($admin,$id,$file);
                $this->assertDatabaseMissing('lost_game_file_guards',['game_id'=>$id]);
                $this->assertDatabaseHas('lost_game_search_events',['game_id'=>$id,'revision'=>$revision+2,'state'=>'withdrawn']);
            } finally {
                DB::rollBack();
            }
            $this->assertNotSoftDeleted('games_files',['id'=>$file]);
            $this->assertDatabaseHas('lost_game_file_guards',['game_id'=>$id,'gamefile_id'=>$file]);
            $this->assertDatabaseMissing('lost_game_search_events',['game_id'=>$id,'revision'=>$revision+2]);
            if ($kind==='restriction') {
                $this->post($update,$fields+['forbidden'=>'Synthetic restriction'])->assertRedirect($base);
                $this->assertDatabaseHas('games_files',['id'=>$file,'forbidden'=>1]);
                $this->post($update,$fields+['forbidden'=>''])->assertRedirect($base);
            } else {
                $this->post($base.'/delete/'.$file)->assertRedirect($base);
                $this->assertSoftDeleted('games_files',['id'=>$file]);
                $this->post($base.'/restore/'.$file)->assertRedirect($base);
            }
            $this->assertDatabaseMissing('lost_game_file_guards',['game_id'=>$id]);
            $this->assertDatabaseMissing('lost_game_visibility_guards',['game_id'=>$id]);
            $this->assertDatabaseHas('lost_game_search_events',['game_id'=>$id,'revision'=>$revision+2,'state'=>'withdrawn','actor_id'=>$admin->id]);
            $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$proposal,'state'=>'approved']);
            config(['preservation.lost_game_register_enabled'=>true]);
            $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
            $this->assertDatabaseHas('games_files',['id'=>$file,'forbidden'=>0,'deleted_at'=>null]);
            $register->transition($admin,$id,$revision+2,'pending');
            $register->transition($owner,$id,$revision+3,'searching');
            $revision+=4;
            app(LostGameRecoveryHints::class)->submit($member,$id,$revision,'Fresh hint',0);
            $hint=(int)DB::table('lost_game_recovery_hints')->orderByDesc('id')->value('id');
        }
    }

    public function test_restore_epoch_rotation_never_reactivates_prior_register_decisions(): void
    {
        extract($this->fixture());
        $review=app(LostGameRecoveryReview::class);
        $epochs=app(\App\Services\BackupRestoreEpoch::class);
        $proposal=$review->propose($admin,$id,2,$hint,$source,2);
        $review->review($owner,$id,2,$proposal,true);
        $oldEpoch=config('backup.restore_epoch');
        $pending=ArchiveFixtures::game($admin)['game'];
        $searching=ArchiveFixtures::game($admin)['game'];
        $register->transition($admin,$pending,0,'pending');
        $register->transition($admin,$searching,0,'pending');
        $register->transition($owner,$searching,1,'searching');
        $path='/missing/lost-games';
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$searching.'"',false)->assertDontSee($oldEpoch);
        $this->get($path.'?state=recovered')->assertOk()->assertSee('data-lost-game="'.$id.'"',false)->assertDontSee($oldEpoch);
        $history=DB::table('lost_game_search_events')->orderBy('id')->get()->all();
        config(['backup.profile_enabled'=>false,'backup.restore_epoch'=>null]);
        $this->get($path)->assertNotFound();
        $newEpoch=hash('sha256','synthetic fresh restore epoch');
        config(['backup.restore_epoch'=>$newEpoch]);
        $this->get($path)->assertNotFound();
        $this->actingAs($owner)->get('/preservation/lost-games/'.$pending)->assertNotFound();
        $this->denied(fn()=>$register->transition($owner,$pending,1,'searching'),404);
        $epochs->quarantine(DB::connection());
        $this->get($path)->assertNotFound();
        $epochs->acknowledge(DB::connection());
        $this->assertEquals($history,DB::table('lost_game_search_events')->orderBy('id')->get()->all());
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$searching.'"',false);
        $this->get($path.'?state=recovered')->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        $this->denied(fn()=>$register->transition($owner,$pending,1,'searching'),409);
        $this->actingAs($member)->get('/preservation/lost-games/'.$searching.'/hint')->assertNotFound();
        $this->denied(fn()=>app(LostGameRecoveryHints::class)->submit($member,$searching,2,'Old search hint',0),404);
        $this->actingAs($owner)->get('/preservation/lost-games/'.$pending)->assertOk()->assertDontSee('value="searching"',false)->assertSee('value="withdrawn"',false);
        $register->transition($admin,$pending,1,'withdrawn');
        $register->transition($admin,$pending,2,'pending');
        $register->transition($owner,$pending,3,'searching');
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$pending.'"',false)->assertDontSee($newEpoch);
        $register->transition($admin,$id,3,'pending');
        $register->transition($owner,$id,4,'searching');
        app(LostGameRecoveryHints::class)->submit($member,$id,5,'New independently reviewed hint',0);
        $newHint=(int)DB::table('lost_game_recovery_hints')->where('submitted_by',$member->id)->orderByDesc('id')->value('id');
        $newReview=$review->propose($admin,$id,5,$newHint,$source,2);
        $review->review($owner,$id,5,$newReview,true);
        $this->get($path.'?state=recovered')->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        $this->assertDatabaseHas('lost_game_search_events',['game_id'=>$id,'revision'=>6,'restore_epoch'=>$newEpoch]);
        $this->assertDatabaseHas('lost_game_search_events',['game_id'=>$id,'revision'=>3,'restore_epoch'=>$oldEpoch]);
    }

    public function test_detached_moderators_cannot_support_public_confirmation_or_new_approval(): void
    {
        extract($this->fixture());
        $review=app(LostGameRecoveryReview::class);
        $privacy=app(\App\Services\LostGamePrivacy::class);
        $recoveryProposer=ArchiveFixtures::account('detached-recovery-proposer','admin');
        $recoveryReviewer=ArchiveFixtures::account('detached-recovery-reviewer','owner');
        $proposal=$review->propose($recoveryProposer,$id,2,$hint,$source,2);
        $search='/missing/lost-games';
        $recovered=$search.'?state=recovered';
        $this->get($search)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        foreach ([$admin,$owner] as $actor) {
            DB::beginTransaction();
            try {
                $privacy->detachModeration(DB::connection(),(int)$actor->id);
                $privacy->requireNoRawActor(DB::connection(),(int)$actor->id);
                $this->get($search)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
                $this->actingAs($member)->get('/preservation/lost-games/'.$id.'/hint')->assertNotFound();
                $this->denied(fn()=>$review->review($recoveryReviewer,$id,2,$proposal,true),409);
                $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$proposal,'state'=>'pending']);
            } finally {
                DB::rollBack();
            }
        }
        DB::beginTransaction();
        try {
            $privacy->detachModeration(DB::connection(),(int)$recoveryProposer->id);
            $this->get($search)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
            $this->denied(fn()=>$review->review($recoveryReviewer,$id,2,$proposal,true),403);
        } finally {
            DB::rollBack();
        }
        $review->review($recoveryReviewer,$id,2,$proposal,true);
        $this->get($recovered)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        foreach ([$admin,$owner,$recoveryProposer,$recoveryReviewer] as $actor) {
            DB::beginTransaction();
            try {
                $privacy->detachModeration(DB::connection(),(int)$actor->id);
                $this->get($recovered)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
                $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$proposal,'state'=>'approved','hint_id'=>$hint,'source_id'=>$source]);
                $this->assertDatabaseHas('lost_game_recovery_hints',['id'=>$hint,'submitted_by'=>$member->id,'hint'=>'PRIVATE-RECOVERY-HINT']);
                $this->assertDatabaseHas('lost_game_file_guards',['game_id'=>$id,'gamefile_id'=>$file]);
            } finally {
                DB::rollBack();
            }
        }
        $this->get($recovered)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
    }

    public function test_hint_erasure_suppresses_recovered_confirmation_without_erasing_history(): void
    {
        extract($this->fixture());
        $review=app(LostGameRecoveryReview::class);
        $proposal=$review->propose($admin,$id,2,$hint,$source,2);
        $review->review($owner,$id,2,$proposal,true);
        $path='/missing/lost-games?state=recovered';
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        config(['preservation.lost_game_register_enabled'=>false]);
        $this->actingAs($member)->post('/library/privacy/all/erase',['generation'=>0,'confirm'=>'1'])->assertRedirect('/library/privacy/all');
        $this->assertDatabaseHas('lost_game_recovery_hints',['id'=>$hint,'submitted_by'=>null,'hint'=>'']);
        $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$proposal,'hint_id'=>$hint,'state'=>'approved']);
        $this->assertDatabaseHas('lost_game_search_events',['game_id'=>$id,'revision'=>3,'state'=>'recovered']);
        config(['preservation.lost_game_register_enabled'=>true]);
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        $this->actingAs($owner)->get('/preservation/lost-games/'.$id.'/hints')->assertOk()->assertDontSee('PRIVATE-RECOVERY-HINT');
        $this->assertDatabaseHas('archive_sources',['id'=>$source,'status'=>'approved']);
    }

    public function test_staged_replacement_atomically_revokes_recovery_and_preserves_original(): void
    {
        extract($this->fixture());
        $permission=DB::table('user_permissions')->where('name','create-games')->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name'=>'create-games']);
        DB::table('user_permission_role')->insertOrIgnore(['role_id'=>DB::table('user_roles')->where('name','admin')->value('id'),'permission_id'=>$permission]);
        $service=app(LostGameRecoveryReview::class);
        $proposal=$service->propose($admin,$id,2,$hint,$source,2);
        $service->review($owner,$id,2,$proposal,true);
        $path='/missing/lost-games?state=recovered';
        $base='/games/'.$id.'/gamefiles';
        $update=$base.'/edit/'.$file.'/update';
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        $original=(array)DB::table('games_files')->where('id',$file)->first();
        $disk=Storage::disk('local');
        $originalBytes=$disk->get($original['filename']);
        $hash=DB::table('player_file_hashes')->insertGetId(['filehash'=>sha1('synthetic old derivative'),'supported'=>1,'description'=>'Fixture']);
        DB::table('player_file_gamefile_rel')->insert(['gamefile_id'=>$file,'file_hash_id'=>$hash,'orig_filename'=>'RPG_RT.ldb']);
        DB::table('player_indexjson')->insert(['gamefile_id'=>$file,'key'=>'fixture','value'=>'old','filename'=>'old.txt']);
        $other=ArchiveFixtures::game($admin);
        DB::table('player_indexjson')->insert(['gamefile_id'=>$other['file'],'key'=>'fixture','value'=>'unrelated','filename'=>'other.txt']);
        $otherBefore=(array)DB::table('games_files')->where('id',$other['file'])->first();
        $bytes=ArchiveFixtures::zipBytes('replacement original');
        $this->actingAs($admin);
        $uuid=$this->post($base.'/upload',['qqfile'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('replacement.zip',$bytes)],['Accept'=>'application/json'])->assertOk()->json('uuid');
        $relative=$admin->id.'/games/'.$id.'/'.$uuid.'/file.zip';
        $destination='games/'.$uuid.'.zip';
        $payload=['uuid'=>$uuid,'ext'=>'zip','version'=>'2.0','releasedate_day'=>1,'releasedate_month'=>1,'releasedate_year'=>2000,'filetype'=>1,'language'=>null,'notes'=>'synthetic'];
        config(['preservation.lost_game_register_enabled'=>false]);
        $this->actingAs($member)->postJson($update,$payload)->assertForbidden();
        $this->actingAs($admin);
        // Fault after the guard and event were changed, inside the real
        // publish transaction. The first attempt must remain retryable.
        $fail=true;
        GamesFile::updated(function (GamesFile $entry) use ($file,&$fail) {
            if ($fail && (int)$entry->id===$file && $entry->wasChanged('filename')) {
                throw new \RuntimeException('Synthetic recovery replacement persistence failure');
            }
        });
        $this->postJson($update,$payload)->assertStatus(500);
        $this->assertSame($original,(array)DB::table('games_files')->where('id',$file)->first());
        $this->assertDatabaseHas('lost_game_file_guards',['game_id'=>$id,'gamefile_id'=>$file]);
        $this->assertDatabaseHas('lost_game_visibility_guards',['game_id'=>$id]);
        $this->assertDatabaseMissing('lost_game_search_events',['game_id'=>$id,'revision'=>4]);
        $this->assertDatabaseHas('player_indexjson',['gamefile_id'=>$file,'value'=>'old']);
        $this->assertDatabaseHas('player_file_gamefile_rel',['gamefile_id'=>$file,'file_hash_id'=>$hash]);
        $disk->assertMissing($destination);
        $this->assertSame($originalBytes,$disk->get($original['filename']));
        $this->assertSame($bytes,Storage::disk('staged_uploads')->get($relative));
        config(['preservation.lost_game_register_enabled'=>true]);
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        config(['preservation.lost_game_register_enabled'=>false]);
        $fail=false;
        $this->post($update,$payload)->assertRedirect($base);
        $this->assertDatabaseHas('games_files',['id'=>$file,'filename'=>$destination,'filesize'=>strlen($bytes)]);
        $this->assertSame($bytes,$disk->get($destination));
        $this->assertSame($originalBytes,$disk->get($original['filename']));
        Storage::disk('staged_uploads')->assertMissing($relative);
        $this->assertDatabaseMissing('lost_game_file_guards',['game_id'=>$id]);
        $this->assertDatabaseMissing('lost_game_visibility_guards',['game_id'=>$id]);
        $this->assertDatabaseHas('lost_game_search_events',['game_id'=>$id,'revision'=>4,'state'=>'withdrawn','actor_id'=>$admin->id]);
        $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$proposal,'state'=>'approved']);
        $this->assertDatabaseMissing('player_indexjson',['gamefile_id'=>$file]);
        $this->assertDatabaseMissing('player_file_gamefile_rel',['gamefile_id'=>$file]);
        $this->assertDatabaseHas('player_indexjson',['gamefile_id'=>$other['file'],'value'=>'unrelated']);
        $this->assertSame($otherBefore,(array)DB::table('games_files')->where('id',$other['file'])->first());
        config(['preservation.lost_game_register_enabled'=>true]);
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        $this->assertDatabaseCount('lost_game_search_events',4);
    }

    public function test_adverse_receipt_history_requires_a_new_independent_approval(): void
    {
        extract($this->fixture());
        $review=app(LostGameRecoveryReview::class);
        $path='/missing/lost-games?state=recovered';
        $proposal=$review->propose($admin,$id,2,$hint,$source,2);
        $review->review($owner,$id,2,$proposal,true);
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        // Unrelated observations do not invalidate this game.
        $other=ArchiveFixtures::game($admin)['file'];
        DB::table('archive_file_checks')->insert(array_replace($receipt,['gamefile_id'=>$other,'status'=>'missing','sha256'=>null,'snapshot'=>null,'byte_size'=>null,'request_key'=>(string)Str::uuid()]));
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        $revision=3;
        foreach ([
            ['status'=>'missing','sha256'=>null,'snapshot'=>null,'byte_size'=>null],
            ['status'=>'unreadable','sha256'=>null,'snapshot'=>null,'byte_size'=>null],
            ['status'=>'changed','sha256'=>null,'snapshot'=>null,'byte_size'=>null],
            ['status'=>'limit','sha256'=>null,'snapshot'=>null,'byte_size'=>null],
            ['status'=>'reference'],
            ['status'=>'matched','sha256'=>str_repeat('f',64)],
            ['status'=>'matched','byte_size'=>$receipt['byte_size']+1],
            ['status'=>'matched','snapshot'=>str_repeat('e',64)],
        ] as $adverse) {
            DB::table('archive_file_checks')->insert(array_replace($receipt,$adverse,['request_key'=>(string)Str::uuid()]));
            $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
            $fresh=DB::table('archive_file_checks')->insertGetId($receipt+['request_key'=>(string)Str::uuid(),'status'=>'matched']);
            $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
            $register->transition($admin,$id,$revision,'pending');
            $register->transition($owner,$id,$revision+1,'searching');
            app(LostGameRecoveryHints::class)->submit($member,$id,$revision+2,'Fresh synthetic hint',0);
            $hint=(int)DB::table('lost_game_recovery_hints')->orderByDesc('id')->value('id');
            $proposal=$review->propose($admin,$id,$revision+2,$hint,$source,2);
            $review->review($owner,$id,$revision+2,$proposal,true);
            $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$proposal,'approval_check_id'=>$fresh,'state'=>'approved']);
            $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false)->assertDontSee($receipt['sha256']);
            $revision+=3;
        }
    }

    public function test_staff_http_forms_with_forced_csrf_and_independent_decision(): void
    {
        extract($this->fixture());
        $path='/preservation/lost-games/'.$id.'/reviews';
        $input=['revision'=>2,'hint_id'=>$hint,'source'=>$source.':2','confirm'=>'1'];
        $this->get($path)->assertRedirect(route('login'));
        config(['preservation.lost_game_register_enabled'=>false]);
        $this->actingAs($admin)->get($path)->assertNotFound();
        $this->post($path,$input)->assertNotFound();
        config(['preservation.lost_game_register_enabled'=>true]);
        foreach ([$member,$banned] as $actor) {
            $this->actingAs($actor)->get($path)->assertForbidden();
            $this->post($path,$input)->assertForbidden();
        }
        $this->actingAs($admin)->get($path)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeader('Referrer-Policy','no-referrer')
            ->assertSee('value="'.$source.':2"',false)
            ->assertSee('PRIVATE-RECOVERY-HINT')->assertSee('PRIVATE-RECOVERY-SOURCE')
            ->assertDontSee('PRIVATE-RECOVERY-EVIDENCE')->assertDontSee($receipt['sha256']);
        $this->get($path.'?source_page[]=1')->assertUnprocessable();
        $this->get($path.'?source_id=1')->assertUnprocessable();
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->withSession(['_token'=>'fixture-recovery']);
        $this->post($path,$input)->assertStatus(419);
        $input['_token']='fixture-recovery';
        $this->post($path,array_diff_key($input,['confirm'=>true]))->assertUnprocessable();
        $this->post($path,$input+['proposed_by'=>$owner->id])->assertUnprocessable();
        $this->post($path,array_replace($input,['source'=>$source.':1']))->assertConflict();
        $this->post($path,array_replace($input,['source'=>'9999999999999999999:2']))->assertUnprocessable();
        $this->post($path,$input)->assertRedirect($path);
        $proposal=(int) DB::table('lost_game_recovery_reviews')->value('id');
        $decision=['_token'=>'fixture-recovery','revision'=>2,'decision'=>'approve','confirm'=>'1'];
        $this->get($path)->assertOk()->assertSee('data-recovery-review="'.$proposal.'"',false)->assertDontSee('value="approve"',false);
        $this->post($path.'/'.$proposal,$decision)->assertForbidden();
        $this->actingAs($owner)->get($path)->assertOk()->assertSee('value="approve"',false);
        $this->post($path.'/'.$proposal,array_diff_key($decision,['_token'=>true]))->assertStatus(419);
        $this->post($path.'/'.$proposal,array_replace($decision,['revision'=>1]))->assertConflict();
        $this->post($path.'/'.$proposal,$decision)->assertRedirect($path);
        $this->get($path)->assertOk()->assertDontSee('value="approve"',false)->assertSee(__('lost_games.review_approved'));
        $this->get('/missing/lost-games?state=recovered')->assertOk()->assertSee('data-lost-game="'.$id.'"',false)->assertDontSee('PRIVATE-RECOVERY');
        $this->assertDatabaseCount('lost_game_recovery_reviews',1);
        $this->assertDatabaseCount('lost_game_search_events',3);
        app(\App\Services\LostGameVisibilityGuard::class)->change($owner,$id,['internal_qa'=>1]);
        $this->get($path)->assertNotFound();
    }

    public function test_recovered_visibility_loss_permanently_revokes_confirmation(): void
    {
        extract($this->fixture());
        $service=app(LostGameRecoveryReview::class);
        $proposal=$service->propose($admin,$id,2,$hint,$source,2);
        // A missing guard blocks approval even if all evidence is otherwise valid.
        DB::table('lost_game_visibility_guards')->where('game_id',$id)->delete();
        $this->denied(fn()=>$service->review($owner,$id,2,$proposal,true),409);
        $this->get('/missing/lost-games')->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        // Simulate restoration of the matching guard in this disposable fixture only.
        DB::table('lost_game_visibility_guards')->insert(['game_id'=>$id,'public_key'=>1]);
        $service->review($owner,$id,2,$proposal,true);
        $path='/missing/lost-games?state=recovered';
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        app(\App\Services\LostGameVisibilityGuard::class)->change($owner,$id,['nsfw'=>1]);
        $this->assertDatabaseHas('lost_game_search_events',['game_id'=>$id,'revision'=>4,'state'=>'withdrawn','actor_id'=>$owner->id]);
        DB::table('games')->where('id',$id)->update(['nsfw'=>0]);
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$proposal,'state'=>'approved']);
        $register->transition($admin,$id,4,'pending');
        $register->transition($owner,$id,5,'searching');
        $this->get('/missing/lost-games')->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
    }

    public function test_approval_rechecks_evidence_and_never_uses_stale_or_withdrawn_source(): void
    {
        extract($this->fixture());
        $review=app(LostGameRecoveryReview::class);
        $proposal=$review->propose($admin,$id,2,$hint,$source,2);
        DB::table('games_files')->where('id',$file)->update(['deleted_at'=>now()]);
        $this->denied(fn()=>$review->review($owner,$id,2,$proposal,true),409);
        DB::table('games_files')->where('id',$file)->update(['deleted_at'=>null]);
        DB::table('archive_file_checks')->insert($receipt+['request_key'=>(string)Str::uuid(),'status'=>'mismatch']);
        $this->denied(fn()=>$review->review($owner,$id,2,$proposal,true),409);
        DB::table('archive_file_checks')->insert($receipt+['request_key'=>(string)Str::uuid(),'status'=>'matched']);
        Storage::disk('local')->delete('games/recovery-fixture.zip');
        $this->denied(fn()=>$review->review($owner,$id,2,$proposal,true),409);
        $sources->withdraw($admin,$id,$source,2,'Synthetic source withdrawal');
        $this->denied(fn()=>$review->review($owner,$id,2,$proposal,true),409);
        $this->assertDatabaseCount('lost_game_search_events',2);
        $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$proposal,'state'=>'pending']);
        $review->review($owner,$id,2,$proposal,false);
        $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$proposal,'state'=>'rejected']);
        $this->assertDatabaseCount('lost_game_search_events',2);
    }
}
