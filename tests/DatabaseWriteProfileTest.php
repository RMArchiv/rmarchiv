<?php

declare(strict_types=1);

namespace Tests;

use App\Services\DatabaseWriteProfile;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DatabaseWriteProfileTest extends TestCase
{
    public function test_profile_uses_only_fixed_aggregate_selects_and_reports_indexes(): void
    {
        // Forward-only security migrations must never be rolled back by test cleanup.
        $this->artisan('migrate:fresh')->assertSuccessful();
        RefreshDatabaseState::$migrated = false;
        $db = DB::connection('mysql');
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $result = app(DatabaseWriteProfile::class)->capture($db);
            $queries = $db->getQueryLog();
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
        $this->assertCount(6, $queries);
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^SELECT /i', $query['query']);
            $this->assertDoesNotMatchRegularExpression('/FROM `?(games|sessions)`?\b/i', $query['query']);
        }
        $this->assertSame(['games', 'sessions'], array_keys($result['tables']));
        foreach ($result['tables'] as $table) {
            $this->assertSame('InnoDB', $table['engine']);
            $this->assertTrue($table['id_indexed']);
        }
        $this->assertFalse($result['tables']['sessions']['last_activity_indexed']);
        $this->assertFalse($result['tables']['sessions']['user_id_indexed']);
        $this->assertIsInt($result['durability']['innodb_flush_log_at_trx_commit']);
        $this->assertIsBool($result['durability']['log_bin']);
        $this->assertMatchesRegularExpression('/^\d+$/', $result['counters']['UPTIME']);
        $this->assertSame('server-wide counters, current schema table metadata', $result['scope']);
        $this->assertSame(['observed_at','scope','durability','counters','tables'], array_keys($result));
    }

    public function test_profile_refuses_open_transactions(): void
    {
        $db = DB::connection('mysql');
        $db->beginTransaction();
        try {
            $this->expectException(RuntimeException::class);
            app(DatabaseWriteProfile::class)->capture($db);
        } finally {
            $db->rollBack();
        }
    }

    public function test_command_refuses_testing_even_with_explicit_address_and_hostname(): void
    {
        $this->artisan('performance:db-write-profile', ['--expected-address'=>'127.0.0.1','--expected-hostname'=>'fixture'])
            ->expectsOutput('Database write profile refused or failed at context.')->assertFailed();
    }
}
