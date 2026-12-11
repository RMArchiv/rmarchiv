<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';
        $app->afterBootstrapping(\Illuminate\Foundation\Bootstrap\LoadConfiguration::class, static function ($app): void {
            $app['config']->set([
                'app.debug' => false,
                'session.driver' => 'array',
                'session.domain' => null,
                'cache.default' => 'array',
                'mail.default' => 'array',
                'mail.mailers.array' => ['transport' => 'array'],
                'nightwatch.enabled' => false,
                'debugbar.enabled' => false,
                'oidc.enabled' => false,
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        // Second guard checks effective configuration before RefreshDatabase can run.
        if (!$app->environment('testing') || config('database.default') !== 'mysql') {
            throw new RuntimeException('Unexpected application or database environment.');
        }
        foreach (['mysql', 'tracker', 'testing'] as $name) {
            $connection = config('database.connections.'.$name);
            if (($connection['database'] ?? null) !== 'rmarchiv_test'
                || ($connection['username'] ?? null) !== 'rmarchiv_test'
                || !in_array($connection['host'] ?? null, ['127.0.0.1', 'rmarchiv-test-db'], true)) {
                throw new RuntimeException('Unsafe effective database connection: '.$name);
            }
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Storage::fake('local');
        Storage::fake('qa_resource_fixtures');
        Storage::fake('message_attachments');
        Storage::fake('content_attachments');
        Storage::fake('legacy_uploads');
        Storage::fake('staged_uploads');
        Storage::fake('staged_retention_receipts');
        Storage::fake('player_read_locks');
        Storage::fake('rar_candidates');
    }
}
