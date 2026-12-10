<?php

declare(strict_types=1);

namespace Tests;

use App\Support\DevStagedRetentionSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use RuntimeException;

final class DevStagedRetentionScheduleTest extends TestCase
{
    public function test_daily_slot_and_same_day_catchup_never_repeat_recorded_attempt(): void
    {
        $time = fn (string $stamp) => CarbonImmutable::parse($stamp, 'UTC');
        $receipt = fn (string $stamp, bool $success = true) => ['finished_at_utc' => $stamp, 'success' => $success];
        $this->assertFalse(DevStagedRetentionSchedule::due($time('2026-12-10 03:29:59'), null));
        $this->assertTrue(DevStagedRetentionSchedule::due($time('2026-12-10 03:30:00'), null));
        $this->assertTrue(DevStagedRetentionSchedule::due($time('2026-12-10 03:55:00'), null));
        $this->assertTrue(DevStagedRetentionSchedule::due($time('2026-12-10 03:55:00'), $receipt('2026-12-09T03:30:01Z')));
        $this->assertFalse(DevStagedRetentionSchedule::due($time('2026-12-10 04:00:00'), $receipt('2026-12-10T03:55:00Z')));
        $this->assertFalse(DevStagedRetentionSchedule::due($time('2026-12-10 04:00:00'), $receipt('2026-12-10T03:55:00Z', false)));
        $this->assertFalse(DevStagedRetentionSchedule::due($time('2026-12-11 03:29:59'), $receipt('2026-12-10T03:55:00Z')));
        $this->assertTrue(DevStagedRetentionSchedule::due($time('2026-12-11 03:30:00'), $receipt('2026-12-10T03:55:00Z')));
        $this->expectException(RuntimeException::class);
        DevStagedRetentionSchedule::due($time('2026-12-10 04:00:00'), $receipt('2026-12-11T03:55:00Z'));
    }

    public function test_dedicated_registration_fails_closed_in_test_environment(): void
    {
        $schedule = new Schedule();
        try {
            DevStagedRetentionSchedule::register($schedule);
            $this->fail('Invalid runtime was accepted');
        } catch (RuntimeException $e) {
            $this->assertSame('Dedicated staged retention requires pinned DEV context.', $e->getMessage());
        }
        $this->assertCount(0, $schedule->events());
    }
}
