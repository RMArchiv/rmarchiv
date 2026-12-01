<?php

namespace App\Policies;

use App\Models\User;
use Cmgmyr\Messenger\Models\Thread;

class MessengerThreadPolicy
{
    public function view(User $user, Thread $thread): bool
    {
        return !$user->isBanned() && $thread->participants()->where('user_id', $user->id)->exists();
    }

    public function reply(User $user, Thread $thread): bool
    {
        return $this->view($user, $thread);
    }
}
