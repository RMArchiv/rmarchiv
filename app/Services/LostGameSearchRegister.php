<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/** Explicitly moderated search calls, not an automatic missing-file verdict. */
final class LostGameSearchRegister
{
    public function __construct(private ArchiveProvenance $provenance, private LostGameVisibilityGuard $visibility)
    {
    }

    public static function requireEnabled(bool $lock=false): string
    {
        abort_unless(config('preservation.lost_game_register_enabled') === true, 404);
        $epoch=BackupRestoreEpoch::external();
        abort_unless($epoch!==null && app(BackupRestoreEpoch::class)->matches(DB::connection(),$lock),404);
        return $epoch;
    }

    /**
     * Candidate endpoints remain disabled until moderation and privacy gates
     * are accepted. Each transition appends one event under the game row lock.
     */
    public function transition(User $actor, int $gameId, int $revision, string $next): int
    {
        self::requireEnabled();
        $actor = $this->provenance->authorize($actor);
        abort_unless($revision >= 0 && $revision < 4294967295, 422);
        abort_unless(in_array($next, ['pending', 'searching', 'rejected', 'withdrawn'], true), 422);

        return DB::transaction(function () use ($actor, $gameId, $revision, $next) {
            $epoch=self::requireEnabled(true);
            // Search calls are intended for the ordinary public catalog only.
            // No NSFW or staff-fixture exception, even for an Owner.
            Game::catalogVisible(false)->lockForUpdate()->findOrFail($gameId);
            $current = DB::table('lost_game_search_events')->where('game_id', $gameId)
                ->orderByDesc('revision')->lockForUpdate()->first();
            abort_unless((int) ($current->revision ?? 0) === $revision, 409);
            $from = $current->state ?? null;
            $allowed = match ($next) {
                'pending' => in_array($from, [null, 'rejected', 'withdrawn', 'recovered'], true),
                'searching', 'rejected' => $from === 'pending',
                'withdrawn' => in_array($from, ['pending', 'searching', 'recovered'], true),
            };
            abort_unless($allowed, 409);
            if (in_array($next, ['searching', 'rejected'], true)) {
                abort_unless($current->restore_epoch === $epoch,409);
                // A deleted/unknown proposer cannot be independently reviewed.
                abort_unless($current->actor_id !== null && (int) $current->actor_id !== (int) $actor->id, 403);
            }
            if ($next === 'pending') {
                app(LostGameFileGuard::class)->release($gameId);
                $this->visibility->acquire($gameId);
            } elseif ($next === 'searching') {
                abort_unless($this->visibility->held($gameId),409);
            }
            DB::table('lost_game_search_events')->insert([
                'game_id' => $gameId, 'revision' => $revision + 1,
                'state' => $next, 'actor_id' => $actor->id, 'created_at' => now(),
                'restore_epoch'=>$epoch,
            ]);
            if (in_array($next, ['rejected','withdrawn'], true)) {
                $this->visibility->release($gameId);
            }
            return $revision + 1;
        }, 3);
    }

    /** A detached historical decision is not evidence for a new public search. */
    private static function attributedSearch(QueryBuilder $query,string $alias): QueryBuilder
    {
        return $query->where($alias.'.state','searching')->whereNotNull($alias.'.actor_id')
            ->where($alias.'.restore_epoch',self::requireEnabled())
            ->whereExists(fn (QueryBuilder $prior) => $prior->selectRaw('1')
                ->from('lost_game_search_events as proposer')
                ->whereColumn('proposer.game_id',$alias.'.game_id')
                ->whereRaw('proposer.revision + 1 = '.$alias.'.revision')
                ->where('proposer.state','pending')->whereNotNull('proposer.actor_id')
                ->whereColumn('proposer.restore_epoch',$alias.'.restore_epoch')
                ->whereColumn('proposer.actor_id','<>',$alias.'.actor_id'));
    }

    public function searchHasActors(int $gameId,int $revision): bool
    {
        return self::attributedSearch(DB::table('lost_game_search_events as search')
            ->where('search.game_id',$gameId)->where('search.revision',$revision),'search')->exists();
    }

    /** Public projection selects only ordinary game fields, never an audit row. */
    public function searchingGames(): Builder
    {
        return $this->publicGames('searching');
    }

    public function recoveredGames(): Builder
    {
        return $this->publicGames('recovered');
    }

