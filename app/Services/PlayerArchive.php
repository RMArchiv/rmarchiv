<?php

namespace App\Services;

use ZipArchive;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Read one bounded, regular ZIP member without extracting it to disk.
 * The archived content is still untrusted and must not be executed on the
 * application origin. The player isolation contract is handled separately.
 */
final class PlayerArchive
{
    public function __construct(private ArchiveDownload $archive, private PlayerReadCapacity $capacity)
    {
    }

    public function member(?string $archivePath, ?string $member): string
    {
        $this->validateMember($member);
        try {
            $path = $this->archive->path($archivePath, 'games');
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() !== 404) {
                throw $e;
            }
            $this->rejectUnavailableArchive();
        }
        clearstatcache(true, $path);
        $size = @filesize($path);
        if (!is_int($size) || $size <= 0 || !is_readable($path)) {
            $this->rejectUnavailableArchive();
        }
        abort_if($size > PlayerZipLimits::MAX_ARCHIVE_BYTES, 413);
        return $this->capacity->run(function () use ($path, $member) {
            $zip = new ZipArchive();
            // Apply the same structural consistency check as upload and indexing.
            if (@$zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
                $this->rejectUnavailableArchive();
            }
            try {
                abort_if($zip->numFiles > PlayerZipLimits::MAX_RUNTIME_ENTRIES, 413);
                return $this->readOpenMember($zip, $member);
            } finally {
                $zip->close();
            }
        });
    }

    /** Read and verify one member from an already bounded, read-only ZIP. */
    public function readOpenMember(ZipArchive $zip, string $member): string
    {
        $this->validateMember($member);
        $stat = $zip->statName($member);
        abort_unless(is_array($stat) && $stat['name'] === $member, 404);
        abort_if($stat['size'] < 0, 413);
        $this->rejectOversizedMember($stat['size']);
        abort_unless(($stat['encryption_method'] ?? 0) === 0, 404);
        // Unix ZIP entries can encode symlinks, directories and devices.
        // Non-Unix creators have no portable Unix file-type information.
        $opsys = $attributes = 0;
        abort_unless($zip->getExternalAttributesIndex($stat['index'], $opsys, $attributes), 404);
        abort_unless(self::entryTypeMatches($opsys, $attributes, false), 404);

        // Limit the actual decompressed bytes as well as declared size.
        $stream = @$zip->getStreamIndex($stat['index']);
        abort_unless(is_resource($stream), 404);
        try {
            $data = @stream_get_contents($stream, PlayerZipLimits::MAX_MEMBER_BYTES + 1);
        } finally {
            fclose($stream);
        }
        abort_unless(is_string($data), 404);
        $this->rejectOversizedMember(strlen($data));
        abort_unless(strlen($data) === $stat['size']
            && hash_equals(sprintf('%08x', $stat['crc']), hash('crc32b', $data)), 404);
        return $data;
    }

    private function rejectUnavailableArchive(): never
    {
        abort(404, 'Archive unavailable for player delivery.', [
            'X-RM-Player-Error' => 'archive-unavailable',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function rejectOversizedMember(int $size): void
    {
        abort_if($size > PlayerZipLimits::MAX_MEMBER_BYTES, 413,
            'Archive member exceeds the player size limit.', [
                'X-RM-Player-Error' => 'member-too-large',
                'Cache-Control' => 'private, no-store',
            ]);
    }

    /** Reject explicit nonregular types consistently in runtime and indexing. */
    public static function entryTypeMatches(int $opsys, int $attributes, bool $directory): bool
    {
        if ($opsys === ZipArchive::OPSYS_UNIX) {
            $type = ($attributes >> 16) & 0170000;
            return $type === 0 || $type === ($directory ? 0040000 : 0100000);
        }
        if ($opsys === ZipArchive::OPSYS_DOS) {
            // DOS volume labels are not files. A directory flag cannot identify a file.
            return ($attributes & 0x08) === 0 && ($directory || ($attributes & 0x10) === 0);
        }
        return true;
    }

    public function validateMember(?string $member): void
    {
        abort_unless(is_string($member) && $member !== '' && strlen($member) <= 4096
            && !str_starts_with($member, '/') && !str_ends_with($member, '/')
            && !preg_match('~(?:^|/)(?:\.{1,2})(?:/|$)|[\\\\:\x00-\x1f\x7f]~', $member)
            && !str_contains($member, '//'), 404);
    }
}
