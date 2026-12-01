<?php

namespace App\Policies;

use App\Models\BoardPost;
use App\Models\User;

class BoardPostPolicy
{
    public function update(User $user, BoardPost $post): bool
    {
        return !$user->isBanned() && $user->hasPermission('create-posts')
            && ((int) $post->user_id === (int) $user->id || $user->hasPermission('mod-threads'));
    }
}
