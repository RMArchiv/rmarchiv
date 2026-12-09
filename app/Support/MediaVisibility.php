<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Comment;
use App\Models\Game;
use App\Models\User;
use App\Services\CommentTarget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

final class MediaVisibility
{
    /** A registered attachment uses its current parent, never a stored public flag. */
    public static function content(Model $parent, ?User $viewer, bool $allowGameEditor = true): bool
    {
        if ($viewer?->isBanned()) return false;
        if ($parent instanceof Game) {
            if ($parent->deleted_at !== null || ($parent->internal_qa && !GameVisibility::allowsInternalQa($viewer))) {
                return false;
            }
            return Game::visibleTo($viewer)->whereKey($parent->id)->exists()
                || ($allowGameEditor && $viewer && Gate::forUser($viewer)->allows('update', $parent));
        }
        if ($parent instanceof Comment) {
            return $parent->deleted_at === null && (int)$parent->deleted === 0
                && CommentTarget::findForViewer($parent->content_type, $parent->content_id, $viewer) !== null;
        }
        return Gate::forUser($viewer)->allows('view', $parent);
    }
}
