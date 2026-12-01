<?php

namespace App\Policies;

use App\Models\User;

class BoardCatPolicy
{
    public function manage(User $user): bool
    {
        return !$user->isBanned() && $user->hasPermission('admin-board')
            && $user->hasRole(['admin', 'owner', 'moderator']);
    }
}
