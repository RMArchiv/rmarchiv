<?php

namespace App\Policies;

use App\Models\GamesFile;
use App\Models\User;

class GamesFilePolicy
{
    public function update(User $user, GamesFile $file): bool
    {
        return !$user->isBanned() && $user->hasPermission('create-games');
    }

    public function moderate(User $user, GamesFile $file): bool
    {
        return !$user->isBanned() && $user->hasRole(['admin', 'owner']);
    }

    public function delete(User $user, GamesFile $file): bool
    {
        return !$user->isBanned() && $user->hasPermission('admin-games');
    }
}
