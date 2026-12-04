<?php

namespace App\Support;

use App\Models\User;

final class GameVisibility
{
    public static function allowsNsfw(?User $viewer): bool
    {
        return $viewer !== null && !$viewer->isBanned()
            && (int) $viewer->settings?->show_nsfw === 1;
    }

    public static function allowsInternalQa(?User $viewer): bool
    {
        return $viewer !== null && !$viewer->isBanned() && $viewer->hasRole(['admin', 'owner']);
    }

    /** Apply to a game query or a join on the games table. No implicit admin bypass. */
    public static function apply($query, bool $allowNsfw = false, bool $allowInternalQa = false)
    {
        return $query->whereNull('games.deleted_at')
            ->where('games.is_banned', 0)
            ->when(!$allowInternalQa, fn ($query) => $query->where('games.internal_qa', 0))
            ->when(!$allowNsfw, fn ($query) => $query->where('games.nsfw', 0));
    }
}
