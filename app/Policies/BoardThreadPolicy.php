<?php

namespace App\Policies;

use App\Models\BoardThread;
use App\Models\User;

class BoardThreadPolicy
{
    public function create(User $user): bool
    {
        return !$user->isBanned() && $user->hasPermission('create-threads');
    }

    public function moderate(User $user, BoardThread $thread): bool
    {
        return !$user->isBanned() && $user->hasPermission('mod-threads');
    }

    public function reply(User $user, BoardThread $thread): bool
    {
        return !$user->isBanned() && $user->hasPermission('create-posts') && !(bool) $thread->closed;
    }

    public function rename(User $user, BoardThread $thread): bool
    {
        return !$user->isBanned() && ((int) $thread->user_id === (int) $user->id || $this->moderate($user, $thread));
    }

    public function managePoll(User $user, BoardThread $thread): bool
    {
        return $this->create($user) && $this->rename($user, $thread) && !(bool) $thread->closed;
    }

    public function vote(User $user, BoardThread $thread): bool
    {
        return $this->create($user) && !(bool) $thread->closed;
    }
}
