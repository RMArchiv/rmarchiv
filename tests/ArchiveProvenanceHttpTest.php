<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ArchiveProvenanceHttpTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_record_review_correct_and_withdraw_history(): void
    {
        $owner=ArchiveFixtures::account('provenance-owner','owner');
        $admin=ArchiveFixtures::account('provenance-admin','admin');
        $member=ArchiveFixtures::account('provenance-member');
        $moderator=ArchiveFixtures::account('provenance-moderator','moderator');
        $banned=ArchiveFixtures::account('provenance-banned','admin',true);
        $game=ArchiveFixtures::game($owner);
        $other=ArchiveFixtures::game($admin);
        $hidden=ArchiveFixtures::game($admin,true);
        $base='/preservation/games/'.$game['game'].'/sources';
        $input=['kind'=>'original_file','gamefile_id'=>(string)$game['file'],
            'source_label'=>'Synthetic private donor','source_url'=>'https://example.invalid/private-source',
            'evidence'=>'<script>PRIVATE PROVENANCE</script>','original_name'=>'original-fixture.zip','source_date'=>'2000-01-01'];
        $this->get($base)->assertRedirect(route('login'));
        $this->post($base,$input)->assertRedirect(route('login'));
        foreach ([$member,$moderator,$banned] as $actor) {
            $this->actingAs($actor)->get($base)->assertForbidden();
            $this->post($base,$input)->assertForbidden();
        }
        $this->actingAs($owner)->get('/preservation/games/'.$hidden['game'].'/sources')->assertNotFound();
        $this->get($base)->assertOk()->assertSee('data-source-empty',false)
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer')
            ->assertHeader('X-Robots-Tag','noindex, nofollow')->assertDontSee('rel="canonical"',false);
        $this->get($base.'/create')->assertOk()->assertSee('data-archive-source-form',false);
        $this->get($base.'?page[]=1')->assertUnprocessable();
        $this->app->instance(VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->withSession(['_token'=>'fixture-provenance']);
        $this->post($base,$input)->assertStatus(419);
        $input['_token']='fixture-provenance';
        $this->post($base,$input+['visibility'=>'public'])->assertUnprocessable();
        $this->post($base,$input+['original_check_id'=>1])->assertUnprocessable();
        $this->post($base,array_replace($input,['gamefile_id'=>$other['file']]))->assertNotFound();
        $this->post($base,array_replace($input,['source_url'=>'https://example.invalid/😀']))->assertUnprocessable();
        $this->post($base,array_replace($input,['source_label'=>['bad']]))->assertUnprocessable();
        $this->assertDatabaseCount('archive_sources',0);
        $this->post($base,$input)->assertRedirect($base);
        $id=(int)DB::table('archive_sources')->value('id');
        $path=$base.'/'.$id;
        $this->assertDatabaseHas('archive_sources',['id'=>$id,'recorded_by'=>$owner->id,'status'=>'pending','visibility'=>'private','revision'=>1]);
        $this->get($base)->assertOk()->assertSee('Synthetic private donor')->assertSee('&lt;script&gt;PRIVATE PROVENANCE&lt;/script&gt;',false)
            ->assertDontSee('<script>PRIVATE PROVENANCE</script>',false)
            ->assertSee(__('preservation.second_reviewer'));
        $this->get($path.'/review')->assertStatus(405);
        $review=['_token'=>'fixture-provenance','revision'=>'1','decision'=>'approve'];
        $this->post($path.'/review',$review)->assertForbidden();
        $this->actingAs($admin)->get($base)->assertOk()->assertSee('value="approve"',false);
        $this->post('/preservation/games/'.$other['game'].'/sources/'.$id.'/review',$review)->assertNotFound();
        $this->post($path.'/review',$review)->assertRedirect($base);
        $this->post($path.'/review',$review)->assertConflict();
        $this->assertDatabaseHas('archive_sources',['id'=>$id,'status'=>'approved','reviewed_by'=>$admin->id,'visibility'=>'private','revision'=>2]);
        $this->actingAs($owner)->get($path.'/correct')->assertOk()->assertSee('Synthetic private donor')
            ->assertSee('name="revision" value="2"',false);
        $replacement=array_replace($input,['evidence'=>'Corrected synthetic evidence','revision'=>'2','confirm'=>'1']);
        $this->post($path.'/correct',array_diff_key($replacement,['confirm'=>true]))->assertUnprocessable();
        $this->post($path.'/correct',array_replace($replacement,['revision'=>'1']))->assertConflict();
        $this->post($path.'/correct',$replacement)->assertRedirect($base);
        $this->post($path.'/correct',$replacement)->assertConflict();
        $next=(int)DB::table('archive_sources')->where('supersedes_id',$id)->value('id');
        $this->assertGreaterThan($id,$next);
        $this->assertDatabaseHas('archive_sources',['id'=>$id,'evidence'=>$input['evidence'],'status'=>'approved','revision'=>3,'withdrawal_reason'=>'superseded']);
        $this->assertDatabaseHas('archive_sources',['id'=>$next,'status'=>'pending','visibility'=>'private','revision'=>1,'evidence'=>'Corrected synthetic evidence']);
        $this->get($path.'/correct')->assertConflict();
        $this->get($base)->assertOk()->assertSee('data-source-state="withdrawn"',false)->assertSee('Corrected synthetic evidence');
        $this->actingAs($admin)->post($base.'/'.$next.'/review',$review)->assertRedirect($base);
        $withdraw=['_token'=>'fixture-provenance','revision'=>'2','reason'=>'Synthetic withdrawal','confirm'=>'1'];
        $this->post($base.'/'.$next.'/withdraw',array_diff_key($withdraw,['confirm'=>true]))->assertUnprocessable();
        $this->post($base.'/'.$next.'/withdraw',$withdraw)->assertRedirect($base);
        $this->post($base.'/'.$next.'/withdraw',$withdraw)->assertConflict();
        $this->assertDatabaseHas('archive_sources',['id'=>$next,'withdrawn_by'=>$admin->id,'withdrawal_reason'=>'Synthetic withdrawal','revision'=>3]);
        $this->assertDatabaseCount('archive_sources',2);
        $this->assertDatabaseHas('games_files',['id'=>$game['file'],'forbidden'=>0]);
        $this->get('/games/'.$game['game'])->assertOk()->assertDontSee('PRIVATE PROVENANCE')->assertDontSee('Corrected synthetic evidence');
        $this->actingAs($member)->get($base)->assertForbidden();
    }

    public function test_all_provenance_mutations_require_fresh_staff_authorization(): void
    {
        $owner=ArchiveFixtures::account('provenance-matrix-owner','owner');
        $member=ArchiveFixtures::account('provenance-matrix-member','member');
        $moderator=ArchiveFixtures::account('provenance-matrix-moderator','moderator');
        $banned=ArchiveFixtures::account('provenance-matrix-banned','admin',true);
        $game=ArchiveFixtures::game($owner);
        $id=$game['game'];
        $base='/preservation/games/'.$id.'/sources';
        $input=['kind'=>'website','source_label'=>'Synthetic private role fixture',
            'source_url'=>'https://example.invalid/private-role','evidence'=>'PRIVATE ROLE FIXTURE'];
        $source=app(\App\Services\ArchiveProvenance::class)->record($owner,$id,$input);
        $before=DB::table('archive_sources')->orderBy('id')->get()->toJson();
        $actions=[
            [$base,$input],
            [$base.'/'.$source.'/correct',$input+['revision'=>'1','confirm'=>'1']],
            [$base.'/'.$source.'/review',['revision'=>'1','decision'=>'approve']],
            [$base.'/'.$source.'/withdraw',['revision'=>'1','reason'=>'Synthetic denied','confirm'=>'1']],
        ];
        foreach ([null,$member,$moderator,$banned] as $actor) {
            if ($actor) $this->actingAs($actor);
            else \Illuminate\Support\Facades\Auth::logout();
            foreach ($actions as [$url,$fields]) {
                $response=$this->post($url,$fields);
                if ($actor) $response->assertForbidden();
                else $response->assertRedirect(route('login'));
                $response->assertDontSee('PRIVATE ROLE FIXTURE');
            }
            $this->assertSame($before,DB::table('archive_sources')->orderBy('id')->get()->toJson());
        }
    }
}
