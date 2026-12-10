<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\BoardThread;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class BoardSubscriptions
{
    private static function owned(int $userId): Builder
    {
        return DB::table('board_thread_subscriptions')->where('board_thread_subscriptions.user_id', $userId);
    }

    public static function contains(?User $viewer, int $threadId): bool
    {
        return $viewer !== null && !$viewer->isBanned()
            && self::owned((int) $viewer->id)->where('thread_id', $threadId)->exists();
    }

    /** All own subscriptions, including unavailable topics so they can be removed. */
    public static function topics(User $viewer)
    {
        abort_if($viewer->isBanned(), 403);
        return self::owned((int) $viewer->id)
            ->join('board_threads as t', 't.id', '=', 'board_thread_subscriptions.thread_id')
            ->leftJoin('board_cats as c', 'c.id', '=', 't.cat_id')
            ->select('t.id', 't.title', 't.closed', 't.last_created_at', 'c.title as category_title')
            ->selectRaw('c.id IS NOT NULL AND EXISTS (SELECT 1 FROM board_posts p WHERE p.thread_id = t.id AND p.cat_id = t.cat_id) AS available')
            ->orderByDesc('t.last_created_at')->orderByDesc('t.id')->paginate(25);
    }

    public static function replace(User $actor, int $threadId, bool $enabled): void
    {
        DB::transaction(function () use ($actor, $threadId, $enabled) {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_if($user->isBanned(), 403);
            $thread = BoardThread::query()->lockForUpdate()->findOrFail($threadId);
            if ($enabled) {
                abort_unless(DB::table('board_cats')->where('id', $thread->cat_id)->exists()
                    && DB::table('board_posts')->where('thread_id', $thread->id)
                        ->where('cat_id', $thread->cat_id)->exists(), 404);
                DB::table('board_thread_subscriptions')->upsert([
                    ['user_id' => $user->id, 'thread_id' => $thread->id, 'created_at' => now()],
                ], ['user_id', 'thread_id'], ['thread_id']);
            } else {
                self::owned((int) $user->id)->where('thread_id', $thread->id)->delete();
            }
        }, 3);
    }

    public static function records(User $actor): iterable
    {
        foreach (self::owned((int) $actor->id)->lazyById(200, 'thread_id') as $row) {
            yield ['kind' => 'forum_subscription', 'thread_id' => (int) $row->thread_id, 'created_at' => $row->created_at];
        }
    }
}
