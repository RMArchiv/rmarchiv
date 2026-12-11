<?php
declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceMetadataFilterTest extends TestCase
{
    use RefreshDatabase;

    private array $publication=[];

    private function resource(int $owner,string $type='gfx',string $cat='tiles'): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>$type,'cat'=>$cat,'user_id'=>$owner,'title'=>'Synthetic filter title',
            'desc_md'=>'Unverified license','desc_html'=>'','content_type'=>'url',
            'content_path'=>'https://example.invalid/fixture','created_at'=>'2020-01-01 10:00:00','updated_at'=>'2020-01-01 10:00:00',
        ]);
    }

    private function claim(int $resource,array $fields=[]): int
    {
        if (!$this->publication) {
            $recorder=ArchiveFixtures::account('metadata-fixture-recorder','owner');
            $reviewer=ArchiveFixtures::account('metadata-fixture-reviewer','admin');
            $this->publication=['recorded_by'=>$recorder->id,'reviewed_by'=>$reviewer->id,'published_by'=>$reviewer->id];
        }
        $stamp=now();
        return DB::table('resource_metadata_claims')->insertGetId(array_replace([
            'resource_id'=>$resource,'kind'=>'license','label'=>'Fixture License',
            'source_label'=>'PRIVATE_FILTER_SOURCE','evidence'=>'PRIVATE_FILTER_EVIDENCE',
            'status'=>'accepted','reviewed_at'=>now()->subMinute(),'published_at'=>$stamp,'publication_verified_at'=>$stamp,
            'created_at'=>now(),'updated_at'=>now(),
        ],$this->publication,$fields));
    }

    private function ids($response): array
    {
        return $response->assertOk()->viewData('resources')->pluck('resid')->map(fn($id)=>(int)$id)->all();
    }

    public function test_combined_filters_precede_pagination_and_exclude_nonpublic_claims(): void
    {
        config(['resource_metadata.read_enabled'=>true]);
        $owner=ArchiveFixtures::account('metadata-filter-owner');
        $maker=fn($title,$deleted=null)=>DB::table('makers')->insertGetId([
            'title'=>$title,'short'=>'','website_url'=>'','user_id'=>$owner->id,
            'deleted_at'=>$deleted,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $m1=$maker('Engine A');$m2=$maker('Engine B');$inactive=$maker('Inactive engine',now());
        $ids=[];$claims=[];
        for($i=0;$i<28;$i++){
            $id=$this->resource($owner->id);$ids[]=$id;
            $claims[]=$this->claim($id);
            $this->claim($id,['kind'=>'creator','label'=>'Credit %_A']);
            foreach([$m1,$m2,$m1] as $m)$this->claim($id,['kind'=>'maker','maker_id'=>$m,'label'=>null]);
        }
        $conflict=$this->resource($owner->id);
        $this->claim($conflict);$this->claim($conflict,['label'=>'Other license']);
        $this->claim($conflict,['kind'=>'creator','label'=>'Credit %_A']);
        $this->claim($conflict,['kind'=>'maker','maker_id'=>$m1,'label'=>null]);
        $private=$this->resource($owner->id);
        foreach([['status'=>'pending'],['status'=>'rejected'],['status'=>'withdrawn'],['published_at'=>null],
            ['published_at'=>now()->addDay()],['withdrawn_at'=>now()]] as $fields)$this->claim($private,$fields);
        $this->claim($private,['kind'=>'creator','label'=>'Credit %_A','status'=>'pending']);
        $this->claim($private,['kind'=>'maker','maker_id'=>$inactive,'label'=>null]);
        $case=$this->resource($owner->id);
        $this->claim($case,['label'=>'fixture license']);
        $this->claim($case,['kind'=>'creator','label'=>'Credit XY A']);
        $this->claim($case,['kind'=>'maker','maker_id'=>$m1,'label'=>null]);
        $other=$this->resource($owner->id,'tools','fixture');
        $this->claim($other);$this->claim($other,['kind'=>'creator','label'=>'Credit %_A']);
        $this->claim($other,['kind'=>'maker','maker_id'=>$m1,'label'=>null]);
        $malformed=$this->resource($owner->id);
        $this->claim($malformed);
        $this->claim($malformed,['label'=>'']);
        DB::table('comments')->insert([
            'content_type'=>'resource','content_id'=>$ids[0],'user_id'=>$owner->id,'comment_md'=>'fixture','comment_html'=>'fixture',
            'vote_up'=>1,'vote_down'=>0,'deleted'=>0,'delete_reason'=>'','created_at'=>now(),'updated_at'=>now(),
        ]);
        $query=http_build_query(['metadata_maker'=>$m1,'metadata_license'=>'Fixture License','metadata_creator'=>'%_A','sort'=>'title','direction'=>'asc']);
        $path='/resources/gfx/tiles?'.$query;
        $list=$this->get($path)->assertOk()->assertSee('id="resource-metadata-maker"',false);
        $grid=$this->get($path.'&view=grid')->assertOk()->assertDontSee('PRIVATE_FILTER_EVIDENCE')->assertDontSee('PRIVATE_FILTER_SOURCE')->assertDontSee('Inactive engine');
        $this->assertSame(array_slice($ids,0,25),$this->ids($list));
        $this->assertSame($this->ids($list),$this->ids($grid));
        $this->assertSame(28,$grid->viewData('resources')->total());
        $this->assertSame(1,(int)$grid->viewData('resources')->first()->voteup);
        parse_str(parse_url($grid->viewData('resources')->nextPageUrl(),PHP_URL_QUERY),$next);
        $this->assertSame('Fixture License',$next['metadata_license']);
        $this->assertSame('%_A',$next['metadata_creator']);
        $this->assertSame((string)$m1,$next['metadata_maker']);
        $this->assertSame('grid',$next['view']);
        $this->assertSame(array_slice($ids,25),$this->ids($this->get($path.'&view=grid&page=2')));
        // Equal primary titles are ordered by created_at DESC, then ID ASC.
        // Force different seconds and test the exact ordering across both pages.
        $newer=array_slice($ids,14);
        DB::table('resources')->whereIn('id',$newer)->update(['created_at'=>'2020-01-01 10:00:01']);
        $expected=array_merge($newer,array_slice($ids,0,14));
        foreach (['list','grid'] as $layout) {
            $this->assertSame(array_slice($expected,0,25),$this->ids($this->get($path.'&view='.$layout)));
            $this->assertSame(array_slice($expected,25),$this->ids($this->get($path.'&view='.$layout.'&page=2')));
        }
        $this->assertSame(29,$this->get('/resources?'.$query)->assertOk()->viewData('resources')->total());
        $this->assertSame([$conflict,$private,$malformed],$this->ids($this->get('/resources/gfx/tiles?metadata_unknown_license=1&sort=title&direction=asc')));
        $this->assertSame([$case],$this->ids($this->get('/resources/gfx/tiles?metadata_license=fixture%20license')));
        $this->assertSame([],$this->ids($this->get('/resources?metadata_maker='.$inactive)));
        $this->assertSame([],$this->ids($this->get('/resources?metadata_creator=PRIVATE_FILTER_EVIDENCE')));
        DB::table('resource_metadata_claims')->where('id',$claims[0])->update(['withdrawn_at'=>now()]);
        $this->assertSame(27,$this->get($path)->assertOk()->viewData('resources')->total());
        $this->get('/resources/gfx/tiles/'.$ids[0])->assertOk()->assertSee('data-resource-license="unknown"',false);
    }

    public function test_disabled_and_invalid_filters_do_not_query_claims(): void
    {
        $db=DB::connection();$db->flushQueryLog();$db->enableQueryLog();
        try{
            $this->get('/resources')->assertOk()->assertDontSee('id="resource-metadata-maker"',false);
            $this->get('/resources?metadata_license=anything')->assertNotFound();
            foreach($db->getQueryLog() as $q)$this->assertStringNotContainsString('resource_metadata_claims',$q['query']);
        }finally{$db->disableQueryLog();$db->flushQueryLog();}
        config(['resource_metadata.read_enabled'=>true]);
        foreach(['metadata_maker[]=1','metadata_maker=-1','metadata_maker=4294967296','metadata_license[]=x',
            'metadata_creator=%00','metadata_creator=%FF','metadata_creator='.str_repeat('x',256),
            'metadata_unknown_license=2','metadata_unknown_license=1&metadata_license=MIT'] as $invalid)
            $this->get('/resources?'.$invalid)->assertStatus(422);
    }

    public function test_scope_budget_rejects_overflow_but_scoped_filter_still_works(): void
    {
        config(['resource_metadata.read_enabled'=>true]);
        $owner=ArchiveFixtures::account('metadata-filter-scope');
        $id=$this->resource($owner->id);
        $this->claim($id);
        $row=(array)DB::table('resources')->find($id);
        unset($row['id']);
        $row['type']='tools';$row['cat']='fixture';
        for($i=0;$i<10;$i++)DB::table('resources')->insert(array_fill(0,100,$row));
        $this->get('/resources?metadata_license=Fixture%20License')->assertStatus(503);
        $this->assertSame([$id],$this->ids($this->get('/resources/gfx/tiles?metadata_license=Fixture%20License')));
        $this->assertSame(1001,$this->get('/resources')->assertOk()->viewData('resources')->total());
    }

    public function test_excess_claim_budget_never_returns_partial_matches_or_unknown_results(): void
    {
        config(['resource_metadata.read_enabled'=>true]);
        $owner=ArchiveFixtures::account('metadata-filter-overflow');
        $id=$this->resource($owner->id);
        $row=(array)DB::table('resource_metadata_claims')->find($this->claim($id));
        unset($row['id']);
        for($i=0;$i<10;$i++)DB::table('resource_metadata_claims')->insert(array_fill(0,100,$row));
        $this->get('/resources?metadata_license=Fixture%20License')->assertStatus(503);
        $this->get('/resources?metadata_unknown_license=1')->assertStatus(503);
    }
}
