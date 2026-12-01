<?php
namespace App\Policies;

use App\Models\User;

class ResourcePolicy
{
    public function create(User $user): bool
    {
        return !$user->isBanned() && $user->hasPermission('create-games');
    }
}
