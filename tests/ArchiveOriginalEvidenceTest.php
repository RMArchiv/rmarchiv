<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ArchiveFixity;
use App\Services\ArchiveProvenance;
use App\Services\ArchiveStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ArchiveFixtures;

final class ArchiveOriginalEvidenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_unbound_evidence_is_preserved_and_binding_never_follows_replaced_bytes(): void
    {
        $owner=ArchiveFixtures::account('original-evidence-owner','owner');
        $admin=ArchiveFixtures::account('original-evidence-admin','admin');
        $entry=ArchiveFixtures::game($owner);
        $id=$entry['game']; $file=$entry['file'];
        $name='games/original-evidence.zip';
        $bytes=ArchiveFixtures::zipBytes('synthetic original evidence');
        Storage::disk('local')->put($name,$bytes);
        DB::table('games_files')->where('id',$file)->update(['filename'=>$name,'filesize'=>strlen($bytes)]);
        $data=['kind'=>'original_file','gamefile_id'=>$file,'source_label'=>'Synthetic source',
            'evidence'=>'PRIVATE ORIGINAL EVIDENCE','original_name'=>'original.zip','source_date'=>'2000-01-01'];
        $provenance=app(ArchiveProvenance::class);
        $status=app(ArchiveStatus::class);
        $base='/preservation/games/'.$id.'/sources';
        $old=$provenance->record($owner,$id,$data);
        $provenance->review($admin,$id,$old,true);
        $this->assertDatabaseHas('archive_sources',['id'=>$old,'status'=>'approved','original_check_id'=>null]);
        $this->assertSame('unknown',$status->assess($owner,$id)['criteria']['original']);
        config(['preservation.fixity_enabled'=>true]);
        $fixity=app(ArchiveFixity::class);
        $check=fn()=>$fixity->check($file,(string)Str::uuid());
        $this->assertSame('reference',$check()['status']);
        $matched=$check();
        $this->assertSame('matched',$matched['status']);
        $this->assertSame('unknown',$status->assess($owner,$id)['criteria']['original']);
        $new=$provenance->record($owner,$id,$data,$old,2);
        $this->assertDatabaseHas('archive_sources',['id'=>$new,'original_check_id'=>$matched['id'],'status'=>'pending']);
        $this->assertSame('unknown',$status->assess($owner,$id)['criteria']['original']);
        $this->assertSame('matched',$check()['status']);
        $provenance->review($admin,$id,$new,true);
        $this->assertSame('fulfilled',$status->assess($owner,$id)['criteria']['original']);
        $this->actingAs($owner)->get($base)->assertOk()->assertSee('data-original-binding="bound"',false)
            ->assertSee('data-original-binding="unbound"',false)->assertDontSee(hash('sha256',$bytes));
        // Replace the actual file under the same database identity.
        Storage::disk('local')->put($name,$bytes.'changed');
        $assessment=$status->assess($owner,$id);
        $this->assertSame('unknown',$assessment['criteria']['original']);
        $this->assertSame(1,$assessment['available_files']);
        $this->assertSame('mismatch',$check()['status']);
        $this->get($base)->assertOk()->assertSee('data-original-binding="stale"',false);
        // Even a later matching comparison must not rebind the old source automatically.
        Storage::disk('local')->put('games/original-evidence-replacement.zip',$bytes);
        rename(Storage::disk('local')->path('games/original-evidence-replacement.zip'),Storage::disk('local')->path($name));
        $this->assertSame('matched',$check()['status']);
        $this->assertSame('unknown',$status->assess($owner,$id)['criteria']['original']);
        $pending=$provenance->record($owner,$id,$data,$new,2);
        Storage::disk('local')->put($name,$bytes.'different');
        $this->actingAs($admin)->post($base.'/'.$pending.'/review',['revision'=>'1','decision'=>'approve'])->assertConflict();
        $this->assertDatabaseHas('archive_sources',['id'=>$pending,'status'=>'pending','revision'=>1]);
        $this->post($base.'/'.$pending.'/review',['revision'=>'1','decision'=>'reject'])->assertRedirect($base);
        $this->assertDatabaseHas('archive_sources',['id'=>$pending,'status'=>'rejected','revision'=>2]);
        $this->assertDatabaseCount('archive_sources',3);
        $this->assertDatabaseHas('archive_sources',['id'=>$old,'evidence'=>$data['evidence'],'original_check_id'=>null]);
        $this->assertDatabaseHas('archive_sources',['id'=>$new,'original_check_id'=>$matched['id'],'status'=>'approved']);
        $this->assertSame($bytes.'different',Storage::disk('local')->get($name));
        foreach (['/games/'.$id,'/api/games/'.$id,'/api/v3/games/'.$id,'/api/v3/games/'.$id.'/gamefiles'] as $url) {
            $this->get($url)->assertOk()->assertDontSee($data['evidence'])->assertDontSee('original_check_id');
        }
    }
}
