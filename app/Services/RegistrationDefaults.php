<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserRole;
use App\Models\UserSetting;
use RuntimeException;

final class RegistrationDefaults
{
    // Existing ordinary-member capabilities, verified against Dev's user role.
    // New permissions require a deliberate review before being granted on signup.
    private const MEMBER_PERMISSIONS = [
        'create-awards', 'create-game-comments', 'create-game-screenshots',
        'create-games', 'create-logos', 'create-news', 'create-news-comments',
        'create-posts', 'create-shoutbox', 'create-threads', 'login',
    ];

    public function role(?int $configuredId = null): UserRole
    {
        $query = UserRole::where('name', 'user');
        if ($configuredId !== null) {
            $query->whereKey($configuredId);
        }

        $role = $query->lockForUpdate()->first();
        if (!$role || $role->permissions()->whereNotIn('name', self::MEMBER_PERMISSIONS)->exists()) {
            throw new RuntimeException('Unsafe or missing default registration role.');
        }

        return $role;
    }

    public function settings(User $user): void
    {
        if (!$user->settings()->exists()) {
            UserSetting::create([
                'avatar_path' => '',
                'user_id' => $user->id,
                'is_admin' => 0,
                'is_moderator' => 0,
                'is_banned' => 0,
                'language' => '',
                'download_template' => '',
            ]);
        }
    }

    public function initialize(User $user, ?UserRole $role): void
    {
        $this->settings($user);
        if ($role !== null) {
            $user->addRole($role);
        }
    }
}
