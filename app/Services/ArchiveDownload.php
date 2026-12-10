<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ArchiveDownload
{
    /** Stream an already authorized, resolved backup archive without shared caching. */
    public function privateBackupAttachment(string $path, int $fileId): BinaryFileResponse
    {
        // Laravel's download factory passes public=true to BinaryFileResponse,
        // which overrides a private Cache-Control header. Keep it private.
        $response = new BinaryFileResponse($path, 200, ['Cache-Control'=>'private, no-store'], false);
        return $response->setContentDisposition('attachment', (string) $fileId);
    }

    /** Resolve a stored archive path within its designated storage subtree. */
    public function path(?string $relative, string $folder, string $diskName = 'local'): string
    {
        return $this->resolve($relative, $folder, $diskName, false);
    }

    /** A public game archive must contain readable bytes, as in the release overview. */
    public function availableGamePath(?string $relative): string
    {
        $path = $this->path($relative, 'games');
        clearstatcache(true, $path);
        $size = @filesize($path);
        abort_unless(is_readable($path) && is_int($size) && $size > 0, 404);
        return $path;
    }

    /** Missing regular files in an existing canonical directory may use a safe placeholder. */
    public function pathOrMissing(?string $relative, string $folder, string $diskName = 'local'): ?string
    {
        return $this->resolve($relative, $folder, $diskName, true);
    }

    private function resolve(?string $relative, string $folder, string $diskName, bool $allowMissing): ?string
    {
        abort_unless($relative !== null && str_starts_with($relative, $folder.'/')
            && !preg_match('~(?:^|/)(?:\.{1,2})(?:/|$)|[\\\\\x00-\x1f]~', $relative), 404);
        $disk = Storage::disk($diskName);
        $storageRoot = realpath($disk->path(''));
        $root = realpath($disk->path($folder));
        $path = $disk->path($relative);
        $resolved = realpath($path);
        abort_unless($storageRoot !== false && $root === $storageRoot.DIRECTORY_SEPARATOR.$folder, 404);
        if ($allowMissing && $resolved === false && !is_link($path) && !file_exists($path)
            && realpath(dirname($path)) === dirname($storageRoot.DIRECTORY_SEPARATOR.$relative)) {
            return null;
        }
        abort_unless($resolved !== false
            && $resolved === $storageRoot.DIRECTORY_SEPARATOR.$relative
            && !is_link($path) && is_file($resolved), 404);

        return $resolved;
    }
}
