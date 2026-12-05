<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ArchiveProvenance;
use App\Services\ArchiveStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ArchiveStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_checklist_distinguishes_evidence_availability_and_unknown(): void
    {
        $admin=ArchiveFixtures::account('preservation-admin','admin');
        $member=ArchiveFixtures::account('preservation-member');
        $banned=ArchiveFixtures::account('preservation-banned','admin',true);
        $game=ArchiveFixtures::game($admin);
        $other=ArchiveFixtures::game($member);
        $hidden=ArchiveFixtures::game($admin,true);
        $id=$game['game'];
        $file=$game['file'];
        $path='/preservation/games/'.$id;
        $status=app(ArchiveStatus::class);
        $sources=app(ArchiveProvenance::class);
        $disk=Storage::disk('local');
        $archive='games/preservation-fixture.zip';
        $disk->put($archive,ArchiveFixtures::zipBytes('preservation test'));
        DB::table('games_files')->where('id',$file)->update(['filename'=>$archive]);
        $this->get($path)->assertRedirect(route('login'));
        $this->actingAs($member)->get($path)->assertForbidden();
        $this->actingAs($banned)->get($path)->assertForbidden();
        $this->actingAs($admin)->get('/preservation/games/'.$hidden['game'])->assertNotFound();
        $initial=$status->assess($admin,$id);
        $this->assertSame(1,$initial['available_files']);
        $this->assertSame('unknown',$initial['criteria']['original']);
        $this->assertSame('unknown',$initial['criteria']['integrity']);
        $this->assertSame('missing',$initial['criteria']['developers']);
        $this->assertSame(3,$initial['fulfilled']);
        $this->assertSame(8,$initial['applicable']);
        $data=['kind'=>'original_file','gamefile_id'=>$file,'source_label'=>'Private fixture donor',
            'source_url'=>'https://example.invalid/private-source','evidence'=>'PRIVATE PROVENANCE EVIDENCE',
            'original_name'=>'original-fixture.zip','source_date'=>'2000-01-01'];
        foreach ([[$member,$id,$data,403],[$banned,$id,$data,403],[$admin,$id,array_replace($data,['gamefile_id'=>$other['file']]),404],
            [$admin,$id,$data+['visibility'=>'public'],422],[$admin,$id,array_replace($data,['source_url'=>'http://127.0.0.1/']),422],
            [$admin,$id,array_replace($data,['original_name'=>'../file.zip']),422]] as [$actor,$gid,$input,$code]) {
            try {
                $sources->record($actor,$gid,$input);
                $this->fail('Invalid provenance accepted');
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                $this->assertSame(404,$code);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                $this->assertSame($code,$e->getStatusCode());
            }
        }
        config(['preservation.fixity_enabled'=>true]);
        $fixity=app(\App\Services\ArchiveFixity::class);
        $this->assertSame('reference',$fixity->check($file,(string)\Illuminate\Support\Str::uuid())['status']);
        $match=$fixity->check($file,(string)\Illuminate\Support\Str::uuid());
        $this->assertSame('matched',$match['status']);
        $source=$sources->record($admin,$id,$data);
        $this->assertDatabaseHas('archive_sources',['id'=>$source,'original_check_id'=>$match['id']]);
        $this->assertDatabaseHas('archive_sources',['id'=>$source,'status'=>'pending','visibility'=>'private']);
        $this->assertSame('unknown',$status->assess($admin,$id)['criteria']['original']);
        $reviewer=ArchiveFixtures::account('preservation-reviewer','owner');
        $sources->review($reviewer,$id,$source,true);
        $this->assertDatabaseHas('archive_sources',['id'=>$source,'status'=>'approved','visibility'=>'private']);
        $this->assertSame('fulfilled',$status->assess($admin,$id)['criteria']['original']);
        DB::table('games_files')->where('id',$file)->update(['forbidden'=>1]);
        $assessment=$status->assess($admin,$id);
        $this->assertSame(0,$assessment['available_files']);
        $this->assertSame('fulfilled',$assessment['criteria']['original']);
        $this->get($path)->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertDontSee('rel="canonical"',false)->assertSee('data-archive-status',false)
            ->assertDontSee('PRIVATE PROVENANCE EVIDENCE')->assertDontSee('Private fixture donor')->assertDontSee('private-source');
        $this->get('/games/'.$id)->assertOk()->assertDontSee('PRIVATE PROVENANCE EVIDENCE')->assertDontSee('private-source');
        $this->get($path.'?source=1')->assertUnprocessable();
        $this->post($path)->assertStatus(405);
        $disk->delete($archive);
        $this->assertSame('unknown',$status->assess($admin,$id)['criteria']['original']);
        $this->assertDatabaseCount('archive_sources',1);
        $this->assertDatabaseHas('games_files',['id'=>$file,'forbidden'=>1]);
        DB::table('games_files')->where('id',$other['file'])->delete();
        $empty=$status->assess($admin,$other['game']);
        $this->assertSame('missing',$empty['criteria']['original']);
        $this->assertSame('not_applicable',$empty['criteria']['versions']);
        $this->assertSame('not_applicable',$empty['criteria']['integrity']);
        $this->assertSame(6,$empty['applicable']);
    }
}
