<?php
declare(strict_types=1);

namespace Tests;

use App\Services\ResourceMetadataReview;
use App\Services\ResourceMetadataProjection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ArchiveFixtures;

final class ResourceMetadataReviewTest extends TestCase
{
    use RefreshDatabase;

    private function resource(int $owner): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$owner,'title'=>'Synthetic review resource',
            'desc_md'=>'','desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/fixture',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function input(array $changes=[]): array
    {
        return array_replace(['kind'=>'license','label'=>'Reviewed license A',
            'source_label'=>'Private source fixture','source_url'=>'https://example.invalid/terms',
            'evidence'=>'PRIVATE_REVIEW_EVIDENCE'],$changes);
    }

    private function denied(int $status,callable $action): void
    {
        $before=DB::table('resource_metadata_claims')->orderBy('id')->get()->toJson();
        try {
            $action();
            $this->fail('Expected HTTP '.$status);
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status,$e->getStatusCode());
        }
        $this->assertSame($before,DB::table('resource_metadata_claims')->orderBy('id')->get()->toJson());
    }

    public function test_guard_and_fresh_role_rechecks(): void
    {
        $owner=ArchiveFixtures::account('metadata-review-owner','owner');
        $member=ArchiveFixtures::account('metadata-review-member');
        $moderator=ArchiveFixtures::account('metadata-review-moderator','moderator');
        $banned=ArchiveFixtures::account('metadata-review-banned','admin',true);
        $resource=$this->resource($member->id);
        $service=app(ResourceMetadataReview::class);
        $this->assertFalse(config('resource_metadata.write_enabled'));
        $this->denied(403,fn()=>$service->submit($owner,$resource,$this->input()));
        config(['resource_metadata.write_enabled'=>true]);
        $environment=app()->environment();
        try {
            foreach(['local','production'] as $env){
                app()->instance('env',$env);
                $this->denied(403,fn()=>$service->submit($owner,$resource,$this->input()));
            }
        }finally{app()->instance('env',$environment);}
        foreach([$member,$moderator,$banned] as $actor)
            $this->denied(403,fn()=>$service->submit($actor,$resource,$this->input()));
        $this->denied(404,fn()=>$service->submit($owner,999999,$this->input()));
        $claim=$service->submit($owner,$resource,$this->input());
        DB::table('user_role_user')->where('user_id',$owner->id)->delete();
        $this->denied(403,fn()=>$service->withdraw($owner,$resource,$claim,1,'Role removed'));
        $this->assertDatabaseCount('resource_metadata_claims',1);
    }

    public function test_review_publication_correction_and_withdrawal_are_separate_and_versioned(): void
    {
        config(['resource_metadata.write_enabled'=>true,'resource_metadata.read_enabled'=>true]);
        $owner=ArchiveFixtures::account('metadata-lifecycle-owner','owner');
        $admin=ArchiveFixtures::account('metadata-lifecycle-admin','admin');
        $resource=$this->resource($owner->id);$other=$this->resource($owner->id);
        $service=app(ResourceMetadataReview::class);
        $projection=app(ResourceMetadataProjection::class);
        $claim=$service->submit($owner,$resource,$this->input());
        $this->assertDatabaseHas('resource_metadata_claims',['id'=>$claim,'status'=>'pending','revision'=>1,'recorded_by'=>$owner->id,'published_at'=>null]);
        $this->assertNull($projection->forIds([$resource])[$resource]['license']);
        $this->denied(403,fn()=>$service->review($owner,$resource,$claim,1,true));
        $this->denied(409,fn()=>$service->publish($admin,$resource,$claim,1));
        $this->denied(404,fn()=>$service->review($admin,$other,$claim,1,true));
        $service->review($admin,$resource,$claim,1,true);
        $this->assertDatabaseHas('resource_metadata_claims',['id'=>$claim,'status'=>'accepted','revision'=>2,'reviewed_by'=>$admin->id,'published_at'=>null]);
        $this->assertNull($projection->forIds([$resource])[$resource]['license']);
        $this->denied(403,fn()=>$service->publish($owner,$resource,$claim,2));
        $this->denied(409,fn()=>$service->publish($admin,$resource,$claim,1));
        $service->publish($admin,$resource,$claim,2);
        $this->assertDatabaseHas('resource_metadata_claims',['id'=>$claim,'revision'=>3,'published_by'=>$admin->id]);
        $this->assertSame('Reviewed license A',$projection->forIds([$resource])[$resource]['license']);
        $this->get('/resources/gfx/tiles/'.$resource)->assertOk()->assertSee('Reviewed license A')->assertDontSee('PRIVATE_REVIEW_EVIDENCE')->assertDontSee('Private source fixture');
        $this->denied(409,fn()=>$service->publish($admin,$resource,$claim,3));
        $this->denied(422,fn()=>$service->correct($owner,$resource,$claim,3,$this->input(['kind'=>'creator']),'Wrong kind'));
        $this->denied(422,fn()=>$service->correct($owner,$resource,$claim,3,$this->input(['label'=>'']),'Invalid replacement'));
        $next=$service->correct($owner,$resource,$claim,3,$this->input(['label'=>'Reviewed license B','evidence'=>'Corrected private evidence']),'Corrected terms');
        $this->assertDatabaseHas('resource_metadata_claims',['id'=>$claim,'label'=>'Reviewed license A','evidence'=>'PRIVATE_REVIEW_EVIDENCE',
            'status'=>'withdrawn','withdrawn_from_status'=>'accepted','withdrawn_by'=>$owner->id,'withdrawal_reason'=>'Corrected terms','revision'=>4]);
        $this->assertDatabaseHas('resource_metadata_claims',['id'=>$next,'status'=>'pending','revision'=>1,'supersedes_id'=>$claim,'published_at'=>null]);
        $this->assertNull($projection->forIds([$resource])[$resource]['license']);
        $this->denied(409,fn()=>$service->correct($owner,$resource,$claim,4,$this->input(),'Duplicate correction'));
        $service->review($admin,$resource,$next,1,true);
        $service->publish($admin,$resource,$next,2);
        $this->assertSame('Reviewed license B',$projection->forIds([$resource])[$resource]['license']);
        $conflict=$service->submit($owner,$resource,$this->input(['label'=>'Conflicting license']));
        $service->review($admin,$resource,$conflict,1,true);
        $this->denied(409,fn()=>$service->publish($admin,$resource,$conflict,2));
        $service->withdraw($admin,$resource,$next,3,'Rights disputed');
        $this->assertNull($projection->forIds([$resource])[$resource]['license']);
        $this->get('/resources?view=grid')->assertOk()->assertDontSee('Reviewed license B')->assertSee('data-resource-license="unknown"',false);
        $this->denied(409,fn()=>$service->withdraw($admin,$resource,$next,4,'Repeated withdrawal'));
        $rejected=$service->submit($owner,$resource,$this->input());
        $service->review($admin,$resource,$rejected,1,false);
        $this->denied(409,fn()=>$service->publish($admin,$resource,$rejected,2));
        $service->withdraw($admin,$resource,$rejected,2,'Rejected claim closed');
        $this->assertDatabaseHas('resource_metadata_claims',['id'=>$rejected,'withdrawn_from_status'=>'rejected']);
        $this->assertDatabaseCount('resource_metadata_claims',4);
    }

    public function test_tool_claims_are_scoped_reviewed_and_independently_revocable(): void
    {
        $owner=ArchiveFixtures::account('tool-claims-owner','owner');
        $admin=ArchiveFixtures::account('tool-claims-admin','admin');
        $tool=$this->resource($owner->id);
        $other=$this->resource($owner->id);
        DB::table('resources')->where('id',$tool)->update(['type'=>'tools','cat'=>'fixture','title'=>'Unverified tool v9']);
        $service=app(ResourceMetadataReview::class);
        $projection=app(ResourceMetadataProjection::class);
        $url='/resources/tools/fixture/'.$tool;
        $version=$this->input(['kind'=>'tool_version','label'=>'1.2 <img src=x onerror=alert(1)>']);
        $compat=$this->input(['kind'=>'tool_compatibility','label'=>'Documented Windows fixture']);
        $this->get($url)->assertOk()->assertSee('data-resource-tool-version="unknown"',false)
            ->assertSee('data-resource-tool-compatibility="unknown"',false);
        config(['resource_metadata.write_enabled'=>true,'resource_metadata.read_enabled'=>true]);
        foreach([$version,$compat] as $input)
            $this->denied(422,fn()=>$service->submit($owner,$other,$input));
        $v=$service->submit($owner,$tool,$version);
        $c=$service->submit($owner,$tool,$compat);
        $this->assertSame(ResourceMetadataProjection::unknown(),$projection->forIds([$tool])[$tool]);
        $this->denied(403,fn()=>$service->review($owner,$tool,$v,1,true));
        DB::table('resources')->where('id',$tool)->update(['type'=>'gfx']);
        $this->denied(409,fn()=>$service->review($admin,$tool,$v,1,true));
        DB::table('resources')->where('id',$tool)->update(['type'=>'tools']);
        $service->review($admin,$tool,$v,1,true);
        $service->review($admin,$tool,$c,1,true);
        $this->assertNull($projection->forIds([$tool])[$tool]['tool_version']);
        DB::table('resources')->where('id',$tool)->update(['type'=>'gfx']);
        $this->denied(409,fn()=>$service->publish($admin,$tool,$v,2));
        DB::table('resources')->where('id',$tool)->update(['type'=>'tools']);
        $service->publish($admin,$tool,$v,2);
        $service->publish($admin,$tool,$c,2);
        $this->get($url)->assertOk()
            ->assertSee('data-resource-tool-version="recorded"',false)
            ->assertSee('data-resource-tool-compatibility="recorded"',false)
            ->assertSee('1.2 &lt;img src=x onerror=alert(1)&gt;',false)
            ->assertDontSee('<img src=x onerror=alert(1)>',false)
            ->assertSee('Documented Windows fixture')->assertDontSee('PRIVATE_REVIEW_EVIDENCE');
        $conflict=$service->submit($owner,$tool,$this->input(['kind'=>'tool_version','label'=>'2.0']));
        $service->review($admin,$tool,$conflict,1,true);
        $this->denied(409,fn()=>$service->publish($admin,$tool,$conflict,2));
        // Even a directly inserted conflicting historical claim cannot be projected as a fact.
        $stamp=now();
        DB::table('resource_metadata_claims')->where('id',$conflict)->update(['published_at'=>$stamp,'publication_verified_at'=>$stamp,'published_by'=>$admin->id]);
        $this->assertNull($projection->forIds([$tool])[$tool]['tool_version']);
        $this->assertSame('Documented Windows fixture',$projection->forIds([$tool])[$tool]['tool_compatibility']);
        $service->withdraw($admin,$tool,$conflict,2,'Conflicting evidence');
        DB::table('resources')->where('id',$tool)->update(['type'=>'gfx']);
        $this->assertSame(ResourceMetadataProjection::unknown(),$projection->forIds([$tool])[$tool]);
        $this->get('/resources/gfx/fixture/'.$tool)->assertOk()->assertDontSee('data-resource-tool-version',false)
            ->assertDontSee('Documented Windows fixture');
        $this->denied(422,fn()=>$service->correct($owner,$tool,$v,3,$version,'Correction'));
        DB::table('resources')->where('id',$tool)->update(['type'=>'tools']);
        $replacement=$service->correct($owner,$tool,$v,3,$this->input(['kind'=>'tool_version','label'=>'1.3']),'Corrected version');
        $this->assertNull($projection->forIds([$tool])[$tool]['tool_version']);
        $service->review($admin,$tool,$replacement,1,true);
        $service->publish($admin,$tool,$replacement,2);
        $this->assertSame('1.3',$projection->forIds([$tool])[$tool]['tool_version']);
        $service->withdraw($admin,$tool,$c,3,'Compatibility disputed');
        $this->get($url)->assertOk()->assertSee('data-resource-tool-version="recorded"',false)
            ->assertSee('data-resource-tool-compatibility="unknown"',false)->assertDontSee('Documented Windows fixture');
        config(['resource_metadata.read_enabled'=>false]);
        $this->get($url)->assertOk()->assertSee('data-resource-tool-version="unknown"',false);
    }

    public function test_validation_and_maker_rechecks(): void
    {
        config(['resource_metadata.write_enabled'=>true,'resource_metadata.read_enabled'=>true]);
        $owner=ArchiveFixtures::account('metadata-validation-owner','owner');
        $admin=ArchiveFixtures::account('metadata-validation-admin','admin');
        $resource=$this->resource($owner->id);
        $service=app(ResourceMetadataReview::class);
        foreach ([
            ['status'=>'accepted'],['published_at'=>now()],['recorded_by'=>$admin->id],
            ['publication_verified_at'=>now()],['recorded_by_pseudonym'=>str_repeat('a',64)],
            ['kind'=>'unknown'],['label'=>null],['label'=>'  '],['label'=>['array']],
            ['label'=>"\0bad"],['label'=>"hidden\u{202e}"],['label'=>str_repeat('x',256)],
            ['evidence'=>''],['evidence'=>str_repeat('x',4001)],['source_label'=>' '],
            ['source_url'=>'javascript:alert(1)'],['source_url'=>'https://127.0.0.1/'],
            ['source_url'=>'https://user:pass@example.invalid/'],
            ['maker_id'=>1],['kind'=>'maker','label'=>null,'maker_id'=>999999],
        ] as $invalid) $this->denied(422,fn()=>$service->submit($owner,$resource,$this->input($invalid)));
        $maker=DB::table('makers')->insertGetId(['title'=>'Synthetic engine','short'=>'fixture','website_url'=>'',
            'user_id'=>$owner->id,'created_at'=>now(),'updated_at'=>now()]);
        $input=$this->input(['kind'=>'maker','label'=>null,'maker_id'=>$maker]);
        $id=$service->submit($owner,$resource,$input);
        DB::table('makers')->where('id',$maker)->update(['deleted_at'=>now()]);
        $this->denied(422,fn()=>$service->submit($owner,$resource,$input));
        $this->denied(409,fn()=>$service->review($admin,$resource,$id,1,true));
        DB::table('makers')->where('id',$maker)->update(['deleted_at'=>null]);
        $service->review($admin,$resource,$id,1,true);
        DB::table('makers')->where('id',$maker)->update(['deleted_at'=>now()]);
        $this->denied(409,fn()=>$service->publish($admin,$resource,$id,2));
        DB::table('makers')->where('id',$maker)->update(['deleted_at'=>null]);
        $service->publish($admin,$resource,$id,2);
        $this->assertSame([['id'=>$maker,'title'=>'Synthetic engine']],app(ResourceMetadataProjection::class)->forIds([$resource])[$resource]['makers']);
        $this->assertDatabaseCount('resource_metadata_claims',1);
    }
}
