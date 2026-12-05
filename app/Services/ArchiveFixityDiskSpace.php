<?php

declare(strict_types=1);

namespace App\Services;

/** Host filesystem headroom probe; the database volume is monitored separately. */
class ArchiveFixityDiskSpace
{
    public function availableBytes(): float|false
    {
        return @disk_free_space(storage_path('app'));
    }
}
