<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Resource;
use Intervention\Image\Laravel\Facades\Image;

final class ResourceRasterPreview
{
    public const SIZES = ['240', '480', '960'];

    /** Compatibility route accepts a single filename, never another storage subtree. */
    public static function filename(?string $path): ?string
    {
        if (!is_string($path) || !preg_match('~\Aresources/([^/\\\\\x00-\x1f\x7f%?#]+)\z~u', $path, $parts)
            || in_array($parts[1], ['.', '..'], true)) {
            return null;
        }
        return $parts[1];
    }

    public function render(string $id, string $size): string
    {
        abort_unless(in_array($size, self::SIZES, true), 404);
        $resource = Resource::whereKey($id)->firstOrFail(['id', 'content_type', 'content_path']);
        abort_unless(in_array($resource->content_type, ['image', 'imagefile'], true)
            && self::filename($resource->content_path) !== null, 404);
        $path = app(ArchiveDownload::class)->path($resource->content_path, 'resources');
        // Existing bounded decoder limits source bytes, dimensions and pixel count.
        $raster = app(ScreenshotRaster::class)->read($path);
        try {
            // PNG preserves transparency and pixel-art colors; never upscale or
            // expose original bytes, metadata, or animated frames.
            return (string) Image::read($raster)->scaleDown(width: (int) $size, height: (int) $size)->toPng();
        } catch (\Intervention\Image\Exceptions\DecoderException) {
            abort(404);
        }
    }
}
