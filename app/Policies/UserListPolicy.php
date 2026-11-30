<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserList;

class UserListPolicy
{
    public function update(User $user, UserList $list): bool
    {
        return !$user->isBanned() && (int) $user->id === (int) $list->user_id;
    }

    public function delete(User $user, UserList $list): bool
    {
        return !$user->isBanned() && ($this->update($user, $list) || $user->hasRole('admin'));
    }
}
