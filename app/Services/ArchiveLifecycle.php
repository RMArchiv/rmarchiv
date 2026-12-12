<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GamesFile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ArchiveLifecycle
{
    public function __construct(private ArchiveDownload $archive)
    {
    }

    /** Logical withdrawal only. Never delete or rewrite original bytes. */
    public function withdraw(User $actor, int $gameId, int $fileId): void
    {
        DB::transaction(function () use ($actor, $gameId, $fileId) {
            Game::lockForUpdate()->findOrFail($gameId);
            $file = GamesFile::whereGameId($gameId)->lockForUpdate()->findOrFail($fileId);
            Gate::forUser($actor)->authorize('delete', $file);
            app(LostGameFileGuard::class)->beforeLoss($actor,$file);
            if (!$file->delete()) {
                throw new RuntimeException('Archive withdrawal could not be persisted.');
            }
            $this->record($actor, $file, 'archive-withdrawn');
        });
    }

    /** Restore availability of a withdrawn record, not its moderation status. */
    public function restore(User $actor, int $gameId, int $fileId): void
    {
        DB::transaction(function () use ($actor, $gameId, $fileId) {
            Game::lockForUpdate()->findOrFail($gameId);
            $file = GamesFile::onlyTrashed()->whereGameId($gameId)->lockForUpdate()->findOrFail($fileId);
            Gate::forUser($actor)->authorize('restoreWithdrawn', $file);
            abort_unless($this->available($file), 409, __('app.archive_restore_unavailable'));
            if (!$file->restore()) {
                throw new RuntimeException('Archive restoration could not be persisted.');
            }
            $this->record($actor, $file, 'archive-restored');
        });
    }

    public function available(GamesFile $file): bool
    {
        try {
            $this->archive->availableGamePath($file->filename);
            return true;
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() === 404) {
                return false;
            }
            throw $e;
        }
    }

    private function record(User $actor, GamesFile $file, string $event): void
    {
        // Use the existing activity table. No physical paths, private content,
        // moderation reasons or credentials are recorded in these events.
        DB::table('activity_log')->insert([
            'log_name' => 'archive',
            'description' => $event,
            'subject_type' => GamesFile::class,
            'subject_id' => $file->id,
            'causer_type' => User::class,
            'causer_id' => $actor->id,
            'properties' => json_encode(['game_id' => $file->game_id], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
