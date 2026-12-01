<?php
namespace App\Policies;

use App\Models\News;
use App\Models\User;

class NewsPolicy
{
    public function create(User $user): bool
    {
        return !$user->isBanned();
    }

    public function update(User $user, News $news): bool
    {
        return !$user->isBanned() && $user->hasRole(['admin', 'owner', 'moderator']);
    }

    public function delete(User $user, News $news): bool
    {
        return $this->update($user, $news);
    }

    public function approve(User $user, News $news): bool
    {
        return $this->update($user, $news) && $user->hasPermission('approve-news');
    }

    public function view(?User $user, News $news): bool
    {
        return (int) $news->approved === 1 || ($user && !$user->isBanned()
            && ((int) $news->user_id === (int) $user->id || $this->update($user, $news)));
    }
}
