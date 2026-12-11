<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceMetadataScaleTest extends TestCase
{
    use RefreshDatabase;

    private const CATEGORY='metadata-scale-fixture';
    private const MARKER='synthetic-metadata-scale-private';

    private function seedScale(): array
    {
        config(['resource_metadata.read_enabled'=>true]);
        $owner=ArchiveFixtures::account('metadata-scale-owner','owner');
        $reviewer=ArchiveFixtures::account('metadata-scale-reviewer','admin');
        DB::table('user_settings')->where('user_id',$owner->id)->update(['language'=>'']);
        $makers=[];
        for($i=1;$i<=250;$i++){
            $makers[]=[
                'title'=>sprintf('Synthetic metadata maker %03d',$i),'short'=>'','website_url'=>'',
                'user_id'=>$owner->id,'created_at'=>now(),'updated_at'=>now(),
            ];
        }
        foreach(array_chunk($makers,250) as $chunk)DB::table('makers')->insert($chunk);
        $makerIds=DB::table('makers')->where('title','like','Synthetic metadata maker %')
            ->orderBy('title')->pluck('id')->map(fn($id)=>(int)$id)->all();
        $this->assertCount(250,$makerIds);

        $resources=[];
        for($i=1;$i<=1000;$i++){
            $resources[]=[
                'type'=>'gfx','cat'=>self::CATEGORY,'user_id'=>$owner->id,
                'title'=>sprintf('Synthetic metadata scale %04d',$i),
                'desc_md'=>'Unverified legacy metadata','desc_html'=>'',
                'content_type'=>'url','content_path'=>'https://example.invalid/fixture',
                'created_at'=>'2026-01-01 00:00:00','updated_at'=>'2026-01-01 00:00:00',
            ];
        }
        foreach(array_chunk($resources,250) as $chunk)DB::table('resources')->insert($chunk);
        $rows=DB::table('resources')->where('cat',self::CATEGORY)->orderBy('title')->get(['id','title']);
        $this->assertCount(1000,$rows);
        $ids=$rows->pluck('id')->map(fn($id)=>(int)$id)->all();

        $claims=[];
        $stamp=now();
        $base=[
            'source_label'=>'PRIVATE_SCALE_SOURCE','source_url'=>'https://example.invalid/private-source',
            'evidence'=>'PRIVATE_SCALE_EVIDENCE','recorded_by'=>$owner->id,'reviewed_by'=>$reviewer->id,'published_by'=>$reviewer->id,
            'status'=>'accepted','reviewed_at'=>now()->subMinute(),'published_at'=>$stamp,'publication_verified_at'=>$stamp,
            'revision'=>1,'created_at'=>now(),'updated_at'=>now(),
        ];
        for($i=0;$i<250;$i++){
            foreach([1,2] as $_)$claims[]=$base+[
                'resource_id'=>$ids[$i],'kind'=>'license','maker_id'=>null,'label'=>'CI Scale License',
            ];
        }
        for($i=250;$i<500;$i++){
            $claims[]=$base+[
                'resource_id'=>$ids[$i],'kind'=>'creator','maker_id'=>null,'label'=>'CI Scale Creator',
            ];
        }
        for($i=500;$i<750;$i++){
            $claims[]=$base+[
                'resource_id'=>$ids[$i],'kind'=>'maker','maker_id'=>$makerIds[$i-500],'label'=>null,
            ];
        }
        foreach(array_chunk($claims,250) as $chunk)DB::table('resource_metadata_claims')->insert($chunk);
        // Keep 10,000 accepted claims outside the scoped 1,000-resource candidate set.
        // This forces the real optimizer to choose between the composite projection
        // index and scanning a materially larger claims table.
        $decoy=DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'metadata-scale-decoy','user_id'=>$owner->id,
            'title'=>'Synthetic metadata scale decoy','desc_md'=>'','desc_html'=>'',
            'content_type'=>'url','content_path'=>'https://example.invalid/decoy',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $decoyClaim=$base+[
            'resource_id'=>$decoy,'kind'=>'license','maker_id'=>null,'label'=>'CI Decoy License',
        ];
        for($i=0;$i<10;$i++)DB::table('resource_metadata_claims')->insert(array_fill(0,1000,$decoyClaim));
        $this->assertSame(11000,DB::table('resource_metadata_claims')->count());
        return ['owner'=>(int)$owner->id,'resources'=>$ids,'makers'=>$makerIds];
    }

    private function ids($response): array
    {
        return $response->assertOk()->viewData('resources')->getCollection()
            ->pluck('resid')->map(fn($id)=>(int)$id)->all();
    }

    public function test_exact_scale_budget_uses_one_indexed_projection_and_preserves_filters_pagination_and_revocation(): void
    {
        $fixture=$this->seedScale();
        $base='/resources/gfx/'.self::CATEGORY;
        $license=$base.'?view=list&sort=title&direction=asc&metadata_license=CI%20Scale%20License';
        $db=DB::connection();
        $db->flushQueryLog();$db->enableQueryLog();
        $started=hrtime(true);
        try {
            $first=$this->get($license)->assertOk()->assertDontSee('PRIVATE_SCALE_SOURCE')
                ->assertDontSee('PRIVATE_SCALE_EVIDENCE');
            $elapsedMs=(hrtime(true)-$started)/1_000_000;
            $queries=$db->getQueryLog();
        } finally {$db->disableQueryLog();$db->flushQueryLog();}
        $this->assertSame(250,$first->viewData('resources')->total());
        $expected=array_slice($fixture['resources'],0,250);
        $this->assertSame(array_slice($expected,0,25),$this->ids($first));
        $projection=array_values(array_filter($queries,fn($query)=>str_contains(strtolower($query['query']),'resource_metadata_claims')));
        $this->assertCount(1,$projection,'One batch projection query is required, never one query per resource.');
        $this->assertLessThanOrEqual(10,count($queries),'The enabled filter must remain within a bounded SQL query count.');
        $plan=DB::select('EXPLAIN '.$projection[0]['query'],$projection[0]['bindings']);
        $claimPlan=collect($plan)->first(fn($row)=>($row->table??null)==='claims');
        $this->assertNotNull($claimPlan,'Projection EXPLAIN must include the claims relation.');
        $this->assertSame('resource_metadata_projection',$claimPlan->key,'The bounded resource/status/kind index must serve the projection.');
        $this->assertSame('CI Scale License',$first->viewData('resources')->first()->resourceMetadata['license']);
        $first->assertSee('Synthetic metadata maker 001')->assertSee('Synthetic metadata maker 250');

        $pageTen=$this->get($license.'&page=10')->assertOk();
        $this->assertSame(250,$pageTen->viewData('resources')->total());
        $this->assertSame(array_slice($expected,225,25),$this->ids($pageTen));
        $grid=$this->get(str_replace('view=list','view=grid',$license))->assertOk();
        $this->assertSame($this->ids($first),$this->ids($grid));
        $this->assertSame(250,$grid->viewData('resources')->total());

        $creator=$this->get($base.'?metadata_creator=CI%20Scale%20Creator&sort=title&direction=asc')->assertOk();
        $this->assertSame(250,$creator->viewData('resources')->total());
        $this->assertSame(array_slice($fixture['resources'],250,25),$this->ids($creator));
        $makerId=$fixture['makers'][0];
        $maker=$this->get($base.'?metadata_maker='.$makerId.'&sort=title&direction=asc')->assertOk();
        $this->assertSame(1,$maker->viewData('resources')->total());
        $this->assertSame([$fixture['resources'][500]],$this->ids($maker));
        $unknown=$this->get($base.'?metadata_unknown_license=1&sort=title&direction=asc')->assertOk();
        $this->assertSame(750,$unknown->viewData('resources')->total());
        $this->assertSame(array_slice($fixture['resources'],250,25),$this->ids($unknown));

        $licenseClaimIds=DB::table('resource_metadata_claims')->where('resource_id',$fixture['resources'][0])
            ->orderBy('id')->pluck('id')->all();
        $this->assertCount(2,$licenseClaimIds);
        DB::table('resource_metadata_claims')->where('id',$licenseClaimIds[1])->update(['label'=>'Conflicting license']);
        $conflict=$this->get($license)->assertOk();
        $this->assertSame(249,$conflict->viewData('resources')->total());
        $this->assertSame(751,$this->get($base.'?metadata_unknown_license=1')->assertOk()->viewData('resources')->total());
        DB::table('resource_metadata_claims')->where('resource_id',$fixture['resources'][1])->update(['withdrawn_at'=>now()]);
        $withdrawn=$this->get($license)->assertOk();
        $this->assertSame(248,$withdrawn->viewData('resources')->total());

        DB::table('makers')->insert([
            'title'=>'Synthetic metadata maker 251','short'=>'','website_url'=>'',
            'user_id'=>$fixture['owner'],'created_at'=>now(),'updated_at'=>now(),
        ]);
        $overflow=$this->get($base.'?metadata_license=CI%20Scale%20License');
        $this->assertSame(503,$overflow->status());
        $this->assertStringNotContainsString('Synthetic metadata scale',$overflow->getContent());

        fwrite(STDOUT,json_encode([
            'RESOURCE_METADATA_SCALE'=>[
                'candidate_resources'=>1000,'accepted_claims_in_scope'=>1000,'unrelated_accepted_claims'=>10000,
                'total_claim_rows'=>11000,'maker_options'=>250,
                'projection_queries'=>count($projection),'total_queries'=>count($queries),
                'projection_index'=>$claimPlan->key,'projection_access_type'=>$claimPlan->type,
                'projection_estimated_rows'=>(int)$claimPlan->rows,'filter_request_ms'=>round($elapsedMs,1),
                'license_matches'=>250,'creator_matches'=>250,'single_maker_matches'=>1,
                'unknown_license_matches'=>750,'page_size'=>25,'list_grid_parity'=>true,
                'conflict_and_withdrawal_fail_closed'=>true,'maker_251_fails_closed'=>true,
            ],
        ],JSON_THROW_ON_ERROR)."\n");
    }
}
