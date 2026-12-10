<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Game;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/** Read-only history for an already visibility-checked game. */
final class GameHistory
{
    public static function query(Game $game): Builder
    {
        return Activity::query()->where('subject_type', Game::class)
            ->where('subject_id', $game->id)
            ->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Preview contains only known event/field labels and timestamps, no raw values or actors. */
    public static function preview(Game $game): Collection
    {
        return self::query($game)->limit(3)->get(['id','description','properties','created_at'])
            ->map(fn (Activity $entry) => self::publicEntry($entry));
    }

    /** Shared public projection: never display arbitrary legacy descriptions or keys. */
    public static function publicEntry(Activity $entry): array
    {
        $event = in_array($entry->description, ['created','updated','deleted','restored'], true)
            ? $entry->description : 'other';
        $fields = [];
        if ($event === 'updated') {
            $old = $entry->changes()->get('old');
            $new = $entry->changes()->get('attributes');
            if (is_array($old) && is_array($new)) {
                foreach (array_keys(__('history_ui.fields')) as $field) {
                    if (array_key_exists($field,$old) !== array_key_exists($field,$new)
                        || ($old[$field] ?? null) !== ($new[$field] ?? null)) {
                        $fields[] = $field;
                    }
                }
            }
        }
        return ['id'=>$entry->id,'event'=>$event,'date'=>$entry->created_at,'fields'=>$fields];
    }
}
