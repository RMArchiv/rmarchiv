<?php

declare(strict_types=1);

namespace Tests;

use App\Support\DevRestoreRehearsalTarget;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

final class DevRestoreRehearsalTest extends TestCase
{
    private function rows(): array
    {
        $rows=[];
        foreach (['catalog','erased','preserved','deleted'] as $i=>$role) {
            $name='rmarchiv-restore-abcdef123456-'.$role;
            $rows[]=(object)['id'=>$i+1,'name'=>$name,'email'=>$name.'@example.invalid'];
        }
        return $rows;
    }

    public function test_exact_reserved_accounts_and_post_deletion_set_are_accepted(): void
    {
        $rows=$this->rows();
        $this->assertSame(['catalog'=>1,'deleted'=>4,'erased'=>2,'preserved'=>3],
            DevRestoreRehearsalTarget::syntheticIdentities($rows,'rmarchiv_restore_abcdef123456'));
        array_pop($rows);
        $this->assertSame(['catalog'=>1,'erased'=>2,'preserved'=>3],
            DevRestoreRehearsalTarget::syntheticIdentities($rows,'rmarchiv_restore_abcdef123456'));
    }

    public function test_extra_unknown_or_incomplete_accounts_are_rejected(): void
    {
        $valid=$this->rows();
        $unknown=clone $valid[3];$unknown->email='not-a-fixture@example.invalid';
        $duplicate=clone $valid[0];$duplicate->id=5;
        $wrongId=clone $valid[3];$wrongId->id=1;
        foreach ([[$valid[0],$valid[1],$valid[2],$unknown],
            [...$valid,$duplicate],[$valid[0],$valid[1],$valid[2],$wrongId],
            [$valid[0],$valid[2],$valid[3]],[]] as $rows) {
            try {
                DevRestoreRehearsalTarget::syntheticIdentities($rows,'rmarchiv_restore_abcdef123456');
                $this->fail('Invalid synthetic identity set accepted.');
            } catch (RuntimeException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
        $this->expectException(RuntimeException::class);
        DevRestoreRehearsalTarget::syntheticIdentities($valid,'rmarchiv_restore_abcdef654321');
    }

    public function test_inventory_never_accepts_ambiguous_or_unpinned_mode(): void
    {
        foreach ([
            ['--capture-source'=>true,'--expected-inventory'=>str_repeat('a',64),'--writers-fenced'=>true],
            ['--writers-fenced'=>true],
            ['--capture-source'=>true],
            ['--expected-inventory'=>'invalid','--writers-fenced'=>true],
        ] as $options) {
            $this->assertSame(1,Artisan::call('privacy:restore-inventory',$options));
            $this->assertStringContainsString('Keep the restore quarantined',Artisan::output());
        }
    }

    public function test_normal_app_cannot_provision_or_prepare_a_named_clone(): void
    {
        foreach (['provision','prepare','erase','verify'] as $phase) {
            $this->assertSame(1,Artisan::call('privacy:restore-fixture',[
                'phase'=>$phase,'directory'=>sys_get_temp_dir(),
                '--expected-database'=>'rmarchiv_restore_abcdef123456',
                '--expected-revision'=>str_repeat('a',40),
            ]));
            $this->assertStringContainsString('refused or failed at context',Artisan::output());
        }
    }
}
