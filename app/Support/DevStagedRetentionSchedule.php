<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\StagedRetentionReceipt;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;
use RuntimeException;

/** Dedicated DEV scheduler mode, never run unrelated application maintenance. */
final class DevStagedRetentionSchedule
{
    public const FLAG = 'RMARCHIV_DEV_STAGED_RETENTION_ONLY';

    public static function register(Schedule $schedule): void
    {
        self::assertContext();
        $schedule->command('security:staged-uploads --apply --scheduled')
            ->everyMinute()->timezone('UTC')->withoutOverlapping(60)
            ->when(function (): bool {
                self::assertContext();
                $now = CarbonImmutable::now('UTC');
                if (!self::due($now, app(StagedRetentionReceipt::class)->read())) return false;
                self::assertDatabase();
                return true;
            });
    }

    private static function assertContext(): void
    {
        if (getenv(self::FLAG) !== '1' || !app()->runningInConsole()
            || app()->environment('testing', 'production')
            || InternalQaCommandEnvironment::refusal() !== null
            || config('app.url') !== 'https://dev.rmarchiv.de'
            || config('app.debug') !== false || config('database.default') !== 'mysql'
            || !preg_match('/\A[a-f0-9]{12}\z/', (string) getenv('RMARCHIV_DEV_RETENTION_DB_HOSTNAME'))
            || !filter_var(getenv('RMARCHIV_DEV_RETENTION_DB_ADDRESS'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            throw new RuntimeException('Dedicated staged retention requires pinned DEV context.');
        }
    }

    private static function assertDatabase(): void
    {
        $host = config('database.connections.mysql.host');
        $address = getenv('RMARCHIV_DEV_RETENTION_DB_ADDRESS');
        $resolved = is_string($host) ? gethostbynamel($host) : false;
        if ($resolved !== [$address]
            || (DB::selectOne('SELECT @@hostname AS server_name')->server_name ?? null)
                !== getenv('RMARCHIV_DEV_RETENTION_DB_HOSTNAME')) {
            throw new RuntimeException('Dedicated staged retention database identity mismatch.');
        }
    }

    /** At most one recorded attempt per daily slot, with same-day catch-up. */
    public static function due(CarbonImmutable $now, ?array $last): bool
    {
        $now = $now->utc();
        $slot = $now->startOfDay()->setTime(3, 30);
        if ($now->lt($slot)) return false;
        if ($last === null) return true;
        $finished = CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $last['finished_at_utc'], 'UTC');
        if (!$finished || $finished->format('Y-m-d\TH:i:s\Z') !== $last['finished_at_utc'] || $finished->gt($now)) {
            throw new RuntimeException('Invalid staged retention receipt time.');
        }
        // A failed receipt is an operator-visible failure, not an automatic
        // repeated cleanup. The next daily slot is eligible again.
        return $finished->lt($slot);
    }
}
