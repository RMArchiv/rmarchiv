<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function viewAny(User $user): bool
    {
        return !$user->isBanned() && $user->hasPermission('admin-user');
    }

    public function view(User $user, Event $event): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Event $event): bool
    {
        return $this->viewAny($user);
    }

    public function register(User $user, Event $event): bool
    {
        return $this->viewAny($user);
    }
}
