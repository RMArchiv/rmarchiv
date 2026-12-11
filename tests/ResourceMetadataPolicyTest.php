<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceMetadataActorPrivacy;
use App\Services\ResourceMetadataProjection;
use App\Services\ResourceMetadataReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceMetadataPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function resource(int $owner): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$owner,'title'=>'Synthetic policy resource',
            'desc_md'=>'MIT or public domain? Unverified contributor text','desc_html'=>'',
            'content_type'=>'url','content_path'=>'https://example.invalid/fixture',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function input(string $kind,string $label): array
    {
        return ['kind'=>$kind,'label'=>$label,'source_label'=>'Private policy source',
            'source_url'=>'https://example.invalid/private','evidence'=>'PRIVATE_POLICY_EVIDENCE'];
    }

    public function test_legacy_accepted_claims_are_not_verified_publication(): void
    {
        config(['resource_metadata.read_enabled'=>true,'resource_metadata.write_enabled'=>true]);
        $owner=ArchiveFixtures::account('metadata-policy-owner','owner');
        $reviewer=ArchiveFixtures::account('metadata-policy-reviewer','admin');
        $resource=$this->resource($owner->id);
        $stamp=now();
        DB::table('resource_metadata_claims')->insert($this->input('license','UNVERIFIED_LEGACY_LICENSE')+[
            'resource_id'=>$resource,'recorded_by'=>$owner->id,'reviewed_by'=>$owner->id,
            'published_by'=>$owner->id,'status'=>'accepted','reviewed_at'=>now()->subMinute(),
            'published_at'=>$stamp,'created_at'=>$stamp,'updated_at'=>$stamp,
        ]);
        DB::table('resource_metadata_claims')->insert($this->input('creator','UNVERIFIED_LEGACY_CREATOR')+[
            'resource_id'=>$resource,'recorded_by'=>$owner->id,'reviewed_by'=>$reviewer->id,
            'published_by'=>$reviewer->id,'status'=>'accepted','reviewed_at'=>now()->subMinute(),
            'published_at'=>$stamp,'created_at'=>$stamp,'updated_at'=>$stamp,
        ]);
        $projection=app(ResourceMetadataProjection::class);
        $this->assertSame(ResourceMetadataProjection::unknown(),$projection->forIds([$resource])[$resource]);
        foreach (['/resources?view=list','/resources?view=grid','/resources/gfx/tiles/'.$resource] as $path)
            $this->get($path)->assertOk()->assertDontSee('UNVERIFIED_LEGACY_LICENSE')
                ->assertDontSee('UNVERIFIED_LEGACY_CREATOR')->assertDontSee('PRIVATE_POLICY_EVIDENCE');
        $this->assertSame(1,$this->get('/resources?metadata_unknown_license=1')->assertOk()->viewData('resources')->total());
        // Use the ordinary reviewed withdrawal path. No backfill or deletion of legacy claims.
        $review=app(ResourceMetadataReview::class);
        $claim=$review->submit($owner,$resource,$this->input('license','Verified synthetic terms'));
        $review->review($reviewer,$resource,$claim,1,true);
        $this->assertNull(DB::table('resource_metadata_claims')->find($claim)->publication_verified_at);
        $this->assertSame(ResourceMetadataProjection::unknown(),$projection->forIds([$resource])[$resource]);
        // Existing unverified legacy label cannot be published as a conflicting fact.
        // Explicitly withdraw the legacy claim via the service before publication.
        $legacy=DB::table('resource_metadata_claims')->where('label','UNVERIFIED_LEGACY_LICENSE')->sole();
        $review->withdraw($reviewer,$resource,(int)$legacy->id,(int)$legacy->revision,'Unverified historical label');
        $review->publish($reviewer,$resource,$claim,2);
        $row=DB::table('resource_metadata_claims')->find($claim);
        $this->assertNotNull($row->publication_verified_at);
        $this->assertSame($row->published_at,$row->publication_verified_at);
        $this->assertSame('Verified synthetic terms',$projection->forIds([$resource])[$resource]['license']);
        $this->assertNull($projection->forIds([$resource])[$resource]['creator']);
        $this->get('/resources/gfx/tiles/'.$resource)->assertOk()->assertSee('Verified synthetic terms')
            ->assertDontSee('Private policy source')->assertDontSee('PRIVATE_POLICY_EVIDENCE')->assertDontSee('UNVERIFIED_LEGACY_CREATOR');
        $corrupt=$review->submit($owner,$resource,$this->input('creator','Malformed evidence candidate'));
        $review->review($reviewer,$resource,$corrupt,1,true);
        DB::table('resource_metadata_claims')->where('id',$corrupt)->update(['evidence'=>'']);
        $snapshot=(array)DB::table('resource_metadata_claims')->find($corrupt);
        try {
            $review->publish($reviewer,$resource,$corrupt,2);
            $this->fail('Invalid stored evidence must never receive publication proof.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            $this->assertSame(409,$error->getStatusCode());
        }
        $this->assertSame($snapshot,(array)DB::table('resource_metadata_claims')->find($corrupt));
        $this->assertNull($projection->forIds([$resource])[$resource]['creator']);
    }

    public function test_pseudonymization_preserves_revision_evidence_and_foreign_attribution(): void
    {
        $owner=ArchiveFixtures::account('metadata-privacy-owner','owner');
        $reviewer=ArchiveFixtures::account('metadata-privacy-reviewer','admin');
        $resource=$this->resource($reviewer->id);
        $stamp='2020-01-01 10:00:00';
        $id=DB::table('resource_metadata_claims')->insertGetId($this->input('license','Synthetic retained terms')+[
            'resource_id'=>$resource,'recorded_by'=>$owner->id,'reviewed_by'=>$reviewer->id,
            'published_by'=>$reviewer->id,'withdrawn_by'=>$owner->id,'status'=>'withdrawn',
            'reviewed_at'=>$stamp,'published_at'=>$stamp,'publication_verified_at'=>$stamp,
            'withdrawn_at'=>$stamp,'withdrawn_from_status'=>'accepted','withdrawal_reason'=>'Synthetic correction',
            'revision'=>9,'created_at'=>$stamp,'updated_at'=>$stamp,
        ]);
        $other=DB::table('resource_metadata_claims')->insertGetId($this->input('creator','Synthetic other claim')+[
            'resource_id'=>$resource,'recorded_by'=>$reviewer->id,'reviewed_by'=>$owner->id,
            'published_by'=>$owner->id,'status'=>'accepted','reviewed_at'=>$stamp,'published_at'=>$stamp,
            'publication_verified_at'=>$stamp,'revision'=>3,'created_at'=>$stamp,'updated_at'=>$stamp,
        ]);
        $privacy=app(ResourceMetadataActorPrivacy::class);$db=DB::connection();
        $pseudonym=$privacy->pseudonym((int)$owner->id);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/',$pseudonym);
        $this->assertNotSame($pseudonym,$privacy->pseudonym((int)$reviewer->id));
        $before=(array)DB::table('resource_metadata_claims')->find($id);
        $otherBefore=(array)DB::table('resource_metadata_claims')->find($other);
        $migration=DB::table('migrations')->where('migration',ResourceMetadataActorPrivacy::MIGRATION)->sole();
        DB::table('migrations')->where('id',$migration->id)->delete();
        try {
            try {
                app(\App\Services\DatabaseErasureJournal::class)->requireTransactionalScope('account',$db);
                $this->fail('Partial attribution schema must block account erasure before mutation.');
            } catch (\RuntimeException $error) {
                $this->assertSame('Metadata attribution schema requires review.',$error->getMessage());
            }
            $privacy->pseudonymize((int)$owner->id,$db);
            $this->fail('Partial schema must block metadata attribution changes.');
        } catch (\RuntimeException) {
            $this->assertSame($before,(array)DB::table('resource_metadata_claims')->find($id));
            $this->assertSame($otherBefore,(array)DB::table('resource_metadata_claims')->find($other));
        } finally {DB::table('migrations')->insert((array)$migration);}
        $this->assertSame(4,$db->transaction(fn()=>$privacy->pseudonymize((int)$owner->id,$db)));
        $expected=array_replace($before,['recorded_by'=>null,'recorded_by_pseudonym'=>$pseudonym,
            'withdrawn_by'=>null,'withdrawn_by_pseudonym'=>$pseudonym]);
        $otherExpected=array_replace($otherBefore,['reviewed_by'=>null,'reviewed_by_pseudonym'=>$pseudonym,
            'published_by'=>null,'published_by_pseudonym'=>$pseudonym]);
        $this->assertSame($expected,(array)DB::table('resource_metadata_claims')->find($id));
        $this->assertSame($otherExpected,(array)DB::table('resource_metadata_claims')->find($other));
        $this->assertSame(0,$db->transaction(fn()=>$privacy->pseudonymize((int)$owner->id,$db)));
        config(['resource_metadata.read_enabled'=>true]);
        $this->get('/resources/gfx/tiles/'.$resource)->assertOk()->assertSee('Synthetic other claim')
            ->assertDontSee('Synthetic retained terms')->assertDontSee($pseudonym)->assertDontSee('PRIVATE_POLICY_EVIDENCE');
    }
}
