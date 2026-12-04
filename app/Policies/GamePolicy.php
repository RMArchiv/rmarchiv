<?php

namespace App\Policies;

use App\Models\Game;
use App\Models\User;

class GamePolicy
{
    private function allowsInternal(User $user, Game $game): bool
    {
        return !$game->internal_qa || \App\Support\GameVisibility::allowsInternalQa($user);
    }

    public function create(User $user): bool
    {
        // RMArchiv is a collaborative archive: create-games grants shared editing.
        return !$user->isBanned() && $user->hasPermission('create-games');
    }

    public function update(User $user, Game $game): bool
    {
        return $this->create($user) && $this->allowsInternal($user, $game);
    }

    public function delete(User $user, Game $game): bool
    {
        return $this->allowsInternal($user, $game) && !$user->isBanned() && $user->hasPermission('delete-games')
            && (int) $user->is_admin === 1;
    }

    public function changeVisibility(User $user, Game $game): bool
    {
        return $this->allowsInternal($user, $game) && !$user->isBanned() && $user->hasPermission('delete-games');
    }
}
