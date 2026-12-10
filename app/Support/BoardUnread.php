<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\BoardPost;
use App\Models\BoardThread;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class BoardUnread
{
    /** One batched query for the first existing unread ID in each visible thread. */
    public static function firstPosts(Collection $threads, ?int $userId): array
    {
        if ($userId === null || $threads->isEmpty()) return [];

        $threadIds = $threads->pluck('id')->all();
        // Historical duplicate tracker rows are resolved deterministically.
        // Equal-second timestamps are ambiguous and therefore remain unread.
        $legacy = DB::table('board_threads_tracker')->where('user_id', $userId)
            ->whereIn('thread_id', $threadIds)->groupBy('thread_id')
            ->selectRaw('thread_id, MAX(last_read) AS cutoff');

        return DB::table('board_posts as p')->whereIn('p.thread_id', $threadIds)
            ->leftJoinSub($legacy, 'legacy', 'legacy.thread_id', '=', 'p.thread_id')
            ->leftJoin('board_read_states as state', function ($join) use ($userId) {
                $join->on('state.thread_id', '=', 'p.thread_id')->where('state.user_id', '=', $userId);
            })
            ->leftJoin('board_read_posts as seen', function ($join) use ($userId) {
                $join->on('seen.post_id', '=', 'p.id')->on('seen.thread_id', '=', 'p.thread_id')
                    ->where('seen.user_id', '=', $userId);
            })
            ->whereNull('seen.post_id')
            ->whereRaw('NOT COALESCE((state.user_id IS NULL AND p.created_at < legacy.cutoff)
                OR (state.user_id IS NOT NULL AND p.id <= state.legacy_max_post_id
                    AND p.created_at < state.legacy_before), 0)')
            ->groupBy('p.thread_id')->selectRaw('p.thread_id, MIN(p.id) AS first_post')
            ->pluck('first_post', 'thread_id')->map(fn ($id) => (int) $id)->all();
    }

    public static function ids(Collection $threads, ?int $userId): array
    {
        return array_keys(self::firstPosts($threads, $userId));
    }

    /**
     * Only server-selected displayed post IDs (or a newly created first post)
     * are eligible. No client-supplied progress, timestamps or other user IDs.
     * Serialize a user's writes with account erasure, and thread writes with
     * replies. Store a set, never a high-water cursor that skips unseen pages.
     */
    public static function markPage(int $userId, int $threadId, array $displayedIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $displayedIds)));
        if (!$ids || count($ids) > BoardPost::THREAD_PAGE_SIZE) return;

        DB::transaction(function () use ($userId, $threadId, $ids) {
            $user = User::query()->lockForUpdate()->find($userId);
            if (!$user || $user->isBanned() || !BoardThread::query()->lockForUpdate()->find($threadId)) return;
            $actual = DB::table('board_posts')->where('thread_id', $threadId)
                ->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
            if ($actual->isEmpty()) return;

            $state = DB::table('board_read_states')->where('user_id', $userId)->where('thread_id', $threadId);
            if (!$state->exists()) {
                $cutoff = DB::table('board_threads_tracker')->where('user_id', $userId)
                    ->where('thread_id', $threadId)->max('last_read');
                DB::table('board_read_states')->insert([
                    'user_id' => $userId, 'thread_id' => $threadId,
                    'legacy_before' => $cutoff,
                    'legacy_max_post_id' => $cutoff === null ? 0 :
                        (int) DB::table('board_posts')->where('thread_id', $threadId)->max('id'),
                ]);
            }
            $rows = $actual->map(fn ($id) => [
                'user_id' => $userId, 'thread_id' => $threadId, 'post_id' => (int) $id,
            ])->all();
            DB::table('board_read_posts')->upsert($rows, ['user_id', 'post_id'], ['post_id']);
            // Older readers retain their original approximate timestamp semantics.
            // Precise readers use the frozen baseline, never this mirror.
            DB::table('board_threads_tracker')->updateOrInsert([
                'user_id' => $userId, 'thread_id' => $threadId,
            ], ['last_read' => now()]);
        }, 3);
    }

    /** Supplement the owner-scoped privacy export, including legacy history. */
    public static function records(User $actor): iterable
    {
        foreach (DB::table('board_threads_tracker')->where('user_id', $actor->id)->lazyById(200) as $row) {
            yield ['kind' => 'forum_read_legacy', 'id' => (int) $row->id, 'thread_id' => (int) $row->thread_id,
                'last_read' => $row->last_read, 'created_at' => $row->created_at, 'updated_at' => $row->updated_at];
        }
        foreach (DB::table('board_read_states')->where('user_id', $actor->id)->lazyById(200, 'thread_id') as $row) {
            yield ['kind' => 'forum_read_state', 'thread_id' => (int) $row->thread_id,
                'legacy_before' => $row->legacy_before, 'legacy_max_post_id' => (int) $row->legacy_max_post_id];
        }
        foreach (DB::table('board_read_posts')->where('user_id', $actor->id)->lazyById(200, 'post_id') as $row) {
            yield ['kind' => 'forum_read_post', 'thread_id' => (int) $row->thread_id, 'post_id' => (int) $row->post_id];
        }
    }
}
