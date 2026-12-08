<?php

namespace App\Policies;

use App\Models\GamesFile;
use App\Models\User;

class GamesFilePolicy
{
    private function allowsInternal(User $user, GamesFile $file): bool
    {
        return $file->game()->where('internal_qa', 0)->exists()
            || \App\Support\GameVisibility::allowsInternalQa($user);
    }

    public function download(?User $user, GamesFile $file): bool|\Illuminate\Auth\Access\Response
    {
        if ($file->isInternalQa() && !\App\Support\GameVisibility::allowsInternalQa($user)) {
            return \Illuminate\Auth\Access\Response::denyAsNotFound();
        }
        return $this->allowsVisibleFile($user, $file) && $file->game()->visibleTo($user)->exists();
    }

    /** File-level part of download authorization, only sufficient after checking parent visibility. */
    public function allowsVisibleFile(?User $user, GamesFile $file): bool
    {
        return (!$user || !$user->isBanned()) && !$file->trashed()
            && (int) $file->forbidden === 0;
    }

    /** Machine identity is verified separately, never inferred from web roles. */
    public function backup(User $user, GamesFile $file): bool
    {
        return app(\App\Services\BackupPermission::class)->allows($user) && !$file->trashed()
            && (int) $file->forbidden === 0 && $file->game()->catalogVisible(true)->exists();
    }

    public function play(User $user, GamesFile $file): bool|\Illuminate\Auth\Access\Response
    {
        return $this->download($user, $file);
    }

    public function update(User $user, GamesFile $file): bool
    {
        return !$user->isBanned() && $user->hasPermission('create-games') && $this->allowsInternal($user, $file);
    }

    public function moderate(User $user, GamesFile $file): bool
    {
        return !$user->isBanned() && $user->hasRole(['admin', 'owner']);
    }

    public function delete(User $user, GamesFile $file): bool
    {
        return !$user->isBanned() && $user->hasPermission('admin-games') && $this->allowsInternal($user, $file);
    }

    public function restoreWithdrawn(User $user, GamesFile $file): bool
    {
        return $this->delete($user, $file) && $file->trashed();
    }
}
