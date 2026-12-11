<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

/** Optional account allowlist for a disposable QA-only resource-library activation. */
final class ResourceLibraryQaAccess
{
    public function allows(?User $actor): bool
    {
        if (config('resource_library.qa_only')!==true) return $actor!==null && !$actor->isBanned();
        if (!$actor || $actor->isBanned()) return false;
        $ids=config('resource_library.qa_user_ids',[]);
        return HistoricalMediaBindings::isolatedTest() && $actor->name==='RMArchiv-QA'
            && is_array($ids) && in_array((int)$actor->id,$ids,true);
    }
}
