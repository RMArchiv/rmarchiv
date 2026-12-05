<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\UserGameState;

final class UserGameStatePolicy
{
    public function viewAny(User $user): bool
    {
        return config('library.enabled') === true && !$user->isBanned();
    }

    public function export(User $user): bool
    {
        return !$user->isBanned();
    }

    public function removeOwn(User $user, UserGameState $state): bool
    {
        return $this->export($user) && (int)$state->user_id === (int)$user->id;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, UserGameState $state): bool
    {
        return $this->viewAny($user) && (int)$state->user_id === (int)$user->id;
    }

    public function update(User $user, UserGameState $state): bool
    {
        return $this->view($user,$state);
    }

    public function delete(User $user, UserGameState $state): bool
    {
        return $this->view($user,$state);
    }
}
