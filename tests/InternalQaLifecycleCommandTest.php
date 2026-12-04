<?php

declare(strict_types=1);

namespace Tests;

use App\Models\GamesFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class InternalQaLifecycleCommandTest extends TestCase
{
    use RefreshDatabase;

    private function gameFixture(): array
    {
        $owner = ArchiveFixtures::account('qa-lifecycle-owner', 'owner');
        return ArchiveFixtures::game($owner);
    }

    private function command(string $name, int|string $game, ?string $reason = 'approved synthetic QA fixture', bool $force = false, ?string $environmentOverride = null): int
    {
        $arguments = ['game' => (string) $game];
        if ($reason !== null) {
            $arguments['--reason'] = $reason;
        }
        if ($force) {
            $arguments['--force'] = true;
        }
        if ($environmentOverride !== null) {
            $arguments['--env'] = $environmentOverride;
        }

        return Artisan::call($name, $arguments);
    }

    public function test_production_is_a_hard_stop_for_both_commands_even_with_force(): void
    {
        $fixture = $this->gameFixture();
        config(['app.env' => 'production']);

        foreach (['qa:mark', 'qa:unmark'] as $name) {
            self::assertSame(1, $this->command($name, $fixture['game'], 'production guard regression', true));
        }

        self::assertDatabaseHas('games', ['id' => $fixture['game'], 'internal_qa' => 0]);
        self::assertDatabaseCount('internal_qa_audit', 0);

        // A production process variable must veto even if cached/configured app.env is non-production.
        config(['app.env' => 'testing']);
        $previous = getenv('APP_ENV');
        putenv('APP_ENV=production');
        try {
            foreach (['qa:mark', 'qa:unmark'] as $name) {
                self::assertSame(1, $this->command($name, $fixture['game'], 'raw production env guard', true));
            }
        } finally {
            $previous === false ? putenv('APP_ENV') : putenv('APP_ENV='.$previous);
        }

        self::assertDatabaseHas('games', ['id' => $fixture['game'], 'internal_qa' => 0]);
        self::assertDatabaseCount('internal_qa_audit', 0);

        // The global Artisan environment override is forbidden even in an already booted process.
        config(['app.env' => 'testing']);
        foreach (['qa:mark', 'qa:unmark'] as $name) {
            self::assertSame(1, $this->command($name, $fixture['game'], 'attempted env override', true, 'local'));
        }
        self::assertDatabaseCount('internal_qa_audit', 0);
    }

    public function test_dry_run_is_the_default_and_never_mutates_or_audits(): void
    {
        $fixture = $this->gameFixture();

        self::assertSame(0, $this->command('qa:mark', $fixture['game']));
        self::assertDatabaseHas('games', ['id' => $fixture['game'], 'internal_qa' => 0]);
        self::assertDatabaseCount('internal_qa_audit', 0);

        DB::table('games')->where('id', $fixture['game'])->update(['internal_qa' => 1]);
        self::assertSame(0, $this->command('qa:unmark', $fixture['game']));
        self::assertDatabaseHas('games', ['id' => $fixture['game'], 'internal_qa' => 1]);
        self::assertDatabaseCount('internal_qa_audit', 0);
    }

    public function test_mark_and_unmark_write_complete_audit_and_release_inherits_classification(): void
    {
        $fixture = $this->gameFixture();
        $reason = 'Synthetic regression fixture approved for internal QA';

        self::assertSame(0, $this->command('qa:mark', $fixture['game'], $reason, true));
        self::assertDatabaseHas('games', ['id' => $fixture['game'], 'internal_qa' => 1]);
        self::assertDatabaseHas('internal_qa_audit', [
            'game_id' => $fixture['game'],
            'old_value' => 0,
            'new_value' => 1,
            'actor_id' => null,
            'reason' => $reason,
        ]);

        self::assertTrue(GamesFile::findOrFail($fixture['file'])->isInternalQa());

        $event = DB::table('internal_qa_audit')->where('game_id', $fixture['game'])->first();
        self::assertNotNull($event);
        self::assertNotSame('', $event->actor_label);
        self::assertNotNull($event->created_at);

        self::assertSame(0, $this->command('qa:unmark', $fixture['game'], 'QA review completed', true));
        self::assertDatabaseHas('games', ['id' => $fixture['game'], 'internal_qa' => 0]);
        self::assertDatabaseHas('internal_qa_audit', [
            'game_id' => $fixture['game'],
            'old_value' => 1,
            'new_value' => 0,
            'reason' => 'QA review completed',
        ]);
        self::assertFalse(GamesFile::findOrFail($fixture['file'])->isInternalQa());
        self::assertDatabaseCount('internal_qa_audit', 2);
    }

    public function test_repeated_mark_and_unmark_are_idempotent_and_do_not_create_duplicate_audits(): void
    {
        $fixture = $this->gameFixture();

        self::assertSame(0, $this->command('qa:mark', $fixture['game'], 'mark once', true));
        self::assertSame(0, $this->command('qa:mark', $fixture['game'], 'mark again', true));
        self::assertDatabaseCount('internal_qa_audit', 1);

        self::assertSame(0, $this->command('qa:unmark', $fixture['game'], 'unmark once', true));
        self::assertSame(0, $this->command('qa:unmark', $fixture['game'], 'unmark again', true));
        self::assertDatabaseCount('internal_qa_audit', 2);
    }

    public function test_invalid_ids_and_missing_reason_are_rejected_without_writes(): void
    {
        $fixture = $this->gameFixture();

        foreach (['0', '-1', 'abc', '4294967296'] as $id) {
            self::assertSame(2, $this->command('qa:mark', $id));
        }

        self::assertSame(2, $this->command('qa:mark', '4294967295'));
        self::assertSame(2, $this->command('qa:unmark', $fixture['game'], null, true));
        self::assertDatabaseHas('games', ['id' => $fixture['game'], 'internal_qa' => 0]);
        self::assertDatabaseCount('internal_qa_audit', 0);
    }

    public function test_unrecognized_environment_fails_closed(): void
    {
        $fixture = $this->gameFixture();
        config(['app.env' => 'staging']);

        self::assertSame(1, $this->command('qa:mark', $fixture['game'], 'must fail closed', true));
        self::assertDatabaseHas('games', ['id' => $fixture['game'], 'internal_qa' => 0]);
        self::assertDatabaseCount('internal_qa_audit', 0);
    }
}
