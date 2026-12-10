<?php

declare(strict_types=1);

namespace App\Services;

/** Bounded raster read for a previously authorized and resolved screenshot path. */
final class ScreenshotRaster
{
    public function read(string $path): \GdImage
    {
        clearstatcache(true, $path);
        $size = @filesize($path);
        abort_unless(is_int($size) && $size > 0 && $size <= 20 * 1024 * 1024, 404);
        $info = @getimagesize($path);
        abort_unless(is_array($info) && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            && $info[0] > 0 && $info[1] > 0 && $info[0] <= 4096 && $info[1] <= 4096
            && $info[0] * $info[1] <= 4_000_000, 404);
        abort_unless($info[2] !== IMAGETYPE_WEBP || function_exists('imagecreatefromwebp'), 404);
        $raster = match ($info[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };
        abort_unless($raster instanceof \GdImage, 404);
        return $raster;
    }
}
