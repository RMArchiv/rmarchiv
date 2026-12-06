<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reserved synthetic files only. Never changes the parent games, their existing
 * versions, or actual archive evidence. The SQL lifecycle and audit are atomic;
 * filesystem operations use exclusive creation and compensating cleanup.
 */
final class QaDuplicateFixtureLifecycle
{
    private const MARKER = 'RMArchiv-QA-TEST-duplicate-612';
    private const GAMES = [3794 => 'RMArchiv-QA-TEST-570 GAME', 3795 => 'RMArchiv-QA-TEST-581 VOTE ONLY'];
    // Deterministic ZIP with a single inert text file, not executable content.
    private const ZIP = 'UEsDBBQAAAAAAAAAIVCpZYbRMgAAADIAAAAUAAAAUk1BcmNoaXYtUUEtVEVTVC50eHRSTUFyY2hpdi1RQS1URVNUIHN5bnRoZXRpYyBkdXBsaWNhdGUgZml4dHVyZSAjNjEyClBLAQIUAxQAAAAAAAAAIVCpZYbRMgAAADIAAAAUAAAAAAAAAAAAAACAAQAAAABSTUFyY2hpdi1RQS1URVNULnR4dFBLBQYAAAAAAQABAEIAAABkAAAAAAA=';

    public function __construct(private ArchiveFixity $fixity)
    {
    }

