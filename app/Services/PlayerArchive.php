<?php

namespace App\Services;

use ZipArchive;

/**
 * Read one bounded, regular ZIP member without extracting it to disk.
 * The archived content is still untrusted and must not be executed on the
 * application origin. The player isolation contract is handled separately.
 */
final class PlayerArchive
{
    private const MAX_MEMBER_BYTES = 64 * 1024 * 1024;

    public function __construct(private ArchiveDownload $archive)
    {
    }

    public function member(?string $archivePath, ?string $member): string
    {
        $this->validateMember($member);
        $path = $this->archive->path($archivePath, 'games');
        $zip = new ZipArchive();
        abort_unless(@$zip->open($path, ZipArchive::RDONLY) === true, 404);

        try {
            $stat = $zip->statName($member);
            abort_unless(is_array($stat) && $stat['name'] === $member, 404);
            abort_if($stat['size'] < 0 || $stat['size'] > self::MAX_MEMBER_BYTES, 413);
            // Unix ZIP entries can encode symlinks, directories and devices.
            // Non-Unix creators have no portable Unix file-type information.
            $opsys = $attributes = 0;
            abort_unless($zip->getExternalAttributesIndex($stat['index'], $opsys, $attributes), 404);
            if ($opsys === ZipArchive::OPSYS_UNIX) {
                $type = ($attributes >> 16) & 0170000;
                abort_unless($type === 0 || $type === 0100000, 404);
            }

            // Limit the actual decompressed bytes as well as declared size.
            $stream = @$zip->getStream($member);
            abort_unless(is_resource($stream), 404);
            try {
                $data = @stream_get_contents($stream, self::MAX_MEMBER_BYTES + 1);
            } finally {
                fclose($stream);
            }
            abort_unless(is_string($data), 404);
            abort_if(strlen($data) > self::MAX_MEMBER_BYTES, 413);
            abort_unless(strlen($data) === $stat['size'], 404);
            return $data;
        } finally {
            $zip->close();
        }
    }

    public function validateMember(?string $member): void
    {
        abort_unless(is_string($member) && $member !== '' && strlen($member) <= 4096
            && !str_starts_with($member, '/') && !str_ends_with($member, '/')
            && !preg_match('~(?:^|/)(?:\.{1,2})(?:/|$)|[\\\\:\x00-\x1f\x7f]~', $member)
            && !str_contains($member, '//'), 404);
    }
}
