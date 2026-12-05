<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ArchiveCapacityProbe;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

final class ArchiveCapacityHealthTest extends TestCase
{
    private function measurement(int $freeMiB, int $totalMiB): array
    {
        return ['free_bytes' => $freeMiB * 1048576, 'total_bytes' => $totalMiB * 1048576];
    }

    private function check(array $measurements, int $expected): array
    {
        $probe = $this->mock(ArchiveCapacityProbe::class);
        foreach ($measurements as $name => $value) {
            $expectation = $probe->shouldReceive($name)->once();
            if ($value instanceof \Throwable) $expectation->andThrow($value);
            else $expectation->andReturn($value);
        }
        self::assertSame($expected, Artisan::call('archive:capacity-health'));
        $result = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($expected, $result['exit_code']);
        return $result;
    }

    public function test_ok_warn_and_critical_across_independent_filesystems(): void
    {
        $ok = $this->measurement(5000, 10000);
        $result = $this->check(['database'=>$ok,'storage'=>$ok,'archive'=>$ok], 0);
        self::assertSame('ok', $result['state']);
        self::assertSame(50, $result['measurements']['database']['free_percent']);
        self::assertSame(2048 * 1048576, $result['measurements']['database']['warn_bytes']);

        // Exact byte boundary (DB) and percent boundary (archive).
        $result = $this->check(['database'=>$this->measurement(2048,10000),
            'storage'=>$ok,'archive'=>$this->measurement(3000,30000)],1);
        self::assertSame('warning',$result['measurements']['database']['state']);
        self::assertSame('warning',$result['measurements']['archive']['state']);
        self::assertSame('ok',$result['measurements']['storage']['state']);

        $result = $this->check(['database'=>$this->measurement(512,1000),
            'storage'=>$this->measurement(5000,100000),'archive'=>$ok],2);
        self::assertSame('critical',$result['state']);
        self::assertSame('critical',$result['measurements']['database']['state']);
        self::assertSame('critical',$result['measurements']['storage']['state']);

        $result = $this->check(['database'=>$ok,'storage'=>$ok,'archive'=>$this->measurement(0,10000)],2);
        self::assertSame('critical',$result['measurements']['archive']['state']);
        self::assertSame(0,$result['measurements']['archive']['free_bytes']);
    }

    public function test_missing_invalid_or_exception_is_unknown_not_false_green(): void
    {
        $result = $this->check([
            'database'=>new \RuntimeException('private-connection-parameters'),
            'storage'=>$this->measurement(0,10000),
            'archive'=>['free_bytes'=>2,'total_bytes'=>1],
        ],3);
        self::assertSame('unknown',$result['state']);
        self::assertSame('unknown',$result['measurements']['database']['state']);
        self::assertSame('critical',$result['measurements']['storage']['state']);
        self::assertSame('unknown',$result['measurements']['archive']['state']);
        self::assertStringNotContainsString('private-connection-parameters',Artisan::output());
        $result = $this->check(['database'=>null,'storage'=>null,'archive'=>null],3);
        self::assertSame('unknown',$result['measurements']['database']['state']);
    }

    public function test_invalid_config_rejects_before_any_probe(): void
    {
        $probe=$this->mock(ArchiveCapacityProbe::class);
        $probe->shouldNotReceive('database');
        $probe->shouldNotReceive('storage');
        $probe->shouldNotReceive('archive');
        foreach ([
            'health_db_warn_mib'=>0,
            'health_db_critical_mib'=>2048,
            'health_storage_critical_mib'=>1024,
            'health_warn_percent'=>'bad',
            'health_critical_percent'=>10,
        ] as $key=>$value) {
            $old=config('preservation.'.$key);
            config(['preservation.'.$key=>$value]);
            self::assertSame(3,Artisan::call('archive:capacity-health'));
            self::assertSame('invalid_thresholds',json_decode(Artisan::output(),true)['reason']);
            config(['preservation.'.$key=>$old]);
        }
    }

    public function test_only_exact_unique_read_only_mount_qualifies(): void
    {
        $valid='91 30 9:3 /probe /run/rmarchiv-db-space ro,relatime - ext4 /dev/md3 rw';
        self::assertTrue(ArchiveCapacityProbe::readOnlyMount($valid));
        self::assertFalse(ArchiveCapacityProbe::readOnlyMount(str_replace('ro,relatime','rw,relatime',$valid)));
        self::assertFalse(ArchiveCapacityProbe::readOnlyMount(str_replace('/run/rmarchiv-db-space','/run/rmarchiv-db-space-other',$valid)));
        self::assertFalse(ArchiveCapacityProbe::readOnlyMount($valid."\n".$valid));
        self::assertFalse(ArchiveCapacityProbe::readOnlyMount(''));
    }

    public function test_real_local_probe_and_unconfigured_db_do_not_report_healthy(): void
    {
        Storage::disk('local')->makeDirectory('games');
        config(['preservation.health_db_hostname'=>null,'preservation.health_db_datadir'=>null,'preservation.health_db_device'=>null]);
        $probe=app(ArchiveCapacityProbe::class);
        self::assertNull($probe->database());
        foreach ([$probe->storage(),$probe->archive()] as $measurement) {
            self::assertIsArray($measurement);
            self::assertGreaterThan(0,$measurement['total_bytes']);
            self::assertGreaterThanOrEqual(0,$measurement['free_bytes']);
            self::assertLessThanOrEqual($measurement['total_bytes'],$measurement['free_bytes']);
        }
        self::assertSame(3,Artisan::call('archive:capacity-health'));
        self::assertSame('unknown',json_decode(Artisan::output(),true)['measurements']['database']['state']);
    }
}