    private function require(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new DomainException($message);
        }
    }

    private function name(int $game): string
    {
        return 'games/'.self::MARKER.'-'.$game.'.zip';
    }

    private function bytes(): string
    {
        return base64_decode(self::ZIP, true);
    }

    private function path(int $game): string
    {
        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $folder = realpath($disk->path('games'));
        $this->require($root !== false && $folder === $root.DIRECTORY_SEPARATOR.'games', 'Reserved storage directory must be canonical and already exist.');
        return $folder.DIRECTORY_SEPARATOR.basename($this->name($game));
    }

    private function exists(string $path): bool
    {
        clearstatcache(true, $path);
        return file_exists($path) || is_link($path);
    }

    private function ownedBytes(string $path): bool
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        return is_array($stat) && ($stat['mode'] & 0170000) === 0100000
            && $stat['nlink'] === 1 && $stat['size'] === strlen($this->bytes())
            && file_get_contents($path) === $this->bytes();
    }

    private function identity(string $path): ?array
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if (!is_array($stat) || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1) {
            return null;
        }
        return array_intersect_key($stat, array_flip(['dev', 'ino', 'ctime', 'mtime']));
    }

    private function ownsRecordedFile(string $path, ?array $identity): bool
    {
        return $identity !== null && $this->identity($path) === $identity
            && $this->ownedBytes($path) && $this->identity($path) === $identity;
    }

    private function assertParents(): array
    {
        $games = DB::table('games')->whereIn('id', array_keys(self::GAMES))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach (self::GAMES as $id => $title) {
            $game = $games->get($id);
            $this->require($game !== null && $game->title === $title && (int) $game->internal_qa === 1,
                'Both exact historical QA games must already be classified internal QA. No implicit marking.');
        }
        return $games->all();
    }

    private function reservedRows()
    {
        return DB::table('games_files')->where(function ($query) {
            $query->whereIn('filename', array_map(fn ($id) => $this->name($id), array_keys(self::GAMES)))
                ->orWhere('release_version', self::MARKER);
        });
    }

    private function audit(string $action, array $evidence): void
    {
        DB::table('qa_duplicate_fixture_events')->insert([
            'action' => $action, 'actor_label' => 'host:'.(gethostname() ?: 'unknown'),
            'evidence' => json_encode($evidence, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    public function run(bool $cleanup, bool $force): array
    {
        if (!$force) return $this->withFixtureLock($cleanup, false);
        return app(ArchiveFixitySweepLock::class)->run(function (callable $assertOwned) use ($cleanup): array {
            $assertOwned();
            $result = $this->withFixtureLock($cleanup, true);
            $assertOwned();
            return $result;
        });
    }

    private function withFixtureLock(bool $cleanup, bool $force): array
    {
        // Serialize the entire SQL + filesystem lifecycle, including post-commit
        // unlink and retry, not merely the database transaction.
        $connection = DB::connection();
        $key = 'rmarchiv.qa.duplicate.612';
        $lock = $connection->selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$key], false);
        $this->require((int) ($lock->acquired ?? 0) === 1, 'Another fixture lifecycle is running.');
        try {
            return $this->change($cleanup, $force);
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS released', [$key], false);
        }
    }

    private function change(bool $cleanup, bool $force): array
    {
        $createdPaths = [];
        try {
            $result = DB::transaction(function () use ($cleanup, $force, &$createdPaths) {
                $games = $this->assertParents();
                $paths = [];
                foreach (self::GAMES as $id => $title) {
                    $paths[$id] = $this->path($id);
                }
                $latest = DB::table('qa_duplicate_fixture_events')->orderByDesc('id')->first();
                $active = $latest && $latest->action === 'created';
                $evidence = $latest ? json_decode($latest->evidence, true, 512, JSON_THROW_ON_ERROR) : null;
                if ($cleanup) {
                    if (!$active) {
                        $this->require(!$this->reservedRows()->exists(), 'Unexpected reserved database rows; refusing cleanup.');
                        $pending = $latest && $latest->action === 'cleaned'
                            && ($evidence['phase'] ?? null) === 'sql_committed';
                        $identities = [];
                        foreach ($evidence['files'] ?? [] as $entry) {
                            $identities[$entry['game_id']] = $entry['identity'] ?? null;
                        }
                        foreach ($paths as $game => $path) {
                            if ($this->exists($path)) {
                                $this->require($pending
                                    && $this->ownsRecordedFile($path, $identities[$game] ?? null),
                                    'Unowned reserved file; refusing cleanup.');
                            }
                        }
                        return ['changed' => false, 'cleanup_paths' => $paths, 'cleanup_identities' => $identities,
                            'finalize_cleanup' => $pending, 'mode' => $force ? 'apply' : 'dry-run'];
                    }
                    $ids = $this->verifyActive($evidence, $paths);
                    $reviews = DB::table('archive_duplicate_reviews')->whereIn('left_file_id', $ids)
                        ->orWhereIn('right_file_id', $ids)->lockForUpdate()->get();
                    $this->require($reviews->count() <= 1, 'Unexpected number of reviews; refusing cleanup.');
                    foreach ($reviews as $review) {
                        $this->require((int) $review->left_file_id === $ids[0]
                            && (int) $review->right_file_id === $ids[1] && (int) $review->revision === 1
                            && str_starts_with($review->reason, 'RMArchiv-QA-TEST'),
                            'Review not owned by the synthetic acceptance; refusing cleanup.');
                    }
                    foreach (['archive_sources', 'play_sessions', 'games_savegames', 'player_feedback', 'player_file_gamefile_rel',
                        'user_download_log', 'player_indexjson', 'easyticket'] as $table) {
                        $this->require(!DB::table($table)->whereIn('gamefile_id', $ids)->exists(),
                            'Unexpected dependent rows; refusing cleanup.');
                    }
                    if ($force) {
                        // Only the recorded synthetic IDs and their marked review may be removed.
                        // Preserve exact receipts/review in the lifecycle audit before removal.
                        $checks = DB::table('archive_file_checks')->whereIn('gamefile_id', $ids)->get();
                        $this->audit('cleaned', ['phase' => 'sql_committed', 'files' => $evidence['files'],
                            'checks' => $checks->all(), 'reviews' => $reviews->all()]);
                        DB::table('archive_duplicate_reviews')->whereIn('id', $reviews->pluck('id'))->delete();
                        DB::table('archive_file_checks')->whereIn('gamefile_id', $ids)->delete();
                        $this->require(DB::table('games_files')->whereIn('id', $ids)->delete() === 2, 'Fixture rows changed during cleanup.');
                    }
                    return ['changed' => $force, 'cleanup_paths' => $paths,
                        'cleanup_identities' => array_column($evidence['files'], 'identity', 'game_id'),
                        'finalize_cleanup' => $force,
                        'mode' => $force ? 'apply' : 'dry-run', 'files' => $ids, 'reviews' => $reviews->count()];
                }
                if ($active) {
                    $ids = $this->verifyActive($evidence, $paths);
                    return ['mode' => $force ? 'apply' : 'dry-run', 'changed' => false, 'files' => $ids];
                }
                $this->require(($evidence['phase'] ?? null) !== 'sql_committed', 'Finish the previous cleanup before creating another fixture.');
                $this->require(!$this->reservedRows()->exists(), 'Reserved database rows already exist without an active audit.');
                foreach ($paths as $path) {
                    $this->require(!$this->exists($path), 'Reserved file already exists; refusing overwrite.');
                }
                if (!$force) {
                    return ['mode' => 'dry-run', 'changed' => false, 'would_create' => 2];
                }
                $this->require(config('preservation.fixity_enabled') === true && ArchiveFixity::workerEnvironmentReady(),
                    'Fixity must be enabled and executed in its supported init-reaper CLI context.');
                $files = [];
                foreach ($games as $id => $game) {
                    $path = $paths[$id];
                    $fp = @fopen($path, 'xb');
                    $this->require(is_resource($fp), 'Exclusive fixture file creation failed.');
                    $identity = fstat($fp);
                    $createdPaths[$id] = ['path' => $path, 'identity' => $identity];
                    try {
                        $this->require(fwrite($fp, $this->bytes()) === strlen($this->bytes()) && fflush($fp) && fsync($fp),
                            'Fixture file write failed.');
                    } finally {
                        fclose($fp);
                    }
                    $recordedIdentity = $this->identity($path);
                    $this->require($recordedIdentity !== null && $recordedIdentity['dev'] === $identity['dev']
                        && $recordedIdentity['ino'] === $identity['ino']
                        && $this->ownsRecordedFile($path, $recordedIdentity), 'Fixture file verification failed.');
                    $fileId = DB::table('games_files')->insertGetId([
                        'game_id' => $id, 'filesize' => strlen($this->bytes()), 'extension' => 'zip',
                        'release_type' => 1, 'release_version' => self::MARKER,
                        'release_year' => 2020, 'release_month' => 1, 'release_day' => 1,
                        'user_id' => $game->user_id, 'filename' => $this->name($id),
                        'downloadcount' => 0, 'forbidden' => 1, 'reason' => self::MARKER,
                        'language_id' => $game->lang_id, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $receipt = $this->fixity->check($fileId, (string) Str::uuid());
                    $this->require($receipt['status'] === 'reference', 'Real synthetic fixity observation failed.');
                    $files[] = ['game_id' => (int) $id, 'file_id' => (int) $fileId, 'check_id' => $receipt['id'],
                        'identity' => $recordedIdentity];
                }
                $this->verifyActive(['files' => $files], $paths);
                $this->audit('created', ['files' => $files]);
                return ['mode' => 'apply', 'changed' => true, 'files' => array_column($files, 'file_id')];
            });
        } catch (Throwable $e) {
            // Never delete bytes when the outcome of the SQL commit is uncertain.
            // Any leftover path is reserved and must be inspected before retrying.
            foreach ($createdPaths as $id => $created) {
                try {
                    $path = $created['path'];
                    clearstatcache(true, $path);
                    $stat = @lstat($path);
                    $identity = $created['identity'];
                    if (!DB::table('games_files')->where('filename', $this->name($id))->exists()
                        && is_array($stat) && is_array($identity)
                        && ($stat['mode'] & 0170000) === 0100000 && $stat['nlink'] === 1
                        && $stat['dev'] === $identity['dev'] && $stat['ino'] === $identity['ino']) {
                        @unlink($path);
                    }
                } catch (Throwable) {
                    // Fail closed; do not mask the original exception.
                }
            }
            throw $e;
        }
        if ($cleanup && $force) {
            // SQL is already committed. A failed unlink is recoverable by repeating
            // cleanup against the retained audit, never by deleting unknown files.
            foreach ($result['cleanup_paths'] as $game => $path) {
                if ($this->exists($path)) {
                    $this->require($this->ownsRecordedFile($path, $result['cleanup_identities'][$game] ?? null)
                        && @unlink($path) && !$this->exists($path),
                        'Database cleanup committed but reserved byte cleanup needs retry.');
                }
            }
            if ($result['finalize_cleanup']) {
                // A completed lifecycle never authorizes removal of any future
                // byte-identical file at the reserved path.
                $this->audit('cleaned', ['phase' => 'bytes_removed']);
            }
        }
        unset($result['cleanup_paths'], $result['cleanup_identities'], $result['finalize_cleanup']);
        return $result;
    }

    private function verifyActive(?array $evidence, array $paths): array
    {
        $files = $evidence['files'] ?? [];
        $this->require(array_column($files, 'game_id') === array_keys(self::GAMES), 'Invalid fixture ownership audit.');
        $ids = array_column($files, 'file_id');
        $this->require(count(array_unique($ids)) === 2 && $this->reservedRows()->count() === 2, 'Expected exactly two reserved fixture versions.');
        $rows = DB::table('games_files')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $checks = DB::table('archive_file_checks')->whereIn('gamefile_id', $ids)->get()->keyBy('gamefile_id');
        $this->require($rows->count() === 2 && $checks->count() === 2
            && DB::table('archive_file_checks')->whereIn('gamefile_id', $ids)->count() === 2,
            'Fixture rows or receipts changed unexpectedly.');
        foreach ($files as $entry) {
            $id = $entry['file_id'];
            $game = $entry['game_id'];
            $row = $rows->get($id);
            $check = $checks->get($id);
            $this->require($row && (int) $row->game_id === $game && $row->filename === $this->name($game)
                && $row->release_version === self::MARKER && (int) $row->forbidden === 1 && $row->deleted_at === null
                && $check && (int) $check->id === $entry['check_id'] && $check->status === 'reference'
                && $check->sha256 === hash('sha256', $this->bytes()) && (int) $check->byte_size === strlen($this->bytes())
                && $this->ownsRecordedFile($paths[$game], $entry['identity'] ?? null), 'Fixture evidence or ownership mismatch.');
        }
        $this->require(!DB::table('archive_file_checks')
            ->whereNotIn('gamefile_id', $ids)->where('sha256', hash('sha256', $this->bytes()))
            ->where('byte_size', strlen($this->bytes()))->exists(),
            'Another receipt has the reserved synthetic checksum; refusing ambiguous pair.');
        sort($ids, SORT_NUMERIC);
        return $ids;
    }
}
