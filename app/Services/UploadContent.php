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

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $formats = [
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
}
