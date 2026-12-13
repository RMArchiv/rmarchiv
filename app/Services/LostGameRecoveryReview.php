<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\GamesFile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class LostGameRecoveryReview
{
    public function __construct(
        private ArchiveProvenance $provenance,
        private ArchiveOriginalEvidence $original,
        private LostGameVisibilityGuard $visibility,
    ) {
    }

    private function actor(User $actor): User
    {
        LostGameSearchRegister::requireEnabled();
        return $this->provenance->authorize($actor);
    }

    private function active(int $gameId, int $revision): object
    {
        LostGameSearchRegister::requireEnabled(true);
        Game::catalogVisible(false)->lockForUpdate()->findOrFail($gameId);
        $event = DB::table('lost_game_search_events')->where('game_id', $gameId)
            ->orderByDesc('revision')->lockForUpdate()->first();
        abort_unless($this->visibility->held($gameId) && $event && $event->state === 'searching'
            && (int) $event->revision === $revision && $revision < 4294967295
            && app(LostGameSearchRegister::class)->searchHasActors($gameId,$revision), 409);
        return $event;
    }

    private function hint(object $event, int $hintId): object
    {
        $hint = DB::table('lost_game_recovery_hints')->where('search_event_id', $event->id)
            ->where('id', $hintId)->lockForUpdate()->first(['id', 'submitted_by']);
        abort_unless($hint, 404);
        return $hint;
    }

    private function evidence(int $gameId, int $sourceId, int $revision): int
    {
        $source = DB::table('archive_sources')->where('game_id', $gameId)
            ->where('id', $sourceId)->lockForUpdate()->first();
        abort_unless($source, 404);
        abort_unless((int) $source->revision === $revision
            && $source->status === 'approved' && $source->withdrawn_at === null
            && $source->kind === 'original_file' && $source->gamefile_id && $source->original_check_id
            && $source->recorded_by !== null && $source->reviewed_by !== null
            && (int) $source->recorded_by !== (int) $source->reviewed_by, 409);

        $file = GamesFile::whereGameId($gameId)->where('forbidden', 0)
            ->lockForUpdate()->find($source->gamefile_id);
        abort_unless($file, 409);
        $bound = DB::table('archive_file_checks')->where('id', $source->original_check_id)->first();
        $latest = $this->original->currentMatch($file);
        abort_unless($this->original->matches($file, $bound, $latest), 409);
        return (int) $latest->id;
    }

    public function propose(User $actor, int $gameId, int $searchRevision, int $hintId, int $sourceId, int $sourceRevision): int
    {
        $actor = $this->actor($actor);
        return DB::transaction(function () use ($actor, $gameId, $searchRevision, $hintId, $sourceId, $sourceRevision) {
            $event = $this->active($gameId, $searchRevision);
            $hint = $this->hint($event, $hintId);
            abort_unless($hint->submitted_by !== null, 409);
            abort_if((int) $hint->submitted_by === (int) $actor->id, 403);
            $this->evidence($gameId, $sourceId, $sourceRevision);
            abort_if(DB::table('lost_game_recovery_reviews')->where('search_event_id', $event->id)
                ->where('state', 'pending')->exists(), 409);
            return (int) DB::table('lost_game_recovery_reviews')->insertGetId([
                'search_event_id' => $event->id, 'hint_id' => $hintId,
                'source_id' => $sourceId, 'source_revision' => $sourceRevision,
                'proposed_by' => $actor->id, 'state' => 'pending', 'created_at' => now(),
            ]);
        }, 3);
    }

    public function review(User $actor, int $gameId, int $searchRevision, int $reviewId, bool $approve): void
    {
        $actor = $this->actor($actor);
        DB::transaction(function () use ($actor, $gameId, $searchRevision, $reviewId, $approve) {
            $event = $this->active($gameId, $searchRevision);
            $review = DB::table('lost_game_recovery_reviews')->where('search_event_id', $event->id)
                ->where('id', $reviewId)->lockForUpdate()->first();
            abort_unless($review, 404);
            abort_unless($review->state === 'pending', 409);
            abort_unless($review->proposed_by !== null && (int) $review->proposed_by !== (int) $actor->id, 403);
            $recovered = $approvalCheck = null;
            if ($approve) {
                $hint = $this->hint($event, (int) $review->hint_id);
                abort_unless($hint->submitted_by !== null, 409);
                abort_if((int) $hint->submitted_by === (int) $actor->id, 403);
                $approvalCheck = $this->evidence($gameId, (int) $review->source_id, (int) $review->source_revision);
                $fileId = (int) DB::table('archive_file_checks')->where('id',$approvalCheck)->value('gamefile_id');
                $recovered = DB::table('lost_game_search_events')->insertGetId([
                    'game_id' => $gameId, 'revision' => $searchRevision + 1,
                    'state' => 'recovered', 'actor_id' => $actor->id, 'created_at' => now(),
                    'restore_epoch'=>$event->restore_epoch,
                ]);
                app(LostGameFileGuard::class)->acquire($gameId,$fileId,(int)$recovered);
            }
            DB::table('lost_game_recovery_reviews')->where('id', $reviewId)->update([
                'state' => $approve ? 'approved' : 'rejected', 'reviewed_by' => $actor->id,
                'reviewed_at' => now(), 'recovered_event_id' => $recovered,
                'approval_check_id' => $approvalCheck,
            ]);
        }, 3);
    }
}
