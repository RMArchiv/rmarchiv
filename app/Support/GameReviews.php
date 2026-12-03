<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Builder;

final class GameReviews
{
    /** A review is an existing comment row carrying a recorded vote. */
    public static function isReview($comment): bool
    {
        return (int)$comment->vote_up !== 0 || (int)$comment->vote_down !== 0;
    }

    public static function isValidVote($comment): bool
    {
        return ((int)$comment->vote_up === 1 && (int)$comment->vote_down === 0)
            || ((int)$comment->vote_up === 0 && (int)$comment->vote_down === 1);
    }

    public static function validVotes(Builder $query): Builder
    {
        return $query->where('deleted',0)->where(function ($query) {
            $query->where(fn ($q) => $q->where('vote_up',1)->where('vote_down',0))
                ->orWhere(fn ($q) => $q->where('vote_up',0)->where('vote_down',1));
        });
    }

    /** Latest valid visible vote per user, without losing older review text. */
    public static function current(Collection $comments): Collection
    {
        return $comments->filter(fn ($row) => (int)$row->deleted === 0 && !$row->trashed() && self::isValidVote($row))
            ->sortBy([['created_at','desc'],['id','desc']])->unique('user_id');
    }

    /** Text belongs to discussion, regardless of the recorded vote. Preserve legacy HTML-only comments. */
    public static function hasComment($comment): bool
    {
        return trim((string)$comment->comment_md) !== '' || trim((string)$comment->comment_html) !== '';
    }

    public static function partition(Collection $comments, ?int $viewer): array
    {
        $visible = $comments->filter(fn ($row) => (int)$row->deleted === 0 && !$row->trashed());
        $current = self::current($visible);
        // A historical combined row contributes independently to both projections.
        $reviews = $visible->filter(fn ($row) => self::isReview($row));
        $discussion = $visible->filter(fn ($row) => self::hasComment($row));
        return [
            'reviews'=>$reviews->sortBy([['created_at','desc'],['id','desc']])->values(),
            'discussion'=>$discussion->values(),
            'currentIds'=>$current->pluck('id')->map(fn ($id)=>(int)$id)->all(),
            'viewerRated'=>$viewer !== null && $current->contains(fn ($row)=>(int)$row->user_id === $viewer),
        ];
    }
}
