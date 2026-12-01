<?php
namespace App\Policies;

use App\Models\User;

class GamesCoupdecoeurPolicy
{
    public function create(User $user): bool
    {
        return !$user->isBanned() && $user->hasPermission('admin-cdc');
    }
}
