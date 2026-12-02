<?php

namespace App\Support;

use App\Models\BoardThreadsTracker;
use Illuminate\Support\Collection;
use Carbon\Carbon;

final class BoardUnread
{
    /** Request-local read state; never share a tracker across viewers. */
    public static function ids(Collection $threads, ?int $userId): array
    {
        if ($userId === null || $threads->isEmpty()) {
            return [];
        }
        $trackers = BoardThreadsTracker::where('user_id', $userId)
            ->whereIn('thread_id', $threads->pluck('id'))->get()->keyBy('thread_id');

        return $threads->filter(function ($thread) use ($trackers) {
            $tracker = $trackers->get($thread->id);
            return !$tracker || Carbon::parse($tracker->last_read)->lt(Carbon::parse($thread->last_created_at));
        })->pluck('id')->all();
    }
}
