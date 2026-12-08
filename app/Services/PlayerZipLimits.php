<?php

namespace App\Services;

final class PlayerZipLimits
{
    public const MAX_ARCHIVE_BYTES = StagedUpload::MAX_GAME_BYTES;
    public const MAX_RUNTIME_ENTRIES = 100000;
    public const MAX_INDEX_ENTRIES = 20000;
    public const MAX_INDEX_EXPANDED_BYTES = 4294967296;
    public const MAX_MEMBER_BYTES = 64 * 1024 * 1024;
}
