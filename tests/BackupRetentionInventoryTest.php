<?php

declare(strict_types=1);

namespace Tests;

use App\Services\BackupRetentionInventory;
use InvalidArgumentException;

final class BackupRetentionInventoryTest extends TestCase
{
    private const NOW = 1800000000;
    private const DAY = 86400;

    private function copy(string $id, string $target, int $age, string $state = 'present'): array
    {
        $created = self::NOW - $age*self::DAY;
        return ['id'=>$id,'target'=>$target,'created_at'=>$created,'encrypted'=>true,'restricted_access'=>true,
            'state'=>$state,'deleted_at'=>$state==='deleted'?$created+30*self::DAY:null,
            'verified_at'=>$state==='deleted'?$created+30*self::DAY:null];
    }

    private function targets(): array
    {
        return array_map(fn($target)=>['target'=>$target,'complete'=>true,'as_of'=>self::NOW], ['db','storage','offsite']);
    }

    public function test_r1_rolls_at_exact_30_day_boundary_and_only_assesses_declared_inventory(): void
    {
        $service = app(BackupRetentionInventory::class);
        $recent = $this->copy('db-1','db',30);
        $recent['created_at']++;
        $copies = [$recent,$this->copy('storage-1','storage',1),$this->copy('offsite-1','offsite',31,'deleted')];
        $receipt = $service->assess(['db','storage','offsite'],$this->targets(),$copies,self::NOW);
        $this->assertTrue($receipt['declared_inventory_pass']);
        $this->assertFalse($receipt['actual_inventory_verified']);
        $this->assertFalse($receipt['cleanup_authorized']);
        $this->assertSame(2,$receipt['present']);
        $this->assertSame(1,$receipt['deleted']);
        $copies[0]['created_at']--;
        $receipt = $service->assess(['db','storage','offsite'],$this->targets(),$copies,self::NOW);
        $this->assertFalse($receipt['declared_inventory_pass']);
        $this->assertSame(1,$receipt['violations']['expired_present']);
    }

    public function test_r1_reports_missing_copy_coverage_encryption_access_and_late_or_unverified_deletion(): void
    {
        $targets = $this->targets();
        array_pop($targets);
        $copy = $this->copy('offsite-1','offsite',32,'deleted');
        $copy['encrypted'] = false;
        $copy['restricted_access'] = false;
        $copy['deleted_at']++;
        $copy['verified_at'] = null;
        $receipt = app(BackupRetentionInventory::class)->assess(['db','storage','offsite'],$targets,[$copy],self::NOW);
        $this->assertFalse($receipt['declared_inventory_pass']);
        $this->assertSame(['coverage'=>1,'encryption'=>1,'access'=>1,'expired_present'=>0,'late_deletion'=>1,'unverified_deletion'=>1],$receipt['violations']);
        $this->assertFalse($receipt['cleanup_authorized']);
    }

    private function manifest(array $overrides=[]): string
    {
        return json_encode(array_replace([
            'version'=>1,'as_of'=>self::NOW,
            'expected_targets'=>['db','storage','offsite'],
            'attestations'=>$this->targets(),
            'copies'=>[$this->copy('db-1','db',1),$this->copy('storage-1','storage',1),
                $this->copy('offsite-1','offsite',31,'deleted')],
        ],$overrides),JSON_THROW_ON_ERROR);
    }

    private function targetsPin(): string
    {
        return hash('sha256',"db\noffsite\nstorage\n");
    }

    public function test_pinned_current_manifest_has_only_declared_assessment_authority(): void
    {
        $service=app(BackupRetentionInventory::class);
        $bytes=$this->manifest();
        $receipt=$service->assessManifest($bytes,hash('sha256',$bytes),$this->targetsPin(),self::NOW+300);
        $this->assertTrue($receipt['declared_inventory_pass']);
        $this->assertFalse($receipt['actual_inventory_verified']);
        $this->assertFalse($receipt['cleanup_authorized']);
        $this->assertSame(3,$receipt['declared_targets']);
        $this->assertSame(self::NOW,$receipt['as_of']);
        $missing=$this->targets();array_pop($missing);
        $bytes=$this->manifest(['attestations'=>$missing]);
        $receipt=$service->assessManifest($bytes,hash('sha256',$bytes),$this->targetsPin(),self::NOW);
        $this->assertFalse($receipt['declared_inventory_pass']);
        $this->assertSame(1,$receipt['violations']['coverage']);
        $this->assertFalse($receipt['cleanup_authorized']);
    }

