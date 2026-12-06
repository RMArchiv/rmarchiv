<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ArchiveDuplicates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class QaDuplicateFixtureTest extends TestCase
{
    use RefreshDatabase;

    private const MARKER = 'RMArchiv-QA-TEST-duplicate-612';

    private function parents(bool $classified = true): array
    {
        $owner = ArchiveFixtures::account('qa-duplicate-owner', 'owner');
        $baseline = ArchiveFixtures::game($owner);
        $row = (array) DB::table('games')->where('id', $baseline['game'])->first();
        foreach ([3794 => 'RMArchiv-QA-TEST-570 GAME', 3795 => 'RMArchiv-QA-TEST-581 VOTE ONLY'] as $id => $title) {
            DB::table('games')->insert(array_merge($row, ['id' => $id, 'title' => $title, 'internal_qa' => (int) $classified]));
        }
        Storage::disk('local')->makeDirectory('games');
        config(['preservation.fixity_enabled' => true]);
        return [$owner, $baseline];
    }

    private function runCommand(array $options = []): int
    {
        return Artisan::call('qa:duplicate-fixture', $options);
    }

    private function names(): array
    {
        return array_map(fn ($id) => 'games/'.self::MARKER.'-'.$id.'.zip', [3794, 3795]);
    }

    public function test_default_preview_and_hard_environment_and_parent_guards(): void
    {
        $this->parents(false);
        self::assertSame(1, $this->runCommand(['--force' => true]));
        self::assertDatabaseCount('games_files', 1);
        DB::table('games')->whereIn('id', [3794, 3795])->update(['internal_qa' => 1]);
        self::assertSame(0, $this->runCommand());
        self::assertStringContainsString('dry-run', Artisan::output());
        self::assertSame(0, $this->runCommand(['--cleanup' => true]));
        config(['app.env' => 'production']);
        self::assertSame(1, $this->runCommand(['--force' => true]));
        self::assertSame(1, $this->runCommand(['--cleanup' => true, '--force' => true]));
        config(['app.env' => 'testing']);
        self::assertSame(1, $this->runCommand(['--force' => true, '--env' => 'local']));
        $previous = getenv('APP_ENV');
        putenv('APP_ENV=production');
        try {
            self::assertSame(1, $this->runCommand(['--force' => true]));
        } finally {
            $previous === false ? putenv('APP_ENV') : putenv('APP_ENV='.$previous);
        }
        self::assertDatabaseCount('games_files', 1);
        self::assertDatabaseCount('archive_file_checks', 0);
        self::assertDatabaseCount('qa_duplicate_fixture_events', 0);
        foreach ($this->names() as $name) {
            Storage::disk('local')->assertMissing($name);
        }
    }

    public function test_exclusive_paths_do_not_overwrite_existing_bytes(): void
    {
        $this->parents();
        $name = $this->names()[0];
        Storage::disk('local')->put($name, 'unowned bytes');
        self::assertSame(1, $this->runCommand(['--force' => true]));
        self::assertSame(1, $this->runCommand(['--cleanup' => true, '--force' => true]));
        self::assertSame('unowned bytes', Storage::disk('local')->get($name));
        self::assertDatabaseCount('games_files', 1);
        self::assertDatabaseCount('qa_duplicate_fixture_events', 0);
    }

    public function test_identical_replacement_is_not_owned_by_active_fixture(): void
    {
        $this->parents();
        self::assertSame(0, $this->runCommand(['--force' => true]), Artisan::output());
        $disk = Storage::disk('local');
        $name = $this->names()[0];
        $bytes = $disk->get($name);
        // Keep the original inode alive while introducing an identical replacement.
        $disk->move($name, $name.'.original');
        $disk->put($name, $bytes);
        self::assertSame(1, $this->runCommand(['--cleanup' => true, '--force' => true]));
        self::assertSame(1, $this->runCommand(['--force' => true]));
        self::assertSame($bytes, $disk->get($name));
        self::assertSame($bytes, $disk->get($name.'.original'));
        self::assertDatabaseCount('games_files', 3);
        self::assertDatabaseCount('archive_file_checks', 2);
        self::assertDatabaseCount('qa_duplicate_fixture_events', 1);
    }

    public function test_completed_cleanup_cannot_authorize_future_identical_file(): void
    {
        $this->parents();
        self::assertSame(0, $this->runCommand(['--force' => true]), Artisan::output());
        $disk = Storage::disk('local');
        $name = $this->names()[0];
        $bytes = $disk->get($name);
        self::assertSame(0, $this->runCommand(['--cleanup' => true, '--force' => true]), Artisan::output());
        $disk->put($name, $bytes);
        self::assertSame(1, $this->runCommand(['--cleanup' => true, '--force' => true]));
        self::assertSame($bytes, $disk->get($name));
        self::assertDatabaseCount('games_files', 1);
        self::assertDatabaseCount('qa_duplicate_fixture_events', 3);
    }

    public function test_create_one_review_and_cleanup_preserve_audit_and_unrelated_data(): void
    {
        [$owner, $baseline] = $this->parents();
        $before = DB::table('games')->orderBy('id')->get()->toJson();
        self::assertSame(0, $this->runCommand(['--force' => true]), Artisan::output());
        $files = DB::table('games_files')->where('release_version', self::MARKER)->orderBy('id')->get();
        self::assertCount(2, $files);
        self::assertSame([3794, 3795], $files->pluck('game_id')->map(fn ($id) => (int) $id)->all());
        self::assertSame([1, 1], $files->pluck('forbidden')->map(fn ($v) => (int) $v)->all());
        $checks = DB::table('archive_file_checks')->orderBy('gamefile_id')->get();
        self::assertCount(2, $checks);
        self::assertSame($checks[0]->sha256, $checks[1]->sha256);
        self::assertSame(hash('sha256', Storage::disk('local')->get($this->names()[0])), $checks[0]->sha256);
        self::assertSame(0, $this->runCommand(['--force' => true]), Artisan::output());
        self::assertDatabaseCount('qa_duplicate_fixture_events', 1);
        self::assertDatabaseCount('games_files', 3);
        $pairs = app(ArchiveDuplicates::class)->candidates($owner)['items'];
        self::assertCount(1, $pairs);
        self::assertCount(1, $pairs[0]['pairs']);
        $left = $files[0]->id;
        $right = $files[1]->id;
        $this->actingAs($owner)->get('/preservation/duplicates')->assertOk()
            ->assertSee('data-duplicate-pair="'.$left.'-'.$right.'"', false);
        $this->post('/preservation/duplicates/'.$left.'/'.$right.'/review', [
            'left_check_id' => $checks[0]->id, 'right_check_id' => $checks[1]->id,
            'revision' => 0, 'decision' => 'needs_investigation',
            'reason' => 'RMArchiv-QA-TEST acceptance #612', 'confirm' => '1',
        ])->assertRedirect('/preservation/duplicates');
        self::assertDatabaseCount('archive_duplicate_reviews', 1);
        $this->get('/preservation/duplicates')->assertOk()
            ->assertSee('data-review-history', false)->assertSee('data-review-revision="1"', false)
            ->assertSee('RMArchiv-QA-TEST acceptance #612');
        self::assertSame(0, $this->runCommand(['--cleanup' => true]), Artisan::output());
        self::assertDatabaseCount('archive_duplicate_reviews', 1);
        self::assertSame(0, $this->runCommand(['--cleanup' => true, '--force' => true]), Artisan::output());
        self::assertDatabaseCount('archive_duplicate_reviews', 0);
        self::assertDatabaseCount('archive_file_checks', 0);
        self::assertDatabaseCount('games_files', 1);
        self::assertDatabaseHas('games_files', ['id' => $baseline['file']]);
        self::assertSame($before, DB::table('games')->orderBy('id')->get()->toJson());
        self::assertDatabaseCount('qa_duplicate_fixture_events', 3);
        $event = DB::table('qa_duplicate_fixture_events')->where('action', 'cleaned')->orderBy('id')->first();
        $evidence = json_decode($event->evidence, true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(2, $evidence['checks']);
        self::assertCount(1, $evidence['reviews']);
        self::assertSame('needs_investigation', $evidence['reviews'][0]['decision']);
        self::assertSame(1, (int) $evidence['reviews'][0]['revision']);
        self::assertSame(0, $this->runCommand(['--cleanup' => true, '--force' => true]));
        self::assertDatabaseCount('qa_duplicate_fixture_events', 3);
        foreach ($this->names() as $name) {
            Storage::disk('local')->assertMissing($name);
        }
    }
}