    private function publicGames(string $state): Builder
    {
        $epoch=self::requireEnabled();
        return Game::catalogVisible(false)->whereExists(fn (QueryBuilder $guard) =>
            $guard->selectRaw('1')->from('lost_game_visibility_guards')->whereColumn('game_id','games.id')->where('public_key',1))
            ->whereExists(function (QueryBuilder $events) use ($state,$epoch) {
            $events->selectRaw('1')->from('lost_game_search_events as event')
                ->whereColumn('event.game_id', 'games.id')
                ->where('event.revision', '=', fn (QueryBuilder $latest) =>
                    $latest->from('lost_game_search_events')->whereColumn('game_id', 'games.id')
                        ->selectRaw('MAX(revision)'))
                ->where('event.state', $state)->where('event.restore_epoch',$epoch);
            if ($state === 'searching') self::attributedSearch($events,'event');
            if ($state === 'recovered') {
                // Stored evidence guard only; no filesystem reads or fresh hash
                // computation on a public listing. Revoked sources never qualify.
                $events->whereExists(fn (QueryBuilder $review) => $review->selectRaw('1')
                    ->from('lost_game_recovery_reviews as recovery')
                    ->join('lost_game_recovery_hints as hint', 'hint.id', '=', 'recovery.hint_id')
                    ->whereColumn('hint.search_event_id','recovery.search_event_id')
                    ->whereNotNull('hint.submitted_by')->where('hint.hint','<>','')
                    ->join('archive_sources as source', 'source.id', '=', 'recovery.source_id')
                    ->join('games_files as file', 'file.id', '=', 'source.gamefile_id')
                    ->join('lost_game_file_guards as file_guard', 'file_guard.recovered_event_id', '=', 'recovery.recovered_event_id')
                    ->whereColumn('file_guard.game_id', 'event.game_id')
                    ->whereColumn('file_guard.gamefile_id', 'file.id')->where('file_guard.available_key',1)
                    ->join('archive_file_checks as bound', 'bound.id', '=', 'source.original_check_id')
                    ->join('archive_file_checks as approved', 'approved.id', '=', 'recovery.approval_check_id')
                    ->join('archive_file_checks as receipt', 'receipt.gamefile_id', '=', 'file.id')
                    ->whereColumn('recovery.recovered_event_id', 'event.id')
                    ->where('recovery.state', 'approved')
                    ->whereNotNull('recovery.proposed_by')->whereNotNull('recovery.reviewed_by')
                    ->whereColumn('recovery.proposed_by','<>','recovery.reviewed_by')
                    ->whereColumn('recovery.proposed_by','<>','hint.submitted_by')
                    ->whereColumn('recovery.reviewed_by','<>','hint.submitted_by')
                    ->whereColumn('event.actor_id','recovery.reviewed_by')
                    ->whereExists(fn (QueryBuilder $search) => self::attributedSearch(
                        $search->selectRaw('1')->from('lost_game_search_events as search')
                            ->whereColumn('search.id','recovery.search_event_id')
                            ->whereColumn('search.game_id','event.game_id')
                            ->whereRaw('search.revision + 1 = event.revision'),'search'))
                    ->whereColumn('source.game_id', 'event.game_id')
                    ->whereColumn('source.revision', 'recovery.source_revision')
                    ->where('source.status', 'approved')->whereNull('source.withdrawn_at')
                    ->where('source.kind', 'original_file')
                    ->whereColumn('file.game_id', 'event.game_id')
                    ->whereNull('file.deleted_at')->where('file.forbidden', 0)
                    ->whereColumn('bound.gamefile_id', 'file.id')->where('bound.status', 'matched')
                    ->where('bound.byte_size', '>', 0)
                    ->whereColumn('approved.gamefile_id', 'file.id')
                    ->where('approved.status', 'matched')
                    ->whereColumn('approved.id', '>=', 'bound.id')
                    ->whereColumn('approved.sha256', 'bound.sha256')
                    ->whereColumn('approved.byte_size', 'bound.byte_size')
                    ->whereColumn('approved.snapshot', 'bound.snapshot')
                    // A later matching observation cannot undo an intervening
                    // adverse or incompatible observation after this approval.
                    ->whereNotExists(fn (QueryBuilder $adverse) => $adverse->selectRaw('1')
                        ->from('archive_file_checks as adverse')
                        ->whereColumn('adverse.gamefile_id', 'file.id')
                        ->whereColumn('adverse.id', '>', 'approved.id')
                        ->whereRaw("NOT (adverse.status = 'matched' AND adverse.sha256 <=> approved.sha256 AND adverse.byte_size <=> approved.byte_size AND adverse.snapshot <=> approved.snapshot)"))
                    ->where('receipt.id', '=', fn (QueryBuilder $latest) =>
                        $latest->from('archive_file_checks')->whereColumn('gamefile_id', 'file.id')->selectRaw('MAX(id)'))
                    ->where('receipt.status', 'matched')
                    ->whereColumn('receipt.sha256', 'bound.sha256')
                    ->whereColumn('receipt.byte_size', 'bound.byte_size')
                    ->whereColumn('receipt.snapshot', 'bound.snapshot'));
            }
        });
    }
}
