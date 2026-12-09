<?php

declare(strict_types=1);

namespace Tests;

final class DevBackupProfileCommandTest extends TestCase
{
    public function test_enable_is_refused_outside_the_exact_live_dev_context(): void
    {
        // Even a DEV URL alone cannot authorize a change to any environment file.
        config(['app.url'=>'https://dev.rmarchiv.de','app.debug'=>false,'database.default'=>'mysql']);
        foreach ([['--enable'=>true],['--grant'=>'fixture-target'],['--revoke'=>'fixture-target']] as $operation) {
            $this->artisan('security:dev-backup-profile',[
                '--expected-address'=>'127.0.0.1','--expected-hostname'=>'fixture',
            ]+$operation)->expectsOutput('DEV Backup profile operation refused or failed. Verify state without displaying configuration.')
                ->assertFailed();
        }
    }
}
