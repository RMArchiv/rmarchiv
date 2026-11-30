<?php

namespace App\Policies;

use App\Models\User;
use App\Models\GamesSavegame;

class GamesSavegamePolicy
{
    public function view(User $user, GamesSavegame $save): bool
    {
        return !$user->isBanned() && (int) $user->id === (int) $save->user_id;
    }

    public function delete(User $user, GamesSavegame $save): bool
    {
        return $this->view($user, $save);
    }
}
