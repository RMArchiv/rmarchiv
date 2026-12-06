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
