<?php

namespace App\Services;

use ZipArchive;

/**
 * Bounded format checks only. This is not a malware scan or a guarantee
 * that an archived executable is safe to run.
 */
final class UploadContent
{
    private const IMAGE_TYPES = [
        'jpg' => IMAGETYPE_JPEG, 'jpeg' => IMAGETYPE_JPEG,
        'png' => IMAGETYPE_PNG, 'gif' => IMAGETYPE_GIF, 'webp' => IMAGETYPE_WEBP,
    ];

    private const FORMATS = [
        'rar' => ['application/vnd.rar', 'application/x-rar', 'application/x-rar-compressed'],
        '7z' => ['application/x-7z-compressed'],
        'lzh' => ['application/x-lha', 'application/x-lzh-compressed'],
        'gz' => ['application/gzip', 'application/x-gzip'],
        'exe' => ['application/vnd.microsoft.portable-executable', 'application/x-dosexec', 'application/x-msdownload'],
        'msi' => ['application/x-msi', 'application/x-ole-storage', 'application/CDFV2'],
        'dmg' => ['application/x-apple-diskimage'],
        'ace' => ['application/x-ace-compressed', 'application/x-ace'],
        'txt' => ['text/plain'],
        'pnd' => ['application/x-iso9660-image', 'application/x-squashfs'],
        'pacman' => ['application/zstd', 'application/x-xz', 'application/gzip', 'application/x-gzip'],
        'mp3' => ['audio/mpeg'],
        'wav' => ['audio/x-wav', 'audio/wav', 'audio/vnd.wave'],
        'ogg' => ['audio/ogg', 'application/ogg'],
        'mid' => ['audio/midi', 'audio/x-midi'],
        'midi' => ['audio/midi', 'audio/x-midi'],
        'flac' => ['audio/flac', 'audio/x-flac'],
        'm4a' => ['audio/mp4', 'audio/x-m4a'],
        'mp4' => ['video/mp4'],
        'webm' => ['video/webm'],
        'avi' => ['video/x-msvideo'],
        'mov' => ['video/quicktime'],
        'pdf' => ['application/pdf'],
    ];

    public static function supportsExtension(string $extension): bool
    {
        return isset(self::IMAGE_TYPES[$extension]) || isset(self::FORMATS[$extension])
            || in_array($extension, ['zip', 'apk'], true);
    }

    public static function image(string $path, string $extension): bool
    {
        if (!isset(self::IMAGE_TYPES[$extension])) {
            return false;
        }
        $info = @getimagesize($path);
        if (!is_array($info) || $info[2] !== self::IMAGE_TYPES[$extension]
            || $info[0] <= 0 || $info[1] <= 0 || $info[0] > 4096 || $info[1] > 4096
            || $info[0] * $info[1] > 4_000_000) {
            return false;
        }
        if ((new \finfo(FILEINFO_MIME_TYPE))->file($path) !== $info['mime']) {
            return false;
        }
        if ($info[2] === IMAGETYPE_WEBP && !function_exists('imagecreatefromwebp')) {
            return false;
        }
        $decoded = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };
        return $decoded instanceof \GdImage;
    }

    public static function check(string $path, string $extension, ?string $resourceType = null): bool
    {
        if (isset(self::IMAGE_TYPES[$extension])) {
            return ($resourceType === null || $resourceType === 'image' || $resourceType === 'archive')
                && filesize($path) <= 20 * 1024 * 1024 && self::image($path, $extension);
        }
        if ($resourceType === 'image') {
            return false;
        }

        // ZIP-based formats: verify central directory, no decompression or
        // extraction here. Original archives may intentionally contain old paths.
        if (in_array($extension, ['zip', 'apk'], true)) {
            if ($resourceType !== null && $resourceType !== 'archive') {
                return false;
            }
            $zip = new ZipArchive();
            if (@$zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
                return false;
            }
            try {
                return $zip->numFiles > 0 && $zip->numFiles <= 100_000;
            } finally {
                $zip->close();
            }
        }

        // A libmagic match alone can identify a truncated archive. Require
        // bounded structural evidence before accepting historical containers.
        if (in_array($extension, ['rar', '7z', 'lzh', 'gz'], true)
            && !self::historicalHeader($path, $extension)) {
            return false;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $formats = self::FORMATS;
        if (!in_array($mime, $formats[$extension] ?? [], true)) {
            return false;
        }
        return match ($resourceType) {
            'audio' => str_starts_with($mime, 'audio/') || ($extension === 'ogg' && $mime === 'application/ogg'),
            'video' => str_starts_with($mime, 'video/'),
            null, 'archive' => true,
            default => false,
        };
    }

    /**
     * Read at most 257 bytes, never unpack members. This is a conservative
     * envelope check, not complete archive integrity or malware validation.
     */
    private static function historicalHeader(string $path, string $extension): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        try {
            $stat = fstat($handle);
            if (!is_array($stat) || ($stat['mode'] & 0170000) !== 0100000
                || $stat['size'] <= 0 || $stat['size'] > StagedUpload::MAX_GAME_BYTES) {
                return false;
            }
            $size = $stat['size'];
            $header = fread($handle, min(257, $size));
            if (!is_string($header) || strlen($header) !== min(257, $size)) {
                return false;
            }
            return match ($extension) {
                'rar' => ($size >= 20 && str_starts_with($header, "Rar!\x1a\x07\x00"))
                    || ($size >= 15 && str_starts_with($header, "Rar!\x1a\x07\x01\x00")),
                '7z' => self::sevenZipHeader($header, $size),
                'lzh' => self::lhaHeader($header, $size),
                'gz' => $size >= 20 && str_starts_with($header, "\x1f\x8b\x08")
                    && (ord($header[3]) & 0xe0) === 0,
                default => false,
            };
        } finally {
            fclose($handle);
        }
    }

    private static function sevenZipHeader(string $header, int $size): bool
    {
        if ($size < 32 || !str_starts_with($header, "\x37\x7a\xbc\xaf\x27\x1c")
            || ord($header[6]) !== 0) {
            return false;
        }
        // Start-header CRC covers the offset, size and next-header CRC.
        $fields = unpack('Vcrc/Voffset/VoffsetHigh/Vlength/VlengthHigh', substr($header, 8, 20));
        if ($fields['crc'] !== crc32(substr($header, 12, 20))
            || $fields['offsetHigh'] !== 0 || $fields['lengthHigh'] !== 0) {
            return false;
        }
        // Subtraction avoids overflow and does not read the next header.
        $available = $size - 32;
        return $fields['offset'] <= $available
            && $fields['length'] <= $available - $fields['offset'];
    }

    private static function lhaHeader(string $header, int $size): bool
    {
        if ($size < 24 || !preg_match('/\A-[a-z]{2}[a-z0-9]-\z/D', substr($header, 2, 5))) {
            return false;
        }
        $level = ord($header[20]);
        if ($level === 0 || $level === 1) {
            $length = ord($header[0]);
            if ($length < 22 || $length + 2 > $size) {
                return false;
            }
            $checksum = array_sum(unpack('C*', substr($header, 2, $length))) & 0xff;
            return $checksum === ord($header[1]);
        }
        if ($level === 2) {
            $length = unpack('v', substr($header, 0, 2))[1];
            return $length >= 26 && $length <= $size;
        }
        if ($level === 3 && $size >= 32) {
            // Level 3 uses a four-byte word size and a 32-bit header length.
            $wordSize = unpack('v', substr($header, 0, 2))[1];
            $length = unpack('V', substr($header, 24, 4))[1];
            return $wordSize === 4 && $length >= 32 && $length <= $size;
        }
        return false;
    }
}
