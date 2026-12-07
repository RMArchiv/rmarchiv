<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Support\Facades\Artisan;

final class PrivacyOfflineInventoryTest extends TestCase
{
    public function test_normal_application_cannot_run_privileged_offline_inventory(): void
    {
        config(['session.driver'=>'database','cache.default'=>'file']);
        $this->assertFalse(\App\Support\OfflinePrivacyRuntime::configure($this->app));
        $this->assertSame('database',config('session.driver'));
        $this->assertSame('file',config('cache.default'));
        $exit = Artisan::call('privacy:offline-inventory', [
            '--expected-server' => str_repeat('a', 64),
            '--source-server' => str_repeat('b', 64),
            '--expected-revision' => str_repeat('c', 40),
            '--expected-table-list' => str_repeat('d', 64),
            '--writers-fenced' => true,
        ]);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Keep the copy quarantined', Artisan::output());
        $this->assertNull(config('database.connections.privacy_offline'));
    }
}
