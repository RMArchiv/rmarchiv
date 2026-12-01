<?php
namespace App\Policies;

use App\Models\User;
use App\Models\Comment;

class CommentPolicy
{
    public function create(User $user, string $type): bool
    {
        if ($user->isBanned()) {
            return false;
        }
        // The previous web middleware granted either permission for all four types.
        // Preserve that contract for both clients until role migration is explicitly approved.
        return in_array($type, ['game', 'news', 'resource', 'event'], true)
            && ($user->hasPermission('create-game-comments') || $user->hasPermission('create-news-comments'));
    }

    public function moderate(User $user, Comment $comment): bool
    {
        return !$user->isBanned() && $user->hasPermission('admin-comments');
    }
}
