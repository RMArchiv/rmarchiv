<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

final class ArchiveDownload
{
    /** Resolve a stored archive path within its designated storage subtree. */
    public function path(?string $relative, string $folder, string $diskName = 'local'): string
    {
        abort_unless($relative !== null && str_starts_with($relative, $folder.'/')
            && !preg_match('~(?:^|/)(?:\.{1,2})(?:/|$)|[\\\\\x00-\x1f]~', $relative), 404);
        $disk = Storage::disk($diskName);
        $storageRoot = realpath($disk->path(''));
        $root = realpath($disk->path($folder));
        $path = $disk->path($relative);
        $resolved = realpath($path);
        abort_unless($storageRoot !== false && $root === $storageRoot.DIRECTORY_SEPARATOR.$folder
            && $resolved !== false
            && $resolved === $storageRoot.DIRECTORY_SEPARATOR.$relative
            && !is_link($path) && is_file($resolved), 404);

        return $resolved;
    }
}
