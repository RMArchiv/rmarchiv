<?php

namespace App\Services;

use App\Models\BoardPost;
use App\Models\Comment;
use App\Models\User;
use App\Models\UserReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class ReportTarget
{
    public const TYPES = ['game', 'comment', 'news', 'resource', 'event', 'board_post'];

    public static function find(string $type, int $id): ?Model
    {
        if ($type === 'comment') {
            $comment = Comment::where('deleted', 0)->find($id);
            return $comment && CommentTarget::find($comment->content_type, $comment->content_id)
                ? $comment : null;
        }
        if ($type === 'board_post') {
            return BoardPost::whereHas('thread', fn (Builder $thread) => $thread
                ->whereColumn('board_threads.cat_id', 'board_posts.cat_id')->whereHas('cat'))->find($id);
        }

        return CommentTarget::find($type, $id);
    }

    /**
     * A general comment moderator must not gain access to private events or
     * drafts via the reporting queue. Retain reports on soft-deleted comments
     * for authorized moderators; only full-context moderators can review
     * orphaned historical reports whose privacy classification is unknown.
     */
    public static function moderationQuery(User $user, array $types): Builder
    {
        $query = UserReport::query()->whereIn('content_type', $types);
        $eventAccess = $user->hasPermission('admin-user');
        $draftAccess = $user->hasRole(['admin', 'owner', 'moderator']);

        if ($eventAccess && $draftAccess) {
            return $query;
        }

        return $query->where(function (Builder $reports) use ($user, $eventAccess, $draftAccess) {
            $reports->where('content_type', '!=', 'comment')
                ->orWhere(function (Builder $commentReports) use ($user, $eventAccess, $draftAccess) {
                    $commentReports->where('content_type', 'comment')
                        ->whereHas('comment', function (Builder $comments) use ($user, $eventAccess, $draftAccess) {
                            $comments->withTrashed()
                                ->whereIn('content_type', CommentTarget::TYPES);
                            if (!$eventAccess) {
                                $comments->where('content_type', '!=', 'event');
                            }
                            if (!$draftAccess) {
                                $comments->where(function (Builder $targets) use ($user) {
                                    $targets->where('content_type', '!=', 'news')
                                        ->orWhereHas('news', fn (Builder $news) => $news->where(function (Builder $visible) use ($user) {
                                            $visible->where('approved', 1)->orWhere('user_id', $user->id);
                                        }));
                                });
                            }
                        });
                });
        });
    }
}
