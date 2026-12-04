<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class InternalQaClassification
{
    /**
     * Change one game's QA classification and append its audit event atomically.
     *
     * @return array{changed: bool, old: bool, new: bool, actor_label: string}
     */
    public function change(int $gameId, bool $newValue, string $reason): array
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason, 'UTF-8') > 2000) {
            throw new InvalidArgumentException('A non-empty reason of at most 2000 characters is required.');
        }

        return DB::transaction(function () use ($gameId, $newValue, $reason): array {
            /** @var Game $game */
            $game = Game::query()->lockForUpdate()->findOrFail($gameId);
            $oldValue = (bool) $game->getRawOriginal('internal_qa');

            $actor = Auth::user();
            $actorId = $actor instanceof User ? (int) $actor->getAuthIdentifier() : null;
            $host = gethostname();
            $actorLabel = $actorId !== null
                ? 'user:'.$actorId
                : 'host:'.(is_string($host) && $host !== '' ? $host : 'unknown');

            if ($oldValue === $newValue) {
                return [
                    'changed' => false,
                    'old' => $oldValue,
                    'new' => $newValue,
                    'actor_label' => $actorLabel,
                ];
            }

            // Narrow query-builder update intentionally bypasses the model guard:
            // this service is the sole supported lifecycle path for this field.
            $updated = DB::table('games')
                ->where('id', $gameId)
                ->where('internal_qa', (int) $oldValue)
                ->update(['internal_qa' => (int) $newValue, 'updated_at' => now()]);

            if ($updated !== 1) {
                throw new RuntimeException('Internal QA classification changed concurrently; no audit was written.');
            }

            DB::table('internal_qa_audit')->insert([
                'game_id' => $gameId,
                'old_value' => (int) $oldValue,
                'new_value' => (int) $newValue,
                'actor_id' => $actorId,
                'actor_label' => $actorLabel,
                'reason' => $reason,
                'created_at' => now(),
            ]);

            return [
                'changed' => true,
                'old' => $oldValue,
                'new' => $newValue,
                'actor_label' => $actorLabel,
            ];
        }, 3);
    }
}
