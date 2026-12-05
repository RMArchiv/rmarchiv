<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ArchiveDuplicates;
use App\Services\ArchiveFixity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ArchiveDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    private function key(int $i): string
    {
        return sprintf('77777777-7777-4777-8777-%012d',$i);
    }

    private function fixtures(): array
    {
        $owner=ArchiveFixtures::account('duplicates-owner','owner');
        $other=ArchiveFixtures::account('duplicates-other','admin');
        $member=ArchiveFixtures::account('duplicates-member');
        $a=ArchiveFixtures::game($owner);
        $b=ArchiveFixtures::game($owner);
        $different=ArchiveFixtures::game($owner);
        $disk=Storage::disk('local');
        $disk->makeDirectory('games');
        // Equal member text is not necessarily equal ZIP bytes: entry timestamps
        // can differ across independent archive creation at a clock boundary.
        $matchingBytes=ArchiveFixtures::zipBytes('matching archive');
        $differentBytes=ArchiveFixtures::zipBytes('different archive');
        foreach ([$a,$b,$different] as $idx=>$game) {
            $name='games/duplicate-synthetic-'.$game['file'].'.zip';
            $disk->put($name,$idx===2?$differentBytes:$matchingBytes);
            DB::table('games_files')->where('id',$game['file'])->update(['filename'=>$name]);
        }
        config(['preservation.fixity_enabled'=>true]);
        $fixity=app(ArchiveFixity::class);
        $receipts=[];
        foreach ([$a,$b,$different] as $idx=>$game) {
            $this->assertSame('reference',$fixity->check($game['file'],$this->key($idx+1))['status']);
            $matched=$fixity->check($game['file'],$this->key($idx+11));
            $this->assertSame('matched',$matched['status']);
            $receipts[]=$matched;
        }
        return compact('owner','other','member','a','b','different','receipts','disk');
    }

    public function test_private_candidates_and_append_only_moderation_require_current_evidence(): void
    {
        $f=$this->fixtures();
        $a=$f['a']['file'];
        $b=$f['b']['file'];
        $service=app(ArchiveDuplicates::class);
        $candidate=$service->candidates($f['owner']);
        $this->assertCount(1,$candidate['items']);
        $this->assertCount(1,$candidate['items'][0]['pairs']);
        $pair=$candidate['items'][0]['pairs'][0];
        $this->assertSame($a,(int)$pair['left']->file_id);
        $this->assertSame($b,(int)$pair['right']->file_id);
        $this->actingAs($f['owner'])->get('/preservation/duplicates')
            ->assertOk()->assertSee('data-duplicate-pair="'.$a.'-'.$b.'"',false)
            ->assertDontSee(DB::table('archive_file_checks')->where('gamefile_id',$a)->value('sha256'));
        $this->get('/preservation/duplicates?page=invalid')->assertStatus(422);
        $this->get('/preservation/duplicates?unexpected=1')->assertStatus(422);
        $this->actingAs($f['member'])->get('/preservation/duplicates')->assertForbidden();
        $this->post('/preservation/duplicates/'.$a.'/'.$b.'/review',[])->assertForbidden();
        $this->actingAs($f['owner']);
        $data=[
            'left_check_id'=>$f['receipts'][0]['id'],
            'right_check_id'=>$f['receipts'][1]['id'],
            'revision'=>0,'decision'=>'needs_investigation',
            'reason'=>'Synthetic independent source confirmation pending','confirm'=>'1',
        ];
        $url='/preservation/duplicates/'.$a.'/'.$b.'/review';
        $this->post($url,$data)->assertRedirect('/preservation/duplicates');
        $this->assertDatabaseCount('archive_duplicate_reviews',1);
        $this->post($url,$data)->assertStatus(409);
        $this->assertDatabaseCount('archive_duplicate_reviews',1);
        $data['revision']=1;
        $data['decision']='distinct_release';
        $this->post($url,$data)->assertRedirect('/preservation/duplicates');
        $this->assertDatabaseCount('archive_duplicate_reviews',2);
        $this->assertSame('distinct_release',DB::table('archive_duplicate_reviews')->latest('id')->value('decision'));
        $this->assertSame(['distinct_release','needs_investigation'],
            DB::table('archive_duplicate_reviews')->orderByDesc('id')->pluck('decision')->all());
        $history=$service->candidates($f['owner'])['items'][0]['pairs'][0]['history'];
        $this->assertSame([2,1],$history->pluck('revision')->all());
        $this->assertSame(['distinct_release','needs_investigation'],$history->pluck('decision')->all());
        $this->get('/preservation/duplicates')->assertOk()
            ->assertSee('data-review-history',false)
            ->assertSee('data-review-revision="2"',false)
            ->assertSee('data-review-revision="1"',false)
            ->assertSee('Synthetic independent source confirmation pending');
        $this->assertDatabaseCount('archive_file_checks',6);
        $this->assertDatabaseCount('games_files',3);

        $data['revision']=2;
        $data['right_check_id']=$f['receipts'][2]['id'];
        $this->post($url,$data)->assertStatus(409);
        $this->post('/preservation/duplicates/'.$b.'/'.$a.'/review',$data)->assertNotFound();
        $this->post($url,array_merge($data,['right_check_id'=>$f['receipts'][1]['id'],'confirm'=>'0']))->assertStatus(422);
        $this->assertDatabaseCount('archive_duplicate_reviews',2);

        // A new identical observation makes the former review historical.
        $fixity=app(ArchiveFixity::class);
        $this->assertSame('matched',$fixity->check($b,$this->key(100))['status']);
        $view=$service->candidates($f['owner']);
        $this->assertFalse($view['items'][0]['pairs'][0]['current']);
        $this->post($url,array_merge($data,['right_check_id'=>$f['receipts'][1]['id']]))->assertStatus(409);
        $this->assertDatabaseCount('archive_duplicate_reviews',2);
        $this->assertSame('matched',$fixity->check($a,$this->key(101))['status']);
        // Changed content on a disposable fixture invalidates the old fingerprint.
        $name=DB::table('games_files')->where('id',$b)->value('filename');
        $f['disk']->put($name,'synthetically corrupted');
        $this->assertSame([], $service->candidates($f['owner'])['items']);
        $this->post($url,$data)->assertStatus(409);
        $this->assertDatabaseCount('archive_duplicate_reviews',2);
    }

    public function test_no_reference_only_or_failed_receipts_and_no_public_hash(): void
    {
        $f=$this->fixtures();
        $service=app(ArchiveDuplicates::class);
        $this->assertCount(1,$service->candidates($f['other'])['items']);
        $a=$f['a']['file'];
        DB::table('archive_file_checks')->where('id',$f['receipts'][0]['id'])->update([
            'status'=>'missing','sha256'=>null,'byte_size'=>null,'snapshot'=>null,
        ]);
        $this->assertSame([], $service->candidates($f['owner'])['items']);
        $this->actingAs($f['member'])->get('/preservation/duplicates')->assertForbidden();
        $this->get('/preservation/duplicates/'.$a.'/'.$f['b']['file'].'/review')->assertStatus(405);
        $hash=DB::table('archive_file_checks')->where('gamefile_id',$a)->whereNotNull('sha256')->value('sha256');
        $this->get('/')->assertDontSee($hash);
    }
}
