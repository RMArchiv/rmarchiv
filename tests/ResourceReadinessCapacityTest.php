<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceReadinessCapacityTest extends TestCase
{
    use RefreshDatabase;

    private const LIMIT=100000;
    private const MARKER='synthetic-resource-capacity-only';

    private function seedSyntheticRows(int $count): void
    {
        $owner=ArchiveFixtures::account('readiness-capacity-owner');
        $row=[
            'type'=>'gfx','cat'=>'tiles','user_id'=>$owner->id,
            'title'=>self::MARKER,'desc_md'=>'','desc_html'=>'',
            'content_type'=>'fixture','content_path'=>self::MARKER,
            'created_at'=>'2026-01-01 00:00:00','updated_at'=>'2026-01-01 00:00:00',
        ];
        for($offset=0;$offset<$count;$offset+=1000){
            $size=min(1000,$count-$offset);
            DB::table('resources')->insert(array_fill(0,$size,$row));
        }
    }

    public function test_exact_100000_row_inventory_succeeds_and_100001_fails_closed_without_partial_output(): void
    {
        $this->seedSyntheticRows(self::LIMIT);
        $this->assertSame(self::LIMIT,DB::table('resources')->count());

        $started=hrtime(true);
        $this->assertSame(0,Artisan::call('qa:resource-library-readiness'));
        $elapsedMs=(hrtime(true)-$started)/1_000_000;
        $output=Artisan::output();
        $this->assertStringNotContainsString(self::MARKER,$output);
        $report=json_decode($output,true,8,JSON_THROW_ON_ERROR);
        $this->assertSame([
            'total'=>self::LIMIT,'linkable'=>self::LIMIT,'unaddressable'=>0,
            'external_http'=>0,'external_invalid'=>0,'local_canonical_path'=>0,
            'local_invalid_path'=>0,'unknown_content_type'=>self::LIMIT,
        ],$report['catalog']);
        $this->assertFalse($report['release_authorized']);
        $this->assertTrue($report['rights_review_required']);
        $this->assertFalse($report['file_bytes_checked']);
        $this->assertArrayNotHasKey('local_file_metadata',$report);

        DB::table('resources')->insert([
            'type'=>'gfx','cat'=>'tiles','user_id'=>DB::table('resources')->value('user_id'),
            'title'=>self::MARKER,'desc_md'=>'','desc_html'=>'','content_type'=>'fixture',
            'content_path'=>self::MARKER,'created_at'=>'2026-01-01 00:00:00',
            'updated_at'=>'2026-01-01 00:00:00',
        ]);
        $this->assertSame(self::LIMIT+1,DB::table('resources')->count());
        $this->assertSame(1,Artisan::call('qa:resource-library-readiness'));
        $refused=Artisan::output();
        $this->assertSame("Resource library inventory refused or failed. No activation authorized.\n",$refused);
        $this->assertStringNotContainsString(self::MARKER,$refused);
        $this->assertStringNotContainsString('"catalog"',$refused);

        // A broad timing guard is not a performance benchmark. The measured value
        // is emitted by PHPUnit output for CI comparison without a flaky threshold.
        fwrite(STDOUT,sprintf("RESOURCE_READINESS_100K_MS=%.1f\n",$elapsedMs));
    }
}
