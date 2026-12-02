<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserReport;

class UserReportPolicy
{
    public function create(User $user): bool
    {
        return !$user->isBanned();
    }

    public function view(User $user, UserReport $report): bool
    {
        return !$user->isBanned()
            && ((int) $report->user_id === (int) $user->id || $this->moderate($user, $report));
    }

    public function moderate(User $user, UserReport $report): bool
    {
        return in_array($report->content_type, $this->moderationTypes($user), true);
    }

    public function moderationTypes(User $user): array
    {
        if ($user->isBanned()) {
            return [];
        }
        $types = [];
        if ($user->hasPermission('admin-games')) {
            $types[] = 'game';
        }
        $allContent = $user->hasRole(['admin', 'owner', 'moderator']);
        if ($allContent || $user->hasPermission('admin-comments')) {
            $types[] = 'comment';
        }
        if ($allContent || $user->hasPermission('mod-threads')) {
            $types[] = 'board_post';
        }
        return $types;
    }
}
