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
    public function __construct(private ArchiveProvenance $provenance)
    {
    }

    public static function requireEnabled(): void
    {
        abort_unless(config('preservation.lost_game_register_enabled') === true, 404);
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
            // Search calls are intended for the ordinary public catalog only.
            // No NSFW or staff-fixture exception, even for an Owner.
            Game::catalogVisible(false)->lockForUpdate()->findOrFail($gameId);
            $current = DB::table('lost_game_search_events')->where('game_id', $gameId)
                ->orderByDesc('revision')->first();
            abort_unless((int) ($current->revision ?? 0) === $revision, 409);
            $from = $current->state ?? null;
            $allowed = match ($next) {
                'pending' => in_array($from, [null, 'rejected', 'withdrawn'], true),
                'searching', 'rejected' => $from === 'pending',
                'withdrawn' => in_array($from, ['pending', 'searching'], true),
            };
            abort_unless($allowed, 409);
            if (in_array($next, ['searching', 'rejected'], true)) {
                // A deleted/unknown proposer cannot be independently reviewed.
                abort_unless($current->actor_id !== null && (int) $current->actor_id !== (int) $actor->id, 403);
            }
            DB::table('lost_game_search_events')->insert([
                'game_id' => $gameId, 'revision' => $revision + 1,
                'state' => $next, 'actor_id' => $actor->id, 'created_at' => now(),
            ]);
            return $revision + 1;
        }, 3);
    }

    /** Public projection selects only ordinary game fields, never an audit row. */
    public function searchingGames(): Builder
    {
        self::requireEnabled();

        return Game::catalogVisible(false)->whereExists(fn (QueryBuilder $events) =>
            $events->selectRaw('1')->from('lost_game_search_events as event')
                ->whereColumn('event.game_id', 'games.id')
                ->where('event.revision', '=', fn (QueryBuilder $latest) =>
                    $latest->from('lost_game_search_events')->whereColumn('game_id', 'games.id')
                        ->selectRaw('MAX(revision)'))
                ->where('event.state', 'searching'));
    }
}
