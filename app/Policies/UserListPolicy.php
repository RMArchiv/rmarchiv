<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserList;

class UserListPolicy
{
    public function create(User $user): bool
    {
        return !$user->isBanned();
    }

    public function view(?User $user, UserList $list): bool
    {
        return !$user?->isBanned() && ($list->isPubliclyVisible() || ($user && (int)$user->id === (int)$list->user_id));
    }

    public function update(User $user, UserList $list): bool
    {
        return !$user->isBanned() && (int) $user->id === (int) $list->user_id;
    }

    public function delete(User $user, UserList $list): bool
    {
        return !$user->isBanned() && ($this->update($user, $list) || ($list->isPubliclyVisible() && $user->hasRole('admin')));
    }
}
