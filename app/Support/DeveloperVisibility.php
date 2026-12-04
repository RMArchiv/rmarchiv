<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

final class DeveloperVisibility
{
    public static function allowsInternalQa(?User $viewer): bool
    {
        return $viewer !== null && !$viewer->isBanned()
            && $viewer->hasRole(['admin', 'owner']);
    }

    /** Apply the same default-deny rule to Eloquent and query-builder developer queries. */
    public static function apply($query, bool $allowInternalQa = false)
    {
        return $query->whereNull('developer.deleted_at')
            ->when(!$allowInternalQa, fn ($query) => $query->where('developer.internal_qa', 0));
    }
}
