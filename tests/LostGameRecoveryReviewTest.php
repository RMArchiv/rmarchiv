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
        app(LostGameRecoveryHints::class)->submit($member,$id,2,'PRIVATE-RECOVERY-HINT');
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
        $review->review($owner,$id,2,$proposal,true);
        $this->assertDatabaseHas('lost_game_recovery_reviews',['id'=>$proposal,'state'=>'approved','reviewed_by'=>$owner->id]);
        $this->assertSame(['pending','searching','recovered'],DB::table('lost_game_search_events')->orderBy('revision')->pluck('state')->all());
        $this->get('/missing/lost-games')->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false)
            ->assertSee('data-lost-state="recovered"',false)->assertDontSee('PRIVATE-RECOVERY')
            ->assertDontSee('actor_id')->assertDontSee($receipt['sha256'])
            ->assertHeader('Cache-Control','no-store, private');
        $this->denied(fn()=>$review->review($owner,$id,2,$proposal,true),409);
        DB::table('games_files')->where('id',$file)->update(['forbidden'=>1]);
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        DB::table('games_files')->where('id',$file)->update(['forbidden'=>0]);
        DB::table('archive_file_checks')->insert($receipt+['request_key'=>(string)Str::uuid(),'status'=>'mismatch']);
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        DB::table('archive_file_checks')->insert($receipt+['request_key'=>(string)Str::uuid(),'status'=>'matched']);
        $this->get($path)->assertOk()->assertSee('data-lost-game="'.$id.'"',false);
        $sources->withdraw($admin,$id,$source,2,'Synthetic source withdrawal');
        $this->get($path)->assertOk()->assertDontSee('data-lost-game="'.$id.'"',false);
        $register->transition($admin,$id,3,'pending');
        $register->transition($owner,$id,4,'searching');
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
