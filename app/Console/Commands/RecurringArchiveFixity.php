<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ArchiveFixity;
use App\Services\ArchiveFixityDiskSpace;
use App\Services\ArchiveFixitySweepLock;
use App\Services\FixitySweepBusy;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RecurringArchiveFixity extends Command
{
    protected $signature = 'archive:recurring-fixity';
    protected $description = 'Run at most one due internal fixity batch, with persistent resume and audit';

    public function handle(ArchiveFixity $fixity, ArchiveFixitySweepLock $lock, ArchiveFixityDiskSpace $disk): int
    {
        if (config('preservation.fixity_recurring_enabled') !== true) return self::SUCCESS;
        if (config('preservation.fixity_enabled') !== true || !ArchiveFixity::workerEnvironmentReady()) {
            $this->error('Recurring fixity requires enabled fixity and a supported init-reaper CLI.');
            return self::FAILURE;
        }
        // All limits validated before doing work or creating a run.
        $batch = $this->integer('fixity_batch_size', 1, 20);
        $gib = $this->integer('fixity_recurring_max_read_gib', 2, 8);
        $days = $this->integer('fixity_recurring_interval_days', 1, 365);
        $minutes = $this->integer('fixity_recurring_min_batch_minutes', 5, 1440);
        $free = $this->integer('fixity_recurring_min_free_mib', 64, 65536);
        if (in_array(null, [$batch, $gib, $days, $minutes, $free], true)) {
            $this->error('Invalid recurring fixity limits.');
            return self::INVALID;
        }
        $limit = min($batch, intdiv($gib * 1073741824, ArchiveFixity::MAX_BYTES));
        try {
            return $lock->run(function (callable $assertOwned) use ($fixity, $disk, $limit, $days, $minutes, $free): int {
                $latest = DB::table('archive_fixity_sweeps')->orderByDesc('id')->first();
                $now = now();
                if ($latest) {
                    if ($latest->completed_at !== null && $now->lt(Carbon::parse($latest->completed_at)->addDays($days))) {
                        $this->line('Recurring fixity sweep not due.');
                        return self::SUCCESS;
                    }
                    if ($now->lt(Carbon::parse($latest->last_attempt_at)->addMinutes($minutes))) {
                        $this->line('Recurring fixity batch cooldown.');
                        return self::SUCCESS;
                    }
                }
                // Filesystem headroom is a preflight, not a database-volume quota.
                $available = $disk->availableBytes();
                if ($available === false || $available < $free * 1048576) {
                    $this->warn('Recurring fixity paused: insufficient storage headroom.');
                    return self::FAILURE;
                }
                $assertOwned();
                // Reserve the attempt before reading any archive bytes. A crash
                // still incurs the cooldown; receipts use deterministic retry IDs.
                if (!$latest || $latest->completed_at !== null) {
                    $id = DB::table('archive_fixity_sweeps')->insertGetId([
                        'run_uuid' => (string) Str::uuid(),
                        'upper_file_id' => (int) DB::table('games_files')->max('id'),
                        'attempts' => 1, 'started_at' => $now, 'last_attempt_at' => $now,
                    ]);
                } else {
                    $id = $latest->id;
                    DB::table('archive_fixity_sweeps')->where('id', $id)->update([
                        'attempts' => DB::raw('attempts + 1'), 'last_attempt_at' => $now,
                    ]);
                }
                $assertOwned();
                $run = DB::table('archive_fixity_sweeps')->where('id', $id)->first();
                $ids = DB::table('games_files')->where('id', '>', $run->cursor)
                    ->where('id', '<=', $run->upper_file_id)->orderBy('id')->limit($limit + 1)->pluck('id');
                $processed = 0;
                foreach ($ids->take($limit) as $fileId) {
                    $assertOwned();
                    $receipt = $fixity->check((int) $fileId, BackfillArchiveFixity::requestKey($run->run_uuid, (int) $fileId));
                    $assertOwned();
                    // A receipt committed before an interruption is reused on retry.
                    // Cursor and counters advance together exactly once.
                    DB::table('archive_fixity_sweeps')->where('id', $id)->update([
                        'cursor' => $fileId,
                        'processed' => DB::raw('processed + 1'),
                        'findings' => DB::raw('findings + '.(in_array($receipt['status'], ['reference', 'matched'], true) ? '0' : '1')),
                    ]);
                    $processed++;
                }
                $assertOwned();
                $more = $ids->count() > $limit;
                if (!$more) {
                    DB::table('archive_fixity_sweeps')->where('id', $id)->update(['completed_at' => now()]);
                }
                $this->line(json_encode([
                    'run_id' => $id, 'processed_this_batch' => $processed, 'more' => $more,
                    'max_read_bytes' => $limit * ArchiveFixity::MAX_BYTES, 'queue_jobs' => 0,
                ], JSON_THROW_ON_ERROR));
                return self::SUCCESS;
            });
        } catch (FixitySweepBusy $e) {
            $this->line('Another fixity sweep is active; recurring batch skipped.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Recurring fixity interrupted; resume after cooldown.');
            return self::FAILURE;
        }
    }

    private function integer(string $key, int $min, int $max): ?int
    {
        $value = config('preservation.'.$key);
        if ((!is_int($value) && !is_string($value)) || !preg_match('/\A[1-9][0-9]{0,8}\z/', (string) $value)) return null;
        $value = (int) $value;
        return $value >= $min && $value <= $max ? $value : null;
    }
}
