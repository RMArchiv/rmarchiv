<?php
declare(strict_types=1);

namespace Tests;

use App\Services\ResourceMetadataProjection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceMetadataProjectionTest extends TestCase
{
    use RefreshDatabase;

    private array $publication=[];

    private function resource(int $owner): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$owner,'title'=>'Synthetic metadata resource',
            'desc_md'=>'Unverified MIT text','desc_html'=>'','content_type'=>'url',
            'content_path'=>'https://example.invalid/fixture','created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function claim(int $resource,array $fields): int
    {
        if (!$this->publication) {
            $recorder=ArchiveFixtures::account('metadata-fixture-recorder','owner');
            $reviewer=ArchiveFixtures::account('metadata-fixture-reviewer','admin');
            $this->publication=['recorded_by'=>$recorder->id,'reviewed_by'=>$reviewer->id,'published_by'=>$reviewer->id];
        }
        $stamp=now();
        return DB::table('resource_metadata_claims')->insertGetId(array_replace([
            'resource_id'=>$resource,'kind'=>'license','label'=>'Reviewed license fixture',
            'source_label'=>'PRIVATE_SOURCE_LABEL','evidence'=>'PRIVATE_EVIDENCE',
            'source_url'=>'https://example.invalid/private-source',
            'status'=>'accepted','reviewed_at'=>now()->subMinute(),'published_at'=>$stamp,'publication_verified_at'=>$stamp,
            'created_at'=>now(),'updated_at'=>now(),
        ],$this->publication,$fields));
    }

    public function test_default_off_never_reads_claims_and_legacy_resources_remain_unknown(): void
    {
        $owner=ArchiveFixtures::account('metadata-disabled-owner');
        $resource=$this->resource($owner->id);
        $this->assertFalse(config('resource_metadata.read_enabled'));
        $this->assertDatabaseCount('resource_metadata_claims',0);
        $this->claim($resource,[]);
        $db=DB::connection();
        $db->flushQueryLog();$db->enableQueryLog();
        try {
            $this->assertSame([$resource=>ResourceMetadataProjection::unknown()],app(ResourceMetadataProjection::class)->forIds([$resource]));
            $this->get('/resources?view=grid')->assertOk()->assertSee('data-resource-license="unknown"',false)->assertDontSee('Reviewed license fixture');
            $this->get('/resources/gfx/tiles/'.$resource)->assertOk()->assertSee('data-resource-license="unknown"',false)->assertDontSee('Reviewed license fixture');
            foreach ($db->getQueryLog() as $query) $this->assertStringNotContainsString('resource_metadata_claims',$query['query']);
        } finally {$db->disableQueryLog();$db->flushQueryLog();}
    }

    public function test_flag_cannot_activate_projection_outside_testing(): void
    {
        config(['resource_metadata.read_enabled'=>true]);
        $owner=ArchiveFixtures::account('metadata-context-owner');
        $resource=$this->resource($owner->id);
        $this->claim($resource,[]);
        $environment=app()->environment();
        try {
            app()->instance('env','local');
            $this->assertSame([$resource=>ResourceMetadataProjection::unknown()],app(ResourceMetadataProjection::class)->forIds([$resource]));
            app()->instance('env','production');
            $this->assertSame([$resource=>ResourceMetadataProjection::unknown()],app(ResourceMetadataProjection::class)->forIds([$resource]));
        } finally {
            app()->instance('env',$environment);
        }
    }

    public function test_enabled_projection_excludes_private_history_and_conflicts_and_preserves_page_aggregates(): void
    {
        config(['resource_metadata.read_enabled'=>true]);
        $owner=ArchiveFixtures::account('metadata-author-account');
        $reviewer=ArchiveFixtures::account('metadata-review-account');
        $a=$this->resource($owner->id);$b=$this->resource($owner->id);
        $maker=fn($title,$deleted=null)=>DB::table('makers')->insertGetId([
            'title'=>$title,'short'=>'','website_url'=>'','user_id'=>$owner->id,
            'deleted_at'=>$deleted,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $m1=$maker('Engine A');$m2=$maker('Engine B');$deleted=$maker('Hidden engine',now());
        $this->publication=['recorded_by'=>$owner->id,'reviewed_by'=>$reviewer->id,'published_by'=>$reviewer->id];
        $license=$this->claim($a,[]);
        $this->claim($a,['kind'=>'creator','label'=>'Credit <img src=x onerror=alert(1)>']);
        foreach([$m2,$m1,$m1,$deleted] as $id)$this->claim($a,['kind'=>'maker','maker_id'=>$id,'label'=>null]);
        foreach([
            ['status'=>'pending'],['status'=>'rejected'],['status'=>'withdrawn'],
            ['published_at'=>null],['reviewed_at'=>null],['published_at'=>now()->addDay()],
            ['reviewed_at'=>now()->addDay()],['withdrawn_at'=>now()],['publication_verified_at'=>null],
        ] as $fields) $this->claim($a,array_replace(['label'=>'PRIVATE_CONFLICT'], $fields));
        $this->claim($b,['label'=>'License A']);$this->claim($b,['label'=>'License B']);
        $this->claim($b,['kind'=>'creator','label'=>'1']);$this->claim($b,['kind'=>'creator','label'=>'01']);
        DB::table('comments')->insert([
            'content_type'=>'resource','content_id'=>$a,'user_id'=>$owner->id,
            'comment_md'=>'fixture','comment_html'=>'fixture','vote_up'=>1,'vote_down'=>0,
            'deleted'=>0,'delete_reason'=>'','created_at'=>now(),'updated_at'=>now(),
        ]);
        $db=DB::connection();$db->flushQueryLog();$db->enableQueryLog();
        try{
            $result=app(ResourceMetadataProjection::class)->forIds([$a,$b,999999]);
            $queries=$db->getQueryLog();
        }finally{$db->disableQueryLog();$db->flushQueryLog();}
        $this->assertCount(1,$queries);
        foreach(['source_label','source_url','evidence','recorded_by','reviewed_by'] as $private)
            $this->assertStringNotContainsString($private,$queries[0]['query']);
        $this->assertSame(['makers'=>[['id'=>$m1,'title'=>'Engine A'],['id'=>$m2,'title'=>'Engine B']],
            'creator'=>'Credit <img src=x onerror=alert(1)>','license'=>'Reviewed license fixture','tool_version'=>null,'tool_compatibility'=>null],$result[$a]);
        $this->assertSame(ResourceMetadataProjection::unknown(),$result[$b]);
        $this->assertSame(ResourceMetadataProjection::unknown(),$result[999999]);
        $list=$this->get('/resources?view=list')->assertOk()->assertSee('Reviewed license fixture');
        $grid=$this->get('/resources?view=grid')->assertOk()->assertSee('Reviewed license fixture');
        $this->assertSame($list->viewData('resources')->pluck('resid')->all(),$grid->viewData('resources')->pluck('resid')->all());
        $this->assertSame(2,$grid->viewData('resources')->total());
        $this->assertSame(1,(int)$grid->viewData('resources')->firstWhere('resid',$a)->voteup);
        $detail=$this->get('/resources/gfx/tiles/'.$a)->assertOk()->assertSee('Engine A, Engine B')
            ->assertSee('Reviewed license fixture')->assertSee('Credit &lt;img src=x onerror=alert(1)&gt;',false)
            ->assertDontSee('<img src=x onerror=alert(1)>',false);
        foreach([$list,$grid,$detail] as $response)foreach(['PRIVATE_SOURCE_LABEL','PRIVATE_EVIDENCE','private-source','PRIVATE_CONFLICT','Hidden engine',$reviewer->name] as $private)
            $response->assertDontSee($private);
        DB::table('resource_metadata_claims')->where('id',$license)->update(['withdrawn_at'=>now()]);
        $this->get('/resources/gfx/tiles/'.$a)->assertOk()->assertSee('data-resource-license="unknown"',false)->assertDontSee('Reviewed license fixture');
        $this->get('/resources?view=list')->assertOk()->assertDontSee('Reviewed license fixture');
        DB::table('makers')->where('id',$m1)->update(['deleted_at'=>now()]);
        $this->assertSame([['id'=>$m2,'title'=>'Engine B']],app(ResourceMetadataProjection::class)->forIds([$a])[$a]['makers']);
    }

    public function test_overflow_fails_closed_and_invalid_batch_is_rejected(): void
    {
        config(['resource_metadata.read_enabled'=>true]);
        $owner=ArchiveFixtures::account('metadata-overflow-owner');
        $id=$this->resource($owner->id);
        $claim=$this->claim($id,[]);
        $row=(array)DB::table('resource_metadata_claims')->find($claim);
        unset($row['id']);
        for($i=0;$i<10;$i++)DB::table('resource_metadata_claims')->insert(array_fill(0,100,$row));
        $this->assertSame([$id=>ResourceMetadataProjection::unknown()],app(ResourceMetadataProjection::class)->forIds([$id]));
        $this->expectException(\InvalidArgumentException::class);
        app(ResourceMetadataProjection::class)->forIds(range(1,26));
    }
}
