<?php

declare(strict_types=1);

namespace Tests;

use App\Console\Commands\BackfillArchiveFixity;
use App\Services\ArchiveFixity;
use App\Services\ArchiveFixityDiskSpace;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class RecurringArchiveFixityTest extends TestCase
{
    use RefreshDatabase;

    private function enable(): void
    {
        config([
            'preservation.fixity_enabled' => true,
            'preservation.fixity_recurring_enabled' => true,
            'preservation.fixity_batch_size' => 20,
            'preservation.fixity_recurring_max_read_gib' => 4,
            'preservation.fixity_recurring_interval_days' => 30,
            'preservation.fixity_recurring_min_batch_minutes' => 5,
            'preservation.fixity_recurring_min_free_mib' => 64,
        ]);
        Queue::fake();
    }

    private function fixture(int $count): array
    {
        $owner = ArchiveFixtures::account('recurring-fixity-owner', 'owner');
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $id = ArchiveFixtures::game($owner)['file'];
            $name = 'games/recurring-fixture-'.$id.'.zip';
            if ($i !== 1) Storage::disk('local')->put($name, 'synthetic '.$id);
            DB::table('games_files')->where('id', $id)->update(['filename' => $name]);
            $ids[] = $id;
        }
        return $ids;
    }

    private function current(): object
    {
        return DB::table('archive_fixity_sweeps')->orderByDesc('id')->first();
    }

    public function test_default_off_and_configuration_and_schedule_guards(): void
    {
        $this->fixture(1);
        $this->artisan('archive:recurring-fixity')->assertSuccessful();
        $this->assertDatabaseCount('archive_fixity_sweeps', 0);
        $kernel = app(\Illuminate\Contracts\Console\Kernel::class);
        $registered = static function () use ($kernel): array {
            return array_values(array_filter($kernel->resolveConsoleSchedule()->events(),
                fn ($event) => str_contains((string) $event->command, 'archive:recurring-fixity')));
        };
        $this->assertCount(0, $registered());
        $this->enable();
        $events = $registered();
        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events[0]->expression);
        $this->assertSame('UTC', $events[0]->timezone);
        config(['preservation.fixity_enabled' => false]);
        $this->assertCount(0, $registered());
        $this->artisan('archive:recurring-fixity')->assertFailed();
        config(['preservation.fixity_enabled' => true]);
        foreach ([
            'fixity_batch_size' => 21,
            'fixity_recurring_max_read_gib' => 1,
            'fixity_recurring_interval_days' => 0,
            'fixity_recurring_min_batch_minutes' => 4,
            'fixity_recurring_min_free_mib' => 'bad',
        ] as $key => $invalid) {
            $original = config('preservation.'.$key);
            config(['preservation.'.$key => $invalid]);
            $this->artisan('archive:recurring-fixity')->assertExitCode(2);
            config(['preservation.'.$key => $original]);
        }
        $this->assertDatabaseCount('archive_fixity_sweeps', 0);
        $this->assertDatabaseCount('archive_file_checks', 0);
        Queue::assertNothingPushed();
    }

    public function test_disk_headroom_failure_pauses_without_reserving_attempt(): void
    {
        $this->fixture(1);
        $this->enable();
        $probe = $this->mock(ArchiveFixityDiskSpace::class);
        $probe->shouldReceive('availableBytes')->once()->andReturn(false);
        $probe->shouldReceive('availableBytes')->once()->andReturn(63 * 1048576.0);
        $probe->shouldReceive('availableBytes')->once()->andReturn(64 * 1048576.0);
        for ($i = 0; $i < 2; $i++) {
            $this->artisan('archive:recurring-fixity')
                ->expectsOutput('Recurring fixity paused: insufficient storage headroom.')->assertFailed();
            $this->assertDatabaseCount('archive_fixity_sweeps', 0);
            $this->assertDatabaseCount('archive_file_checks', 0);
        }
        $this->artisan('archive:recurring-fixity')->assertSuccessful();
        $this->assertDatabaseCount('archive_fixity_sweeps', 1);
        $this->assertDatabaseCount('archive_file_checks', 1);
        $this->assertNotNull($this->current()->completed_at);
        Queue::assertNothingPushed();
    }

    public function test_bounded_batches_cooldown_highwater_and_next_cycle(): void
    {
        $ids = $this->fixture(3);
        $this->enable();
        $this->artisan('archive:recurring-fixity')->assertSuccessful();
        $run = $this->current();
        $this->assertSame($ids[2], (int) $run->upper_file_id);
        $this->assertSame($ids[1], (int) $run->cursor);
        $this->assertSame(2, (int) $run->processed);
        $this->assertSame(1, (int) $run->findings);
        $this->assertNull($run->completed_at);
        $this->assertDatabaseCount('archive_file_checks', 2);
        $this->artisan('archive:recurring-fixity')->expectsOutput('Recurring fixity batch cooldown.')->assertSuccessful();
        $this->assertSame(1, (int) $this->current()->attempts);
        $extra = ArchiveFixtures::game(ArchiveFixtures::account('recurring-later-owner', 'owner'))['file'];
        $this->travel(5)->minutes();
        $this->artisan('archive:recurring-fixity')->assertSuccessful();
        $finished = $this->current();
        $this->assertSame($run->run_uuid, $finished->run_uuid);
        $this->assertSame(3, (int) $finished->processed);
        $this->assertSame(2, (int) $finished->attempts);
        $this->assertNotNull($finished->completed_at);
        $this->assertDatabaseCount('archive_file_checks', 3);
        $this->assertDatabaseMissing('archive_file_checks', ['gamefile_id' => $extra]);
        $this->travel(29)->days();
        $this->artisan('archive:recurring-fixity')->expectsOutput('Recurring fixity sweep not due.')->assertSuccessful();
        $this->travel(1)->days();
        $this->artisan('archive:recurring-fixity')->assertSuccessful();
        $this->assertDatabaseCount('archive_fixity_sweeps', 2);
        $this->assertNotSame($run->run_uuid, $this->current()->run_uuid);
        $this->assertSame($extra, (int) $this->current()->upper_file_id);
        $this->assertDatabaseCount('archive_file_checks', 5);
        $this->assertDatabaseHas('archive_file_checks', ['gamefile_id' => $ids[0], 'status' => 'matched']);
        $this->assertSame('synthetic '.$ids[0], Storage::disk('local')->get('games/recurring-fixture-'.$ids[0].'.zip'));
        Queue::assertNothingPushed();
        $this->travelBack();
    }

    public function test_resume_committed_receipt_and_shared_lock(): void
    {
        $ids = $this->fixture(2);
        $this->enable();
        $run = '55555555-5555-4555-8555-555555555555';
        DB::table('archive_fixity_sweeps')->insert([
            'run_uuid' => $run, 'upper_file_id' => $ids[1], 'cursor' => 0, 'attempts' => 1,
            'started_at' => now()->subMinutes(6), 'last_attempt_at' => now()->subMinutes(6),
        ]);
        $receipt = app(ArchiveFixity::class)->check($ids[0], BackfillArchiveFixity::requestKey($run, $ids[0]));
        config(['database.connections.recurring_peer' => config('database.connections.mysql')]);
        $peer = DB::connection('recurring_peer');
        $lock = 'rmarchiv.fixity.'.substr(hash('sha256', DB::connection()->getDatabaseName()), 0, 40);
        try {
            $this->assertSame(1, (int) $peer->selectOne('SELECT GET_LOCK(?,0) AS acquired', [$lock])->acquired);
            $this->artisan('archive:recurring-fixity')->expectsOutput('Another fixity sweep is active; recurring batch skipped.')->assertSuccessful();
            $this->assertSame(1, (int) $this->current()->attempts);
            $this->assertDatabaseCount('archive_file_checks', 1);
            $peer->selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]);
            $this->artisan('archive:recurring-fixity')->assertSuccessful();
            $this->assertDatabaseCount('archive_file_checks', 2);
            $this->assertDatabaseHas('archive_file_checks', ['id' => $receipt['id'], 'gamefile_id' => $ids[0]]);
            $this->assertSame(2, (int) $this->current()->processed);
            $this->assertSame(1, (int) $this->current()->findings);
            $this->assertSame(2, (int) $this->current()->attempts);
            $this->assertNotNull($this->current()->completed_at);
            Queue::assertNothingPushed();
        } finally {
            $peer->selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]);
            DB::purge('recurring_peer');
        }
    }
}
