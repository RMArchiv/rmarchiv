<?php

namespace App\Policies;

use App\Models\GamesFile;
use App\Models\User;

class GamesFilePolicy
{
    public function download(?User $user, GamesFile $file): bool
    {
        return (!$user || !$user->isBanned()) && !$file->trashed()
            && (int) $file->forbidden === 0 && $file->game()->where('is_banned', 0)->exists();
    }

    public function play(User $user, GamesFile $file): bool
    {
        return $this->download($user, $file);
    }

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

    public function restoreWithdrawn(User $user, GamesFile $file): bool
    {
        return $this->delete($user, $file) && $file->trashed();
    }
}