    public function test_manifest_rejects_wrong_pins_missing_target_and_stale_or_future_observation(): void
    {
        $service=app(BackupRetentionInventory::class);
        $bytes=$this->manifest();
        $omitted=$this->manifest(['expected_targets'=>['db','storage']]);
        $duplicate=$this->manifest(['expected_targets'=>['db','storage','offsite','db']]);
        foreach ([
            [$bytes,str_repeat('f',64),$this->targetsPin(),self::NOW],
            [$bytes,hash('sha256',$bytes),str_repeat('f',64),self::NOW],
            [$bytes,hash('sha256',$bytes),$this->targetsPin(),self::NOW+301],
            [$bytes,hash('sha256',$bytes),$this->targetsPin(),self::NOW-1],
            [$omitted,hash('sha256',$omitted),$this->targetsPin(),self::NOW],
            [$duplicate,hash('sha256',$duplicate),$this->targetsPin(),self::NOW],
            ['{',hash('sha256','{'),$this->targetsPin(),self::NOW],
        ] as $args) {
            try {
                $service->assessManifest(...$args);
                $this->fail('Invalid R1 manifest accepted.');
            } catch (InvalidArgumentException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
    }

    private function operatorManifest(array $copies, ?array $targets = null, int $version = 2): array
    {
        $targets ??= BackupRetentionInventory::OPERATOR_TARGETS;
        $bytes = json_encode([
            'version'=>$version,'as_of'=>self::NOW,'expected_targets'=>$targets,
            'attestations'=>array_map(fn($target)=>['target'=>$target,'complete'=>true,'as_of'=>self::NOW],$targets),
            'copies'=>$copies,
        ],JSON_THROW_ON_ERROR);
        sort($targets,SORT_STRING);
        return [$bytes,hash('sha256',$bytes),hash('sha256',implode("\n",$targets)."\n"),self::NOW];
    }

    private function operatorCopy(string $id,string $target,int $age=1,string $state='present'): array
    {
        return $this->copy($id,$target,$age,$state) + [
            'bytes'=>4096,'expected_sha256'=>str_repeat('a',64),'observed_sha256'=>str_repeat('a',64),
            'hash_verified_at'=>$state==='present'?self::NOW:self::NOW-86400,
            'deletion_evidence_sha256'=>$state==='deleted'?str_repeat('b',64):null,
        ];
    }

    public function test_operator_inventory_requires_both_hosts_and_verified_hashes(): void
    {
        $service=app(BackupRetentionInventory::class);
        $copies=[$this->operatorCopy('local-1','rmarchiv-local'),
            $this->operatorCopy('remote-1','rmarchiv-second-root'),
            $this->operatorCopy('remote-old','rmarchiv-second-root',31,'deleted')];
        $receipt=$service->assessManifest(...$this->operatorManifest($copies));
        $this->assertTrue($receipt['declared_inventory_pass']);
        $this->assertSame(2,$receipt['evidence_version']);
        $this->assertFalse($receipt['actual_inventory_verified']);
        $this->assertFalse($receipt['cleanup_authorized']);
        $copies[1]['observed_sha256']=str_repeat('f',64);
        $copies[2]['deletion_evidence_sha256']=null;
        $receipt=$service->assessManifest(...$this->operatorManifest($copies));
        $this->assertFalse($receipt['declared_inventory_pass']);
        $this->assertSame(1,$receipt['violations']['checksum_mismatch']);
        $this->assertSame(1,$receipt['violations']['missing_deletion_receipt']);
        $this->assertSame(1,$receipt['violations']['missing_present_backup']);
        $copies[1]['observed_sha256']=null;
        $copies[1]['hash_verified_at']=null;
        $receipt=$service->assessManifest(...$this->operatorManifest($copies));
        $this->assertSame(1,$receipt['violations']['unverified_checksum']);
    }

    public function test_operator_inventory_rejects_missing_host_and_legacy_evidence(): void
    {
        $service=app(BackupRetentionInventory::class);
        foreach ([
            $this->operatorManifest([],['rmarchiv-local']),
            $this->operatorManifest([],['rmarchiv-local','rmarchiv-second-root','extra']),
            $this->operatorManifest([],BackupRetentionInventory::OPERATOR_TARGETS,1),
        ] as $args) {
            try {
                $service->assessManifest(...$args);
                $this->fail('Invalid operator coverage accepted.');
            } catch (InvalidArgumentException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
        $receipt=$service->assessManifest(...$this->operatorManifest([$this->operatorCopy('local-1','rmarchiv-local')]));
        $this->assertFalse($receipt['declared_inventory_pass']);
        $this->assertSame(1,$receipt['violations']['missing_present_backup']);
    }

    public function test_normal_application_cannot_read_private_retention_manifest(): void
    {
        $this->assertSame(1,\Illuminate\Support\Facades\Artisan::call('privacy:retention-assess',[
            'manifest'=>'/nonexistent/retention-inventory.json',
            '--expected-sha256'=>str_repeat('a',64),
            '--expected-targets-sha256'=>str_repeat('b',64),
            '--expected-revision'=>str_repeat('c',40),
        ]));
        $this->assertStringContainsString('No backup access or cleanup authorized',\Illuminate\Support\Facades\Artisan::output());
    }

    public function test_r1_rejects_duplicate_copy_identifiers(): void
    {
        $copy = $this->copy('db-1','db',1);
        $this->expectException(InvalidArgumentException::class);
        app(BackupRetentionInventory::class)->assess(['db','storage','offsite'],$this->targets(),[$copy,$copy],self::NOW);
    }

    public function test_r1_rejects_unexpected_target_and_never_activates_cleanup(): void
    {
        $this->assertFalse(config('privacy_recovery.activation_enabled'));
        $this->expectException(InvalidArgumentException::class);
        app(BackupRetentionInventory::class)->assess(['db','storage','offsite'],$this->targets(),[$this->copy('x','unknown',1)],self::NOW);
    }
}
