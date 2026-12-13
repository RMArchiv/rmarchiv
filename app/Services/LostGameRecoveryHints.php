<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class LostGameRecoveryHints
{
    public function member(User $actor): User
    {
        LostGameSearchRegister::requireEnabled();
        $fresh = User::findOrFail($actor->id);
        abort_if($fresh->isBanned(), 403);
        return $fresh;
    }

    public function activeSearch(int $gameId): object
    {
        $event = DB::table('lost_game_search_events')->where('game_id', $gameId)
            ->orderByDesc('revision')->first(['id', 'revision', 'state']);
        abort_unless(app(LostGameVisibilityGuard::class)->held($gameId) && $event && $event->state === 'searching'
            && app(LostGameSearchRegister::class)->searchHasActors($gameId,(int)$event->revision), 404);
        return $event;
    }

    public function submit(User $actor, int $gameId, int $revision, string $hint, int $generation): void
    {
        $actor = $this->member($actor);
        $hint = trim($hint);
        abort_unless($revision >= 1 && $revision <= 4294967295, 422);
        // Plain text, never rendered as Markdown or fetched as a URL.
        abort_if($hint === '' || mb_strlen($hint) > 1000
            || preg_match('/[\\x00-\\x08\\x0b\\x0c\\x0e-\\x1f\\x7f\\x{10000}-\\x{10ffff}]/u', $hint) !== 0, 422);
        DB::transaction(function () use ($actor, $gameId, $revision, $hint, $generation) {
            LostGameSearchRegister::requireEnabled(true);
            $fresh = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_if($fresh->isBanned(),403);
            app(PlaytimeGeneration::class)->requireCurrent($fresh,$generation);
            Game::catalogVisible(false)->lockForUpdate()->findOrFail($gameId);
            $event = $this->activeSearch($gameId);
            abort_unless((int) $event->revision === $revision, 409);
            $prior = DB::table('lost_game_recovery_hints')->where('search_event_id', $event->id)
                ->where('submitted_by', $actor->id)->first(['hint']);
            if ($prior) {
                abort_unless($prior->hint === $hint, 409);
                return;
            }
            DB::table('lost_game_recovery_hints')->insert([
                'search_event_id' => $event->id,
                'submitted_by' => $actor->id,
                'hint' => $hint,
                'created_at' => now(),
            ]);
        }, 3);
    }
}
