<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\BoardCat;
use App\Models\BoardPost;
use App\Models\BoardThread;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class BoardReactions
{
    /** Aggregate only, plus the current viewer's own state. One query per page. */
    public static function forPosts(Collection $posts, ?int $viewer): array
    {
        if ($posts->isEmpty()) return [];
        return DB::table('board_post_reactions')->whereIn('post_id', $posts->pluck('id'))
            ->groupBy('post_id')
            ->selectRaw('post_id, COUNT(*) AS total, MAX(CASE WHEN user_id = ? THEN 1 ELSE 0 END) AS own', [$viewer])
            ->get()->mapWithKeys(fn ($row) => [(int) $row->post_id => [
                'total' => (int) $row->total, 'own' => (bool) $row->own,
            ]])->all();
    }

    /** Desired state, not toggle: repeated requests leave the same result. */
    public static function replace(User $actor, int $threadId, int $postId, bool $enabled): void
    {
        DB::transaction(function () use ($actor, $threadId, $postId, $enabled) {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_if($user->isBanned(), 403);
            $thread = BoardThread::query()->lockForUpdate()->findOrFail($threadId);
            abort_unless(BoardCat::query()->whereKey($thread->cat_id)->exists(), 404);
            $post = BoardPost::query()->whereThreadId($threadId)
                ->where('cat_id', $thread->cat_id)->lockForUpdate()->findOrFail($postId);
            if ($enabled) {
                Gate::forUser($user)->authorize('reply', $thread);
                // Keep the original creation time on repeated requests.
                DB::table('board_post_reactions')->upsert([
                    ['user_id' => $user->id, 'post_id' => $post->id, 'created_at' => now()],
                ], ['user_id', 'post_id'], ['post_id']);
            } else {
                // Withdrawal is permitted after closure or permission loss.
                DB::table('board_post_reactions')->where('user_id', $user->id)->where('post_id', $post->id)->delete();
            }
        }, 3);
    }

    public static function records(User $actor): iterable
    {
        foreach (DB::table('board_post_reactions')->where('user_id', $actor->id)->lazyById(200, 'post_id') as $row) {
            yield ['kind' => 'forum_reaction', 'post_id' => (int) $row->post_id,
                'reaction' => 'helpful', 'created_at' => $row->created_at];
        }
    }
}
