<?php

declare(strict_types=1);

namespace Tests;

use App\Models\BoardThread;
use App\Support\BoardUnread;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\ArchiveFixtures;

final class ForumReadConcurrencyTest extends TestCase
{
    public function test_parallel_page_reads_merge_without_losing_progress_or_crossing_accounts(): void
    {
        $this->artisan('migrate:fresh')->assertExitCode(0);
        RefreshDatabaseState::$migrated = false;
        $workers = [];
        try {
            $actor = ArchiveFixtures::account('forum-read-concurrency-fixture');
            $other = ArchiveFixtures::account('forum-read-concurrency-other');
            $f = ArchiveFixtures::forumThread($other, 51, now()->toDateTimeString());
            DB::beginTransaction();
            DB::table('users')->where('id', $actor->id)->lockForUpdate()->first();
            foreach ([array_slice($f['posts'], 0, 25), array_slice($f['posts'], 24, 25)] as $page) {
                $worker = new Process([PHP_BINARY, __DIR__.'/Support/forum-read-concurrency-worker.php',
                    (string)$actor->id, (string)$f['thread'], implode(',', $page)], dirname(__DIR__));
                $worker->setTimeout(25);
                $workers[] = $worker;
                $worker->start();
            }
            $deadline = microtime(true) + 8;
            $waiting = 0;
            do {
                $ids = [];
                foreach ($workers as $worker) {
                    if (preg_match('/connection:(\d+)/', $worker->getOutput(), $m)) $ids[] = (int)$m[1];
                }
                if (count(array_unique($ids)) === 2) {
                    $waiting = DB::table('information_schema.PROCESSLIST')->whereIn('ID', $ids)
                        ->whereRaw('LOWER(INFO) LIKE ?', ['%users%for update%'])->count();
                }
                if ($waiting === 2) break;
                usleep(20000);
            } while (microtime(true) < $deadline);
            $this->assertSame(2, $waiting, 'Both independent sessions must reach the held user lock.');
            DB::commit();
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait());
                $this->assertStringContainsString('result:ok', $worker->getOutput());
            }
            $this->assertDatabaseCount('board_read_states', 1);
            $this->assertDatabaseCount('board_threads_tracker', 1);
            $this->assertDatabaseCount('board_read_posts', 49);
            $threads = collect([BoardThread::findOrFail($f['thread'])]);
            $this->assertSame([$f['thread'] => $f['posts'][49]], BoardUnread::firstPosts($threads, $actor->id));
            $this->assertSame([$f['thread'] => $f['posts'][0]], BoardUnread::firstPosts($threads, $other->id));
            $this->assertDatabaseMissing('board_read_posts', ['user_id' => $other->id]);
        } finally {
            if (DB::transactionLevel()) DB::rollBack();
            foreach ($workers as $worker) if ($worker->isRunning()) $worker->stop();
            $this->artisan('migrate:fresh')->assertExitCode(0);
            RefreshDatabaseState::$migrated = false;
        }
    }
}
