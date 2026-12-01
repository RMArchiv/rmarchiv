<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function managePermissions(User $actor): bool
    {
        return !$actor->isBanned() && $actor->hasPermission('admin-user')
            && $actor->hasRole(['owner', 'admin']);
    }

    public function assign(User $actor, User $target): bool
    {
        return $this->managePermissions($actor) && $this->canManageTarget($actor, $target);
    }

    public function moderate(User $actor, User $target): bool
    {
        return !$actor->isBanned() && $actor->hasPermission('admin-user')
            && $this->canManageTarget($actor, $target);
    }

    private function canManageTarget(User $actor, User $target): bool
    {
        if ((int) $actor->id === (int) $target->id) {
            return false;
        }
        if ($actor->hasRole('owner')) {
            return true;
        }
        return !$target->hasRole(['owner', 'admin'])
            && !$target->hasPermission('admin-user') && !(bool) $target->is_admin
            && !(bool) $target->settings?->is_admin;
    }
}
